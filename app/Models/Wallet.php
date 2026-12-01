<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $balance
 */
class Wallet extends Model
{
    protected $fillable = ['workspace_id', 'balance', 'currency'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public static function for(Workspace $workspace): self
    {
        return self::firstOrCreate(['workspace_id' => $workspace->id]);
    }

    /**
     * Atomic balance change with a ledger row. Debits cannot take the balance below zero.
     */
    public function post(string $type, float $amount, string $description, ?User $by = null, ?string $reference = null): WalletTransaction
    {
        if (! in_array($type, ['credit', 'debit'], true) || $amount <= 0) {
            throw new InvalidArgumentException('Invalid wallet transaction');
        }

        return DB::transaction(function () use ($type, $amount, $description, $by, $reference) {
            $wallet = self::whereKey($this->id)->lockForUpdate()->first();
            $balance = (float) $wallet->balance + ($type === 'credit' ? $amount : -$amount);

            if ($balance < 0) {
                throw new InvalidArgumentException('Insufficient wallet balance');
            }

            $wallet->forceFill(['balance' => $balance])->save();
            $this->balance = $wallet->balance;

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $balance,
                'description' => $description,
                'reference' => $reference,
                'created_by' => $by?->id,
            ]);
        });
    }
}
