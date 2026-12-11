<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Safe Slug & Client Reference Generator/Sanitizer
 */
class SlugHelper
{
    public static function sanitizePageId(string $pageId): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', trim($pageId)) ?? '');
    }

    public static function sanitizeSlug(string $slug): string
    {
        $s = strtolower(trim($slug));
        $s = preg_replace('/[^a-z0-9_-]+/', '-', $s) ?? '';
        return trim($s, '-');
    }

    public static function generateRef(string $prefix = 'SKZ'): string
    {
        $cleanPrefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', $prefix) ?? 'SKZ');
        return $cleanPrefix . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
    }
}
