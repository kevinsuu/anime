<?php

namespace App\Services\Seo;

/**
 * Mirrors frontend/app/utils/indexability.ts: a detail page only gets
 * `index, follow` (and a sitemap entry) with a synopsis or actionable viewing details.
 * Keep both sides in sync, or IndexNow will push pages the frontend marks
 * noindex.
 */
final class AnimeIndexability
{
    public const STANDALONE_DESCRIPTION_LENGTH = 160;

    public static function isIndexable(
        ?string $description,
        ?string $airDate = null,
        ?int $episodeCount = null,
        iterable $streams = [],
    ): bool {
        $compact = preg_replace('/\s+/u', '', (string) $description) ?? '';

        if (mb_strlen($compact) >= self::STANDALONE_DESCRIPTION_LENGTH) {
            return true;
        }
        if (trim((string) $airDate) === '' || $episodeCount <= 0) {
            return false;
        }
        foreach ($streams as $stream) {
            if (trim((string) $stream->platform) !== '' && preg_match('~^https?://[^/\s]+~i', trim((string) $stream->url))) {
                return true;
            }
        }

        return false;
    }
}
