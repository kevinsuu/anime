<?php

namespace Tests\Unit;

use App\Services\Seo\AnimeIndexability;
use PHPUnit\Framework\TestCase;

/**
 * Same cases as frontend/test/indexability.test.ts: both sides must agree, or
 * IndexNow pushes pages the frontend serves as noindex.
 */
final class AnimeIndexabilityTest extends TestCase
{
    private function synopsis(int $length): string
    {
        return str_repeat('介', $length);
    }

    public function test_indexes_a_standalone_synopsis(): void
    {
        $this->assertTrue(AnimeIndexability::isIndexable($this->synopsis(160)));
    }

    public function test_ignores_whitespace_when_measuring_the_synopsis(): void
    {
        $this->assertFalse(AnimeIndexability::isIndexable($this->synopsis(159)."   \n "));
    }

    public function test_keeps_a_short_or_missing_synopsis_noindex(): void
    {
        $this->assertFalse(AnimeIndexability::isIndexable($this->synopsis(100)));
        $this->assertFalse(AnimeIndexability::isIndexable(''));
        $this->assertFalse(AnimeIndexability::isIndexable(null));
    }
}
