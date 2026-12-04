@extends('layouts.studio')

@section('title', ($website->business_name ?: 'Project') . ' — Studio')

@section('content')
@php
    $pendingClarifications = $website->clarifications->where('status', 'pending');
    $resolvedClarifications = $website->clarifications->where('status', '!=', 'pending');
    $activeTab = request('tab', $website->sections->isNotEmpty() && $pendingClarifications->isEmpty() ? 'editor' : 'clarifications');
    $theme = $website->theme_json ?? app(\App\Services\WebsiteBuilder\WebsiteGeneratorService::class)->defaultTheme();
    $seo = $website->seo_json ?? ['title' => $website->business_name, 'meta_description' => ''];
@endphp

{{-- Workspace Top Header --}}
<div class="mb-6 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between">
    <div>
        <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                {{ $website->business_name ?: 'Untitled Business' }}
            </h1>
            @if ($website->city)
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ $website->city }}</span>
            @endif
            @if ($website->isPublished())
                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                    Published Live
                </span>
            @elseif ($pendingClarifications->isNotEmpty())
                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                    {{ $pendingClarifications->count() }} Clarification(s) Pending
                </span>
            @else
                <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800">
                    {{ ucfirst($website->status) }}
                </span>
            @endif
        </div>
        <p class="mt-1 text-xs text-slate-500">
            Public URL:
            @if ($website->isPublished())
                <a href="{{ $website->publicUrl() }}" target="_blank" class="font-semibold text-emerald-700 underline">{{ $website->publicUrl() }}</a>
            @else
                <span class="font-mono text-slate-600">{{ $website->publicUrl() }}</span> <span class="italic">(not published yet)</span>
            @endif
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <form method="POST" action="{{ route('websites.generate', $website) }}">
            @csrf
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-slate-800">
                {{ $website->sections->isEmpty() ? 'Generate Website with AI' : 'Regenerate Full Site' }}
            </button>
        </form>

        @if ($website->sections->isNotEmpty())
            <a href="{{ route('websites.preview', $website) }}" target="_blank" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                Preview Draft
            </a>

            @if ($website->isPublished())
                <a href="{{ $website->publicUrl() }}" target="_blank" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                    View Live Site
                </a>
                <form method="POST" action="{{ route('websites.publish', $website) }}">
                    @csrf
                    <button type="submit" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-900 hover:bg-emerald-100">
                        Update Live Snapshot
                    </button>
                </form>
                <form method="POST" action="{{ route('websites.unpublish', $website) }}">
                    @csrf
                    <button type="submit" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">
                        Unpublish
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('websites.publish', $website) }}">
                    @csrf
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700">
                        Publish to Public URL
                    </button>
                </form>
            @endif
        @endif

        <form method="POST" action="{{ route('websites.destroy', $website) }}" onsubmit="return confirm('Permanently delete this website project, all sections, and uploaded files?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                Delete
            </button>
        </form>
    </div>
</div>

{{-- Studio Tabs --}}
<div class="mb-6 flex flex-wrap gap-2 border-b border-slate-200 pb-3">
    <a href="{{ route('websites.show', ['website' => $website, 'tab' => 'clarifications']) }}"
       class="rounded-xl px-4 py-2 text-xs font-bold transition {{ $activeTab === 'clarifications' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
        1. Questions &amp; Facts
        @if ($pendingClarifications->isNotEmpty())
            <span class="ml-1.5 rounded-full bg-amber-400 px-1.5 py-0.5 text-[10px] text-slate-950">{{ $pendingClarifications->count() }}</span>
        @endif
    </a>
    <a href="{{ route('websites.show', ['website' => $website, 'tab' => 'sources']) }}"
       class="rounded-xl px-4 py-2 text-xs font-bold transition {{ $activeTab === 'sources' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
        2. Sources &amp; Uploads ({{ $website->sources->count() }})
    </a>
    <a href="{{ route('websites.show', ['website' => $website, 'tab' => 'editor']) }}"
       class="rounded-xl px-4 py-2 text-xs font-bold transition {{ $activeTab === 'editor' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
        3. Website Editor &amp; Preview ({{ $website->sections->count() }})
    </a>
</div>

{{-- TAB 1: CLARIFICATIONS & FACT LEDGER --}}
@if ($activeTab === 'clarifications')
    <div class="grid gap-6 lg:grid-cols-12">
        <div class="space-y-4 lg:col-span-7">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-900">Golden Rule Clarifications</h2>
                <span class="text-xs text-slate-500">We ask before generating when unsure or sources disagree</span>
            </div>

            @forelse ($pendingClarifications as $item)
                <div class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide
                            {{ $item->type === 'disambiguation' ? 'bg-purple-100 text-purple-900' : '' }}
                            {{ $item->type === 'conflict' ? 'bg-rose-100 text-rose-900' : '' }}
                            {{ $item->type === 'blocked_source' ? 'bg-amber-100 text-amber-900' : '' }}
                            {{ $item->type === 'missing_info' ? 'bg-sky-100 text-sky-900' : '' }}
                        ">
                            {{ str_replace('_', ' ', $item->type) }}
                        </span>
                        <span class="text-[11px] font-medium text-slate-400">Pending</span>
                    </div>

                    <h3 class="mt-2.5 text-sm font-bold text-slate-900">{{ $item->question }}</h3>
                    @if ($item->context)
                        <p class="mt-1 text-xs text-slate-600">{{ $item->context }}</p>
                    @endif

                    @if ($item->type === 'disambiguation' && is_array($item->options_json))
                        <div class="mt-4 space-y-2.5">
                            @foreach ($item->options_json as $optIdx => $opt)
                                <form method="POST" action="{{ route('websites.clarifications.resolve', [$website, $item]) }}" class="rounded-xl border border-slate-200 p-3.5 hover:border-slate-400">
                                    @csrf
                                    <input type="hidden" name="action" value="resolve">
                                    <input type="hidden" name="selected_option" value="{{ $optIdx }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="text-xs">
                                            <p class="font-bold text-slate-900">{{ $opt['name'] ?? $website->business_name }}</p>
                                            @if (!empty($opt['address']))
                                                <p class="mt-0.5 text-slate-600">Address: {{ $opt['address'] }}</p>
                                            @endif
                                            @if (!empty($opt['phone']))
                                                <p class="text-slate-600">Phone: {{ $opt['phone'] }}</p>
                                            @endif
                                            @if (!empty($opt['url']))
                                                <p class="truncate text-blue-700">{{ $opt['url'] }}</p>
                                            @endif
                                            @if (!empty($opt['snippet']))
                                                <p class="mt-1 text-[11px] text-slate-500">{{ $opt['snippet'] }}</p>
                                            @endif
                                            <span class="mt-1 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600">Source: {{ $opt['source'] ?? 'Web' }}</span>
                                        </div>
                                        <button type="submit" class="shrink-0 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                            This is mine
                                        </button>
                                    </div>
                                </form>
                            @endforeach
                        </div>
                    @elseif ($item->type === 'conflict' && is_array($item->options_json))
                        <div class="mt-4 space-y-2">
                            @foreach ($item->options_json as $opt)
                                <form method="POST" action="{{ route('websites.clarifications.resolve', [$website, $item]) }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3">
                                    @csrf
                                    <input type="hidden" name="action" value="resolve">
                                    <input type="hidden" name="value" value="{{ $opt['value'] ?? '' }}">
                                    <div>
                                        <p class="text-sm font-bold text-slate-900">{{ $opt['value'] ?? '' }}</p>
                                        <p class="text-[11px] text-slate-500">Found in: {{ implode(', ', $opt['sources'] ?? []) }}</p>
                                    </div>
                                    <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                        Use This
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @endif

                    {{-- Custom input / paste bio / skip --}}
                    <form method="POST" action="{{ route('websites.clarifications.resolve', [$website, $item]) }}" class="mt-4 space-y-2.5 border-t border-slate-100 pt-3">
                        @csrf
                        @if ($item->type === 'blocked_source' && !empty($item->options_json['fallback_snippets']))
                            <div class="rounded-lg bg-slate-50 p-2.5 text-[11px] text-slate-600">
                                <p class="font-semibold text-slate-700">Public search snippets found:</p>
                                @foreach ($item->options_json['fallback_snippets'] as $snip)
                                    <p class="mt-1">• {{ $snip['title'] ?? '' }} — {{ $snip['snippet'] ?? '' }}</p>
                                @endforeach
                            </div>
                        @endif

                        @if ($item->type === 'blocked_source' || $item->fact_key === 'offering')
                            <textarea name="value" rows="3" placeholder="Paste the exact text, bio, services, or details here..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-slate-900 focus:outline-none"></textarea>
                        @else
                            <input type="text" name="value" placeholder="Or type the correct value directly..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-slate-900 focus:outline-none">
                        @endif

                        <div class="flex items-center justify-end gap-2">
                            <button type="submit" name="action" value="skip" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">
                                Skip (Omit from site)
                            </button>
                            <button type="submit" name="action" value="resolve" class="rounded-lg bg-slate-900 px-4 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                Save Confirmed Info
                            </button>
                        </div>
                    </form>
                </div>
            @empty
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
                    <p class="text-sm font-bold text-emerald-900">All facts verified — zero pending questions!</p>
                    <p class="mt-1 text-xs text-emerald-800">You can now click <strong>Generate Website with AI</strong> above or review your Fact Ledger on the right.</p>
                </div>
            @endforelse

            @if ($resolvedClarifications->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">Resolved / Skipped Questions</h3>
                    <div class="mt-3 divide-y divide-slate-100 text-xs">
                        @foreach ($resolvedClarifications as $res)
                            <div class="py-2">
                                <span class="font-semibold text-slate-800">{{ $res->question }}</span>
                                <span class="ml-2 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-600">{{ $res->status }}</span>
                                @if ($res->resolution_value)
                                    <p class="mt-0.5 text-emerald-700">Confirmed: {{ $res->resolution_value }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- Right: Verified Fact Ledger --}}
        <div class="lg:col-span-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-bold text-slate-900">Fact Ledger (MySQL)</h2>
                <p class="mt-0.5 text-xs text-slate-500">Every fact extracted or confirmed, with its exact source.</p>

                <div class="mt-4 space-y-2.5">
                    @forelse ($website->facts as $fact)
                        <div class="rounded-xl border p-3 text-xs {{ $fact->status === 'conflict' ? 'border-rose-200 bg-rose-50/50' : ($fact->status === 'rejected' ? 'border-slate-200 bg-slate-50 opacity-50' : 'border-slate-200') }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-slate-800">{{ $fact->fact_label }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase
                                    {{ in_array($fact->status, ['verified', 'user_provided']) ? 'bg-emerald-100 text-emerald-800' : '' }}
                                    {{ $fact->status === 'extracted' ? 'bg-blue-100 text-blue-800' : '' }}
                                    {{ $fact->status === 'conflict' ? 'bg-rose-100 text-rose-800' : '' }}
                                    {{ $fact->status === 'rejected' ? 'bg-slate-200 text-slate-600' : '' }}
                                ">
                                    {{ str_replace('_', ' ', $fact->status) }}
                                </span>
                            </div>
                            <p class="mt-1 text-slate-900 {{ $fact->status === 'rejected' ? 'line-through' : '' }}">{{ $fact->fact_value }}</p>
                            <p class="mt-1 text-[10px] text-slate-500">Source: {{ $fact->source?->label ?? 'Owner Confirmation' }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No structured facts extracted yet. Add sources or resolve questions to populate the ledger.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endif

{{-- TAB 2: SOURCES & UPLOADS --}}
@if ($activeTab === 'sources')
    <div class="grid gap-6 lg:grid-cols-12">
        <div class="space-y-4 lg:col-span-7">
            <h2 class="text-base font-bold text-slate-900">Ingested Sources</h2>
            @foreach ($website->sources as $source)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded bg-slate-900 px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ str_replace('_', ' ', $source->type) }}</span>
                                <h3 class="text-sm font-bold text-slate-900">{{ $source->label }}</h3>
                            </div>
                            @if ($source->url)
                                <a href="{{ $source->url }}" target="_blank" class="mt-1 block truncate text-xs text-blue-700 hover:underline">{{ $source->url }}</a>
                            @endif
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase
                            {{ $source->status === 'processed' ? 'bg-emerald-100 text-emerald-800' : '' }}
                            {{ $source->status === 'blocked' ? 'bg-amber-100 text-amber-900' : '' }}
                            {{ $source->status === 'error' ? 'bg-rose-100 text-rose-800' : '' }}
                        ">
                            {{ $source->status }}
                        </span>
                    </div>

                    @if ($source->blocked_reason)
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                            <strong>Note:</strong> {{ $source->blocked_reason }}
                        </p>
                    @endif

                    @if ($source->type === 'photo' && $source->publicAssetUrl())
                        <div class="mt-3 flex items-center gap-4">
                            <img src="{{ $source->publicAssetUrl() }}" alt="{{ $source->raw_text }}" class="h-24 w-32 rounded-xl object-cover border border-slate-200">
                            <div class="text-xs text-slate-600">
                                <p><strong>File:</strong> {{ $source->original_filename }}</p>
                                @if ($source->raw_text)
                                    <p class="mt-1"><strong>Caption:</strong> {{ $source->raw_text }}</p>
                                @endif
                            </div>
                        </div>
                    @elseif ($source->raw_text)
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs font-semibold text-slate-600 hover:text-slate-900">
                                View extracted text ({{ mb_strlen($source->raw_text) }} chars)
                            </summary>
                            <pre class="mt-2 max-h-48 overflow-auto whitespace-pre-wrap rounded-xl bg-slate-50 p-3 text-[11px] text-slate-700">{{ $source->raw_text }}</pre>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="lg:col-span-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-bold text-slate-900">Add More Files, Links, or Notes</h2>
                <form method="POST" action="{{ route('websites.sources.add', $website) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Link Type</label>
                            <select name="link_type" class="mt-1 w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                                <option value="website_url">Website</option>
                                <option value="google_business">Google Business</option>
                                <option value="social_link">Social Media</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700">URL</label>
                            <input type="url" name="link_url" placeholder="https://..." class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Upload PDFs</label>
                        <input type="file" name="pdfs[]" multiple accept=".pdf" class="mt-1 block w-full text-xs text-slate-600">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Upload Price Lists</label>
                        <input type="file" name="price_lists[]" multiple accept=".csv,.tsv,.txt,.md,.json,.xlsx,.xls,.pdf" class="mt-1 block w-full text-xs text-slate-600">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Upload Photos</label>
                        <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs text-slate-600">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Additional Notes</label>
                        <textarea name="note_text" rows="2" placeholder="Extra facts to add..." class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                    </div>

                    <button type="submit" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                        Ingest Additional Sources
                    </button>
                </form>
            </div>
        </div>
    </div>
@endif

{{-- TAB 3: WEBSITE EDITOR & LIVE PREVIEW --}}
@if ($activeTab === 'editor')
    @if ($website->sections->isEmpty())
        <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center shadow-sm">
            <h2 class="text-lg font-bold text-slate-900">Ready to build your website?</h2>
            <p class="mx-auto mt-2 max-w-lg text-xs text-slate-600">
                Click <strong>Generate Website with AI</strong> to transform your verified facts, price lists, and uploaded photos into editable sections.
            </p>
            <form method="POST" action="{{ route('websites.generate', $website) }}" class="mt-5">
                @csrf
                <button type="submit" class="rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                    Generate Website with AI
                </button>
            </form>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-12">
            {{-- Left Column: Theme + Section Editors --}}
            <div class="space-y-5 xl:col-span-6">
                {{-- Theme, Slug & SEO Card --}}
                <details class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <summary class="cursor-pointer text-sm font-bold text-slate-900">
                        Theme Colors, Public URL Slug &amp; SEO Settings
                    </summary>
                    <form method="POST" action="{{ route('websites.theme.update', $website) }}" class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Display Business Name</label>
                                <input type="text" name="business_name" value="{{ $website->business_name }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Public URL Slug (/site/...)</label>
                                <input type="text" name="slug" value="{{ $website->slug }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                            @foreach (['primary' => 'Primary', 'secondary' => 'Secondary', 'accent' => 'Accent', 'background' => 'Background', 'surface' => 'Surface', 'text' => 'Text'] as $colorKey => $colorLabel)
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600">{{ $colorLabel }}</label>
                                    <input type="color" name="{{ $colorKey }}" value="{{ $theme[$colorKey] ?? '#1e293b' }}" class="mt-1 h-8 w-full cursor-pointer rounded border border-slate-300">
                                </div>
                            @endforeach
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Typography Style</label>
                                <select name="font_style" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    @foreach (['modern' => 'Modern Sans', 'editorial' => 'Editorial Serif + Sans', 'classic' => 'Classic Serif', 'minimal' => 'Minimal Clean'] as $fk => $fl)
                                        <option value="{{ $fk }}" @selected(($theme['font_style'] ?? 'modern') === $fk)>{{ $fl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">SEO Title</label>
                                <input type="text" name="seo_title" value="{{ $seo['title'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600">SEO Meta Description</label>
                            <input type="text" name="seo_description" value="{{ $seo['meta_description'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                        </div>

                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                            Save Theme &amp; Settings
                        </button>
                    </form>
                </details>

                {{-- Sections List --}}
                @foreach ($website->sections as $section)
                    @php $content = $section->content_json ?? []; @endphp
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm {{ $section->is_visible ? '' : 'opacity-65' }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div class="flex items-center gap-2">
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-700">{{ str_replace('_', ' ', $section->type) }}</span>
                                <h3 class="text-sm font-bold text-slate-900">{{ $section->title ?: $section->section_key }}</h3>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <form method="POST" action="{{ route('websites.sections.move', [$website, $section]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="rounded border border-slate-200 px-2 py-1 text-[11px] text-slate-600 hover:bg-slate-100" title="Move up">&uarr;</button>
                                </form>
                                <form method="POST" action="{{ route('websites.sections.move', [$website, $section]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="rounded border border-slate-200 px-2 py-1 text-[11px] text-slate-600 hover:bg-slate-100" title="Move down">&darr;</button>
                                </form>
                            </div>
                        </div>

                        {{-- Inline Section Edit Form --}}
                        <form method="POST" action="{{ route('websites.sections.update', [$website, $section]) }}" class="mt-3 space-y-3">
                            @csrf
                            @method('PATCH')
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">Section Heading</label>
                                    <input type="text" name="title" value="{{ $section->title }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold">
                                </div>
                                <label class="mt-5 flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                    <input type="hidden" name="is_visible" value="0">
                                    <input type="checkbox" name="is_visible" value="1" @checked($section->is_visible) class="rounded border-slate-300">
                                    Visible
                                </label>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Subtitle</label>
                                <input type="text" name="subtitle" value="{{ $section->subtitle }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            </div>

                            @if ($section->type === 'hero')
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600">CTA Button Text</label>
                                        <input type="text" name="content[cta_text]" value="{{ $content['cta_text'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600">Hero Image URL</label>
                                        <input type="text" name="content[hero_image_url]" value="{{ $content['hero_image_url'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Highlights (one per line)</label>
                                    <textarea name="content[highlights_text]" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">{{ implode("\n", $content['highlights'] ?? []) }}</textarea>
                                </div>
                            @elseif ($section->type === 'about')
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Story / About Copy</label>
                                    <textarea name="content[body]" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">{{ $content['body'] ?? '' }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Key Points (one per line)</label>
                                    <textarea name="content[key_points_text]" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">{{ implode("\n", $content['key_points'] ?? []) }}</textarea>
                                </div>
                            @elseif ($section->type === 'hours_location')
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Address / Location</label>
                                    <input type="text" name="content[address]" value="{{ $content['address'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Opening Hours (one per line)</label>
                                    <textarea name="content[hours_text]" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">{{ implode("\n", $content['hours'] ?? []) }}</textarea>
                                </div>
                            @elseif ($section->type === 'contact')
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600">Phone</label>
                                        <input type="text" name="content[phone]" value="{{ $content['phone'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-600">Email</label>
                                        <input type="text" name="content[email]" value="{{ $content['email'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Address</label>
                                    <input type="text" name="content[address]" value="{{ $content['address'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                                </div>
                            @elseif ($section->type === 'services_pricing')
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Items JSON</label>
                                    <textarea name="content[items_json]" rows="5" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-[11px]">{{ json_encode($content['items'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</textarea>
                                </div>
                            @else
                                <details>
                                    <summary class="cursor-pointer text-[11px] font-semibold text-slate-600">Edit Section Content JSON</summary>
                                    <textarea name="content_json_raw" rows="5" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-[11px]">{{ json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</textarea>
                                </details>
                            @endif

                            <div class="flex items-center justify-between pt-1">
                                <span class="text-[10px] text-slate-400">
                                    @if (!empty($section->source_refs_json))
                                        Backed by source ID(s): {{ implode(', ', $section->source_refs_json) }}
                                    @endif
                                </span>
                                <button type="submit" class="rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                    Save Section
                                </button>
                            </div>
                        </form>

                        {{-- AI Regenerate Single Section --}}
                        <form method="POST" action="{{ route('websites.sections.regenerate', [$website, $section]) }}" class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row">
                            @csrf
                            <input
                                type="text"
                                name="instruction"
                                placeholder="AI instruction (optional): e.g., Make tone warmer & concise..."
                                class="flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs focus:border-slate-900 focus:bg-white focus:outline-none"
                            >
                            <button type="submit" class="shrink-0 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-900 hover:bg-amber-100">
                                Regenerate Section with AI
                            </button>
                        </form>
                    </div>
                @endforeach

                {{-- Revision Log --}}
                @if ($website->revisions->isNotEmpty())
                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">MySQL Revision History</h3>
                        <ul class="mt-2.5 space-y-1.5 text-xs text-slate-600">
                            @foreach ($website->revisions as $rev)
                                <li class="flex items-center justify-between">
                                    <span><strong class="uppercase text-slate-800">{{ str_replace('_', ' ', $rev->action) }}</strong> — {{ $rev->notes }}</span>
                                    <span class="text-[10px] text-slate-400">{{ $rev->created_at->diffForHumans() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            {{-- Right Column: Live Website Preview Frame --}}
            <div class="xl:col-span-6">
                <div class="sticky top-20 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-200 bg-slate-100 px-4 py-2.5">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                            <span>Live Preview</span>
                            <span class="rounded bg-white px-2 py-0.5 font-mono text-[10px] text-slate-500">/site/{{ $website->slug }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" onclick="setPreviewWidth('100%')" class="rounded bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 shadow-sm hover:bg-slate-50">Desktop</button>
                            <button type="button" onclick="setPreviewWidth('390px')" class="rounded bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 shadow-sm hover:bg-slate-50">Mobile</button>
                        </div>
                    </div>
                    <div class="flex justify-center bg-slate-200/70 p-3">
                        <iframe
                            id="live-preview-frame"
                            src="{{ route('websites.preview', $website) }}"
                            class="h-[78vh] w-full rounded-xl border border-slate-300 bg-white shadow-lg transition-all duration-200"
                        ></iframe>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endif

<script>
function setPreviewWidth(width) {
    const frame = document.getElementById('live-preview-frame');
    if (frame) {
        frame.style.width = width;
    }
}
</script>
@endsection
