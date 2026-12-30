<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1e3a8a">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Hande High">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32x32.png') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
        <title>Parent Activation - {{ config('app.name', 'Hande High School ERP') }}</title>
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
                    <h1 class="mt-3 text-lg font-semibold tracking-tight">Parent Portal Activation</h1>
                    <p class="mt-1 text-xs text-slate-400">
                        @if($verified)
                            Step 2 of 2: Create your password to access your child's portal.
                        @else
                            Step 1 of 2: Verify your registered mobile number &amp; child's surname.
                        @endif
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

                @if (! $verified)
                    <form method="POST" action="{{ route('parent.activate.verify') }}" class="space-y-4">
                        @csrf
                        <div class="space-y-1">
                            <label class="block text-xs font-medium text-slate-200" for="phone">Registered Mobile Number</label>
                            <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" placeholder="e.g. 077 123 4567" required autofocus
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100 placeholder-slate-500">
                            <p class="text-[11px] text-slate-400">Enter the mobile number registered by the school on your child's profile.</p>
                        </div>

                        <div class="space-y-1">
                            <label class="block text-xs font-medium text-slate-200" for="child_surname">Child's Surname</label>
                            <input id="child_surname" type="text" name="child_surname" value="{{ old('child_surname') }}" placeholder="e.g. Chiramba" required
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100 placeholder-slate-500">
                        </div>

                        <button type="submit" class="inline-flex w-full items-center justify-center rounded-lg bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-600 transition">
                            Verify &amp; Continue →
                        </button>
                    </form>
                @else
                    <div class="mb-4 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3.5 text-xs space-y-1">
                        <div class="font-semibold text-emerald-300">Verified: {{ $verified['display_name'] }}</div>
                        <div class="text-slate-300">Mobile: <span class="font-mono">{{ $verified['display_phone'] }}</span></div>
                        <div class="text-slate-300">Linked Child(ren): <strong>{{ implode(', ', $verified['children'] ?? []) }}</strong></div>
                    </div>

                    <form method="POST" action="{{ route('parent.activate.complete') }}" class="space-y-4">
                        @csrf
                        <div class="space-y-1">
                            <label class="block text-xs font-medium text-slate-200" for="password">Create Password</label>
                            <input id="password" type="password" name="password" required minlength="6" autofocus placeholder="At least 6 characters"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                        </div>

                        <div class="space-y-1">
                            <label class="block text-xs font-medium text-slate-200" for="password_confirmation">Confirm Password</label>
                            <input id="password_confirmation" type="password" name="password_confirmation" required minlength="6" placeholder="Re-enter your password"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                        </div>

                        <div class="space-y-1">
                            <label class="block text-xs font-medium text-slate-200" for="email">Email Address <span class="text-slate-400">(optional)</span></label>
                            <input id="email" type="email" name="email" value="{{ old('email', $verified['email'] ?? '') }}" placeholder="parent@example.com"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100">
                        </div>

                        <button type="submit" class="inline-flex w-full items-center justify-center rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 transition">
                            Create Account &amp; Open Parent Portal
                        </button>
                    </form>

                    <form method="POST" action="{{ route('parent.activate.reset') }}" class="mt-3 text-center">
                        @csrf
                        <button type="submit" class="text-[11px] text-slate-400 hover:underline">Not you? Use a different mobile number</button>
                    </form>
                @endif

                <div class="mt-5 pt-4 border-t border-slate-800 text-center">
                    <a href="{{ route('login') }}" class="text-xs font-medium text-sky-400 hover:underline">Already activated? Sign in here</a>
                </div>
            </div>
        </div>
    </body>
</html>
