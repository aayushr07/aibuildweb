<?php

namespace App\Services\Ingestion;

use App\Models\Clarification;
use App\Models\ExtractedFact;
use App\Models\Website;
use App\Models\WebsiteSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class IngestionOrchestrator
{
    public function __construct(
        protected FileParserService $fileParser,
        protected LinkScraperService $linkScraper,
        protected WebSearchService $webSearch,
        protected FactExtractorService $factExtractor,
        protected ConflictDetectorService $conflictDetector,
    ) {}

    /**
     * Ingest any mix of inputs for a Website and persist sources, facts, and clarifications in MySQL.
     *
     * @param  array<string, mixed>  $input
     */
    public function ingest(Website $website, array $input, ?string $geminiKey = null, bool $runWebSearch = true): void
    {
        // 1. Save user notes if provided
        if (! empty($input['user_notes'])) {
            $noteSource = WebsiteSource::create([
                'website_id' => $website->id,
                'type' => 'user_note',
                'label' => 'Owner Notes & Description',
                'status' => 'processed',
                'raw_text' => trim((string) $input['user_notes']),
            ]);
            $this->factExtractor->extractFromSource($website, $noteSource);
        }

        // 2. Process Google Business listing URL
        if (! empty($input['google_business_url'])) {
            $this->ingestLink($website, (string) $input['google_business_url'], 'google_business', 'Google Business Listing');
        }

        // 3. Process existing website URL if provided
        if (! empty($input['website_url'])) {
            $this->ingestLink($website, (string) $input['website_url'], 'website_url', 'Existing Website');
        }

        // 4. Process social media links
        foreach ($input['social_links'] ?? [] as $idx => $link) {
            $url = trim((string) $link);
            if ($url === '') {
                continue;
            }
            $host = parse_url(preg_match('#^https?://#i', $url) ? $url : "https://{$url}", PHP_URL_HOST) ?: 'Social Profile';
            $label = Str::ucfirst(preg_replace('/^www\./', '', (string) $host) ?? 'Social Profile');
            $this->ingestLink($website, $url, 'social_link', $label);
        }

        // 5. Process uploaded PDFs
        foreach ($input['pdfs'] ?? [] as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $parsed = $this->fileParser->parsePdf($file, $website->id, $geminiKey);
            $source = WebsiteSource::create([
                'website_id' => $website->id,
                'type' => 'pdf',
                'label' => 'PDF: ' . $parsed['original_filename'],
                'file_path' => $parsed['file_path'],
                'original_filename' => $parsed['original_filename'],
                'mime_type' => $parsed['mime_type'],
                'status' => $parsed['status'],
                'blocked_reason' => $parsed['blocked_reason'],
                'raw_text' => $parsed['raw_text'],
                'structured_data_json' => $parsed['structured_data'],
                'metadata_json' => $parsed['metadata'],
            ]);

            if ($source->status === 'processed') {
                $this->factExtractor->extractFromSource($website, $source);
            } elseif ($source->status === 'blocked') {
                Clarification::create([
                    'website_id' => $website->id,
                    'source_id' => $source->id,
                    'type' => 'blocked_source',
                    'fact_key' => 'document_text',
                    'question' => "We could not read selectable text from '{$source->original_filename}'. Can you paste the key details from it?",
                    'context' => $source->blocked_reason . ' Paste any menu items, prices, hours, or contact info below so we never guess.',
                    'status' => 'pending',
                ]);
            }
        }

        // 6. Process uploaded Price Lists
        foreach ($input['price_lists'] ?? [] as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $parsed = $this->fileParser->parsePriceList($file, $website->id, $geminiKey);
            $source = WebsiteSource::create([
                'website_id' => $website->id,
                'type' => 'price_list',
                'label' => 'Price List: ' . $parsed['original_filename'],
                'file_path' => $parsed['file_path'],
                'original_filename' => $parsed['original_filename'],
                'mime_type' => $parsed['mime_type'],
                'status' => $parsed['status'],
                'blocked_reason' => $parsed['blocked_reason'],
                'raw_text' => $parsed['raw_text'],
                'structured_data_json' => $parsed['structured_data'],
                'metadata_json' => $parsed['metadata'],
            ]);

            if ($source->status === 'processed') {
                $this->factExtractor->extractFromSource($website, $source);
            }
        }

        // 7. Process uploaded Photos
        $photoCaptions = $input['photo_captions'] ?? [];
        foreach ($input['photos'] ?? [] as $idx => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $caption = isset($photoCaptions[$idx]) ? (string) $photoCaptions[$idx] : null;
            $parsed = $this->fileParser->processPhoto($file, $website->id, $caption, $geminiKey);
            WebsiteSource::create([
                'website_id' => $website->id,
                'type' => 'photo',
                'label' => 'Photo: ' . $parsed['original_filename'],
                'file_path' => $parsed['file_path'],
                'original_filename' => $parsed['original_filename'],
                'mime_type' => $parsed['mime_type'],
                'status' => $parsed['status'],
                'raw_text' => $parsed['raw_text'],
                'structured_data_json' => $parsed['structured_data'],
                'metadata_json' => $parsed['metadata'],
            ]);
        }

        // 8. Web Search if business name is provided
        if ($runWebSearch && filled($website->business_name)) {
            $this->runWebSearchIngestion($website);
        }

        // 9. Analyze cross-source facts for conflicts and missing essential info
        $this->conflictDetector->analyzeAndCreateClarifications($website);

        // 10. Update website status
        $hasPending = $website->pendingClarifications()->exists();
        $website->update([
            'status' => $hasPending ? 'needs_clarification' : 'ready',
        ]);
    }

    public function ingestLink(Website $website, string $url, string $type, string $label): WebsiteSource
    {
        $scraped = $this->linkScraper->scrape($url, $type);

        $source = WebsiteSource::create([
            'website_id' => $website->id,
            'type' => $type,
            'label' => $label,
            'url' => $scraped['url'],
            'status' => $scraped['status'],
            'blocked_reason' => $scraped['blocked_reason'] ?? null,
            'raw_text' => $scraped['raw_text'] ?? '',
            'structured_data_json' => $scraped['structured_data'] ?? [],
            'metadata_json' => $scraped['metadata'] ?? [],
        ]);

        // Always extract social link itself as a verified social fact if it's a social_link
        if ($type === 'social_link') {
            ExtractedFact::create([
                'website_id' => $website->id,
                'source_id' => $source->id,
                'fact_key' => 'social_url',
                'fact_label' => "{$label} Link",
                'fact_value' => $scraped['url'],
                'normalized_value' => Str::lower($scraped['url']),
                'status' => 'verified',
                'confidence' => 1.0,
            ]);
        }

        if ($source->status === 'processed') {
            $this->factExtractor->extractFromSource($website, $source);
        } elseif ($source->status === 'blocked') {
            // Try public web search fallback for the blocked link
            $fallbackResults = $this->webSearch->searchForUrlFallback(
                $scraped['url'],
                $website->business_name,
                $website->city
            );

            $fallbackText = collect($fallbackResults)
                ->map(fn ($r) => "{$r['title']}: {$r['snippet']}")
                ->implode("\n");

            if ($fallbackText !== '') {
                $meta = $source->metadata_json ?? [];
                $meta['search_fallback'] = $fallbackResults;
                $source->update([
                    'raw_text' => "Public web search snippets for blocked link:\n" . $fallbackText,
                    'metadata_json' => $meta,
                ]);
            }

            Clarification::create([
                'website_id' => $website->id,
                'source_id' => $source->id,
                'type' => 'blocked_source',
                'fact_key' => 'blocked_link_content',
                'question' => "{$label} blocked automated reading. Paste your bio, hours, or key info from that page?",
                'context' => ($source->blocked_reason ?: 'This platform restricts automated scraping.')
                    . (! empty($fallbackResults) ? ' We found limited public search snippets, so please confirm or paste the full details.' : ' Paste the profile bio, services, or hours below, or skip.'),
                'options_json' => ! empty($fallbackResults)
                    ? ['fallback_snippets' => array_slice($fallbackResults, 0, 3)]
                    : null,
                'status' => 'pending',
            ]);
        }

        return $source;
    }

    protected function runWebSearchIngestion(Website $website): void
    {
        $search = $this->webSearch->searchBusiness((string) $website->business_name, $website->city);
        $results = $search['results'];
        $places = $search['places'];

        $rawText = collect($results)
            ->map(fn ($r) => "{$r['title']} ({$r['url']})\n{$r['snippet']}")
            ->implode("\n\n");

        $searchSource = WebsiteSource::create([
            'website_id' => $website->id,
            'type' => 'web_search',
            'label' => "Web Search ({$search['engine']})",
            'status' => 'processed',
            'raw_text' => $rawText,
            'structured_data_json' => [
                'results' => $results,
                'places' => $places,
            ],
            'metadata_json' => [
                'engine' => $search['engine'],
                'query' => trim($website->business_name . ' ' . ($website->city ?? '')),
            ],
        ]);

        // Check for multiple businesses with the same name
        $candidates = $this->webSearch->detectDisambiguationCandidates(
            (string) $website->business_name,
            $website->city,
            $results,
            $places
        );

        if (count($candidates) >= 2) {
            Clarification::create([
                'website_id' => $website->id,
                'source_id' => $searchSource->id,
                'type' => 'disambiguation',
                'fact_key' => 'business_identity',
                'question' => "We found several businesses matching \"{$website->business_name}\". Which one is yours?",
                'context' => 'To follow our Golden Rule (never invent or mix up facts), please confirm which listing belongs to your business before we use web search details.',
                'options_json' => $candidates,
                'status' => 'pending',
            ]);

            // Do NOT auto-extract facts from ambiguous search results until user selects!
            return;
        }

        // If unambiguous, extract facts cautiously from web search
        if ($rawText !== '') {
            $this->factExtractor->extractFromSource($website, $searchSource);
        }
    }

    /**
     * Resolve or skip a clarification item and update verified facts in MySQL.
     *
     * @param  array<string, mixed>  $payload
     */
    public function resolveClarification(Clarification $clarification, array $payload): void
    {
        $website = $clarification->website;
        $action = $payload['action'] ?? 'resolve';

        if ($action === 'skip') {
            $clarification->update([
                'status' => 'skipped',
                'resolution_value' => null,
            ]);
            $this->refreshWebsiteStatus($website);

            return;
        }

        $value = trim((string) ($payload['value'] ?? ''));

        if ($clarification->type === 'disambiguation') {
            $selectedIndex = $payload['selected_option'] ?? null;
            $options = $clarification->options_json ?? [];
            $chosen = ($selectedIndex !== null && isset($options[$selectedIndex])) ? $options[$selectedIndex] : null;

            if ($chosen) {
                if (! empty($chosen['address'])) {
                    $this->upsertVerifiedFact($website, 'address', 'Business Address', $chosen['address'], $clarification->source_id);
                }
                if (! empty($chosen['phone'])) {
                    $this->upsertVerifiedFact($website, 'phone', 'Phone Number', $chosen['phone'], $clarification->source_id);
                }
                if (! empty($chosen['url']) && ! Str::contains($chosen['url'], ['facebook.com', 'instagram.com', 'yelp.com'])) {
                    $this->ingestLink($website, $chosen['url'], 'website_url', 'Confirmed Website');
                }
                $clarification->update([
                    'status' => 'resolved',
                    'resolution_value' => ($chosen['name'] ?? '') . ($chosen['address'] ? " ({$chosen['address']})" : ''),
                    'resolution_json' => $chosen,
                ]);
            } elseif ($value !== '') {
                $clarification->update([
                    'status' => 'resolved',
                    'resolution_value' => $value,
                ]);
            }
        } elseif ($clarification->type === 'conflict' && $clarification->fact_key) {
            if ($value !== '') {
                // Reject conflicting values that don't match
                $normChosen = $this->factExtractor->normalizeValue($clarification->fact_key, $value);
                $website->facts()
                    ->where('fact_key', $clarification->fact_key)
                    ->get()
                    ->each(function (ExtractedFact $fact) use ($normChosen) {
                        $fact->update([
                            'status' => $fact->normalized_value === $normChosen ? 'verified' : 'rejected',
                        ]);
                    });

                $this->upsertVerifiedFact(
                    $website,
                    $clarification->fact_key,
                    Str::title(str_replace('_', ' ', $clarification->fact_key)),
                    $value,
                    $clarification->source_id
                );

                $clarification->update([
                    'status' => 'resolved',
                    'resolution_value' => $value,
                ]);
            }
        } elseif ($clarification->type === 'blocked_source') {
            if ($value !== '') {
                if ($clarification->source) {
                    $existing = (string) ($clarification->source->raw_text ?? '');
                    $clarification->source->update([
                        'status' => 'processed',
                        'raw_text' => trim($existing . "\n\nOwner-provided details from blocked source:\n" . $value),
                    ]);
                    $this->factExtractor->extractFromSource($website, $clarification->source);
                }
                $this->upsertVerifiedFact($website, 'owner_context', 'Profile Details', $value, $clarification->source_id);
                $clarification->update([
                    'status' => 'resolved',
                    'resolution_value' => $value,
                ]);
            }
        } elseif ($clarification->type === 'missing_info' && $clarification->fact_key) {
            if ($value !== '') {
                $labelMap = [
                    'phone' => 'Phone Number',
                    'address' => 'Business Address',
                    'hours' => 'Opening Hours',
                    'offering' => 'Product / Service',
                ];
                $this->upsertVerifiedFact(
                    $website,
                    $clarification->fact_key,
                    $labelMap[$clarification->fact_key] ?? Str::title($clarification->fact_key),
                    $value,
                    null
                );
                $clarification->update([
                    'status' => 'resolved',
                    'resolution_value' => $value,
                ]);
            }
        }

        $this->conflictDetector->analyzeAndCreateClarifications($website);
        $this->refreshWebsiteStatus($website);
    }

    protected function upsertVerifiedFact(Website $website, string $key, string $label, string $value, ?int $sourceId): void
    {
        $norm = $this->factExtractor->normalizeValue($key, $value);
        $existing = $website->facts()
            ->where('fact_key', $key)
            ->where('normalized_value', $norm)
            ->first();

        if ($existing) {
            $existing->update(['status' => 'user_provided', 'confidence' => 1.0]);

            return;
        }

        ExtractedFact::create([
            'website_id' => $website->id,
            'source_id' => $sourceId,
            'fact_key' => $key,
            'fact_label' => $label,
            'fact_value' => $value,
            'normalized_value' => Str::limit($norm, 500, ''),
            'status' => 'user_provided',
            'confidence' => 1.0,
        ]);
    }

    protected function refreshWebsiteStatus(Website $website): void
    {
        if ($website->isPublished()) {
            return;
        }

        $hasPending = $website->pendingClarifications()->exists();
        $hasSections = $website->sections()->exists();

        $website->update([
            'status' => $hasPending ? 'needs_clarification' : ($hasSections ? 'ready' : 'ready'),
        ]);
    }
}
