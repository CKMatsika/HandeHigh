<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1e3a8a">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32x32.png') }}">
        <title>Set Your New Password - {{ config('app.name', 'Hande High School ERP') }}</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
        @endif
        <link rel="stylesheet" href="{{ asset('css/erp-design-system.css') }}?v={{ @filemtime(public_path('css/erp-design-system.css')) }}">
        <script>
            (function() {
                try {
                    var raw = localStorage.getItem('handehigh_ui_prefs');
                    var p = raw ? JSON.parse(raw) : {};
                    var mode = p.mode || 'dark';
                    var resolvedTheme = mode === 'auto'
                        ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
                        : mode;
                    var html = document.documentElement;
                    html.setAttribute('data-theme', resolvedTheme);
                    html.setAttribute('data-accent', p.accent || 'teal');
                    html.setAttribute('data-font', p.font || 'sans');
                    html.setAttribute('data-size', p.size || 'standard');
                } catch (e) {}
            })();
        </script>
    </head>
    <body class="erp-login min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center py-8">
        <div class="relative w-full max-w-md mx-4">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/90 shadow-xl px-7 py-8">
                <div class="flex flex-col items-center text-center mb-6">
                    <img src="{{ asset('icons/icon-192x192.png') }}" alt="Hande High School" class="h-16 w-16 rounded-2xl object-contain bg-white p-1 shadow-lg">
                    <h1 class="mt-3 text-lg font-semibold tracking-tight">Create Your Personal Password</h1>
                    <p class="mt-1 text-xs text-slate-400">
                        Welcome, <strong>{{ $user->name }}</strong>. For your security, please replace your temporary admin-issued password before continuing.
                    </p>
                </div>

                @if ($errors->any())
                    <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
                        <ul class="list-disc ml-4 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('password.first-login.update') }}" class="space-y-4">
                    @csrf
                    <div class="space-y-1">
                        <label class="block text-xs font-medium text-slate-200" for="current_password">Temporary Password</label>
                        <input id="current_password" type="password" name="current_password" required autofocus
                               class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-medium text-slate-200" for="password">New Personal Password</label>
                        <input id="password" type="password" name="password" required minlength="8" placeholder="At least 8 characters"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-medium text-slate-200" for="password_confirmation">Confirm New Password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" placeholder="Re-enter your new password"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                    </div>

                    <button type="submit" class="inline-flex w-full items-center justify-center rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 transition">
                        Save New Password &amp; Continue
                    </button>
                </form>

                <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
                    @csrf
                    <button type="submit" class="text-xs text-slate-400 hover:underline">Sign out</button>
                </form>
            </div>
        </div>
    </body>
</html>
