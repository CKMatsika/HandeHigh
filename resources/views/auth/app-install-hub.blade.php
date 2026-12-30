<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1e3a8a">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="Hande High">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32x32.png') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
        @php
            $isParent = ($audience ?? 'parent') === 'parent';
            $schoolName = $school?->display_name ?: ($school?->name ?? 'Hande High School');
        @endphp
        <title>{{ $isParent ? 'Parent App' : 'Teacher App' }} - {{ $schoolName }}</title>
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
            <div class="rounded-2xl border border-slate-800 bg-slate-900/90 shadow-2xl px-6 py-8 space-y-6">
                <div class="flex flex-col items-center text-center">
                    <img src="{{ asset('icons/icon-192x192.png') }}" alt="{{ $schoolName }}" class="h-20 w-20 rounded-2xl object-contain bg-white p-1.5 shadow-lg">
                    <span class="mt-3 inline-flex items-center rounded-full border border-indigo-500/40 bg-indigo-500/15 px-3 py-0.5 text-[11px] font-semibold text-indigo-300">
                        {{ $isParent ? 'Parent & Guardian Mobile App' : 'Teacher Mobile & Desktop App' }}
                    </span>
                    <h1 class="mt-2 text-xl font-bold tracking-tight">{{ $schoolName }}</h1>
                    <p class="mt-1 text-xs text-slate-400">
                        @if($isParent)
                            View your child's fees, printable statements, invoices, and academic results right from your phone.
                        @else
                            Access your classes, timetables, schemes of work, and term report mark entry from any device.
                        @endif
                    </p>
                </div>

                {{-- Step 1: Install App on Home Screen --}}
                <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-4 space-y-3">
                    <div class="text-xs font-semibold text-slate-200">1. Install App Icon on Your Device</div>
                    <button type="button" id="hubInstallBtn" class="hidden w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span>Install Hande High App</span>
                    </button>
                    <p id="hubInstalledBadge" class="hidden text-xs font-medium text-emerald-400">
                        ✓ App is already installed on this device!
                    </p>
                    <div id="hubManualGuide" class="text-[11px] text-slate-400 space-y-1">
                        <p><strong class="text-slate-200">Android (Chrome):</strong> Tap the menu (<strong>⋮</strong>) → <strong>Install app</strong> or <strong>Add to Home screen</strong>.</p>
                        <p><strong class="text-slate-200">iPhone / iPad (Safari):</strong> Tap <strong>Share</strong> → <strong>Add to Home Screen</strong>.</p>
                    </div>
                </div>

                {{-- Step 2: Activate or Sign In --}}
                <div class="space-y-2.5">
                    <div class="text-xs font-semibold text-slate-200">
                        {{ $isParent ? '2. Activate or Sign In' : '2. Sign In with School Credentials' }}
                    </div>

                    @if($isParent)
                        <a href="{{ route('parent.activate') }}" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 transition">
                            First Time? Activate with Mobile Number →
                        </a>
                        <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-semibold text-slate-100 hover:bg-slate-700 transition">
                            Already Activated? Sign In
                        </a>
                        <p class="text-[11px] text-slate-400 text-center pt-1">
                            Note: Your mobile number must first be registered by the school office on your child's profile.
                        </p>
                    @else
                        <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 transition">
                            Teacher Sign In →
                        </a>
                        <p class="text-[11px] text-slate-400 text-center pt-1">
                            Use the school email and temporary password issued by administration. You will be prompted to choose your own personal password on first sign-in.
                        </p>
                    @endif
                </div>
            </div>
        </div>

        <script>
            (function() {
                if ('serviceWorker' in navigator) {
                    window.addEventListener('load', function() {
                        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function() {});
                    });
                }

                var deferredPrompt = null;
                var installBtn = document.getElementById('hubInstallBtn');
                var installedBadge = document.getElementById('hubInstalledBadge');
                var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

                if (isStandalone && installedBadge) {
                    installedBadge.classList.remove('hidden');
                }

                window.addEventListener('beforeinstallprompt', function(e) {
                    e.preventDefault();
                    deferredPrompt = e;
                    if (installBtn && !isStandalone) {
                        installBtn.classList.remove('hidden');
                        installBtn.classList.add('inline-flex');
                    }
                });

                if (installBtn) {
                    installBtn.addEventListener('click', function() {
                        if (!deferredPrompt) return;
                        deferredPrompt.prompt();
                        deferredPrompt.userChoice.then(function(choice) {
                            if (choice.outcome === 'accepted') {
                                installBtn.classList.add('hidden');
                                if (installedBadge) installedBadge.classList.remove('hidden');
                            }
                            deferredPrompt = null;
                        });
                    });
                }
            })();
        </script>
    </body>
</html>
