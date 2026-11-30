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
