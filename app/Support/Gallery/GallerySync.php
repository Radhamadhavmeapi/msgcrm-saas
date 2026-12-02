<?php

namespace App\Support\Gallery;

use App\Models\GalleryItem;

/** Adds built-in gallery items that are missing (by slug). Never overwrites admin edits (built-ins can be hidden, not deleted). */
class GallerySync
{
    /** @return int items added */
    public static function run(): int
    {
        $existing = GalleryItem::pluck('slug')->flip();
        $added = 0;
        foreach ([...GalleryCatalog::templates(), ...GalleryCatalog::flows()] as $i => $row) {
            if (isset($existing[$row['slug']])) {
                continue;
            }
            GalleryItem::create([...$row, 'is_builtin' => true, 'sort' => $row['sort'] ?? $i]);
            $added++;
        }

        return $added;
    }
}
