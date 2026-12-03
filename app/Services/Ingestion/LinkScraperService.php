<?php

namespace App\Services\Ingestion;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class LinkScraperService
{
    /**
     * Domains known to frequently require login or block automated scraping.
     */
    protected array $socialBlockedDomains = [
        'instagram.com',
        'www.instagram.com',
        'facebook.com',
        'www.facebook.com',
        'm.facebook.com',
        'fb.com',
        'linkedin.com',
        'www.linkedin.com',
        'x.com',
        'twitter.com',
        'www.twitter.com',
        'tiktok.com',
        'www.tiktok.com',
    ];

    /**
     * @return array<string, mixed>
     */
    public function scrape(string $url, string $type = 'website_url'): array
    {
        $url = trim($url);
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        $isKnownSocial = collect($this->socialBlockedDomains)->contains(fn ($d) => $host === $d || Str::endsWith($host, '.' . $d));

        try {
            $response = Http::timeout(15)
                ->withOptions([
                    'allow_redirects' => ['max' => 5, 'track_redirects' => true],
                ])
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                ->get($url);

            $status = $response->status();
            $body = (string) $response->body();
            $finalUrl = $url;

            if (in_array($status, [401, 403, 407, 429, 451, 999], true)) {
                return $this->blockedResult($url, $host, "HTTP {$status}: Access restricted by {$host}.", $status);
            }

            if ($status >= 400) {
                return [
                    'url' => $url,
                    'status' => 'error',
                    'blocked_reason' => "HTTP {$status} when fetching {$host}.",
                    'raw_text' => '',
                    'structured_data' => [],
                    'metadata' => ['http_status' => $status, 'host' => $host],
                ];
            }

            $blockedReason = $this->detectBlockedBody($body, $host, $isKnownSocial);
            $parsed = $this->parseHtml($body, $finalUrl);

            // Even on social sites, OpenGraph tags sometimes load cleanly while body is a login wall.
            $hasUsefulOg = filled($parsed['og_title']) || filled($parsed['og_description']);
            if ($blockedReason !== null && ! $hasUsefulOg) {
                return $this->blockedResult($url, $host, $blockedReason, $status);
            }

            $textParts = array_filter([
                $parsed['title'] ? "Page Title: {$parsed['title']}" : null,
                $parsed['og_title'] && $parsed['og_title'] !== $parsed['title'] ? "Profile/Heading: {$parsed['og_title']}" : null,
                $parsed['meta_description'] ? "Summary: {$parsed['meta_description']}" : null,
                $parsed['og_description'] && $parsed['og_description'] !== $parsed['meta_description'] ? "Bio/Description: {$parsed['og_description']}" : null,
                $parsed['visible_text'] !== '' ? $parsed['visible_text'] : null,
            ]);

            $rawText = implode("\n\n", $textParts);

            // If a known social site only gave generic login text and tiny OG data
            if ($isKnownSocial && mb_strlen(trim($rawText)) < 40) {
                return $this->blockedResult(
                    $url,
                    $host,
                    "{$host} returned a login wall or minimal public metadata.",
                    $status
                );
            }

            return [
                'url' => $url,
                'status' => $blockedReason !== null ? 'blocked' : 'processed',
                'blocked_reason' => $blockedReason,
                'raw_text' => Str::limit($rawText, 25000, ''),
                'structured_data' => [
                    'title' => $parsed['title'],
                    'og_title' => $parsed['og_title'],
                    'og_description' => $parsed['og_description'],
                    'og_image' => $parsed['og_image'],
                    'schema_org' => $parsed['schema_org'],
                    'tel_links' => $parsed['tel_links'],
                    'mailto_links' => $parsed['mailto_links'],
                    'partial_og_only' => $blockedReason !== null && $hasUsefulOg,
                ],
                'metadata' => [
                    'http_status' => $status,
                    'host' => $host,
                    'is_social' => $isKnownSocial,
                    'type' => $type,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'url' => $url,
                'status' => $isKnownSocial ? 'blocked' : 'error',
                'blocked_reason' => "Could not fetch {$host}: " . Str::limit($e->getMessage(), 180),
                'raw_text' => '',
                'structured_data' => [],
                'metadata' => ['host' => $host, 'exception' => $e->getMessage()],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function blockedResult(string $url, string $host, string $reason, ?int $httpStatus = null): array
    {
        return [
            'url' => $url,
            'status' => 'blocked',
            'blocked_reason' => $reason,
            'raw_text' => '',
            'structured_data' => [],
            'metadata' => [
                'http_status' => $httpStatus,
                'host' => $host,
                'blocked' => true,
            ],
        ];
    }

    protected function detectBlockedBody(string $body, string $host, bool $isKnownSocial): ?string
    {
        $lower = Str::lower($body);

        $patterns = [
            'cf-browser-verification' => 'Blocked by Cloudflare browser verification.',
            'just a moment...' => 'Blocked by anti-bot challenge page.',
            'verify you are human' => 'Blocked by human-verification challenge.',
            'log in to instagram' => 'Instagram requires login to view full profile details.',
            'login • instagram' => 'Instagram requires login to view full profile details.',
            'you must log in to continue' => 'Facebook requires login to view this page.',
            'log into facebook' => 'Facebook requires login to view this page.',
            'authwall' => 'LinkedIn requires sign-in (authwall) to view this profile.',
            'sign in to x' => 'X/Twitter requires sign-in to view full content.',
            'enable javascript and cookies to continue' => 'Page requires interactive browser / cookies.',
            'before you continue to google' => 'Google consent/interstitial wall prevented automated reading.',
        ];

        foreach ($patterns as $needle => $message) {
            if (str_contains($lower, $needle)) {
                return $message;
            }
        }

        if ($isKnownSocial && mb_strlen(strip_tags($body)) < 250) {
            return "{$host} blocks automated scraping or renders content only after login.";
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function parseHtml(string $html, string $baseUrl = ''): array
    {
        $title = '';
        $metaDescription = '';
        $ogTitle = '';
        $ogDescription = '';
        $ogImage = '';
        $schemaOrg = [];
        $telLinks = [];
        $mailtoLinks = [];
        $visibleText = '';

        if (trim($html) === '') {
            return [
                'title' => $title,
                'meta_description' => $metaDescription,
                'og_title' => $ogTitle,
                'og_description' => $ogDescription,
                'og_image' => $ogImage,
                'schema_org' => $schemaOrg,
                'tel_links' => $telLinks,
                'mailto_links' => $mailtoLinks,
                'visible_text' => $visibleText,
            ];
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new DOMXPath($dom);

        $titleNodes = $xpath->query('//title');
        if ($titleNodes && $titleNodes->length > 0) {
            $title = trim((string) $titleNodes->item(0)?->textContent);
        }

        $metas = $xpath->query('//meta');
        if ($metas) {
            foreach ($metas as $meta) {
                $name = Str::lower((string) $meta->getAttribute('name'));
                $prop = Str::lower((string) $meta->getAttribute('property'));
                $content = trim((string) $meta->getAttribute('content'));
                if ($content === '') {
                    continue;
                }
                if ($name === 'description' && $metaDescription === '') {
                    $metaDescription = $content;
                } elseif ($prop === 'og:title' && $ogTitle === '') {
                    $ogTitle = $content;
                } elseif ($prop === 'og:description' && $ogDescription === '') {
                    $ogDescription = $content;
                } elseif ($prop === 'og:image' && $ogImage === '') {
                    $ogImage = $content;
                }
            }
        }

        $ldScripts = $xpath->query('//script[@type="application/ld+json"]');
        if ($ldScripts) {
            foreach ($ldScripts as $script) {
                $decoded = json_decode(trim((string) $script->textContent), true);
                if (is_array($decoded)) {
                    $schemaOrg[] = $decoded;
                }
            }
        }

        $anchors = $xpath->query('//a[@href]');
        if ($anchors) {
            foreach ($anchors as $a) {
                $href = trim((string) $a->getAttribute('href'));
                if (Str::startsWith(Str::lower($href), 'tel:')) {
                    $telLinks[] = trim(substr($href, 4));
                } elseif (Str::startsWith(Str::lower($href), 'mailto:')) {
                    $mailtoLinks[] = trim(Str::before(substr($href, 7), '?'));
                }
            }
        }

        // Remove noise elements before extracting visible text
        $noiseNodes = $xpath->query('//script|//style|//noscript|//svg');
        if ($noiseNodes) {
            foreach ($noiseNodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $bodyNodes = $xpath->query('//body');
        $rawBody = $bodyNodes && $bodyNodes->length > 0
            ? (string) $bodyNodes->item(0)?->textContent
            : (string) $dom->textContent;

        $lines = preg_split('/\R+/', $rawBody) ?: [];
        $cleanLines = [];
        foreach ($lines as $line) {
            $t = trim(preg_replace('/\s+/', ' ', $line) ?? '');
            if ($t !== '') {
                $cleanLines[] = $t;
            }
        }
        $visibleText = implode("\n", array_slice($cleanLines, 0, 400));

        return [
            'title' => $title,
            'meta_description' => $metaDescription,
            'og_title' => $ogTitle,
            'og_description' => $ogDescription,
            'og_image' => $ogImage,
            'schema_org' => $schemaOrg,
            'tel_links' => array_values(array_unique(array_filter($telLinks))),
            'mailto_links' => array_values(array_unique(array_filter($mailtoLinks))),
            'visible_text' => $visibleText,
        ];
    }
}
