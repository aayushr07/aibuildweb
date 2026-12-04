<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Builds My Website')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-900 text-sm font-bold text-amber-400 shadow-sm">
                        AI
                    </span>
                    <div>
                        <span class="block text-base font-bold tracking-tight text-slate-900">AI Builds My Website</span>
                        <span class="block text-[11px] font-medium text-slate-500">Fact-grounded Laravel + MySQL Studio</span>
                    </div>
                </a>
                <span class="hidden rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 md:inline-flex">
                    Golden Rule: Never invent facts
                </span>
            </div>

            <div class="flex items-center gap-3">
                @php
                    $studioUnlocked = ! filled(config('services.studio.password')) || session('studio_authenticated') === true;
                    $geminiConfigured = $hasGeminiKey ?? app(\App\Services\Ai\GeminiClient::class)->isConfigured(session('gemini_api_key'));
                @endphp
                @if ($studioUnlocked)
                    <button
                        type="button"
                        onclick="document.getElementById('ai-key-modal').classList.toggle('hidden')"
                        class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-semibold transition {{ $geminiConfigured ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100' : 'border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100' }}"
                    >
                        <span class="h-2 w-2 rounded-full {{ $geminiConfigured ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                        {{ $geminiConfigured ? 'Gemini AI Ready' : 'Configure Gemini Key' }}
                    </button>
                    <a href="{{ route('home') }}" class="rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                        + New Site
                    </a>
                    @if (filled(config('services.studio.password')))
                        <form method="POST" action="{{ route('studio.logout') }}">
                            @csrf
                            <button type="submit" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                Log Out
                            </button>
                        </form>
                    @endif
                @else
                    <a href="{{ route('studio.login') }}" class="rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                        Admin Login
                    </a>
                @endif
            </div>
        </div>
    </header>

    {{-- Optional Session Gemini API Key Modal (never stored in repo) --}}
    <div id="ai-key-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-bold text-slate-900">Gemini API Key</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Set <code>GEMINI_API_KEY</code> in your server <code>.env</code>, or paste a free Gemini key here for your current browser session only. Keys are never committed to the repository.
                    </p>
                </div>
                <button type="button" onclick="document.getElementById('ai-key-modal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <form method="POST" action="{{ route('settings.ai-key') }}" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Session API Key</label>
                    <input
                        type="password"
                        name="gemini_api_key"
                        placeholder="AIza... (leave empty to clear session key)"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    >
                </div>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick="document.getElementById('ai-key-modal').classList.add('hidden')" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">
                        Cancel
                    </button>
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                        Save Session Key
                    </button>
                </div>
            </form>
        </div>
    </div>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="mb-6 flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">Please check the following:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
