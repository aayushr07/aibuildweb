@extends('layouts.studio')

@section('title', 'AI Builds My Website — Share What You Have')

@section('content')
<div class="grid gap-8 lg:grid-cols-12">
    {{-- Left: Intake Wizard --}}
    <div class="lg:col-span-7">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="mb-6">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900">
                    Share any mix of what you have
                </span>
                <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    Turn your business info into a ready-to-publish website
                </h1>
                <p class="mt-2 text-sm text-slate-600">
                    We read your PDFs, price lists, photos, Google Business listing, and links, search the web, flag conflicts or duplicates, ask when unsure, and never invent a single fact.
                </p>
            </div>

            <form method="POST" action="{{ route('websites.store') }}" enctype="multipart/form-data" class="space-y-6">
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Business Name</label>
                        <input
                            type="text"
                            name="business_name"
                            value="{{ old('business_name') }}"
                            placeholder="e.g., Bella Napoli Bakery"
                            class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">City</label>
                        <input
                            type="text"
                            name="city"
                            value="{{ old('city') }}"
                            placeholder="e.g., Austin, TX"
                            class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                        >
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Category (optional)</label>
                        <input
                            type="text"
                            name="category"
                            value="{{ old('category') }}"
                            placeholder="e.g., Artisan Bakery, Dental Clinic"
                            class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Google Business Listing URL</label>
                        <input
                            type="url"
                            name="google_business_url"
                            value="{{ old('google_business_url') }}"
                            placeholder="https://maps.google.com/..."
                            class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                        >
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Existing Website Link (optional)</label>
                    <input
                        type="url"
                        name="website_url"
                        value="{{ old('website_url') }}"
                        placeholder="https://yourcurrentsite.com"
                        class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                    >
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Social Media Links</label>
                        <button type="button" onclick="addSocialInput()" class="text-xs font-semibold text-slate-700 hover:text-slate-950">
                            + Add another link
                        </button>
                    </div>
                    <div id="social-links-container" class="mt-1.5 space-y-2">
                        <input
                            type="url"
                            name="social_links[]"
                            placeholder="https://instagram.com/yourbusiness"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-slate-900 focus:outline-none"
                        >
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">
                        If Instagram, Facebook, or LinkedIn blocks scraping, we will safely detect it and ask you to paste the bio instead of guessing.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5">
                        <label class="block text-xs font-semibold text-slate-800">PDFs (Menus / Brochures)</label>
                        <input type="file" name="pdfs[]" multiple accept=".pdf" class="mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-900 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white">
                    </div>

                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5">
                        <label class="block text-xs font-semibold text-slate-800">Price Lists (CSV / XLSX / TXT)</label>
                        <input type="file" name="price_lists[]" multiple accept=".csv,.tsv,.txt,.md,.json,.xlsx,.xls,.pdf" class="mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-900 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white">
                    </div>

                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5">
                        <label class="block text-xs font-semibold text-slate-800">Business Photos</label>
                        <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-900 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Anything else you'd like to share (hours, story, phone, specialties)</label>
                    <textarea
                        name="user_notes"
                        rows="3"
                        placeholder="Paste hours, phone number, story, or any details you want included..."
                        class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                    >{{ old('user_notes') }}</textarea>
                </div>

                @if (! $isStudioUnlocked)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                        <strong>Admin authentication required for AI generation:</strong> You can browse all published websites on the right. Submitting this form will ask you to sign in first.
                    </div>
                @endif

                <button type="submit" class="w-full rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800">
                    {{ $isStudioUnlocked ? 'Analyze Sources & Build My Website' : 'Sign In & Build With AI' }}
                </button>
            </form>
        </div>
    </div>

    {{-- Right: How Golden Rule Works + Recent Projects --}}
    <div class="space-y-6 lg:col-span-5">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">How We Protect Your Facts</h2>
            <ul class="mt-3 space-y-2.5 text-xs text-slate-600">
                <li class="flex gap-2.5">
                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-900 text-[10px] font-bold text-white">1</span>
                    <span><strong>Multi-business disambiguation:</strong> If web search finds several businesses with the same name, we pause and ask you to pick yours.</span>
                </li>
                <li class="flex gap-2.5">
                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-900 text-[10px] font-bold text-white">2</span>
                    <span><strong>Conflict resolution:</strong> If a PDF and a listing show two different phone numbers or hours, we flag the disagreement for you to confirm.</span>
                </li>
                <li class="flex gap-2.5">
                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-slate-900 text-[10px] font-bold text-white">3</span>
                    <span><strong>Blocked social sites:</strong> When Instagram/Facebook/LinkedIn blocks scraping, we clearly report it and let you paste your bio instead of hallucinating.</span>
                </li>
            </ul>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">
                {{ $isStudioUnlocked ? 'Saved Projects in MySQL' : 'Websites Made With AI Builds' }}
            </h2>
            @if ($websites->isEmpty())
                <p class="mt-3 text-xs text-slate-500">
                    {{ $isStudioUnlocked ? 'No websites created yet. Fill out any mix of inputs on the left to start your first project.' : 'No published websites are live yet.' }}
                </p>
            @else
                <div class="mt-3 divide-y divide-slate-100">
                    @foreach ($websites as $site)
                        <div class="flex items-center justify-between py-3">
                            <div class="min-w-0 pr-3">
                                @if ($isStudioUnlocked)
                                    <a href="{{ route('websites.show', $site) }}" class="block truncate text-sm font-semibold text-slate-900 hover:underline">
                                        {{ $site->business_name ?: 'Untitled Business' }}
                                        @if ($site->city)
                                            <span class="font-normal text-slate-500">· {{ $site->city }}</span>
                                        @endif
                                    </a>
                                @else
                                    <a href="{{ $site->publicUrl() }}" target="_blank" class="block truncate text-sm font-semibold text-slate-900 hover:underline">
                                        {{ $site->business_name ?: 'Untitled Business' }}
                                        @if ($site->city)
                                            <span class="font-normal text-slate-500">· {{ $site->city }}</span>
                                        @endif
                                    </a>
                                @endif
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                    @if ($site->isPublished())
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800">Published</span>
                                    @elseif ($site->pending_clarifications_count > 0)
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">{{ $site->pending_clarifications_count }} question(s)</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-700">{{ ucfirst($site->status) }}</span>
                                    @endif
                                    <span>{{ $site->sources_count }} sources</span>
                                    <span>{{ $site->sections_count }} sections</span>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($site->isPublished())
                                    <a href="{{ $site->publicUrl() }}" target="_blank" class="rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                                        {{ $isStudioUnlocked ? 'Live' : 'View Site' }}
                                    </a>
                                @endif
                                @if ($isStudioUnlocked)
                                    <a href="{{ route('websites.show', $site) }}" class="rounded-lg bg-slate-900 px-3 py-1 text-xs font-semibold text-white hover:bg-slate-800">
                                        Open
                                    </a>
                                    <form method="POST" action="{{ route('websites.destroy', $site) }}" onsubmit="return confirm('Permanently delete {{ addslashes($site->business_name ?: 'this project') }} and its uploaded files?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<script>
function addSocialInput() {
    const container = document.getElementById('social-links-container');
    const input = document.createElement('input');
    input.type = 'url';
    input.name = 'social_links[]';
    input.placeholder = 'https://facebook.com/yourbusiness';
    input.className = 'w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-slate-900 focus:outline-none';
    container.appendChild(input);
}
</script>
@endsection
