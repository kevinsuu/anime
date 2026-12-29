<?php

namespace Tests\Unit;

use App\Console\Commands\ScrapeAcgSecrets;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SeasonWindowTest extends TestCase
{
    public function test_next_year_enters_window_exactly_35_days_before_january(): void
    {
        $this->assertNotContains('202701', ScrapeAcgSecrets::defaultSeasons(new DateTimeImmutable('2026-11-26')));
        $this->assertContains('202701', ScrapeAcgSecrets::defaultSeasons(new DateTimeImmutable('2026-11-27')));
    }
}
