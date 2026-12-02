<?php

namespace App\Models;

use App\Support\Gallery\GalleryCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * A platform-wide template or flow users can copy into their workspace.
 *
 * @property array<string, array<string, mixed>> $content
 */
class GalleryItem extends Model
{
    protected $fillable = ['kind', 'slug', 'industry', 'category', 'title', 'description', 'type', 'media_type', 'format', 'content', 'variables', 'is_active', 'is_builtin', 'sort', 'uses'];

    protected function casts(): array
    {
        return ['content' => 'array', 'variables' => 'array', 'is_active' => 'boolean', 'is_builtin' => 'boolean'];
    }

    /** @return list<string> languages this item has */
    public function languages(): array
    {
        return array_values(array_intersect(array_keys(GalleryCatalog::LANGS), array_keys($this->content ?? [])));
    }

    /** @return array<string, mixed> content in a language (falls back to English) */
    public function in(string $lang): array
    {
        return $this->content[$lang] ?? $this->content['en'] ?? reset($this->content) ?: [];
    }

    /** @return array<string, mixed> */
    public function toCard(bool $full = true): array
    {
        $content = $this->content ?? [];
        if ($this->kind === 'flow') {
            // Preview: the node texts in order, not the whole graph.
            $content = array_map(fn ($c) => [
                'keywords' => $c['trigger']['keywords'] ?? [],
                'steps' => collect($c['graph']['nodes'] ?? [])->filter(fn ($n) => in_array($n['type'], ['message', 'question', 'menu', 'handoff', 'end'], true) && filled($n['data']['text'] ?? null))
                    ->map(fn ($n) => ['type' => $n['type'], 'text' => $n['data']['text'], 'options' => array_column($n['data']['options'] ?? [], 'label')])->values()->all(),
            ], $content);
        }

        return [
            'id' => $this->id, 'kind' => $this->kind, 'slug' => $this->slug, 'industry' => $this->industry, 'category' => $this->category,
            'title' => $this->title, 'description' => $this->description, 'type' => $this->type, 'media_type' => $this->media_type,
            'format' => $this->format, 'languages' => $this->languages(), 'variables' => $this->variables ?? [], 'uses' => $this->uses,
            'is_active' => $this->is_active, 'is_builtin' => $this->is_builtin,
            ...($full ? ['content' => $content] : []),
        ];
    }
}
