<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\Ai\GeminiClient;
use App\Services\Ingestion\IngestionOrchestrator;
use App\Services\WebsiteBuilder\WebsiteGeneratorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class WebsiteController extends Controller
{
    public function index(Request $request, GeminiClient $gemini): View
    {
        $isStudioUnlocked = ! filled(config('services.studio.password'))
            || $request->session()->get('studio_authenticated') === true;

        $query = Website::withCount(['sources', 'pendingClarifications', 'sections'])->latest();
        if (! $isStudioUnlocked) {
            $query->where('status', 'published')->whereNotNull('published_at');
        }

        $websites = $query->take(20)->get();
        $hasGeminiKey = $gemini->isConfigured(session('gemini_api_key'));

        return view('studio.index', compact('websites', 'hasGeminiKey', 'isStudioUnlocked'));
    }

    public function store(Request $request, IngestionOrchestrator $orchestrator): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:120'],
            'user_notes' => ['nullable', 'string', 'max:10000'],
            'google_business_url' => ['nullable', 'string', 'max:1024'],
            'website_url' => ['nullable', 'string', 'max:1024'],
            'social_links' => ['nullable', 'array'],
            'social_links.*' => ['nullable', 'string', 'max:1024'],
            'pdfs' => ['nullable', 'array'],
            'pdfs.*' => ['file', 'mimes:pdf', 'max:20480'],
            'price_lists' => ['nullable', 'array'],
            'price_lists.*' => ['file', 'mimes:csv,tsv,txt,md,json,xlsx,xls,pdf', 'max:15360'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'photo_captions' => ['nullable', 'array'],
            'photo_captions.*' => ['nullable', 'string', 'max:300'],
        ]);

        $hasAnyInput = filled($validated['business_name'] ?? null)
            || filled($validated['user_notes'] ?? null)
            || filled($validated['google_business_url'] ?? null)
            || filled($validated['website_url'] ?? null)
            || collect($validated['social_links'] ?? [])->filter()->isNotEmpty()
            || $request->hasFile('pdfs')
            || $request->hasFile('price_lists')
            || $request->hasFile('photos');

        if (! $hasAnyInput) {
            return back()
                ->withInput()
                ->withErrors(['business_name' => 'Please provide at least one input: business name, link, note, PDF, price list, or photo.']);
        }

        $website = Website::create([
            'slug' => Website::generateUniqueSlug($validated['business_name'] ?? null, $validated['city'] ?? null),
            'business_name' => $validated['business_name'] ?? null,
            'city' => $validated['city'] ?? null,
            'category' => $validated['category'] ?? null,
            'user_notes' => $validated['user_notes'] ?? null,
            'status' => 'draft',
        ]);

        $orchestrator->ingest($website, [
            'user_notes' => $validated['user_notes'] ?? null,
            'google_business_url' => $validated['google_business_url'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'social_links' => $validated['social_links'] ?? [],
            'pdfs' => $request->file('pdfs', []),
            'price_lists' => $request->file('price_lists', []),
            'photos' => $request->file('photos', []),
            'photo_captions' => $validated['photo_captions'] ?? [],
        ], session('gemini_api_key'));

        return redirect()
            ->route('websites.show', $website)
            ->with('status', 'Sources analyzed and saved to MySQL. Review any questions or generate your website!');
    }

    public function show(Website $website, GeminiClient $gemini): View
    {
        $website->load([
            'sources' => fn ($q) => $q->latest(),
            'facts.source',
            'clarifications' => fn ($q) => $q->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest(),
            'sections' => fn ($q) => $q->orderBy('sort_order'),
            'revisions' => fn ($q) => $q->latest()->take(10),
        ]);

        $hasGeminiKey = $gemini->isConfigured(session('gemini_api_key'));

        return view('studio.workspace', compact('website', 'hasGeminiKey'));
    }

    public function addSource(Request $request, Website $website, IngestionOrchestrator $orchestrator): RedirectResponse
    {
        $validated = $request->validate([
            'link_url' => ['nullable', 'string', 'max:1024'],
            'link_type' => ['nullable', 'in:google_business,social_link,website_url'],
            'note_text' => ['nullable', 'string', 'max:10000'],
            'pdfs.*' => ['file', 'mimes:pdf', 'max:20480'],
            'price_lists.*' => ['file', 'mimes:csv,tsv,txt,md,json,xlsx,xls,pdf', 'max:15360'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
        ]);

        $input = [
            'user_notes' => $validated['note_text'] ?? null,
            'pdfs' => $request->file('pdfs', []),
            'price_lists' => $request->file('price_lists', []),
            'photos' => $request->file('photos', []),
        ];

        if (! empty($validated['link_url'])) {
            $type = $validated['link_type'] ?? 'website_url';
            if ($type === 'google_business') {
                $input['google_business_url'] = $validated['link_url'];
            } elseif ($type === 'social_link') {
                $input['social_links'] = [$validated['link_url']];
            } else {
                $input['website_url'] = $validated['link_url'];
            }
        }

        $orchestrator->ingest($website, $input, session('gemini_api_key'), runWebSearch: false);

        return redirect()
            ->route('websites.show', $website)
            ->with('status', 'Additional source(s) ingested and checked against existing facts.');
    }

    public function generate(Request $request, Website $website, WebsiteGeneratorService $generator): RedirectResponse
    {
        $overrideKey = $request->input('gemini_api_key') ?: session('gemini_api_key');

        try {
            $result = $generator->generateFullSite($website, $overrideKey);
            $msg = 'Website generated strictly from your verified facts!';
            if (! empty($result['warnings'])) {
                $msg .= ' Auditor notes: ' . implode(' ', $result['warnings']);
            }

            return redirect()
                ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
                ->with('status', $msg);
        } catch (Throwable $e) {
            return redirect()
                ->route('websites.show', $website)
                ->withErrors(['ai' => $e->getMessage()]);
        }
    }

    public function updateTheme(Request $request, Website $website, WebsiteGeneratorService $generator): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:120', 'alpha_dash'],
            'primary' => ['required', 'string', 'max:20'],
            'secondary' => ['required', 'string', 'max:20'],
            'accent' => ['required', 'string', 'max:20'],
            'background' => ['required', 'string', 'max:20'],
            'surface' => ['required', 'string', 'max:20'],
            'text' => ['required', 'string', 'max:20'],
            'font_style' => ['required', 'in:modern,editorial,classic,minimal'],
            'seo_title' => ['nullable', 'string', 'max:180'],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        $slug = Str::slug($validated['slug']);
        if ($slug !== $website->slug && Website::where('slug', $slug)->where('id', '!=', $website->id)->exists()) {
            return back()->withErrors(['slug' => 'That public URL slug is already taken.']);
        }

        $theme = array_merge($website->theme_json ?? $generator->defaultTheme(), [
            'primary' => $validated['primary'],
            'secondary' => $validated['secondary'],
            'accent' => $validated['accent'],
            'background' => $validated['background'],
            'surface' => $validated['surface'],
            'text' => $validated['text'],
            'font_style' => $validated['font_style'],
        ]);

        $website->update([
            'business_name' => $validated['business_name'] ?: $website->business_name,
            'slug' => $slug ?: $website->slug,
            'theme_json' => $theme,
            'seo_json' => [
                'title' => $validated['seo_title'] ?? '',
                'meta_description' => $validated['seo_description'] ?? '',
            ],
        ]);

        $generator->recordRevision($website, 'edited', 'Updated theme, slug, or SEO settings.');

        return redirect()
            ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
            ->with('status', 'Theme & site settings saved to MySQL.');
    }

    public function publish(Website $website, WebsiteGeneratorService $generator): RedirectResponse
    {
        if (! $website->sections()->exists()) {
            return back()->withErrors(['publish' => 'Generate your website sections before publishing.']);
        }

        $generator->publish($website);

        return redirect()
            ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
            ->with('status', 'Website published! Public URL: ' . $website->publicUrl());
    }

    public function unpublish(Website $website, WebsiteGeneratorService $generator): RedirectResponse
    {
        $generator->unpublish($website);

        return redirect()
            ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
            ->with('status', 'Website unpublished.');
    }

    public function preview(Website $website, WebsiteGeneratorService $generator): View
    {
        $website->load(['sections' => fn ($q) => $q->where('is_visible', true)->orderBy('sort_order')]);

        $siteData = [
            'business_name' => $website->business_name ?: 'Untitled Business',
            'city' => $website->city,
            'category' => $website->category,
            'theme' => $website->theme_json ?: $generator->defaultTheme(),
            'seo' => $website->seo_json ?: ['title' => $website->business_name, 'meta_description' => ''],
            'sections' => $website->sections->map(fn ($s) => [
                'section_key' => $s->section_key,
                'type' => $s->type,
                'title' => $s->title,
                'subtitle' => $s->subtitle,
                'content' => $s->content_json ?? [],
            ])->all(),
        ];

        $isPreview = true;

        return view('sites.public', compact('website', 'siteData', 'isPreview'));
    }

    public function destroy(Website $website): RedirectResponse
    {
        Storage::disk('public')->deleteDirectory("websites/{$website->id}");
        $website->delete();

        return redirect()->route('home')->with('status', 'Website project and uploaded files deleted.');
    }

    public function storeSessionAiKey(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'gemini_api_key' => ['nullable', 'string', 'max:256'],
        ]);

        if (filled($validated['gemini_api_key'] ?? null)) {
            session(['gemini_api_key' => trim((string) $validated['gemini_api_key'])]);
            $msg = 'Gemini API key stored for this browser session only (never saved in the repository).';
        } else {
            session()->forget('gemini_api_key');
            $msg = 'Session Gemini API key cleared.';
        }

        return back()->with('status', $msg);
    }
}
