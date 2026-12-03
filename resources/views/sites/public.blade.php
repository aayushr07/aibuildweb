<!DOCTYPE html>
<html lang="en">
<head>
    @php
        $theme = $siteData['theme'] ?? [];
        $seo = $siteData['seo'] ?? [];
        $primary = $theme['primary'] ?? '#1e293b';
        $secondary = $theme['secondary'] ?? '#334155';
        $accent = $theme['accent'] ?? '#d97706';
        $bg = $theme['background'] ?? '#fafaf9';
        $surface = $theme['surface'] ?? '#ffffff';
        $textColor = $theme['text'] ?? '#0f172a';
        $fontStyle = $theme['font_style'] ?? 'modern';
        $fontClass = match($fontStyle) {
            'editorial', 'classic' => 'font-serif',
            default => 'font-sans',
        };
        $businessName = $siteData['business_name'] ?? $website->business_name ?? 'Business';
        $sections = collect($siteData['sections'] ?? []);
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seo['title'] ?: $businessName }}</title>
    @if (!empty($seo['meta_description']))
        <meta name="description" content="{{ $seo['meta_description'] }}">
    @endif
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        html { scroll-behavior: smooth; }
        body { background-color: {{ $bg }}; color: {{ $textColor }}; }
    </style>
</head>
<body class="{{ $fontClass }} antialiased">
    @if (!empty($isPreview))
        <div class="bg-amber-400 px-4 py-1.5 text-center text-xs font-bold text-slate-950">
            Draft Preview Mode — Publish from Studio to make live at {{ $website->publicUrl() }}
        </div>
    @endif

    {{-- Top Navigation --}}
    <header class="sticky top-0 z-30 border-b border-black/10 backdrop-blur" style="background-color: {{ $surface }}ee;">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
            <a href="#top" class="text-lg font-bold tracking-tight" style="color: {{ $primary }};">
                {{ $businessName }}
            </a>
            <nav class="hidden items-center gap-6 text-sm font-medium sm:flex">
                @foreach ($sections as $navSec)
                    @if ($navSec['type'] !== 'hero')
                        <a href="#{{ $navSec['section_key'] }}" class="opacity-80 transition hover:opacity-100">
                            {{ $navSec['title'] ?: ucfirst(str_replace('_', ' ', $navSec['type'])) }}
                        </a>
                    @endif
                @endforeach
            </nav>
        </div>
    </header>

    <main id="top">
        @foreach ($sections as $sec)
            @php $c = $sec['content'] ?? []; @endphp

            {{-- HERO --}}
            @if ($sec['type'] === 'hero')
                <section id="{{ $sec['section_key'] }}" class="py-16 sm:py-24" style="background: linear-gradient(135deg, {{ $primary }}12, {{ $accent }}18);">
                    <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 {{ !empty($c['hero_image_url']) ? 'lg:grid-cols-12' : '' }}">
                        <div class="{{ !empty($c['hero_image_url']) ? 'lg:col-span-7' : 'mx-auto max-w-3xl text-center' }}">
                            @if (!empty($siteData['city']) || !empty($siteData['category']))
                                <p class="mb-3 inline-flex items-center rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wider" style="background-color: {{ $accent }}22; color: {{ $primary }};">
                                    {{ implode(' · ', array_filter([$siteData['category'] ?? null, $siteData['city'] ?? null])) }}
                                </p>
                            @endif
                            <h1 class="text-3xl font-extrabold tracking-tight sm:text-5xl" style="color: {{ $primary }};">
                                {{ $sec['title'] ?: $businessName }}
                            </h1>
                            @if (!empty($sec['subtitle']))
                                <p class="mt-4 text-lg leading-relaxed opacity-85">
                                    {{ $sec['subtitle'] }}
                                </p>
                            @endif

                            @if (!empty($c['highlights']) && is_array($c['highlights']))
                                <div class="mt-6 flex flex-wrap gap-2 {{ empty($c['hero_image_url']) ? 'justify-center' : '' }}">
                                    @foreach ($c['highlights'] as $hl)
                                        <span class="rounded-full border border-black/10 px-3 py-1 text-xs font-semibold" style="background-color: {{ $surface }};">
                                            {{ $hl }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            @if (!empty($c['cta_text']))
                                <div class="mt-8">
                                    <a href="{{ $c['cta_target'] ?? '#contact' }}" class="inline-block rounded-xl px-6 py-3 text-sm font-bold text-white shadow-md transition hover:opacity-90" style="background-color: {{ $accent }};">
                                        {{ $c['cta_text'] }}
                                    </a>
                                </div>
                            @endif
                        </div>

                        @if (!empty($c['hero_image_url']))
                            <div class="lg:col-span-5">
                                <img src="{{ $c['hero_image_url'] }}" alt="{{ $businessName }}" class="aspect-[4/3] w-full rounded-3xl object-cover shadow-xl">
                            </div>
                        @endif
                    </div>
                </section>

            {{-- ABOUT --}}
            @elseif ($sec['type'] === 'about')
                <section id="{{ $sec['section_key'] }}" class="py-16">
                    <div class="mx-auto max-w-4xl px-4 sm:px-6">
                        <h2 class="text-2xl font-bold sm:text-3xl" style="color: {{ $primary }};">{{ $sec['title'] ?: 'About Us' }}</h2>
                        @if (!empty($sec['subtitle']))
                            <p class="mt-2 text-base opacity-75">{{ $sec['subtitle'] }}</p>
                        @endif
                        @if (!empty($c['body']))
                            <div class="mt-5 space-y-4 text-base leading-relaxed opacity-90">
                                @foreach (preg_split('/\R{2,}/', (string) $c['body']) ?: [] as $para)
                                    <p>{{ trim($para) }}</p>
                                @endforeach
                            </div>
                        @endif
                        @if (!empty($c['key_points']) && is_array($c['key_points']))
                            <ul class="mt-6 grid gap-3 sm:grid-cols-2">
                                @foreach ($c['key_points'] as $kp)
                                    <li class="flex items-start gap-2.5 rounded-xl border border-black/10 p-3.5 text-sm font-medium" style="background-color: {{ $surface }};">
                                        <span class="mt-0.5 font-bold" style="color: {{ $accent }};">&check;</span>
                                        <span>{{ $kp }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>

            {{-- SERVICES & PRICING --}}
            @elseif ($sec['type'] === 'services_pricing' && !empty($c['items']))
                <section id="{{ $sec['section_key'] }}" class="py-16" style="background-color: {{ $primary }}08;">
                    <div class="mx-auto max-w-6xl px-4 sm:px-6">
                        <div class="mb-8">
                            <h2 class="text-2xl font-bold sm:text-3xl" style="color: {{ $primary }};">{{ $sec['title'] ?: 'Services & Pricing' }}</h2>
                            @if (!empty($sec['subtitle']))
                                <p class="mt-2 text-base opacity-75">{{ $sec['subtitle'] }}</p>
                            @endif
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($c['items'] as $item)
                                @if (!empty($item['name']))
                                    <div class="flex flex-col justify-between rounded-2xl border border-black/10 p-5 shadow-sm" style="background-color: {{ $surface }};">
                                        <div>
                                            @if (!empty($item['category']))
                                                <span class="text-[11px] font-bold uppercase tracking-wider opacity-60">{{ $item['category'] }}</span>
                                            @endif
                                            <div class="mt-1 flex items-baseline justify-between gap-3">
                                                <h3 class="text-base font-bold" style="color: {{ $primary }};">{{ $item['name'] }}</h3>
                                                @if (!empty($item['price']))
                                                    <span class="shrink-0 rounded-lg px-2.5 py-0.5 text-sm font-bold" style="background-color: {{ $accent }}20; color: {{ $primary }};">
                                                        {{ $item['price'] }}
                                                    </span>
                                                @endif
                                            </div>
                                            @if (!empty($item['description']))
                                                <p class="mt-2 text-sm opacity-80">{{ $item['description'] }}</p>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </section>

            {{-- GALLERY --}}
            @elseif ($sec['type'] === 'gallery' && !empty($c['photos']))
                <section id="{{ $sec['section_key'] }}" class="py-16">
                    <div class="mx-auto max-w-6xl px-4 sm:px-6">
                        <h2 class="mb-8 text-2xl font-bold sm:text-3xl" style="color: {{ $primary }};">{{ $sec['title'] ?: 'Gallery' }}</h2>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($c['photos'] as $photo)
                                @if (!empty($photo['url']))
                                    <figure class="overflow-hidden rounded-2xl border border-black/10 shadow-sm" style="background-color: {{ $surface }};">
                                        <img src="{{ $photo['url'] }}" alt="{{ $photo['caption'] ?? $businessName }}" class="aspect-[4/3] w-full object-cover">
                                        @if (!empty($photo['caption']))
                                            <figcaption class="px-4 py-2.5 text-xs opacity-80">{{ $photo['caption'] }}</figcaption>
                                        @endif
                                    </figure>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </section>

            {{-- HOURS & LOCATION --}}
            @elseif ($sec['type'] === 'hours_location' && (!empty($c['address']) || !empty($c['hours'])))
                <section id="{{ $sec['section_key'] }}" class="py-16" style="background-color: {{ $primary }}08;">
                    <div class="mx-auto max-w-5xl px-4 sm:px-6">
                        <h2 class="mb-8 text-2xl font-bold sm:text-3xl" style="color: {{ $primary }};">{{ $sec['title'] ?: 'Hours & Location' }}</h2>
                        <div class="grid gap-6 md:grid-cols-2">
                            @if (!empty($c['address']))
                                <div class="rounded-2xl border border-black/10 p-6" style="background-color: {{ $surface }};">
                                    <h3 class="text-xs font-bold uppercase tracking-wider opacity-60">Location</h3>
                                    <p class="mt-2 text-base font-semibold">{{ $c['address'] }}</p>
                                </div>
                            @endif
                            @if (!empty($c['hours']) && is_array($c['hours']))
                                <div class="rounded-2xl border border-black/10 p-6" style="background-color: {{ $surface }};">
                                    <h3 class="text-xs font-bold uppercase tracking-wider opacity-60">Hours</h3>
                                    <ul class="mt-2 space-y-1 text-sm">
                                        @foreach ($c['hours'] as $hr)
                                            <li>{{ $hr }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

            {{-- CONTACT --}}
            @elseif ($sec['type'] === 'contact')
                <section id="{{ $sec['section_key'] }}" class="py-16">
                    <div class="mx-auto max-w-5xl px-4 sm:px-6">
                        <div class="rounded-3xl p-8 text-white shadow-lg sm:p-10" style="background-color: {{ $primary }};">
                            <h2 class="text-2xl font-bold sm:text-3xl">{{ $sec['title'] ?: 'Contact Us' }}</h2>
                            @if (!empty($sec['subtitle']))
                                <p class="mt-2 text-sm opacity-85">{{ $sec['subtitle'] }}</p>
                            @endif
                            <div class="mt-6 grid gap-4 sm:grid-cols-3">
                                @if (!empty($c['phone']))
                                    <div>
                                        <p class="text-xs uppercase tracking-wider opacity-70">Phone</p>
                                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $c['phone']) }}" class="mt-1 block text-base font-bold hover:underline">{{ $c['phone'] }}</a>
                                    </div>
                                @endif
                                @if (!empty($c['email']))
                                    <div>
                                        <p class="text-xs uppercase tracking-wider opacity-70">Email</p>
                                        <a href="mailto:{{ $c['email'] }}" class="mt-1 block text-base font-bold hover:underline">{{ $c['email'] }}</a>
                                    </div>
                                @endif
                                @if (!empty($c['address']))
                                    <div>
                                        <p class="text-xs uppercase tracking-wider opacity-70">Address</p>
                                        <p class="mt-1 text-base font-bold">{{ $c['address'] }}</p>
                                    </div>
                                @endif
                            </div>

                            @if (!empty($c['social_links']) && is_array($c['social_links']))
                                <div class="mt-6 flex flex-wrap gap-3 border-t border-white/15 pt-5">
                                    @foreach ($c['social_links'] as $soc)
                                        @if (!empty($soc['url']))
                                            <a href="{{ $soc['url'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-white/15 px-4 py-1.5 text-xs font-semibold hover:bg-white/25">
                                                {{ $soc['label'] ?? 'Social' }} &rarr;
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

            {{-- FAQ --}}
            @elseif ($sec['type'] === 'faq' && !empty($c['faqs']))
                <section id="{{ $sec['section_key'] }}" class="py-16">
                    <div class="mx-auto max-w-4xl px-4 sm:px-6">
                        <h2 class="mb-6 text-2xl font-bold sm:text-3xl" style="color: {{ $primary }};">{{ $sec['title'] ?: 'Frequently Asked Questions' }}</h2>
                        <div class="space-y-3">
                            @foreach ($c['faqs'] as $faq)
                                @if (!empty($faq['question']) && !empty($faq['answer']))
                                    <details class="rounded-2xl border border-black/10 p-5" style="background-color: {{ $surface }};">
                                        <summary class="cursor-pointer text-sm font-bold">{{ $faq['question'] }}</summary>
                                        <p class="mt-2.5 text-sm opacity-85">{{ $faq['answer'] }}</p>
                                    </details>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        @endforeach
    </main>

    <footer class="border-t border-black/10 py-8 text-center text-xs opacity-65">
        <p>&copy; {{ date('Y') }} {{ $businessName }}{{ !empty($siteData['city']) ? " · {$siteData['city']}" : '' }}</p>
    </footer>
</body>
</html>
