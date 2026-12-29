// Keep this threshold in sync with backend App\Services\Seo\AnimeIndexability,
// which decides what IndexNow pushes.
const STANDALONE_DESCRIPTION_LENGTH = 160

export interface IndexableAnime {
  airDate?: string | null
  air_date?: string | null
  episodeCount?: number | null
  episode_count?: number | null
  streams?: { platform?: string | null, url?: string | null }[]
  description: string | null | undefined
}

// Detail pages use normalized fields, sitemap items use API field names.
export function isIndexableAnime(anime: IndexableAnime): boolean {
  const length = Array.from((anime.description ?? '').replace(/\s+/gu, '')).length
  if (length >= STANDALONE_DESCRIPTION_LENGTH) return true
  return !!(anime.airDate ?? anime.air_date)?.trim()
    && (anime.episodeCount ?? anime.episode_count ?? 0) > 0
    && !!anime.streams?.some(stream =>
      stream.platform?.trim() && /^https?:\/\/[^/\s]+/i.test(stream.url?.trim() ?? ''))
}
