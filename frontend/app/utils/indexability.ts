// Keep this threshold in sync with backend App\Services\Seo\AnimeIndexability,
// which decides what IndexNow pushes.
const STANDALONE_DESCRIPTION_LENGTH = 160

export interface IndexableAnime {
  description: string | null | undefined
}

/**
 * Detail pages with only aliases, a placeholder, or a very short excerpt do
 * not give search users enough standalone information. Keep them available to
 * visitors, but reserve crawl and indexing signals for pages with a readable
 * synopsis.
 */
export function isIndexableAnime(anime: IndexableAnime): boolean {
  const descriptionLength = anime.description?.replace(/\s+/g, '').length ?? 0
  return descriptionLength >= STANDALONE_DESCRIPTION_LENGTH
}
