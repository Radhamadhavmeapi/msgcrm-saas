<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Team\MemberAccess;
use App\Support\Webhooks\Webhooks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $phone
 * @property string|null $name
 * @property array<string, mixed>|null $custom_fields
 * @property Carbon|null $opted_out_at
 * @property string|null $wa_name
 * @property bool $name_from_wa
 * @property string|null $wa_photo_path
 * @property Carbon|null $wa_photo_checked_at
 * @property bool|null $wa_business
 * @property array<string, string>|null $wa_business_info
 * @property string|null $wa_about
 * @property Carbon|null $wa_profile_checked_at
 */
class Contact extends Model
{
    use BelongsToWorkspace, HasFactory, SoftDeletes;

    protected $fillable = [
        'workspace_id', 'phone', 'name', 'email', 'company', 'company_id', 'score', 'last_incoming_at', 'lifecycle_stage_id', 'owner_id', 'custom_fields', 'source',
        'opted_in_at', 'opt_in_source', 'opted_out_at', 'opt_out_source', 'on_whatsapp', 'wa_checked_at', 'last_message_at',
        'name_from_wa', 'wa_name', 'wa_name_updated_at', 'wa_photo_path', 'wa_photo_checked_at', 'wa_business', 'wa_business_info', 'wa_about', 'wa_profile_checked_at',
    ];

    /**
     * Contacts an agent limited to some numbers may see: those with a chat on one of their numbers. Everyone else: all.
     * Applied in the contact screens (not as a global scope: opt-out and duplicate checks must always see every contact).
     */
    public function scopeVisible(Builder $q): void
    {
        $ids = app(MemberAccess::class)->numberIds();
        if ($ids !== null) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('conversations')->whereColumn('conversations.contact_id', 'contacts.id')->whereIn('conversations.wa_number_id', $ids ?: [0]));
        }
    }

    protected function casts(): array
    {
        return [
            'custom_fields' => 'array',
            'opted_in_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'on_whatsapp' => 'boolean',
            'wa_checked_at' => 'datetime',
            'last_message_at' => 'datetime',
            'last_incoming_at' => 'datetime',
            'score' => 'integer',
            'stage_auto' => 'boolean',
            'wa_name_updated_at' => 'datetime',
            'wa_photo_checked_at' => 'datetime',
            'wa_business' => 'boolean',
            'name_from_wa' => 'boolean',
            'wa_business_info' => 'array',
            'wa_profile_checked_at' => 'datetime',
            'known_customer_at' => 'datetime',
        ];
    }

    /** Set by StageSync just before it saves a rules-driven stage change (not a column). */
    public bool $autoStageChange = false;

    protected static function booted(): void
    {
        static::created(fn (Contact $c) => Webhooks::dispatch($c->workspace_id, 'contact.created', ['contact_id' => $c->id, 'phone' => $c->phone, 'name' => $c->name, 'email' => $c->email, 'source' => $c->source]));
        // A stage change that is not made by the contact/deal sync rules (StageSync sets stage_auto itself) is manual.
        static::saving(function (Contact $c) {
            if ($c->exists && $c->isDirty('lifecycle_stage_id')) {
                $c->stage_auto = $c->autoStageChange;
            }
            $c->autoStageChange = false;
            // Any name change that is not the auto-fill from WhatsApp makes it a saved name (never undone).
            if ($c->isDirty('name') && ! $c->isDirty('name_from_wa')) {
                $c->name_from_wa = false;
            }
        });
    }

    /** The name a user saved (null while the name is only the auto-filled WhatsApp name). */
    public function savedName(): ?string
    {
        return $this->name_from_wa ? null : $this->name;
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(LifecycleStage::class, 'lifecycle_stage_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function companyRecord(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ContactNote::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ContactTask::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isOptedOut(): bool
    {
        return $this->opted_out_at !== null;
    }

    public function optOut(string $source): void
    {
        $this->forceFill(['opted_out_at' => now(), 'opt_out_source' => mb_substr($source, 0, 50)])->save();
    }

    public function optIn(string $source): void
    {
        $this->forceFill(['opted_out_at' => null, 'opt_out_source' => null, 'opted_in_at' => now(), 'opt_in_source' => mb_substr($source, 0, 50)])->save();
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'name' => $this->name,
            'email' => $this->email,
            'company' => $this->company,
            'stage' => $this->stage ? ['id' => $this->stage->id, 'name' => $this->stage->name, 'color' => $this->stage->color] : null,
            'stage_auto' => (bool) $this->stage_auto,
            'owner' => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
            'tags' => $this->tags->map(fn (Tag $t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values(),
            'opted_out' => $this->opted_out_at !== null,
            'on_whatsapp' => $this->on_whatsapp,
            'source' => $this->source,
            'score' => (int) $this->score,
            'company_id' => $this->company_id,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
