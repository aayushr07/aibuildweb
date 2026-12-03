<?php

namespace App\Services\WebsiteBuilder;

use App\Models\Website;
use App\Models\WebsiteRevision;
use App\Models\WebsiteSection;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebsiteGeneratorService
{
    public function __construct(
        protected GeminiClient $gemini,
        protected FactAuditorService $auditor,
    ) {}

    /**
     * Build the grounded knowledge base strictly from verified/non-rejected MySQL records.
     *
     * @return array<string, mixed>
     */
    public function buildKnowledgeBase(Website $website): array
    {
        $website->load(['sources', 'facts', 'clarifications']);

        $activeFacts = $website->facts
            ->whereNotIn('status', ['rejected', 'conflict'])
            ->groupBy('fact_key')
            ->map(function ($group) {
                return $group->map(fn ($f) => [
                    'value' => $f->fact_value,
                    'status' => $f->status,
                    'source_id' => $f->source_id,
                    'source_label' => $f->source?->label,
                    'metadata' => $f->metadata_json,
                ])->values()->all();
            })
            ->all();

        $photos = $website->sources
            ->where('type', 'photo')
            ->where('status', 'processed')
            ->map(fn ($s) => [
                'source_id' => $s->id,
                'url' => $s->publicAssetUrl(),
                'caption' => $s->structured_data_json['caption'] ?? $s->raw_text ?? '',
                'suggested_role' => $s->structured_data_json['suggested_role'] ?? 'gallery',
            ])
            ->values()
            ->all();

        $priceItems = $website->sources
            ->whereIn('type', ['price_list', 'pdf'])
            ->where('status', 'processed')
            ->flatMap(fn ($s) => collect($s->structured_data_json['items'] ?? [])->map(fn ($item) => array_merge($item, ['source_id' => $s->id])))
            ->values()
            ->all();

        $sourceExcerpts = $website->sources
            ->where('status', 'processed')
            ->where('type', '!=', 'photo')
            ->map(fn ($s) => [
                'source_id' => $s->id,
                'type' => $s->type,
                'label' => $s->label,
                'url' => $s->url,
                'excerpt' => Str::limit((string) ($s->raw_text ?? ''), 3500, '...'),
            ])
            ->values()
            ->all();

        $pendingClarifications = $website->clarifications
            ->where('status', 'pending')
            ->map(fn ($c) => [
                'type' => $c->type,
                'fact_key' => $c->fact_key,
                'question' => $c->question,
            ])
            ->values()
            ->all();

        return [
            'business_name' => $website->business_name,
            'city' => $website->city,
            'category' => $website->category,
            'user_notes' => $website->user_notes,
            'verified_facts' => $activeFacts,
            'price_list_items' => $priceItems,
            'uploaded_photos' => $photos,
            'source_excerpts' => $sourceExcerpts,
            'pending_clarifications' => $pendingClarifications,
        ];
    }

    /**
     * Generate a complete website strictly grounded in the Knowledge Base.
     *
     * @return array{website: Website, warnings: array<int, string>}
     */
    public function generateFullSite(Website $website, ?string $geminiKey = null): array
    {
        $kb = $this->buildKnowledgeBase($website);

        $systemPrompt = <<<'PROMPT'
You are an expert web designer and copywriter building a real, ready-to-publish business website.

GOLDEN RULE (STRICT, ZERO EXCEPTIONS):
- NEVER invent, guess, or fabricate ANY facts.
- ONLY state facts explicitly present in the provided JSON knowledge base (`business_name`, `city`, `category`, `user_notes`, `verified_facts`, `price_list_items`, `uploaded_photos`, `source_excerpts`).
- NEVER invent phone numbers, email addresses, street addresses, opening hours, prices, years in business, star ratings, customer testimonials, awards, certifications, or team member names.
- If a fact (like phone, address, hours, or prices) is missing from the knowledge base, leave that field as an empty string "" or omit that section rather than using fake placeholder data (no "555-0100", no "123 Main St", no "$XX").
- Only include uploaded photo URLs that appear verbatim in `uploaded_photos`.
- Cite the `source_id` numbers used to write each section in `source_refs`.

Return a single JSON object matching this exact schema:
{
  "ai_summary": "1-2 sentence factual summary of the business and what sources were used",
  "theme": {
    "palette_name": "Warm Espresso | Coastal Slate | Botanical Sage | Studio Midnight | Terracotta Craft",
    "primary": "#hex",
    "secondary": "#hex",
    "accent": "#hex",
    "background": "#hex",
    "surface": "#hex",
    "text": "#hex",
    "font_style": "modern | editorial | classic | minimal"
  },
  "seo": {
    "title": "SEO page title using business name & city",
    "meta_description": "Factual meta description under 160 chars"
  },
  "sections": [
    {
      "section_key": "hero",
      "type": "hero",
      "title": "Compelling factual headline",
      "subtitle": "Factual subheadline grounded in sources",
      "source_refs": [1],
      "content": {
        "cta_text": "Call to action label (e.g. View Menu / Contact Us)",
        "cta_target": "#contact or #services",
        "hero_image_url": "URL from uploaded_photos or empty string",
        "highlights": ["Short factual badge 1", "Short factual badge 2"]
      }
    },
    {
      "section_key": "about",
      "type": "about",
      "title": "About section heading",
      "subtitle": "",
      "source_refs": [1],
      "content": {
        "body": "2-3 well-written paragraphs strictly grounded in verified sources",
        "key_points": ["Factual bullet 1"]
      }
    },
    {
      "section_key": "services_pricing",
      "type": "services_pricing",
      "title": "Services & Pricing",
      "subtitle": "",
      "source_refs": [2],
      "content": {
        "items": [
          {"name": "Exact item/service name", "price": "Exact price or empty string", "description": "Factual description", "category": "Optional category"}
        ]
      }
    },
    {
      "section_key": "gallery",
      "type": "gallery",
      "title": "Photo Gallery",
      "subtitle": "",
      "source_refs": [3],
      "content": {
        "photos": [
          {"url": "Exact URL from uploaded_photos", "caption": "Factual caption"}
        ]
      }
    },
    {
      "section_key": "hours_location",
      "type": "hours_location",
      "title": "Hours & Location",
      "subtitle": "",
      "source_refs": [1],
      "content": {
        "address": "Exact verified address or city only",
        "hours": ["Exact verified hours line(s)"]
      }
    },
    {
      "section_key": "contact",
      "type": "contact",
      "title": "Get in Touch",
      "subtitle": "",
      "source_refs": [1],
      "content": {
        "phone": "Exact verified phone or empty string",
        "email": "Exact verified email or empty string",
        "address": "Exact verified address or empty string",
        "social_links": [{"label": "Instagram", "url": "Exact verified URL"}]
      }
    },
    {
      "section_key": "faq",
      "type": "faq",
      "title": "Frequently Asked Questions",
      "subtitle": "",
      "source_refs": [1],
      "content": {
        "faqs": [{"question": "Factual Q", "answer": "Factual A from sources only"}]
      }
    }
  ]
}
Omit `services_pricing` if there are no services/offerings in the knowledge base.
Omit `gallery` if `uploaded_photos` is empty.
Omit `faq` unless sources support real factual Q&As.
PROMPT;

        $userPrompt = "Verified Business Knowledge Base:\n" . json_encode($kb, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $rawGenerated = $this->gemini->generateJson($systemPrompt, $userPrompt, [], $geminiKey, null, 0.25);
        $audited = $this->auditor->auditSitePayload($website, $rawGenerated);
        $data = $audited['data'];

        DB::transaction(function () use ($website, $data) {
            $theme = is_array($data['theme'] ?? null) ? $data['theme'] : $this->defaultTheme();
            $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [
                'title' => trim(($website->business_name ?: 'Business') . ($website->city ? " — {$website->city}" : '')),
                'meta_description' => '',
            ];

            $website->update([
                'theme_json' => $theme,
                'seo_json' => $seo,
                'ai_summary' => $data['ai_summary'] ?? null,
                'status' => $website->isPublished() ? 'published' : ($website->pendingClarifications()->exists() ? 'needs_clarification' : 'ready'),
            ]);

            $website->sections()->delete();

            $sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];
            foreach (array_values($sections) as $index => $sec) {
                if (! is_array($sec) || empty($sec['type'])) {
                    continue;
                }
                $key = Str::slug((string) ($sec['section_key'] ?? $sec['type']), '_');
                if ($key === '') {
                    $key = 'section_' . ($index + 1);
                }
                // Ensure uniqueness
                $baseKey = $key;
                $suffix = 2;
                while ($website->sections()->where('section_key', $key)->exists()) {
                    $key = "{$baseKey}_{$suffix}";
                    $suffix++;
                }

                WebsiteSection::create([
                    'website_id' => $website->id,
                    'section_key' => $key,
                    'type' => (string) $sec['type'],
                    'sort_order' => $index + 1,
                    'is_visible' => true,
                    'title' => isset($sec['title']) ? Str::limit((string) $sec['title'], 250, '') : null,
                    'subtitle' => isset($sec['subtitle']) ? Str::limit((string) $sec['subtitle'], 500, '') : null,
                    'content_json' => is_array($sec['content'] ?? null) ? $sec['content'] : [],
                    'source_refs_json' => is_array($sec['source_refs'] ?? null) ? $sec['source_refs'] : [],
                ]);
            }

            $this->recordRevision($website, 'generated', 'Full website generated from verified knowledge base.');
        });

        return [
            'website' => $website->fresh(['sections', 'sources', 'facts', 'clarifications']),
            'warnings' => $audited['warnings'],
        ];
    }

    /**
     * Regenerate a single section while staying strictly grounded in verified facts.
     *
     * @return array{section: WebsiteSection, warnings: array<int, string>}
     */
    public function regenerateSection(
        Website $website,
        WebsiteSection $section,
        ?string $instruction = null,
        ?string $geminiKey = null
    ): array {
        $kb = $this->buildKnowledgeBase($website);

        $systemPrompt = <<<'PROMPT'
You are regenerating ONE section of a business website.
GOLDEN RULE: NEVER invent facts. Use ONLY facts present in the verified knowledge base.
Return ONLY a single JSON object with keys:
{
  "title": "Updated section title",
  "subtitle": "Updated subtitle or empty string",
  "source_refs": [1],
  "content": { ... matching the structure of the existing section ... }
}
PROMPT;

        $userPrompt = json_encode([
            'target_section_type' => $section->type,
            'current_section' => [
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'content' => $section->content_json,
            ],
            'user_instruction' => $instruction ?: 'Improve clarity, polish copy, and keep strictly factual.',
            'verified_knowledge_base' => $kb,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $raw = $this->gemini->generateJson($systemPrompt, $userPrompt, [], $geminiKey, null, 0.3);
        $raw['type'] = $section->type;
        $audited = $this->auditor->auditSectionPayload($website, $raw);
        $clean = $audited['section'];

        $section->update([
            'title' => isset($clean['title']) ? Str::limit((string) $clean['title'], 250, '') : $section->title,
            'subtitle' => isset($clean['subtitle']) ? Str::limit((string) $clean['subtitle'], 500, '') : $section->subtitle,
            'content_json' => is_array($clean['content'] ?? null) ? $clean['content'] : $section->content_json,
            'source_refs_json' => is_array($clean['source_refs'] ?? null) ? $clean['source_refs'] : $section->source_refs_json,
        ]);

        $this->recordRevision(
            $website,
            'section_regenerated',
            "Regenerated '{$section->section_key}' section" . ($instruction ? ": {$instruction}" : '')
        );

        return [
            'section' => $section->fresh(),
            'warnings' => $audited['warnings'],
        ];
    }

    public function publish(Website $website): Website
    {
        $website->load(['sections', 'facts', 'sources']);

        $snapshot = [
            'business_name' => $website->business_name,
            'city' => $website->city,
            'category' => $website->category,
            'theme' => $website->theme_json ?: $this->defaultTheme(),
            'seo' => $website->seo_json ?: ['title' => $website->business_name, 'meta_description' => ''],
            'sections' => $website->sections
                ->where('is_visible', true)
                ->sortBy('sort_order')
                ->values()
                ->map(fn (WebsiteSection $s) => [
                    'section_key' => $s->section_key,
                    'type' => $s->type,
                    'title' => $s->title,
                    'subtitle' => $s->subtitle,
                    'content' => $s->content_json ?? [],
                ])
                ->all(),
            'published_at' => now()->toIso8601String(),
        ];

        $website->update([
            'status' => 'published',
            'published_at' => now(),
            'published_snapshot_json' => $snapshot,
        ]);

        $this->recordRevision($website, 'published', "Published to {$website->publicUrl()}");

        return $website->fresh();
    }

    public function unpublish(Website $website): Website
    {
        $website->update([
            'status' => $website->pendingClarifications()->exists() ? 'needs_clarification' : 'ready',
            'published_at' => null,
        ]);

        $this->recordRevision($website, 'unpublished', 'Site unpublished.');

        return $website->fresh();
    }

    public function recordRevision(Website $website, string $action, ?string $notes = null): WebsiteRevision
    {
        $website->load('sections');

        return WebsiteRevision::create([
            'website_id' => $website->id,
            'action' => $action,
            'notes' => $notes,
            'snapshot_json' => [
                'theme' => $website->theme_json,
                'seo' => $website->seo_json,
                'sections' => $website->sections->map(fn ($s) => $s->only([
                    'section_key', 'type', 'sort_order', 'is_visible', 'title', 'subtitle', 'content_json',
                ]))->all(),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function defaultTheme(): array
    {
        return [
            'palette_name' => 'Studio Midnight',
            'primary' => '#1e293b',
            'secondary' => '#334155',
            'accent' => '#d97706',
            'background' => '#fafaf9',
            'surface' => '#ffffff',
            'text' => '#0f172a',
            'font_style' => 'modern',
        ];
    }
}
