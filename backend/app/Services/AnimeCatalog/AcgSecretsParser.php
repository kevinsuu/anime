<?php

namespace App\Services\AnimeCatalog;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Pure-function HTML parser for acgsecrets.hk bangumi pages.
 *
 * No IO is performed here; callers supply the raw HTML. The output of
 * {@see self::parseAnimeBlock()} is a stable contract consumed by the
 * import service, so the returned key set must not change without
 * updating that consumer.
 */
final class AcgSecretsParser
{
    /**
     * Extract unique, ascending YYYYMM season codes from the index page.
     *
     * @return list<string>
     */
    public function parseSeasonIndex(string $html): array
    {
        preg_match_all('#/bangumi/(\d{6})/#', $html, $matches);

        $codes = array_values(array_unique($matches[1]));
        sort($codes, SORT_STRING);

        return $codes;
    }

    /**
     * Split a season page into per-anime blocks and parse each one.
     *
     * @return list<array<string, mixed>>
     */
    public function parseSeasonPage(string $html, string $yyyymm): array
    {
        $records = [];
        foreach ($this->splitBlocks($html) as $block) {
            $records[] = $this->parseAnimeBlock($block, $yyyymm);
        }

        return $records;
    }

    /**
     * Parse a single anime block into a structured, tolerant record.
     *
     * Missing fields never throw; they resolve to '' / [] / null.
     *
     * @return array<string, mixed>
     */
    public function parseAnimeBlock(string $blockHtml, string $yyyymm): array
    {
        $year = (int) substr($yyyymm, 0, 4);
        $month = (int) substr($yyyymm, 4, 2);

        $xpath = $this->xpath($blockHtml);

        $titleZh = $this->firstNonEmpty($xpath, './/div[contains(@class,"entity_localized_name")] | .//h3[contains(@class,"entity_localized_name")]');
        $titleJa = $this->firstNonEmpty($xpath, './/div[contains(@class,"entity_original_name")]');

        $summary = $this->firstNonEmpty($xpath, './/div[contains(@class,"anime_story")]');
        if ($summary === '') {
            $summary = $this->summaryWithoutAliases($xpath);
        }

        $coverImage = $this->coverImage($xpath);

        // Prefer main_time (regular weekly slot, e.g. #3 onwards) over sub_time (special premiere).
        // Both are wrapped in time_today; main_time takes precedence when present.
        // Fall back to the first visible time_today, then the whole onair_times block.
        $airDateText = $this->firstNonEmpty($xpath, './/div[contains(@class,"time_today") and contains(@class,"main_time")]');
        if ($airDateText === '') {
            $airDateText = $this->firstNonEmpty($xpath, './/div[contains(@class,"time_today")]');
        }
        if ($airDateText === '') {
            $airDateText = $this->firstNonEmpty($xpath, './/div[contains(@class,"onair_times")]');
        }
        $airDate = $this->parseAirDate($airDateText, $year);
        $tags = $this->tags($xpath);
        $episodeCount = $this->episodeCount($xpath, $airDateText, $tags);

        return [
            'season' => $yyyymm,
            'season_year' => $year,
            'season_code' => $this->seasonCode($month),
            'title_zh' => $titleZh,
            'title_ja' => $titleJa,
            'aliases' => $this->aliases($xpath),
            'summary' => $summary,
            'cover_image' => $coverImage,
            'air_date_text' => $airDateText,
            'air_date' => $airDate,
            'episode_count' => $episodeCount,
            'tags' => $tags,
            'streams' => $this->streams($xpath),
            'external_ids' => $this->externalIds($xpath),
            'themes' => $this->themes($xpath),
            'trailers' => $this->trailers($xpath),
            'cast' => $this->cast($xpath),
            'staff' => $this->staff($xpath),
            'links' => $this->links($xpath),
        ];
    }

    /**
     * @return list<string>
     */
    private function splitBlocks(string $html): array
    {
        // Match each anime block from its opening div up to (but not including)
        // the next anime block, the footer, or the end of the body/document.
        $pattern = '#<div class="clear-both acgs-anime-block.*?(?=<div class="clear-both acgs-anime-block|<div class="clear-both site-footer|</body>|$)#su';

        if (! preg_match_all($pattern, $html, $matches)) {
            return [];
        }

        return $matches[0];
    }

    private function xpath(string $blockHtml): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // Prefix with an XML encoding hint so DOMDocument treats the bytes as
        // UTF-8 rather than mangling them into ISO-8859-1.
        $dom->loadHTML('<?xml encoding="UTF-8">' . $blockHtml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function seasonCode(int $month): string
    {
        return match ($month) {
            1 => 'winter',
            4 => 'spring',
            7 => 'summer',
            default => 'fall',
        };
    }

    private function firstNonEmpty(DOMXPath $xpath, string $query, ?\DOMNode $context = null): string
    {
        $nodes = $context !== null ? $xpath->query($query, $context) : $xpath->query($query);
        if ($nodes === false) {
            return '';
        }

        foreach ($nodes as $node) {
            $text = $this->clean($node->textContent);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function clean(string $text): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', $text);

        return trim($collapsed ?? $text);
    }

    /**
     * Synopsis of a plain "anime_summary" block, without its leading
     * <i>其他名稱：…</i> line. Hashtag, copyright and stream-agent blocks share
     * the class name but carry extra classes, so they are not matched.
     */
    private function summaryWithoutAliases(DOMXPath $xpath): string
    {
        $blocks = $xpath->query('.//div[normalize-space(@class)="anime_summary"]');
        if ($blocks === false) {
            return '';
        }

        foreach ($blocks as $block) {
            $text = '';
            $textNodes = $xpath->query('.//text()[not(ancestor::i[contains(., "其他名稱")])]', $block);
            foreach ($textNodes ?: [] as $textNode) {
                $text .= $textNode->textContent;
            }

            $text = $this->clean($text);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function coverImage(DOMXPath $xpath): string
    {
        $coverElements = $xpath->query(
            './/*[contains(concat(" ", normalize-space(@class), " "), " anime_cover_image ")]'
        );
        if ($coverElements === false) {
            return '';
        }

        foreach ($coverElements as $coverElement) {
            if (! $coverElement instanceof DOMElement) {
                continue;
            }

            foreach (['src', 'data-src', 'acgs-img-data-url'] as $attr) {
                $value = trim($coverElement->getAttribute($attr));
                if (str_starts_with($value, 'http')) {
                    return $value;
                }
            }

            $imgs = $xpath->query('.//img', $coverElement);
            if ($imgs === false) {
                continue;
            }

            foreach ($imgs as $img) {
                if (! $img instanceof DOMElement) {
                    continue;
                }

                foreach (['src', 'data-src', 'acgs-img-data-url'] as $attr) {
                    $value = trim($img->getAttribute($attr));
                    if (str_starts_with($value, 'http')) {
                        return $value;
                    }
                }
            }
        }

        return '';
    }

    /**
     * @return list<string>
     */
    private function aliases(DOMXPath $xpath): array
    {
        $aliases = [];

        // Dedicated alternative-name nodes.
        $altNodes = $xpath->query('.//*[contains(@class,"entity_alternative_name")]');
        if ($altNodes !== false) {
            foreach ($altNodes as $node) {
                foreach ($this->splitNames($this->clean($node->textContent)) as $name) {
                    $aliases[] = $name;
                }
            }
        }

        // "其他名稱：..." line carried inside a summary block. Only the <i> holds
        // names; the rest of the block is synopsis text.
        $summaryNodes = $xpath->query('.//div[contains(@class,"anime_summary")]//i');
        if ($summaryNodes !== false) {
            foreach ($summaryNodes as $node) {
                $text = $this->clean($node->textContent);
                if (! str_contains($text, '其他名稱')) {
                    continue;
                }
                $text = preg_replace('/^.*?其他名稱[：:]\s*/u', '', $text) ?? $text;
                foreach ($this->splitNames($text) as $name) {
                    $aliases[] = $name;
                }
            }
        }

        return array_values(array_unique($aliases));
    }

    /**
     * @return list<string>
     */
    private function splitNames(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/[、,，]/u', $text) ?: [];
        $names = [];
        foreach ($parts as $part) {
            $part = $this->clean($part);
            if ($part !== '') {
                $names[] = $part;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function tags(DOMXPath $xpath): array
    {
        $nodes = $xpath->query('.//div[contains(@class,"anime_tag")]//tags');
        if ($nodes === false) {
            return [];
        }

        $tags = [];
        foreach ($nodes as $node) {
            $text = $this->clean($node->textContent);
            if ($text !== '') {
                $tags[] = $text;
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * Total episode count, when acgsecrets happens to publish it. Coverage is
     * partial by nature of the source site: most entries carry neither form.
     *
     * Tried in order:
     *  - the "(N集)" suffix on the episode_data tag, e.g. "2季度(19集)"
     *  - a "全N話" remark next to the air time, e.g. "(喪失篇全11話)" — only
     *    the first cour's count is used when a title splits into multiple cours
     *
     * @param list<string> $tags
     */
    private function episodeCount(DOMXPath $xpath, string $airDateText, array $tags): ?int
    {
        foreach ($tags as $tag) {
            if (preg_match('/[（(](\d+)集[）)]/u', $tag, $m)) {
                return (int) $m[1];
            }
        }

        $remarkNodes = $xpath->query('.//span[contains(@class,"remark")]');
        if ($remarkNodes !== false) {
            foreach ($remarkNodes as $node) {
                $text = $this->clean($node->textContent);
                if (preg_match('/全(\d+)話/u', $text, $m)) {
                    return (int) $m[1];
                }
            }
        }

        if (preg_match('/全(\d+)話/u', $airDateText, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * @return list<array{region: string, platform: string, url: string|null}>
     */
    private function streams(DOMXPath $xpath): array
    {
        $areas = $xpath->query('.//div[contains(@class,"stream-area")]');
        if ($areas === false) {
            return [];
        }

        $streams = [];
        foreach ($areas as $area) {
            if (! $area instanceof DOMElement) {
                continue;
            }
            $region = $this->clean($area->textContent);

            // The site links live in the sibling stream-site-groups container.
            $group = $xpath->query('following-sibling::div[contains(@class,"stream-site-groups")][1]', $area);
            $container = ($group !== false && $group->length > 0) ? $group->item(0) : $area->parentNode;

            $found = false;
            $siteNodes = $container !== null
                ? $xpath->query('.//a[contains(@class,"stream-site")]', $container)
                : false;

            if ($siteNodes !== false) {
                foreach ($siteNodes as $site) {
                    if (! $site instanceof DOMElement) {
                        continue;
                    }
                    $platform = $this->clean($site->textContent);
                    if ($platform === '') {
                        continue;
                    }
                    $href = trim($site->getAttribute('href'));
                    $streams[] = [
                        'region' => $region,
                        'platform' => $platform,
                        'url' => $href !== '' ? $href : null,
                    ];
                    $found = true;
                }
            }

            // Record the region even when no concrete site link was found.
            if (! $found && $region !== '') {
                $streams[] = [
                    'region' => $region,
                    'platform' => '',
                    'url' => null,
                ];
            }
        }

        return $streams;
    }

    /**
     * @return array<string, string>
     */
    private function externalIds(DOMXPath $xpath): array
    {
        $links = $xpath->query('.//div[contains(@class,"anime_links")]//a');
        if ($links === false) {
            return [];
        }

        $ids = [];
        foreach ($links as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }
            $href = $link->getAttribute('href');
            if ($href === '') {
                continue;
            }

            if (! isset($ids['mal']) && preg_match('#myanimelist\.net/anime/(\d+)#', $href, $m)) {
                $ids['mal'] = $m[1];
            }
            if (! isset($ids['bangumi']) && preg_match('#(?:bgm|bangumi)\.tv/subject/(\d+)#', $href, $m)) {
                $ids['bangumi'] = $m[1];
            }
        }

        return $ids;
    }

    /**
     * Parse theme songs (OP/ED).
     *
     * @return list<array{type: string, title: string, artist: string}>
     */
    private function themes(DOMXPath $xpath): array
    {
        $nodes = $xpath->query('.//div[contains(@class,"anime_music")]');
        if ($nodes === false) {
            return [];
        }

        $themes = [];
        foreach ($nodes as $node) {
            $type = $this->firstNonEmpty($xpath, './/div[contains(@class,"song_type")]', $node);
            $title = $this->firstNonEmpty($xpath, './/div[contains(@class,"song_name")]', $node);
            $artist = $this->firstNonEmpty($xpath, './/div[contains(@class,"singer")]', $node);

            if ($title === '') {
                continue;
            }

            $themes[] = [
                'type' => $type,
                'title' => $title,
                'artist' => $artist,
            ];
        }

        return $themes;
    }

    /**
     * Parse promotional video (trailer) YouTube links.
     *
     * @return list<array{url: string, thumbnail: string}>
     */
    private function trailers(DOMXPath $xpath): array
    {
        $nodes = $xpath->query('.//div[contains(@class,"anime_trailers")]//a[contains(@class,"youtube")]');
        if ($nodes === false) {
            return [];
        }

        $trailers = [];
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $url = trim($node->getAttribute('href'));
            if ($url === '') {
                continue;
            }

            $thumbnail = '';
            $imgs = $xpath->query('.//img', $node);
            if ($imgs !== false && $imgs->length > 0 && $imgs->item(0) instanceof DOMElement) {
                $thumbnail = trim($imgs->item(0)->getAttribute('src'));
            }

            $trailers[] = ['url' => $url, 'thumbnail' => $thumbnail];
        }

        return $trailers;
    }

    /**
     * Parse cast entries (character → voice actor).
     *
     * @return list<array{character: string, actor: string}>
     */
    private function cast(DOMXPath $xpath): array
    {
        return $this->parsePersonList($xpath, './/div[contains(@class,"anime_cast")]//div[contains(@class,"anime_person")]');
    }

    /**
     * Parse staff entries (role → person).
     *
     * @return list<array{role: string, name: string}>
     */
    private function staff(DOMXPath $xpath): array
    {
        $nodes = $xpath->query('.//div[contains(@class,"anime_staff")]//div[contains(@class,"anime_person")]');
        if ($nodes === false) {
            return [];
        }

        $staff = [];
        foreach ($nodes as $node) {
            $role = $this->firstNonEmpty($xpath, './/span[contains(@class,"type")]', $node);
            // Gather all entity names (can be multiple people per role)
            $nameNodes = $xpath->query('.//span[contains(@class,"entities")]', $node);
            $names = [];
            if ($nameNodes !== false) {
                foreach ($nameNodes as $nameNode) {
                    // Use innerText of ruby (prefer rt-stripped version via textContent of non-rt nodes)
                    $rtNodes = $xpath->query('.//rt', $nameNode);
                    if ($rtNodes !== false) {
                        foreach ($rtNodes as $rt) {
                            $rt->parentNode?->removeChild($rt);
                        }
                    }
                    $name = $this->clean($nameNode->textContent);
                    if ($name !== '') {
                        $names[] = $name;
                    }
                }
            }
            if ($role === '' || empty($names)) {
                continue;
            }
            $staff[] = ['role' => $role, 'name' => implode('、', $names)];
        }

        return $staff;
    }

    /**
     * Parse external link groups (e.g. 一般, 資料庫).
     *
     * @return list<array{category: string, label: string, url: string}>
     */
    private function links(DOMXPath $xpath): array
    {
        $groups = $xpath->query('.//div[contains(@class,"anime_link_group")]');
        if ($groups === false) {
            return [];
        }

        $links = [];
        foreach ($groups as $group) {
            if (! $group instanceof DOMElement) {
                continue;
            }
            $category = $this->firstNonEmpty($xpath, './/div[contains(@class,"link_group_name")]', $group);

            $anchors = $xpath->query('.//div[contains(@class,"anime_links")]//a', $group);
            if ($anchors === false) {
                continue;
            }

            foreach ($anchors as $anchor) {
                if (! $anchor instanceof DOMElement) {
                    continue;
                }
                // Skip hidden/memberonly entries
                $cls = $anchor->getAttribute('class');
                if (str_contains($cls, 'hide') || str_contains($cls, 'memberonly')) {
                    continue;
                }
                $href = $this->absoluteLinkUrl($anchor->getAttribute('href'));
                if ($href === null) {
                    continue;
                }
                // Remove icon elements to get clean label text
                $iNodes = $xpath->query('.//i', $anchor);
                if ($iNodes !== false) {
                    foreach ($iNodes as $i) {
                        $i->parentNode?->removeChild($i);
                    }
                }
                $label = $this->clean($anchor->textContent);
                if ($label === '') {
                    continue;
                }
                $links[] = ['category' => $category, 'label' => $label, 'url' => $href];
            }
        }

        return $links;
    }

    /**
     * Source data occasionally has scheme-less hrefs ("twitter.com/x") or
     * copyright text in place of a URL. Rendered as-is they become relative
     * links on our own domain (crawled as 404s), so bare domains get https://
     * and anything else that isn't an absolute http(s) URL is dropped.
     */
    private function absoluteLinkUrl(string $href): ?string
    {
        $href = trim($href);
        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }
        if (preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}(/\S*)?$#i', $href) === 1) {
            return 'https://' . $href;
        }

        return null;
    }

    /**
     * Helper: parse a list of anime_person nodes into [{key, value}] pairs.
     *
     * @return list<array{character: string, actor: string}>
     */
    private function parsePersonList(DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        if ($nodes === false) {
            return [];
        }

        $persons = [];
        foreach ($nodes as $node) {
            $character = $this->firstNonEmpty($xpath, './/span[contains(@class,"type")]', $node);
            $actorNodes = $xpath->query('.//span[contains(@class,"cast")]', $node);
            $actors = [];
            if ($actorNodes !== false) {
                foreach ($actorNodes as $actorNode) {
                    $name = $this->clean($actorNode->textContent);
                    if ($name !== '') {
                        $actors[] = $name;
                    }
                }
            }
            if ($character === '' || empty($actors)) {
                continue;
            }
            $persons[] = ['character' => $character, 'actor' => implode('、', $actors)];
        }

        return $persons;
    }

    private function parseAirDate(string $airDateText, int $year): ?string
    {
        if ($airDateText === '') {
            return null;
        }

        if (! preg_match('/(\d{1,2})\s*月\s*(\d{1,2})\s*日/u', $airDateText, $m)) {
            return null;
        }

        $month = (int) $m[1];
        $day = (int) $m[2];
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
