<?php

namespace App\Services\Seo;

/**
 * Mirrors frontend/app/utils/indexability.ts: a detail page only gets
 * `index, follow` (and a sitemap entry) when its synopsis can stand alone.
 * Keep both sides in sync, or IndexNow will push pages the frontend marks
 * noindex.
 */
final class AnimeIndexability
{
    public const STANDALONE_DESCRIPTION_LENGTH = 160;

    public static function isIndexable(?string $description): bool
    {
        $compact = preg_replace('/\s+/u', '', (string) $description) ?? '';

        return mb_strlen($compact) >= self::STANDALONE_DESCRIPTION_LENGTH;
    }
}
