<?php

namespace App\Services\Ingestion;

use App\Models\ExtractedFact;
use App\Models\Website;
use App\Models\WebsiteSource;
use Illuminate\Support\Str;

class FactExtractorService
{
    /**
     * Extract factual attributes from a processed WebsiteSource and store in MySQL.
     *
     * @return array<int, ExtractedFact>
     */
    public function extractFromSource(Website $website, WebsiteSource $source): array
    {
        $created = [];
        $candidates = [];

        $structured = $source->structured_data_json ?? [];
        $rawText = (string) ($source->raw_text ?? '');

        // 1. Extract from Schema.org JSON-LD (high confidence)
        foreach ($structured['schema_org'] ?? [] as $ld) {
            if (! is_array($ld)) {
                continue;
            }
            $nodes = isset($ld['@graph']) && is_array($ld['@graph']) ? $ld['@graph'] : [$ld];
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }
                if (! empty($node['telephone']) && is_string($node['telephone'])) {
                    $candidates[] = ['key' => 'phone', 'label' => 'Phone Number', 'value' => trim($node['telephone']), 'confidence' => 0.95];
                }
                if (! empty($node['email']) && is_string($node['email'])) {
                    $candidates[] = ['key' => 'email', 'label' => 'Email Address', 'value' => trim($node['email']), 'confidence' => 0.95];
                }
                if (! empty($node['address'])) {
                    $addr = $this->formatSchemaAddress($node['address']);
                    if ($addr !== '') {
                        $candidates[] = ['key' => 'address', 'label' => 'Street Address', 'value' => $addr, 'confidence' => 0.95];
                    }
                }
                if (! empty($node['openingHours'])) {
                    $hours = is_array($node['openingHours'])
                        ? implode('; ', array_map('strval', $node['openingHours']))
                        : (string) $node['openingHours'];
                    if (trim($hours) !== '') {
                        $candidates[] = ['key' => 'hours', 'label' => 'Opening Hours', 'value' => trim($hours), 'confidence' => 0.92];
                    }
                }
                if (! empty($node['priceRange']) && is_string($node['priceRange'])) {
                    $candidates[] = ['key' => 'price_range', 'label' => 'Price Range', 'value' => trim($node['priceRange']), 'confidence' => 0.85];
                }
            }
        }

        // 2. Tel & Mailto links
        foreach ($structured['tel_links'] ?? [] as $tel) {
            $candidates[] = ['key' => 'phone', 'label' => 'Phone Number', 'value' => trim((string) $tel), 'confidence' => 0.92];
        }
        foreach ($structured['mailto_links'] ?? [] as $mail) {
            $candidates[] = ['key' => 'email', 'label' => 'Email Address', 'value' => trim((string) $mail), 'confidence' => 0.92];
        }

        // 3. Structured Price List Items
        foreach ($structured['items'] ?? [] as $item) {
            if (! is_array($item) || empty($item['name'])) {
                continue;
            }
            $formatted = trim($item['name'] . (! empty($item['price']) ? " — {$item['price']}" : '') . (! empty($item['description']) ? " ({$item['description']})" : ''));
            $candidates[] = [
                'key' => 'offering',
                'label' => 'Product / Service',
                'value' => $formatted,
                'confidence' => 0.95,
                'metadata' => $item,
            ];
        }

        // 4. Regex extraction from raw text
        if ($rawText !== '') {
            foreach ($this->extractPhones($rawText) as $phone) {
                $candidates[] = ['key' => 'phone', 'label' => 'Phone Number', 'value' => $phone, 'confidence' => 0.80];
            }
            foreach ($this->extractEmails($rawText) as $email) {
                $candidates[] = ['key' => 'email', 'label' => 'Email Address', 'value' => $email, 'confidence' => 0.85];
            }
            foreach ($this->extractAddresses($rawText) as $addr) {
                $candidates[] = ['key' => 'address', 'label' => 'Street Address', 'value' => $addr, 'confidence' => 0.72];
            }
            foreach ($this->extractHours($rawText) as $hours) {
                $candidates[] = ['key' => 'hours', 'label' => 'Opening Hours', 'value' => $hours, 'confidence' => 0.75];
            }
        }

        // 5. Deduplicate within the same source by (fact_key, normalized_value)
        $seenInSource = [];
        foreach ($candidates as $c) {
            $value = trim((string) $c['value']);
            if ($value === '') {
                continue;
            }
            $norm = $this->normalizeValue($c['key'], $value);
            $dedupeKey = $c['key'] . '|' . $norm;
            if (isset($seenInSource[$dedupeKey])) {
                continue;
            }
            $seenInSource[$dedupeKey] = true;

            $created[] = ExtractedFact::create([
                'website_id' => $website->id,
                'source_id' => $source->id,
                'fact_key' => $c['key'],
                'fact_label' => $c['label'],
                'fact_value' => $value,
                'normalized_value' => Str::limit($norm, 500, ''),
                'status' => $source->type === 'user_note' ? 'user_provided' : 'extracted',
                'confidence' => $c['confidence'] ?? 0.80,
                'metadata_json' => $c['metadata'] ?? null,
            ]);
        }

        return $created;
    }

    public function normalizeValue(string $key, string $value): string
    {
        $val = trim($value);

        return match ($key) {
            'phone' => $this->normalizePhone($val),
            'email' => Str::lower($val),
            'address' => $this->normalizeAddress($val),
            'website_url' => $this->normalizeUrl($val),
            default => Str::lower(preg_replace('/\s+/', ' ', $val) ?? $val),
        };
    }

    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) > 10) {
            return substr($digits, -10);
        }

        return $digits;
    }

    protected function normalizeAddress(string $address): string
    {
        $lower = Str::lower(preg_replace('/\s+/', ' ', $address) ?? $address);
        $replacements = [
            '/\bstreet\b/' => 'st',
            '/\bavenue\b/' => 'ave',
            '/\broad\b/' => 'rd',
            '/\bboulevard\b/' => 'blvd',
            '/\bdrive\b/' => 'dr',
            '/\blane\b/' => 'ln',
            '/\bsuite\b/' => 'ste',
        ];
        $lower = preg_replace(array_keys($replacements), array_values($replacements), $lower) ?? $lower;

        return preg_replace('/[^a-z0-9]/', '', $lower) ?? $lower;
    }

    protected function normalizeUrl(string $url): string
    {
        $u = Str::lower(trim($url));
        $u = preg_replace('#^https?://(www\.)?#', '', $u) ?? $u;

        return rtrim($u, '/');
    }

    /**
     * @param  string|array<string, mixed>  $address
     */
    protected function formatSchemaAddress(string|array $address): string
    {
        if (is_string($address)) {
            return trim($address);
        }

        return implode(', ', array_filter([
            $address['streetAddress'] ?? null,
            $address['addressLocality'] ?? null,
            $address['addressRegion'] ?? null,
            $address['postalCode'] ?? null,
        ]));
    }

    /**
     * @return array<int, string>
     */
    protected function extractPhones(string $text): array
    {
        $matches = [];
        // Match realistic phone numbers while avoiding dates/prices
        if (preg_match_all('/(?<!\d)(?:\+?\d{1,3}[\s.-]?)?(?:\(\d{2,4}\)|\d{2,4})[\s.-]\d{3,4}[\s.-]\d{3,4}(?!\d)/', $text, $m)) {
            foreach ($m[0] as $candidate) {
                $digits = preg_replace('/\D/', '', $candidate) ?? '';
                if (strlen($digits) >= 7 && strlen($digits) <= 15) {
                    $matches[] = trim($candidate);
                }
            }
        }

        return array_values(array_unique(array_slice($matches, 0, 5)));
    }

    /**
     * @return array<int, string>
     */
    protected function extractEmails(string $text): array
    {
        if (preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m)) {
            return array_values(array_unique(array_slice($m[0], 0, 5)));
        }

        return [];
    }

    /**
     * @return array<int, string>
     */
    protected function extractAddresses(string $text): array
    {
        $lines = preg_split('/\R+/', $text) ?: [];
        $addresses = [];

        foreach ($lines as $line) {
            $t = trim($line);
            if (mb_strlen($t) > 160 || mb_strlen($t) < 8) {
                continue;
            }
            if (preg_match('/\b\d{1,5}\s+[A-Za-z0-9.\s]{2,45}\s+(?:St|Street|Ave|Avenue|Rd|Road|Blvd|Boulevard|Dr|Drive|Ln|Lane|Way|Ct|Court|Pkwy|Parkway)\b(?:[^.;\n]*)/i', $t, $m)) {
                $addresses[] = trim($m[0]);
            }
        }

        return array_values(array_unique(array_slice($addresses, 0, 3)));
    }

    /**
     * @return array<int, string>
     */
    protected function extractHours(string $text): array
    {
        $lines = preg_split('/\R+/', $text) ?: [];
        $hours = [];

        foreach ($lines as $line) {
            $t = trim($line);
            if (mb_strlen($t) > 180) {
                continue;
            }
            if (preg_match('/(?:hours|open|mon|tue|wed|thu|fri|sat|sun).*\d{1,2}(?::\d{2})?\s*(?:am|pm|AM|PM)\s*[-–to]+\s*\d{1,2}(?::\d{2})?\s*(?:am|pm|AM|PM)/i', $t)) {
                $hours[] = $t;
            }
        }

        return array_values(array_unique(array_slice($hours, 0, 5)));
    }
}
