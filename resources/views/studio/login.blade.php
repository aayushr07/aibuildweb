<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login — AI Builds My Website</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-50 p-4 text-slate-900 antialiased">
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-900 text-sm font-bold text-amber-400">
                AI
            </span>
            <div>
                <h1 class="text-lg font-bold text-slate-900">Admin Studio Login</h1>
                <p class="text-xs text-slate-500">AI Builds My Website</p>
            </div>
        </div>

        @if (session('status'))
            <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-900">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('studio.login.submit') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Admin Username</label>
                <input
                    type="text"
                    name="username"
                    value="{{ old('username', 'admin') }}"
                    required
                    autofocus
                    class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                >
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Password</label>
                <input
                    type="password"
                    name="password"
                    required
                    placeholder="Enter your STUDIO_PASSWORD"
                    class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:outline-none"
                >
            </div>

            <button type="submit" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">
                Sign In to Studio
            </button>
        </form>

        <p class="mt-5 text-center text-[11px] text-slate-500">
            Published business websites under <code>/site/&lt;slug&gt;</code> remain publicly accessible.
        </p>
    </div>
</body>
</html>
