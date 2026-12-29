import { describe, expect, it } from 'vitest'
import { isIndexableAnime } from '../app/utils/indexability'

const synopsis = (length: number) => '介'.repeat(length)

describe('isIndexableAnime', () => {
  it('indexes a page whose synopsis stands alone', () => {
    expect(isIndexableAnime({ description: synopsis(160) })).toBe(true)
  })

  it('ignores whitespace when measuring the synopsis', () => {
    expect(isIndexableAnime({ description: `${synopsis(159)}   \n ` })).toBe(false)
  })

  it('keeps a page with a short or missing synopsis noindex', () => {
    expect(isIndexableAnime({ description: synopsis(100) })).toBe(false)
    expect(isIndexableAnime({ description: '' })).toBe(false)
    expect(isIndexableAnime({ description: null })).toBe(false)
  })
})

it('accepts complete viewing facts in API and normalized formats only', () => {
  const streams = [{ platform: 'OceanVeil', url: 'https://oceanveil.net/anime_titles/522' }]
  const item = { description: '短介紹', streams, airDate: '2026-10-04', episodeCount: 8 }
  expect(isIndexableAnime(item)).toBe(true)
  expect(isIndexableAnime({ description: null, streams, air_date: item.airDate, episode_count: 8 })).toBe(true)
  expect(isIndexableAnime({ ...item, airDate: null })).toBe(false)
  expect(isIndexableAnime({ ...item, episodeCount: 0 })).toBe(false)
  expect(isIndexableAnime({ ...item, streams: [{ platform: 'X', url: '#' }] })).toBe(false)
  expect(isIndexableAnime({ description: '😀'.repeat(80) })).toBe(false)
})
