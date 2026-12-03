<?php

namespace App\Services\Ingestion;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WebSearchService
{
    /**
     * Search the web for a business and return normalized results + OSM place matches.
     *
     * @return array{results: array<int, array<string, mixed>>, places: array<int, array<string, mixed>>, engine: string}
     */
    public function searchBusiness(string $businessName, ?string $city = null): array
    {
        $query = trim($businessName . ($city ? " {$city}" : ''));
        if ($query === '') {
            return ['results' => [], 'places' => [], 'engine' => 'none'];
        }

        $web = $this->searchWeb($query);
        $places = $this->searchPlacesNominatim($businessName, $city);

        return [
            'results' => $web['results'],
            'places' => $places,
            'engine' => $web['engine'],
        ];
    }

    /**
     * Search web snippets for a URL or social handle when direct scraping is blocked.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchForUrlFallback(string $url, ?string $businessName = null, ?string $city = null): array
    {
        $parsedHost = (string) parse_url($url, PHP_URL_HOST);
        $parsedPath = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $handle = Str::before($parsedPath, '/');

        $query = trim(implode(' ', array_filter([
            $handle !== '' ? "\"{$handle}\"" : $url,
            $parsedHost !== '' ? "site:{$parsedHost}" : null,
            $businessName,
            $city,
        ])));

        return $this->searchWeb($query)['results'];
    }

    /**
     * @return array{results: array<int, array<string, mixed>>, engine: string}
     */
    public function searchWeb(string $query): array
    {
        if (filled(config('services.search.serper_key'))) {
            $res = $this->searchSerper($query);
            if (! empty($res)) {
                return ['results' => $res, 'engine' => 'serper'];
            }
        }

        if (filled(config('services.search.google_cse_key')) && filled(config('services.search.google_cse_cx'))) {
            $res = $this->searchGoogleCse($query);
            if (! empty($res)) {
                return ['results' => $res, 'engine' => 'google_cse'];
            }
        }

        $ddg = $this->searchDuckDuckGo($query);

        return ['results' => $ddg, 'engine' => 'duckduckgo'];
    }

    /**
     * Detect if search results & OSM places suggest multiple distinct businesses with the same name.
     *
     * @param  array<int, array<string, mixed>>  $webResults
     * @param  array<int, array<string, mixed>>  $places
     * @return array<int, array<string, mixed>>
     */
    public function detectDisambiguationCandidates(
        string $businessName,
        ?string $city,
        array $webResults,
        array $places = []
    ): array {
        $candidates = [];
        $seenSignatures = [];

        // 1. Check OpenStreetMap place matches first (they have exact distinct addresses/categories)
        foreach ($places as $place) {
            $displayName = (string) ($place['display_name'] ?? '');
            $name = (string) ($place['name'] ?? $businessName);
            $address = (string) ($place['address_short'] ?? $displayName);
            $signature = Str::lower(preg_replace('/[^a-z0-9]/i', '', $address) ?? '');

            if ($signature !== '' && ! isset($seenSignatures[$signature])) {
                $seenSignatures[$signature] = true;
                $candidates[] = [
                    'id' => 'osm_' . ($place['place_id'] ?? count($candidates) + 1),
                    'name' => $name ?: $businessName,
                    'address' => $address,
                    'phone' => $place['phone'] ?? null,
                    'url' => $place['website'] ?? null,
                    'category' => $place['category'] ?? null,
                    'snippet' => $displayName,
                    'source' => 'OpenStreetMap',
                ];
            }
        }

        // 2. Check distinct official/directory web results that mention different addresses, phones, or domains
        $directoryDomains = ['yelp.com', 'facebook.com', 'instagram.com', 'linkedin.com', 'mapquest.com', 'yellowpages.com', 'tripadvisor.com', 'google.com'];

        foreach ($webResults as $res) {
            $url = (string) ($res['url'] ?? '');
            $title = (string) ($res['title'] ?? '');
            $snippet = (string) ($res['snippet'] ?? '');
            $domain = Str::lower((string) parse_url($url, PHP_URL_HOST));
            $domainRoot = preg_replace('/^www\./', '', $domain) ?? $domain;

            $isDirectory = collect($directoryDomains)->contains(fn ($d) => Str::contains($domainRoot, $d));

            // Extract address or phone from snippet if present
            $phoneMatch = null;
            if (preg_match('/(\+?\d[\d\s().-]{7,}\d)/', $snippet, $pm)) {
                $phoneMatch = trim($pm[1]);
            }

            $addressMatch = null;
            if (preg_match('/(\d{1,5}\s+[A-Za-z0-9.\s]+(?:St|Street|Ave|Avenue|Rd|Road|Blvd|Boulevard|Dr|Drive|Ln|Lane|Way|Suite|Ste)\b[^,.]*)/i', $snippet, $am)) {
                $addressMatch = trim($am[1]);
            }

            // Treat non-directory distinct domains or directory listings with distinct addresses/phones as candidates
            if (! $isDirectory || $addressMatch || $phoneMatch) {
                $sigKey = $addressMatch
                    ? Str::lower(preg_replace('/[^a-z0-9]/', '', $addressMatch) ?? '')
                    : ($phoneMatch
                        ? preg_replace('/\D/', '', $phoneMatch)
                        : $domainRoot);

                if ($sigKey !== '' && ! isset($seenSignatures[$sigKey])) {
                    $seenSignatures[$sigKey] = true;
                    $candidates[] = [
                        'id' => 'web_' . (count($candidates) + 1),
                        'name' => Str::limit($title, 80, ''),
                        'address' => $addressMatch ?: ($city ?: null),
                        'phone' => $phoneMatch,
                        'url' => $url,
                        'category' => null,
                        'snippet' => Str::limit($snippet, 200),
                        'source' => $domainRoot ?: 'Web Search',
                    ];
                }
            }
        }

        // Only trigger disambiguation if there are at least 2 genuinely distinct entities
        if (count($candidates) < 2) {
            return [];
        }

        return array_slice($candidates, 0, 6);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function searchSerper(string $query): array
    {
        try {
            $resp = Http::timeout(12)
                ->withHeaders(['X-API-KEY' => config('services.search.serper_key')])
                ->post('https://google.serper.dev/search', ['q' => $query, 'num' => 8]);

            if ($resp->failed()) {
                return [];
            }

            return collect($resp->json('organic', []))->map(fn ($item) => [
                'title' => (string) ($item['title'] ?? ''),
                'url' => (string) ($item['link'] ?? ''),
                'snippet' => (string) ($item['snippet'] ?? ''),
                'domain' => (string) parse_url((string) ($item['link'] ?? ''), PHP_URL_HOST),
            ])->filter(fn ($r) => $r['url'] !== '')->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function searchGoogleCse(string $query): array
    {
        try {
            $resp = Http::timeout(12)->get('https://www.googleapis.com/customsearch/v1', [
                'key' => config('services.search.google_cse_key'),
                'cx' => config('services.search.google_cse_cx'),
                'q' => $query,
                'num' => 8,
            ]);

            if ($resp->failed()) {
                return [];
            }

            return collect($resp->json('items', []))->map(fn ($item) => [
                'title' => (string) ($item['title'] ?? ''),
                'url' => (string) ($item['link'] ?? ''),
                'snippet' => (string) ($item['snippet'] ?? ''),
                'domain' => (string) parse_url((string) ($item['link'] ?? ''), PHP_URL_HOST),
            ])->filter(fn ($r) => $r['url'] !== '')->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function searchDuckDuckGo(string $query): array
    {
        try {
            $resp = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                ])
                ->asForm()
                ->post('https://html.duckduckgo.com/html/', ['q' => $query]);

            if ($resp->failed()) {
                return [];
            }

            return $this->parseDuckDuckGoHtml((string) $resp->body());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseDuckDuckGoHtml(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//div[contains(@class, "result")]');
        if (! $nodes) {
            return [];
        }

        $results = [];
        foreach ($nodes as $node) {
            $linkNode = $xpath->query('.//a[contains(@class, "result__a")]', $node)?->item(0);
            if (! $linkNode) {
                continue;
            }
            $href = trim((string) $linkNode->getAttribute('href'));
            $url = $this->unwrapDuckDuckGoUrl($href);
            $title = trim((string) $linkNode->textContent);

            $snippetNode = $xpath->query('.//*[contains(@class, "result__snippet")]', $node)?->item(0);
            $snippet = $snippetNode ? trim((string) $snippetNode->textContent) : '';

            if ($url !== '' && $title !== '') {
                $results[] = [
                    'title' => $title,
                    'url' => $url,
                    'snippet' => $snippet,
                    'domain' => (string) parse_url($url, PHP_URL_HOST),
                ];
            }

            if (count($results) >= 8) {
                break;
            }
        }

        return $results;
    }

    protected function unwrapDuckDuckGoUrl(string $href): string
    {
        if (str_contains($href, 'uddg=')) {
            parse_str((string) parse_url($href, PHP_URL_QUERY), $params);
            if (! empty($params['uddg'])) {
                return (string) $params['uddg'];
            }
        }
        if (str_starts_with($href, '//')) {
            return 'https:' . $href;
        }

        return $href;
    }

    /**
     * Query OpenStreetMap Nominatim for distinct local place matches.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function searchPlacesNominatim(string $businessName, ?string $city): array
    {
        try {
            $q = trim($businessName . ($city ? ", {$city}" : ''));
            $resp = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'AIBuildsMyWebsite/1.0 (contact@example.com)',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $q,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'extratags' => 1,
                    'limit' => 5,
                ]);

            if ($resp->failed() || ! is_array($resp->json())) {
                return [];
            }

            return collect($resp->json())->map(function ($item) {
                $addr = $item['address'] ?? [];
                $short = implode(', ', array_filter([
                    trim(($addr['house_number'] ?? '') . ' ' . ($addr['road'] ?? '')),
                    $addr['city'] ?? $addr['town'] ?? $addr['village'] ?? null,
                    $addr['state'] ?? null,
                ]));

                return [
                    'place_id' => $item['place_id'] ?? null,
                    'name' => $item['name'] ?? null,
                    'display_name' => $item['display_name'] ?? '',
                    'address_short' => $short ?: ($item['display_name'] ?? ''),
                    'category' => $item['type'] ?? $item['category'] ?? null,
                    'phone' => $item['extratags']['phone'] ?? $item['extratags']['contact:phone'] ?? null,
                    'website' => $item['extratags']['website'] ?? $item['extratags']['contact:website'] ?? null,
                ];
            })->all();
        } catch (Throwable) {
            return [];
        }
    }
}
