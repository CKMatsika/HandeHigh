@php($user = auth()->user())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#1e3a8a">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="Hande High">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32x32.png') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
        <title>{{ config('app.name', 'Hande High School ERP') }}</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
            <script>
                tailwind.config = {
                    darkMode: 'class',
                    theme: {
                        extend: {
                            fontFamily: {
                                sans: ['system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif'],
                            },
                        },
                    },
                };
            </script>
        @endif
        @stack('styles')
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
    <body class="erp-app min-h-screen bg-slate-950 text-slate-100 antialiased">
        <div class="erp-shell min-h-screen flex bg-gradient-to-br from-slate-950 via-slate-900 to-slate-950">
            <div id="erpSidebarBackdrop" class="erp-sidebar-backdrop" onclick="closeMobileSidebar()" aria-hidden="true"></div>
            <aside id="erpSidebar" class="erp-sidebar hidden md:flex w-64 shrink-0 h-screen sticky top-0 flex-col border-r border-slate-800 bg-slate-950/80 backdrop-blur-xl">
                <div class="h-16 flex items-center justify-between px-6 border-b border-slate-800">
                    <span class="inline-flex items-center gap-2.5">
                        <img src="{{ asset('icons/icon-192x192.png') }}" alt="Hande High School" class="h-8 w-8 rounded-lg object-contain bg-white p-0.5 shadow-sm">
                        <span class="text-sm font-semibold tracking-tight">{{ $user?->school?->name ?? 'Hande High ERP' }}</span>
                    </span>
                    <button type="button" onclick="closeMobileSidebar()" aria-label="Close navigation menu" class="md:hidden inline-flex items-center justify-center h-9 w-9 rounded-lg border border-slate-700 bg-slate-900/90 text-slate-300 hover:text-white hover:bg-slate-800 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-sm">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                        <x-nav-icon name="dashboard" class="text-emerald-400" />
                        <span>Dashboard</span>
                    </a>
                    @if($user && ($user->hasAnyRole(['super-admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'accounts-clerk', 'bursar', 'procurement-officer', 'stores-person', 'stores-manager', 'accountant']) || $user->can('inventory.view')))
                        @can('dashboard.headmaster')
                            <a href="{{ route('admin.dashboard.headmaster') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.headmaster') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-blue-400" />
                                <span>Headmaster Dashboard</span>
                            </a>
                        @endcan
                        @can('dashboard.deputy-headmaster')
                            <a href="{{ route('admin.dashboard.deputy-headmaster') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.deputy-headmaster') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-green-400" />
                                <span>Deputy Headmaster Dashboard</span>
                            </a>
                        @endcan
                        @can('dashboard.accounts-clerk')
                            <a href="{{ route('admin.dashboard.accounts-clerk') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.accounts-clerk') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-yellow-400" />
                                <span>Accounts Clerk Dashboard</span>
                            </a>
                        @endcan
                        @can('dashboard.bursar')
                            <a href="{{ route('admin.dashboard.bursar') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.bursar') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-orange-400" />
                                <span>Bursar Dashboard</span>
                            </a>
                        @endcan
                        @can('dashboard.procurement-officer')
                            <a href="{{ route('admin.dashboard.procurement-officer') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.procurement-officer') ? 'bg-indigo-500 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-purple-400" />
                                <span>Procurement Officer Dashboard</span>
                            </a>
                        @endcan
                        @can('dashboard.stores-manager')
                            <a href="{{ route('admin.dashboard.stores-manager') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.stores-manager') ? 'bg-emerald-600 text-slate-50 font-medium' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-teal-400" />
                                <span>Stores Manager Dashboard</span>
                            </a>
                        @endcan
                    @endif

                    @if($user && ($user->can('inventory.view') || $user->hasAnyRole(['super-admin', 'school-admin', 'stores-person', 'stores-manager', 'bursar', 'headmaster', 'procurement-officer', 'accountant', 'teacher'])))
                        <!-- Inventory Management -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('inventory')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="box" class="text-emerald-400" />
                                    <span class="text-[10px] font-medium tracking-wider">INVENTORY MANAGEMENT</span>
                                </div>
                                <svg id="inventory-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="inventory-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.dashboard.stores-manager') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dashboard.stores-manager') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="dashboard" class="text-teal-400" />
                                    <span>Stores Dashboard</span>
                                </a>
                                <a href="{{ route('admin.inventory.items.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.items.*') || request()->routeIs('admin.inventory.index') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="package" class="text-emerald-400" />
                                    <span>Item Catalogue</span>
                                </a>
                                <a href="{{ route('admin.inventory.categories.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.categories.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="tag" class="text-lime-400" />
                                    <span>Categories</span>
                                </a>
                                <a href="{{ route('admin.inventory.warehouses.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.warehouses.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="warehouse" class="text-cyan-400" />
                                    <span>Warehouses & Storage</span>
                                </a>
                                <a href="{{ route('admin.inventory.stock-levels') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.stock-levels*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="layers" class="text-violet-400" />
                                    <span>Stock Levels & Reorder</span>
                                </a>
                                <a href="{{ route('admin.inventory.stock-requests.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.stock-requests.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard" class="text-amber-400" />
                                    <span>Stock Requests & Issues</span>
                                </a>
                                <a href="{{ route('admin.inventory.stock-takes.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.stock-takes.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-sky-400" />
                                    <span>Stock Takes & Audits</span>
                                </a>
                                <a href="{{ route('admin.inventory.returns.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.returns.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="rotate" class="text-rose-400" />
                                    <span>Goods Returns</span>
                                </a>
                            </div>
                        </div>
                    @endif

                    @if($user && ($user->can('procurement.view') || $user->hasAnyRole(['super-admin', 'school-admin', 'procurement-officer', 'bursar', 'stores-person', 'headmaster', 'accountant'])))
                        <!-- Procurement & Tenders -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('procurement')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="cart" class="text-pink-400" />
                                    <span class="text-[10px] font-medium tracking-wider">PROCUREMENT HUB</span>
                                </div>
                                <svg id="procurement-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="procurement-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.procurement.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.procurement.index') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="cart" class="text-pink-400" />
                                    <span>Procurement Hub</span>
                                </a>
                                <a href="{{ route('admin.procurement.rfq.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.procurement.rfq.*') || request()->routeIs('admin.procurement.quotations.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="file-search" class="text-indigo-400" />
                                    <span>RFQs & Tender Bids</span>
                                </a>
                                <a href="{{ route('admin.procurement.requisitions.create') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.procurement.requisitions.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard" class="text-amber-400" />
                                    <span>Requisitions</span>
                                </a>
                                <a href="{{ route('admin.dashboard.stores-manager') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.procurement.goods-received-vouchers.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="receipt" class="text-teal-400" />
                                    <span>Inward GRN Receipts</span>
                                </a>
                                <a href="{{ route('admin.inventory.returns.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.returns.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="rotate" class="text-rose-400" />
                                    <span>Supplier Returns (Debit Notes)</span>
                                </a>
                            </div>
                        </div>
                    @endif

                    @if($user && ($user->can('inventory.assets.view') || $user->hasAnyRole(['super-admin', 'school-admin', 'stores-person', 'stores-manager', 'bursar', 'accountant', 'headmaster'])))
                        <!-- Asset Management -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('assets')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="building" class="text-indigo-400" />
                                    <span class="text-[10px] font-medium tracking-wider">ASSET MANAGEMENT</span>
                                </div>
                                <svg id="assets-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="assets-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.inventory.fixed-assets.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.fixed-assets.index') || request()->routeIs('admin.inventory.fixed-assets.show') || request()->routeIs('admin.inventory.fixed-assets.create') || request()->routeIs('admin.inventory.fixed-assets.edit') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="building" class="text-indigo-400" />
                                    <span>Fixed Asset Register</span>
                                </a>
                                <a href="{{ route('admin.inventory.fixed-assets.depreciation') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.fixed-assets.depreciation*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-amber-400" />
                                    <span>Depreciation Schedules</span>
                                </a>
                                <a href="{{ route('admin.inventory.fixed-assets.maintenance') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.fixed-assets.maintenance*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="wrench" class="text-emerald-400" />
                                    <span>Maintenance & Repairs</span>
                                </a>
                                <a href="{{ route('admin.inventory.settings.edit') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.inventory.settings.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="scale" class="text-purple-400" />
                                    <span>Capitalization Policies</span>
                                </a>
                            </div>
                        </div>
                    @endif
                    @if($user && $user->hasRole(['super-admin','school-admin']))
                        <!-- Academic Management -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('academic')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="book-open" class="text-blue-400" />
                                    <span class="text-[10px] font-medium">ACADEMIC</span>
                                </div>
                                <svg id="academic-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="academic-menu" class="hidden space-y-1 pl-6">
                                @can('admissions.view')
                                    <a href="{{ route('admin.admissions.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.admissions.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="user-plus" class="text-amber-400" /><span>Admissions 2027</span>
                                    </a>
                                @endcan
                                @can('student-reconciliation.view')
                                    <a href="{{ route('admin.student-reconciliation.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.student-reconciliation.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="clipboard-check" class="text-amber-400" /><span>Student Reconciliation</span>
                                    </a>
                                @endcan
                                <a href="{{ route('admin.students.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.students.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-blue-400" />
                                    <span>Students</span>
                                </a>
                                <a href="{{ route('admin.guardians.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.guardians.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-amber-400" />
                                    <span>Parents &amp; Guardians</span>
                                </a>
                                <a href="{{ route('admin.enrollments.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.enrollments.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="user-plus" class="text-emerald-400" />
                                    <span>Enrollments</span>
                                </a>
                                <a href="{{ route('admin.classes.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.classes.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="school" class="text-violet-400" />
                                    <span>Classes</span>
                                </a>
                                <a href="{{ route('admin.subjects.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.subjects.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book" class="text-teal-400" />
                                    <span>Subjects</span>
                                </a>
                                <a href="{{ route('admin.curricula.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.curricula.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book-open" class="text-rose-400" />
                                    <span>Curricula</span>
                                </a>
                                <a href="{{ route('admin.timetables.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.timetables.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="calendar" class="text-pink-400" />
                                    <span>Timetable</span>
                                </a>
                                <a href="{{ route('admin.exams.performance-reports.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.exams.performance-reports.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-purple-400" />
                                    <span>End-of-Term Reports</span>
                                </a>
                                <a href="{{ route('admin.attendance.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.attendance.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-lime-400" />
                                    <span>Attendance</span>
                                </a>
                                <a href="{{ route('admin.hostels.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.hostels.*') || request()->routeIs('admin.dormitories.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="bed" class="text-amber-400" />
                                    <span>Hostels & Dormitories</span>
                                </a>
                                <a href="{{ route('admin.year-end.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.year-end.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="arrows" class="text-cyan-400" />
                                    <span>Year-End Processes</span>
                                </a>
                                <a href="{{ route('admin.app-access.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.app-access.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-emerald-400" />
                                    <span>Parent &amp; Teacher App (QR)</span>
                                </a>
                            </div>
                        </div>

                        <!-- Year-End Processes -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('yearend')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="arrows" class="text-cyan-400" />
                                    <span class="text-[10px] font-medium">YEAR-END PROCESSES</span>
                                </div>
                                <svg id="yearend-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="yearend-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.year-end.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.year-end.index') || request()->routeIs('admin.year-end.draft*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="arrows" class="text-cyan-400" />
                                    <span>Year-End Transition</span>
                                </a>
                                <a href="{{ route('admin.year-end.clearance.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.year-end.clearance*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="graduation" class="text-emerald-400" />
                                    <span>Graduation Clearance</span>
                                </a>
                            </div>
                        </div>

                        <!-- Hostel & Boarding Management -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('hostels')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="bed" class="text-amber-400" />
                                    <span class="text-[10px] font-medium">HOSTELS & BOARDING</span>
                                </div>
                                <svg id="hostels-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="hostels-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.hostels.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.hostels.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="bed" class="text-amber-400" />
                                    <span>Hostels</span>
                                </a>
                                <a href="{{ route('admin.dormitories.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.dormitories.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="bed" class="text-emerald-400" />
                                    <span>Dormitories & Beds</span>
                                </a>
                            </div>
                        </div>

                        <!-- Career Guidance -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('career')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="compass" class="text-teal-400" />
                                    <span class="text-[10px] font-medium">CAREER GUIDANCE</span>
                                </div>
                                <svg id="career-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="career-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.career-guidance.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.career-guidance.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-emerald-400" />
                                    <span>Assessments</span>
                                </a>
                                <a href="{{ route('admin.career-guidance.paths') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.career-guidance.paths*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="route" class="text-indigo-400" />
                                    <span>Career Paths</span>
                                </a>
                                <a href="{{ route('admin.career-guidance.interests') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.career-guidance.interests*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="star" class="text-amber-400" />
                                    <span>Student Interests</span>
                                </a>
                            </div>
                        </div>

                        <!-- HR Management -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('hr')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="briefcase" class="text-purple-400" />
                                    <span class="text-[10px] font-medium">HR MANAGEMENT</span>
                                </div>
                                <svg id="hr-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="hr-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.employees.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.employees.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="user" class="text-blue-400" />
                                    <span>Employees</span>
                                </a>
                                <a href="{{ route('admin.teachers.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.teachers.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="user" class="text-purple-400" />
                                    <span>Teachers</span>
                                </a>
                                <a href="{{ route('admin.departments.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.departments.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="building" class="text-amber-400" />
                                    <span>Departments</span>
                                </a>
                                <a href="{{ route('admin.leaves.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.leaves.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="calendar" class="text-rose-400" />
                                    <span>Leave Management</span>
                                </a>
                                <a href="{{ route('admin.payrolls.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.payrolls.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="cash" class="text-emerald-400" />
                                    <span>Payroll</span>
                                </a>
                                <a href="{{ route('admin.loans.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.loans.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="wallet" class="text-cyan-400" />
                                    <span>Loans</span>
                                </a>
                            </div>
                        </div>

                        @if(auth()->user()->can('kiosk.backoffice.view') || auth()->user()->can('kiosk.cashier.access'))
                        <div class="space-y-1">
                            <button onclick="toggleMenu('kiosk')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2"><x-nav-icon name="cart" class="text-amber-400" /><span class="text-[10px] font-medium">KIOSK & CANTEEN</span></div>
                                <svg id="kiosk-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            </button>
                            <div id="kiosk-menu" class="hidden space-y-1 pl-6">
                                @can('kiosk.cashier.access')<a href="{{ route('admin.kiosk.cashier') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.kiosk.cashier','admin.kiosk.tills.*','admin.kiosk.z-reading') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}"><x-nav-icon name="cash" class="text-emerald-400" /><span>Cashier Shift</span></a>@endcan
                                @can('kiosk.backoffice.view')<a href="{{ route('admin.kiosk.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.kiosk.index') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}"><x-nav-icon name="chart" class="text-indigo-400" /><span>Back Office</span></a>@endcan
                                @can('kiosk.products.view')<a href="{{ route('admin.kiosk.products') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.kiosk.products*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}"><x-nav-icon name="package" class="text-cyan-400" /><span>Products & Stock</span></a>@endcan
                                @can('kiosk.stock.view')<a href="{{ route('admin.kiosk.stock-movements') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.kiosk.stock-movements') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}"><x-nav-icon name="layers" class="text-cyan-300" /><span>Stock Movement Ledger</span></a>@endcan
                                @can('kiosk.stock-takes.view')<a href="{{ route('admin.kiosk.stock-takes.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.kiosk.stock-takes.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}"><x-nav-icon name="clipboard" class="text-amber-300" /><span>Stock Takes</span></a>@endcan
                            </div>
                        </div>
                        @endif

                        <!-- Finance & Accounting -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('finance')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="cash" class="text-green-400" />
                                    <span class="text-[10px] font-medium">FINANCE & ACCOUNTING</span>
                                </div>
                                <svg id="finance-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="finance-menu" class="hidden space-y-1 pl-6">
                                @if(auth()->user()->hasAnyRole(['super-admin','school-admin','headmaster','deputy-headmaster','bursar','accountant']))
                                    <a href="{{ route('admin.funding.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 text-slate-300"><x-nav-icon name="graduation" class="text-indigo-400" /><span>Scholarships, Sponsors & BEAM</span></a>
                                @endif
                                <a href="{{ route('admin.fees.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.fees.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="receipt" class="text-amber-400" />
                                    <span>Fee Structure</span>
                                </a>
                                <a href="{{ route('admin.invoices.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ (request()->routeIs('admin.invoices.*') || request()->routeIs('admin.payments.*')) ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="file" class="text-sky-400" />
                                    <span>Invoices & Payments</span>
                                </a>
                                <a href="{{ route('admin.finance.health-check') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.finance.health-check*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="check" class="text-emerald-400" />
                                    <span>Finance Health Check</span>
                                </a>
                                <a href="{{ route('admin.credit-notes.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.credit-notes.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="receipt" class="text-red-400" />
                                    <span>Credit Notes</span>
                                </a>
                                <a href="{{ route('admin.receipts.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.receipts.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="receipt" class="text-emerald-400" />
                                    <span>Receipts</span>
                                </a>
                                <a href="{{ route('admin.accounts.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.accounts.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book" class="text-lime-400" />
                                    <span>Chart of Accounts</span>
                                </a>
                                <a href="{{ route('admin.account-mappings.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.account-mappings.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="arrows" class="text-violet-400" />
                                    <span>Account Mappings</span>
                                </a>
                                <a href="{{ route('admin.accounting-periods.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.accounting-periods.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="calendar" class="text-yellow-400" />
                                    <span>Accounting Periods</span>
                                </a>
                                <a href="{{ route('admin.journals.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.journals.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book-open" class="text-cyan-400" />
                                    <span>Journal Entries</span>
                                </a>
                                <a href="{{ route('admin.bank-accounts.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.bank-accounts.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="bank" class="text-blue-400" />
                                    <span>Bank Accounts</span>
                                </a>
                                <a href="{{ route('admin.cashbook.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.cashbook.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="wallet" class="text-emerald-400" />
                                    <span>Cash Book</span>
                                </a>
                                <a href="{{ route('admin.bank-reconciliations.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.bank-reconciliations.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="scale" class="text-orange-400" />
                                    <span>Bank Reconciliation</span>
                                </a>
                                <a href="{{ route('admin.interbank-transfers.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.interbank-transfers.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="arrows" class="text-rose-400" />
                                    <span>Interbank Transfers</span>
                                </a>
                                <a href="{{ route('admin.cash-transfers.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.cash-transfers.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="arrows" class="text-purple-400" />
                                    <span>Cash Transfers</span>
                                </a>
                                <a href="{{ route('admin.customers.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.customers.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-teal-400" />
                                    <span>Customers</span>
                                </a>
                                <a href="{{ route('admin.vendors.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.vendors.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="building" class="text-sky-400" />
                                    <span>Vendors</span>
                                </a>
                                <a href="{{ route('admin.budgets.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.budgets.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-pink-400" />
                                    <span>Budgets</span>
                                </a>
                                <a href="{{ route('admin.projects.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.projects.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="briefcase" class="text-indigo-400" />
                                    <span>School Projects & ERP</span>
                                </a>
                                <a href="{{ route('admin.ai-finance.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.ai-finance.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="sparkles" class="text-violet-400" />
                                    <span>AI Finance Advisor</span>
                                </a>
                            </div>
                        </div>

                        <!-- Communication -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('communication')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="message" class="text-purple-400" />
                                    <span class="text-[10px] font-medium">COMMUNICATION</span>
                                    <span id="sidebarUnreadBadge" class="hidden ml-1 inline-flex items-center justify-center rounded-full bg-red-500 min-w-[16px] h-4 px-1 text-[9px] font-bold text-white">0</span>
                                </div>
                                <svg id="communication-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="communication-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.communication.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.communication.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="message" class="text-indigo-400" />
                                    <span>Chat</span>
                                </a>
                                <a href="{{ route('admin.communication.sms') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.communication.sms') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="message" class="text-green-400" />
                                    <span>SMS</span>
                                </a>
                                <a href="{{ route('admin.communication.email') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.communication.email') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="mail" class="text-blue-400" />
                                    <span>Email</span>
                                </a>
                            </div>
                        </div>

                        <!-- School Development Association (SDA) -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('sda')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="school" class="text-indigo-400" />
                                    <span class="text-[10px] font-medium">SCHOOL DEVELOPMENT</span>
                                </div>
                                <svg id="sda-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="sda-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.sda.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="dashboard" class="text-indigo-400" />
                                    <span>Dashboard</span>
                                </a>
                                <a href="{{ route('admin.sda.committees.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.committees.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-green-400" />
                                    <span>Committees</span>
                                </a>
                                <a href="{{ route('admin.sda.roles.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.roles.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="shield" class="text-blue-400" />
                                    <span>Roles</span>
                                </a>
                                <a href="{{ route('admin.sda.meetings.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.meetings.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="calendar" class="text-purple-400" />
                                    <span>Meetings</span>
                                </a>
                                <a href="{{ route('admin.sda.minutes.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.minutes.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="file" class="text-yellow-400" />
                                    <span>Minutes</span>
                                </a>
                                <a href="{{ route('admin.sda.resolutions.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.resolutions.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="check-circle" class="text-orange-400" />
                                    <span>Resolutions</span>
                                </a>
                                <a href="{{ route('admin.sda.reports.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.reports.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-red-400" />
                                    <span>Reports</span>
                                </a>
                                <a href="{{ route('admin.sda.tasks.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.sda.tasks.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-teal-400" />
                                    <span>Tasks</span>
                                </a>
                            </div>
                        </div>

                        <!-- Reports -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('reports')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="chart" class="text-orange-400" />
                                    <span class="text-[10px] font-medium">REPORTS</span>
                                </div>
                                <svg id="reports-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="reports-menu" class="hidden space-y-1 pl-6">
                                <!-- Academic & Operations Intelligence -->
                                <div class="text-xs text-slate-500 font-medium px-3 py-1">ACADEMIC & OPERATIONS</div>
                                <a href="{{ route('admin.reports.academic-dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.academic-dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="dashboard" class="text-violet-400" />
                                    <span>Academic Dashboard</span>
                                </a>
                                <a href="{{ route('admin.reports.enrollment-summary') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.enrollment-summary') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="user-plus" class="text-indigo-400" />
                                    <span>Enrollment Summary</span>
                                </a>
                                <a href="{{ route('admin.reports.enrollment-by-class') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.enrollment-by-class') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="user-plus" class="text-sky-400" />
                                    <span>Enrollment by Class</span>
                                </a>
                                <a href="{{ route('admin.reports.student-register') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.student-register') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-blue-400" />
                                    <span>Student Master Register</span>
                                </a>
                                <a href="{{ route('admin.reports.class-category-register') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.class-category-register') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="users" class="text-cyan-400" />
                                    <span>Class &amp; Category Register</span>
                                </a>
                                <a href="{{ route('admin.reports.duplicate-records') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.duplicate-records*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-amber-400" />
                                    <span>Duplicate Records Audit</span>
                                </a>
                                <a href="{{ route('admin.reports.academic-performance') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.academic-performance') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-emerald-400" />
                                    <span>Performance Summary</span>
                                </a>
                                <a href="{{ route('admin.reports.subject-performance') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.subject-performance') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-teal-400" />
                                    <span>Subject Performance</span>
                                </a>
                                <a href="{{ route('admin.reports.exam-results') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.exam-results') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-amber-400" />
                                    <span>Exam Results Register</span>
                                </a>
                                <a href="{{ route('admin.reports.attendance-summary') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.attendance-summary') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-green-400" />
                                    <span>Attendance Summary</span>
                                </a>
                                <a href="{{ route('admin.reports.attendance-register') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.attendance-register') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard-check" class="text-lime-400" />
                                    <span>Attendance Register</span>
                                </a>

                                <!-- Core Financial & Debtors Reports -->
                                <div class="text-xs text-slate-500 font-medium px-3 py-1 mt-2">FINANCE INTELLIGENCE</div>
                                <a href="{{ route('admin.reports.finance-dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.finance-dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-blue-400" />
                                    <span>Finance Overview</span>
                                </a>
                                <a href="{{ route('admin.reports.debtors-aging') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.debtors-aging') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clock" class="text-red-400" />
                                    <span>Debtors Aging Matrix</span>
                                </a>
                                <a href="{{ route('admin.reports.outstanding-fees') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.outstanding-fees') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="cash" class="text-amber-400" />
                                    <span>Outstanding Fees</span>
                                </a>
                                <a href="{{ route('admin.reports.student-invoice-reconciliation') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.student-invoice-reconciliation*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="scale" class="text-sky-400" />
                                    <span>Invoice Register &amp; Reconciliation</span>
                                </a>
                                <a href="{{ route('admin.reports.fee-collections') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.fee-collections') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="receipt" class="text-emerald-400" />
                                    <span>Fee Collections Register</span>
                                </a>
                                <a href="{{ route('admin.reports.collection-summary') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.collection-summary') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-teal-400" />
                                    <span>Collection Summary & Trends</span>
                                </a>
                                <a href="{{ route('admin.reports.student-statement') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.student-statement') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="file" class="text-indigo-400" />
                                    <span>Student Account Statements</span>
                                </a>
                                <a href="{{ route('admin.reports.cashbook-summary') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.cashbook-summary') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="wallet" class="text-cyan-400" />
                                    <span>Cashbook & Bank Summary</span>
                                </a>
                                <a href="{{ route('admin.reports.daily-banking-handover') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.daily-banking-handover*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="bank" class="text-emerald-400" />
                                    <span>Daily Cash Banking Handover</span>
                                </a>

                                <!-- Accounting Statements -->
                                <div class="text-xs text-slate-500 font-medium px-3 py-1 mt-2">ACCOUNTING STATEMENTS</div>
                                <a href="{{ route('admin.reports.trial-balance') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.trial-balance') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="scale" class="text-amber-400" />
                                    <span>Trial Balance</span>
                                </a>
                                <a href="{{ route('admin.reports.income-statement') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.income-statement') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-emerald-400" />
                                    <span>Income Statement (P&L)</span>
                                </a>
                                <a href="{{ route('admin.reports.profit-and-loss') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.profit-and-loss') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-teal-400" />
                                    <span>Project &amp; Cost Center P&amp;L</span>
                                </a>
                                <a href="{{ route('admin.reports.balance-sheet') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.balance-sheet') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">

                                    <x-nav-icon name="scale" class="text-blue-400" />
                                    <span>Balance Sheet</span>
                                </a>
                                <a href="{{ route('admin.reports.budget-vs-actual') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.budget-vs-actual') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-orange-400" />
                                    <span>Budget vs Actual</span>
                                </a>
                                <a href="{{ route('admin.reports.debtor-creditor') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.reports.debtor-creditor') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book" class="text-purple-400" />
                                    <span>Debtor / Creditor Ledger</span>
                                </a>
                            </div>
                        </div>

                        <!-- System Administration -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('system')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="settings" class="text-indigo-400" />
                                    <span class="text-[10px] font-medium">SYSTEM</span>
                                </div>
                                <svg id="system-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="system-menu" class="hidden space-y-1 pl-6">
                                <a href="{{ route('admin.school.profile') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.school.profile') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="school" class="text-emerald-400" />
                                    <span>School Profile & Branding</span>
                                </a>
                                @if($user && $user->hasRole('super-admin'))
                                    <a href="{{ route('admin.schools.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.schools.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="building" class="text-indigo-400" />
                                        <span>Schools (Provisioning)</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                        

                        
                        @if($user && $user->hasRole('super-admin'))
                            <!-- Portal Testing -->
                            <div class="space-y-1">
                                <button onclick="toggleMenu('portals')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                    <div class="flex items-center gap-2">
                                        <x-nav-icon name="portal" class="text-purple-400" />
                                        <span class="text-[10px] font-medium">PORTAL TESTING</span>
                                    </div>
                                    <svg id="portals-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                                <div id="portals-menu" class="hidden space-y-1 pl-6">
                                    <a href="{{ route('teacher.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('teacher.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="user" class="text-purple-400" />
                                        <span>Teacher Portal</span>
                                    </a>
                                    <a href="{{ route('student.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('student.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="user" class="text-cyan-400" />
                                        <span>Student Portal</span>
                                    </a>
                                    <a href="{{ route('student.flash-cards.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('student.flash-cards.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="book" class="text-amber-400" />
                                        <span>Student Flash Cards</span>
                                    </a>
                                    <a href="{{ route('parent.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('parent.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="users" class="text-orange-400" />
                                        <span>Parent Portal</span>
                                    </a>
                                    <a href="{{ route('librarian.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('librarian.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="book-open" class="text-pink-400" />
                                        <span>Librarian Portal</span>
                                    </a>
                                    
                                    <!-- SDA Portal Testing -->
                                    <div class="text-xs text-slate-500 font-medium px-3 py-1 mt-2">SDA PORTALS</div>
                                    <a href="{{ route('sda.chairman.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('sda.chairman.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="dashboard" class="text-emerald-400" />
                                        <span>SDA Chairman Dashboard</span>
                                    </a>
                                    <a href="{{ route('sda.secretary.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('sda.secretary.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="dashboard" class="text-blue-400" />
                                        <span>SDA Secretary Dashboard</span>
                                    </a>
                                    <a href="{{ route('sda.finance.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('sda.finance.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="dashboard" class="text-green-400" />
                                        <span>SDA Finance Dashboard</span>
                                    </a>
                                    <a href="{{ route('sda.procurement.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('sda.procurement.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="dashboard" class="text-yellow-400" />
                                        <span>SDA Procurement Dashboard</span>
                                    </a>
                                    <a href="{{ route('sda.member.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('sda.member.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="dashboard" class="text-purple-400" />
                                        <span>SDA Member Dashboard</span>
                                    </a>
                                </div>
                            </div>
                        @endif
                    @endif

                    @if($user && $user->hasRole('parent') && ! $user->hasAnyRole(['super-admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'bursar', 'accountant', 'accounts-clerk', 'procurement-officer', 'teacher']))
                        <!-- Clean Parent-Only Portal Menu -->
                        <div class="space-y-1">
                            <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Parent Portal</div>
                            <a href="{{ route('parent.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('parent.dashboard') || request()->routeIs('parent.students.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-emerald-400" />
                                <span>My Children &amp; Fees</span>
                            </a>
                            <a href="{{ route('parent.profile') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('parent.profile') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="users" class="text-sky-400" />
                                <span>My Profile</span>
                            </a>
                        </div>
                    @endif

                    @if($user && $user->hasRole(['teacher', 'super-admin']))
                        <!-- Teacher Portal -->
                        <div class="space-y-1">
                            <a href="{{ route('teacher.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('teacher.dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <x-nav-icon name="dashboard" class="text-violet-400" />
                                <span>Teacher Dashboard</span>
                            </a>
                            <button onclick="toggleMenu('teacher-portal')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition text-slate-300">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="book-open" class="text-violet-400" />
                                    <span class="text-[10px] font-medium">TEACHING</span>
                                </div>
                                <svg id="teacher-portal-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="teacher-portal-menu" class="{{ request()->routeIs('teacher.*') ? '' : 'hidden' }} space-y-1 pl-6">
                                <a href="{{ route('teacher.schemes-of-work.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('teacher.schemes-of-work.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book" class="text-cyan-400" />
                                    <span>Schemes of Work</span>
                                </a>
                                <a href="{{ route('teacher.timetable.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('teacher.timetable.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="calendar" class="text-pink-400" />
                                    <span>My Timetable</span>
                                </a>
                                <a href="{{ route('teacher.flash-cards.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('teacher.flash-cards.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="book" class="text-amber-400" />
                                    <span>Flash Cards</span>
                                </a>
                                <a href="{{ route('admin.exams.performance-reports.my-subjects') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('admin.exams.performance-reports.my-subjects') || request()->routeIs('admin.exams.performance-reports.teacher-entry') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="chart" class="text-purple-400" />
                                    <span>End-of-Term Reports</span>
                                </a>
                                @if($user->hasRole('ict-coordinator'))
                                    <a href="{{ route('ict.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="browser" class="text-cyan-400" />
                                        <span>ICT Coordinator Desk</span>
                                    </a>
                                @endif
                                <a href="{{ route('ict.tickets.create') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.tickets.create') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="headset" class="text-teal-400" />
                                    <span>Request ICT Support</span>
                                </a>
                            </div>
                        </div>
                    @endif

                    @if($user && ($user->hasRole(['ict-coordinator', 'super-admin', 'school-admin']) || $user->hasRole('teacher')))
                        <!-- ICT Coordination & Helpdesk -->
                        <div class="space-y-1">
                            <button onclick="toggleMenu('ict')" class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                <div class="flex items-center gap-2">
                                    <x-nav-icon name="headset" class="text-cyan-400" />
                                    <span class="text-[10px] font-medium">ICT & HELPDESK</span>
                                </div>
                                <svg id="ict-arrow" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="ict-menu" class="{{ request()->routeIs('ict.*') ? '' : 'hidden' }} space-y-1 pl-6">
                                @if($user->hasAnyRole(['ict-coordinator', 'super-admin', 'school-admin']))
                                    <a href="{{ route('ict.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.dashboard') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="browser" class="text-cyan-400" />
                                        <span>Coordinator Desk</span>
                                    </a>
                                    <a href="{{ route('ict.tickets.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.tickets.index') || request()->routeIs('ict.tickets.show') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="inbox" class="text-amber-400" />
                                        <span>Support Queue</span>
                                    </a>
                                    <a href="{{ route('ict.devices.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.devices.*') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                        <x-nav-icon name="flask" class="text-emerald-400" />
                                        <span>Lab Readiness</span>
                                    </a>
                                @endif
                                <a href="{{ route('ict.tickets.create') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.tickets.create') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="headset" class="text-purple-400" />
                                    <span>Request Support</span>
                                </a>
                                <a href="{{ route('ict.tickets.my-tickets') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/80 transition {{ request()->routeIs('ict.tickets.my-tickets') ? 'bg-slate-800/80 text-slate-50' : 'text-slate-300' }}">
                                    <x-nav-icon name="clipboard" class="text-blue-400" />
                                    <span>My Requests</span>
                                </a>
                            </div>
                        </div>
                    @endif
                </nav>
                @if($user)
                    <div class="border-t border-slate-800 px-4 py-4 text-xs text-slate-400 space-y-1">
                        <div class="font-medium text-slate-100">{{ $user->name }}</div>
                        <div>{{ $user->school?->name ?? 'No school linked' }}</div>
                    </div>
                @endif
            </aside>

            <div class="flex-1 flex flex-col min-w-0 min-h-screen">
                <header class="erp-topbar h-16 border-b border-slate-800 flex items-center justify-between gap-3 px-4 lg:px-8 bg-slate-950/70 backdrop-blur-xl">
                    <div class="flex items-center gap-3 min-w-0">
                        <button type="button" id="erpMobileMenuBtn" onclick="toggleMobileSidebar()" aria-label="Open navigation menu" aria-controls="erpSidebar" aria-expanded="false" class="md:hidden inline-flex items-center justify-center h-10 w-10 shrink-0 rounded-lg border border-slate-700 bg-slate-900/90 text-slate-100 hover:bg-slate-800 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                            </svg>
                        </button>
                        <div class="flex flex-col min-w-0">
                            <span class="text-[10px] sm:text-xs uppercase tracking-[0.2em] text-slate-500 truncate">Control Center</span>
                            <span class="text-sm font-semibold text-slate-50 truncate">{{ $user?->school?->name ?? 'Multi-School ERP' }}</span>
                        </div>
                    </div>
                    @if($user)
                        <div class="flex items-center gap-2 sm:gap-3">
                            @if($user->hasAnyRole(['super-admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'bursar', 'accountant', 'accounts-clerk', 'procurement-officer']))
                                <button type="button" id="erpQuickSearchBtn" class="inline-flex items-center gap-2 rounded-full border border-slate-700 bg-slate-900/80 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition" title="Quick Search Students, Invoices, Receipts & Pages (Ctrl+K)">
                                    <svg class="w-3.5 h-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                    <span class="hidden md:inline">Quick Search…</span>
                                    <kbd class="hidden lg:inline-block rounded border border-slate-600 px-1.5 py-0.5 text-[10px] font-mono text-slate-400">Ctrl K</kbd>
                                </button>
                            @endif
                            <button type="button" id="erpAiGuideToggleBtn" class="inline-flex items-center gap-1.5 rounded-full border border-indigo-500/50 bg-indigo-600/20 px-3 py-1.5 text-xs font-semibold text-indigo-200 hover:bg-indigo-600/35 transition" title="Open AI Guiding Tour for this page">
                                <span aria-hidden="true">✨</span>
                                <span class="hidden sm:inline">Guide</span>
                            </button>
                            <div class="relative" id="erpNotifWrap">
                                <button type="button" id="erpNotifBtn" class="relative inline-flex items-center justify-center rounded-full border border-slate-700 bg-slate-900/80 px-2.5 py-1.5 text-xs font-medium text-slate-100 hover:bg-slate-800 transition" title="Live Notifications & Approval Updates">
                                    <span aria-hidden="true">🔔</span>
                                    <span id="erpNotifBadge" class="hidden absolute -top-1 -right-1 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white">0</span>
                                </button>
                                <div id="erpNotifDropdown" class="hidden absolute right-0 mt-2 w-80 max-w-[90vw] rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl overflow-hidden" style="z-index: 70;">
                                    <div class="flex items-center justify-between border-b border-slate-800 px-3.5 py-2.5 text-xs">
                                        <span class="font-bold text-slate-100">Notifications</span>
                                        <button type="button" id="erpNotifMarkAllBtn" class="text-[11px] font-semibold text-indigo-300 hover:underline">Mark all read</button>
                                    </div>
                                    <div id="erpNotifList" class="max-h-80 overflow-y-auto divide-y divide-slate-800 text-xs">
                                        <div class="p-4 text-center text-slate-400">Checking updates…</div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" id="erpThemeQuickToggle" class="inline-flex items-center gap-1.5 rounded-full border border-slate-700 bg-slate-900/80 px-2.5 py-1.5 text-xs font-medium text-slate-100 hover:bg-slate-800 transition" title="Switch between Daylight (Light) and Dark mode">
                                <span id="erpThemeQuickIcon" aria-hidden="true">☀️</span>
                                <span id="erpThemeQuickLabel" class="hidden sm:inline">Daylight</span>
                            </button>
                            <button type="button" id="erpDisplayPrefsBtn" class="inline-flex items-center gap-1 rounded-full border border-slate-700 bg-slate-900/80 px-2.5 py-1.5 text-xs font-semibold text-slate-100 hover:bg-slate-800 transition" title="Display, Theme, Color & Font Preferences">
                                <span>Aa</span>
                            </button>
                            <button type="button" id="pwaInstallBtn" class="hidden items-center gap-1.5 rounded-full border border-indigo-500/60 bg-indigo-600/20 px-3 py-1.5 text-xs font-medium text-indigo-200 hover:bg-indigo-600/40 transition" title="Install Hande High School App icon on this device">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                <span>Install App</span>
                            </button>
                            <div class="hidden sm:flex flex-col text-right text-xs text-slate-400">
                                <span class="text-slate-100 text-sm font-medium">{{ $user->name }}</span>
                                <span>{{ $user->email }}</span>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center rounded-full border border-slate-700 bg-slate-900/80 px-4 py-1.5 text-xs font-medium text-slate-100 hover:bg-slate-800 transition">
                                    Logout
                                </button>
                            </form>
                        </div>
                    @endif
                </header>

                <main class="erp-main flex-1 overflow-y-auto">
                    <div class="erp-content max-w-6xl mx-auto py-8 px-4 lg:px-8 space-y-4">
                        @if (session('status'))
                            <div class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200 flex items-center justify-between">
                                <span>{{ session('status') }}</span>
                            </div>
                        @endif

                        @if (session('success'))
                            <div class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200 flex items-center gap-2">
                                <svg class="w-5 h-5 text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                <span>{{ session('success') }}</span>
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200 flex items-center gap-2">
                                <svg class="w-5 h-5 text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>{{ session('error') }}</span>
                            </div>
                        @endif

                        @if (session('warning'))
                            <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-200 flex items-center gap-2">
                                <svg class="w-5 h-5 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                <span>{{ session('warning') }}</span>
                            </div>
                        @endif

                        @if (isset($errors) && $errors->any())
                            <div class="rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">
                                <div class="font-semibold flex items-center gap-2 mb-1 text-rose-300">
                                    <svg class="w-5 h-5 text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <span>Please correct the errors below:</span>
                                </div>
                                <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-300 pl-2">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if($user && $user->can('procurement.approve') && ! request()->routeIs('admin.procurement.*'))
                            @php($pendingProcSchoolId = $user->school_id ?: ($user->hasRole('super-admin') ? \App\Models\School::query()->value('id') : null))
                            @php($pendingProcVer = $pendingProcSchoolId ? (int) \Illuminate\Support\Facades\Cache::get('procurement_pending_ver:' . $pendingProcSchoolId, 1) : 0)
                            @php($pendingProcApprovals = $pendingProcSchoolId ? \Illuminate\Support\Facades\Cache::remember("procurement_pending_count:{$pendingProcSchoolId}:{$user->id}:{$pendingProcVer}", 60, fn () => \App\Models\ProcurementRequisition::where('school_id', $pendingProcSchoolId)->where('status', 'submitted')->where('requested_by', '!=', $user->id)->count()) : 0)
                            @if($pendingProcApprovals > 0)
                                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-950/35 px-4 py-2.5 text-xs text-amber-200">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-amber-500 text-[11px] font-bold text-slate-950">{{ $pendingProcApprovals }}</span>
                                        <span><strong>{{ $pendingProcApprovals }}</strong> procurement requisition{{ $pendingProcApprovals === 1 ? '' : 's' }} awaiting your authorization.</span>
                                    </div>
                                    <a href="{{ route('admin.procurement.index', ['status' => 'submitted']) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-amber-400 transition">
                                        Review &amp; Approve →
                                    </a>
                                </div>
                            @endif
                        @endif

                        @yield('content')
                    </div>
                </main>
            </div>
        </div>

        <!-- Footer Copyright -->
        <footer class="erp-footer bg-slate-900 border-t border-slate-800 py-4">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center">
                    <p class="text-slate-400 text-sm">
                        © 2025 Betterlink Systems - All Rights Reserved
                    </p>
                </div>
            </div>
        </footer>

        @stack('scripts')

        <script>
            function toggleMenu(menuId) {
                const menu = document.getElementById(menuId + '-menu');
                const arrow = document.getElementById(menuId + '-arrow');
                
                if (menu.classList.contains('hidden')) {
                    // Close all other menus first
                    document.querySelectorAll('[id$="-menu"]').forEach(m => {
                        if (m.id !== menuId + '-menu') {
                            m.classList.add('hidden');
                        }
                    });
                    document.querySelectorAll('[id$="-arrow"]').forEach(a => {
                        if (a.id !== menuId + '-arrow') {
                            a.classList.remove('rotate-180');
                        }
                    });
                    
                    // Open this menu
                    menu.classList.remove('hidden');
                    arrow.classList.add('rotate-180');
                } else {
                    // Close this menu
                    menu.classList.add('hidden');
                    arrow.classList.remove('rotate-180');
                }
            }

            // Auto-open menu based on current route
            document.addEventListener('DOMContentLoaded', function() {
                const currentRoute = window.location.pathname;
                
                // Check which menu should be open based on current route
                if (currentRoute.includes('/enrollments') || currentRoute.includes('/classes') || 
                    currentRoute.includes('/subjects') || currentRoute.includes('/curricula') || 
                    currentRoute.includes('/timetables') || 
                    currentRoute.includes('/attendance') ||
                    currentRoute.includes('/students')) {
                    toggleMenu('academic');
                } else if (currentRoute.includes('/hostels') || currentRoute.includes('/dormitories')) {
                    toggleMenu('hostels');
                } else if (currentRoute.includes('/year-end')) {
                    toggleMenu('yearend');
                } else if (currentRoute.includes('/career-guidance')) {
                    toggleMenu('career');
                } else if (currentRoute.includes('/employees') || currentRoute.includes('/departments') || 
                    currentRoute.includes('/leaves') || currentRoute.includes('/payroll') || 
                    currentRoute.includes('/loans') || currentRoute.includes('/teachers')) {
                    toggleMenu('hr');
                } else if (currentRoute.includes('/fixed-assets') || currentRoute.includes('/inventory/settings')) {
                    toggleMenu('assets');
                } else if (currentRoute.includes('/procurement')) {
                    toggleMenu('procurement');
                } else if (currentRoute.includes('/inventory') || currentRoute.includes('/dashboard/stores-manager')) {
                    toggleMenu('inventory');
                } else if (currentRoute.includes('/fees') || currentRoute.includes('/invoices') || 
                       currentRoute.includes('/receipts') || currentRoute.includes('/customers') || 
                       currentRoute.includes('/vendors') || currentRoute.includes('/budgets') ||
                       currentRoute.includes('/accounts') || currentRoute.includes('/journals') || 
                       currentRoute.includes('/bank-reconciliations') || currentRoute.includes('/interbank-transfers') ||
                       currentRoute.includes('/bank-accounts') || currentRoute.includes('/cashbook') ||
                       currentRoute.includes('/credit-notes') || currentRoute.includes('/ai-finance')) {
                    toggleMenu('finance');
                } else if (currentRoute.includes('/admin/kiosk')) {
                    toggleMenu('kiosk');
                } else if (currentRoute.includes('/communication')) {
                    toggleMenu('communication');
                } else if (currentRoute.includes('/dashboard/headmaster') || currentRoute.includes('/dashboard/deputy-headmaster') || 
                      currentRoute.includes('/dashboard/accounts-clerk') || currentRoute.includes('/dashboard/bursar') || 
                      currentRoute.includes('/dashboard/procurement-officer')) {
                    toggleMenu('portals');
                } else if (currentRoute.includes('/reports')) {
                    toggleMenu('reports');
                } else if (currentRoute.includes('/schools')) {
                    toggleMenu('system');
                } else if (currentRoute.includes('/schemes-of-work') || currentRoute.includes('/teacher/flash-cards')) {
                    toggleMenu('teacher-portal');
                } else if (currentRoute.includes('/ict')) {
                    toggleMenu('ict');
                }
            });
            function openMobileSidebar() {
                var sidebar = document.getElementById('erpSidebar');
                var backdrop = document.getElementById('erpSidebarBackdrop');
                var btn = document.getElementById('erpMobileMenuBtn');
                if (!sidebar) return;
                sidebar.classList.add('erp-sidebar-open');
                if (backdrop) backdrop.classList.add('erp-sidebar-backdrop-open');
                if (btn) btn.setAttribute('aria-expanded', 'true');
                document.body.classList.add('erp-no-scroll');
            }

            function closeMobileSidebar() {
                var sidebar = document.getElementById('erpSidebar');
                var backdrop = document.getElementById('erpSidebarBackdrop');
                var btn = document.getElementById('erpMobileMenuBtn');
                if (!sidebar) return;
                sidebar.classList.remove('erp-sidebar-open');
                if (backdrop) backdrop.classList.remove('erp-sidebar-backdrop-open');
                if (btn) btn.setAttribute('aria-expanded', 'false');
                document.body.classList.remove('erp-no-scroll');
            }

            function toggleMobileSidebar() {
                var sidebar = document.getElementById('erpSidebar');
                if (sidebar && sidebar.classList.contains('erp-sidebar-open')) {
                    closeMobileSidebar();
                } else {
                    openMobileSidebar();
                }
            }

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeMobileSidebar();
                }
            });

            window.addEventListener('resize', function() {
                if (window.innerWidth >= 768) {
                    closeMobileSidebar();
                }
            });
        </script>

        <script>
            // Sidebar unread badge polling
            (function() {
                function pollUnread() {
                    fetch('/admin/communication/unread-count', {
                        headers: { 
                            'Accept': 'application/json'
                        }
                    })
                    .then(function(r) { 
                        if (!r.ok) return null;
                        return r.json(); 
                    })
                    .then(function(data) {
                        if (!data) return;
                        var badge = document.getElementById('sidebarUnreadBadge');
                        if (!badge) return;
                        if (data.count > 0) {
                            badge.textContent = data.count;
                            badge.classList.remove('hidden');
                            document.title = '(' + data.count + ') ' + document.title.replace(/^\(\d+\)\s*/, '');
                        } else {
                            badge.classList.add('hidden');
                            document.title = document.title.replace(/^\(\d+\)\s*/, '');
                        }
                    })
                    .catch(function(err) {
                        // Suppress network/aborted polling errors quietly
                    });
                }
                pollUnread();
                setInterval(pollUnread, 8000);
            })();

            // PWA Service Worker registration & Install App prompt
            (function() {
                if ('serviceWorker' in navigator) {
                    window.addEventListener('load', function() {
                        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function() {});
                    });
                }

                var deferredPrompt = null;
                var installBtn = document.getElementById('pwaInstallBtn');
                var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
                var isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

                if (installBtn && !isStandalone && isIos) {
                    installBtn.classList.remove('hidden');
                    installBtn.classList.add('inline-flex');
                    installBtn.addEventListener('click', function() {
                        alert('To install the Hande High icon on iPhone/iPad:\n\n1. Tap the Share button at the bottom of Safari\n2. Tap "Add to Home Screen"\n3. Tap "Add"');
                    });
                }

                window.addEventListener('beforeinstallprompt', function(e) {
                    e.preventDefault();
                    deferredPrompt = e;
                    if (installBtn && !isStandalone) {
                        installBtn.classList.remove('hidden');
                        installBtn.classList.add('inline-flex');
                    }
                });

                if (installBtn && !isIos) {
                    installBtn.addEventListener('click', function() {
                        if (!deferredPrompt) return;
                        deferredPrompt.prompt();
                        deferredPrompt.userChoice.then(function(choice) {
                            if (choice.outcome === 'accepted') {
                                installBtn.classList.add('hidden');
                                installBtn.classList.remove('inline-flex');
                            }
                            deferredPrompt = null;
                        });
                    });
                }

                window.addEventListener('appinstalled', function() {
                    if (installBtn) {
                        installBtn.classList.add('hidden');
                        installBtn.classList.remove('inline-flex');
                    }
                    deferredPrompt = null;
                });
            })();

            // User Display Preferences (Daylight/Dark, Accent Color, Font Style, Text Size)
            (function() {
                var KEY = 'handehigh_ui_prefs';
                var defaults = { mode: 'dark', accent: 'teal', font: 'sans', size: 'standard' };

                function loadPrefs() {
                    try {
                        var saved = JSON.parse(localStorage.getItem(KEY) || '{}');
                        return Object.assign({}, defaults, saved);
                    } catch (e) {
                        return Object.assign({}, defaults);
                    }
                }

                function resolveTheme(mode) {
                    if (mode === 'auto') {
                        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
                    }
                    return mode === 'light' ? 'light' : 'dark';
                }

                function applyPrefs(prefs) {
                    var resolved = resolveTheme(prefs.mode);
                    var html = document.documentElement;
                    html.setAttribute('data-theme', resolved);
                    html.setAttribute('data-accent', prefs.accent || 'teal');
                    html.setAttribute('data-font', prefs.font || 'sans');
                    html.setAttribute('data-size', prefs.size || 'standard');

                    var quickIcon = document.getElementById('erpThemeQuickIcon');
                    var quickLabel = document.getElementById('erpThemeQuickLabel');
                    if (quickIcon && quickLabel) {
                        if (resolved === 'light') {
                            quickIcon.textContent = '🌙';
                            quickLabel.textContent = 'Dark';
                        } else {
                            quickIcon.textContent = '☀️';
                            quickLabel.textContent = 'Daylight';
                        }
                    }

                    document.querySelectorAll('[data-pref-group]').forEach(function(btn) {
                        var g = btn.getAttribute('data-pref-group');
                        var v = btn.getAttribute('data-pref-val');
                        var active = prefs[g] === v;
                        btn.style.outline = active ? '2px solid var(--erp-accent)' : 'none';
                        btn.style.fontWeight = active ? '700' : '500';
                    });
                }

                function savePrefs(prefs) {
                    try { localStorage.setItem(KEY, JSON.stringify(prefs)); } catch (e) {}
                    applyPrefs(prefs);
                }

                document.addEventListener('DOMContentLoaded', function() {
                    var prefs = loadPrefs();
                    applyPrefs(prefs);

                    var quickBtn = document.getElementById('erpThemeQuickToggle');
                    if (quickBtn) {
                        quickBtn.addEventListener('click', function() {
                            var current = loadPrefs();
                            var nextMode = resolveTheme(current.mode) === 'light' ? 'dark' : 'light';
                            current.mode = nextMode;
                            savePrefs(current);
                        });
                    }

                    var modal = document.getElementById('erpDisplayPrefsModal');
                    var openBtn = document.getElementById('erpDisplayPrefsBtn');
                    var closeBtn = document.getElementById('erpDisplayPrefsClose');
                    var doneBtn = document.getElementById('erpDisplayPrefsDone');
                    var resetBtn = document.getElementById('erpDisplayPrefsReset');

                    function openModal() {
                        if (!modal) return;
                        applyPrefs(loadPrefs());
                        modal.classList.remove('hidden');
                        modal.classList.add('flex');
                    }
                    function closeModal() {
                        if (!modal) return;
                        modal.classList.add('hidden');
                        modal.classList.remove('flex');
                    }

                    if (openBtn) openBtn.addEventListener('click', openModal);
                    if (closeBtn) closeBtn.addEventListener('click', closeModal);
                    if (doneBtn) doneBtn.addEventListener('click', closeModal);
                    if (modal) modal.addEventListener('click', function(e) { if (e.target === modal) closeModal(); });
                    if (resetBtn) resetBtn.addEventListener('click', function() { savePrefs(Object.assign({}, defaults)); });

                    document.querySelectorAll('[data-pref-group]').forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            var current = loadPrefs();
                            current[btn.getAttribute('data-pref-group')] = btn.getAttribute('data-pref-val');
                            savePrefs(current);
                        });
                    });

                    if (window.matchMedia) {
                        window.matchMedia('(prefers-color-scheme: light)').addEventListener('change', function() {
                            var current = loadPrefs();
                            if (current.mode === 'auto') applyPrefs(current);
                        });
                    }
                });
            })();
        </script>

        <div id="erpDisplayPrefsModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-slate-100">Display &amp; Theme Preferences</h3>
                        <p class="mt-0.5 text-xs text-slate-400">Saved on this device. Switch to Daylight mode for outdoor readability.</p>
                    </div>
                    <button type="button" id="erpDisplayPrefsClose" class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-slate-100" aria-label="Close">✕</button>
                </div>

                <div class="space-y-3 text-xs">
                    <div>
                        <div class="font-semibold text-slate-300 mb-1.5">Theme Mode</div>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" data-pref-group="mode" data-pref-val="light" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">☀️ Daylight</button>
                            <button type="button" data-pref-group="mode" data-pref-val="dark" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">🌙 Midnight</button>
                            <button type="button" data-pref-group="mode" data-pref-val="auto" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">💻 Auto</button>
                        </div>
                    </div>

                    <div>
                        <div class="font-semibold text-slate-300 mb-1.5">Accent Colour</div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <button type="button" data-pref-group="accent" data-pref-val="royal" class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100"><span class="h-3 w-3 rounded-full" style="background:#1d4ed8"></span>Hande Royal</button>
                            <button type="button" data-pref-group="accent" data-pref-val="teal" class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100"><span class="h-3 w-3 rounded-full" style="background:#0e7490"></span>Ocean Teal</button>
                            <button type="button" data-pref-group="accent" data-pref-val="emerald" class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100"><span class="h-3 w-3 rounded-full" style="background:#047857"></span>Emerald</button>
                            <button type="button" data-pref-group="accent" data-pref-val="indigo" class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100"><span class="h-3 w-3 rounded-full" style="background:#4338ca"></span>Indigo</button>
                            <button type="button" data-pref-group="accent" data-pref-val="slate" class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100"><span class="h-3 w-3 rounded-full" style="background:#334155"></span>Classic Slate</button>
                        </div>
                    </div>

                    <div>
                        <div class="font-semibold text-slate-300 mb-1.5">Font Style</div>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" data-pref-group="font" data-pref-val="sans" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Modern Sans</button>
                            <button type="button" data-pref-group="font" data-pref-val="legible" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Outdoor Clear</button>
                            <button type="button" data-pref-group="font" data-pref-val="serif" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Classic Serif</button>
                        </div>
                    </div>

                    <div>
                        <div class="font-semibold text-slate-300 mb-1.5">Text Size</div>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" data-pref-group="size" data-pref-val="compact" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Compact</button>
                            <button type="button" data-pref-group="size" data-pref-val="standard" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Standard</button>
                            <button type="button" data-pref-group="size" data-pref-val="large" class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 text-slate-100">Large</button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                    <button type="button" id="erpDisplayPrefsReset" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800">Reset Defaults</button>
                    <button type="button" id="erpDisplayPrefsDone" class="rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Done</button>
                </div>
            </div>
        </div>

        @if($user && $user->hasAnyRole(['super-admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'bursar', 'accountant', 'accounts-clerk', 'procurement-officer']))
            <div id="erpQuickSearchModal" class="fixed inset-0 z-50 hidden items-start justify-center bg-slate-950/75 p-4 pt-12 sm:pt-20 backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Quick Search">
                <div class="w-full max-w-2xl rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl overflow-hidden">
                    <div class="flex items-center gap-3 border-b border-slate-800 px-4 py-3">
                        <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        <input type="text" id="erpQuickSearchInput" autocomplete="off" spellcheck="false"
                               placeholder="Search student name, admission #, invoice #, receipt #, or jump to a page…"
                               class="w-full bg-transparent border-0 text-sm text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-0" style="min-height:auto;border:none;outline:none;box-shadow:none;">
                        <button type="button" id="erpQuickSearchClose" class="rounded-md border border-slate-700 px-2 py-0.5 text-[11px] font-mono text-slate-400 hover:bg-slate-800">ESC</button>
                    </div>
                    <div id="erpQuickSearchResults" class="max-h-[65vh] overflow-y-auto p-3 space-y-3 text-xs">
                        <p class="px-2 py-4 text-center text-slate-400">Type at least 2 characters to search students, invoices, receipts, or pages.</p>
                    </div>
                    <div class="flex items-center justify-between border-t border-slate-800 px-4 py-2 text-[11px] text-slate-400">
                        <span>Tip: Use <kbd class="font-mono">↑</kbd> <kbd class="font-mono">↓</kbd> and <kbd class="font-mono">Enter</kbd> to jump quickly</span>
                        <span id="erpQuickSearchStatus"></span>
                    </div>
                </div>
            </div>
            <script>
                (function() {
                    var RECENT_KEY = 'handehigh_recent_items_v1';
                    var endpoint = @json(route('admin.quick-search'));
                    var timer = null;
                    var controller = null;
                    var activeIdx = -1;

                    function escHtml(s) {
                        return String(s || '').replace(/[&<>"']/g, function(c) {
                            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
                        });
                    }

                    function getRecent() {
                        try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]').slice(0, 6); } catch (e) { return []; }
                    }

                    function saveRecent(label, meta, url) {
                        try {
                            var list = getRecent().filter(function(x) { return x.url !== url; });
                            list.unshift({ label: label, meta: meta, url: url });
                            localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, 6)));
                        } catch (e) {}
                    }

                    function getSidebarPages() {
                        var pages = [];
                        var seen = {};
                        document.querySelectorAll('#erpSidebar nav a[href]').forEach(function(a) {
                            var href = a.getAttribute('href');
                            var title = (a.textContent || '').replace(/\s+/g, ' ').trim();
                            if (!href || href === '#' || !title || seen[href]) return;
                            seen[href] = true;
                            pages.push({ title: title, url: href });
                        });
                        return pages;
                    }

                    document.addEventListener('DOMContentLoaded', function() {
                        var modal = document.getElementById('erpQuickSearchModal');
                        var input = document.getElementById('erpQuickSearchInput');
                        var resultsEl = document.getElementById('erpQuickSearchResults');
                        var statusEl = document.getElementById('erpQuickSearchStatus');
                        var openBtn = document.getElementById('erpQuickSearchBtn');
                        var closeBtn = document.getElementById('erpQuickSearchClose');
                        if (!modal || !input || !resultsEl) return;

                        var sidebarPages = getSidebarPages();

                        function setActive(idx) {
                            var items = resultsEl.querySelectorAll('a[data-qs-item]');
                            if (!items.length) { activeIdx = -1; return; }
                            activeIdx = ((idx % items.length) + items.length) % items.length;
                            items.forEach(function(el, i) {
                                el.style.outline = i === activeIdx ? '2px solid var(--erp-accent)' : 'none';
                                if (i === activeIdx) el.scrollIntoView({ block: 'nearest' });
                            });
                        }

                        function renderEmptyState() {
                            var recent = getRecent();
                            var html = '';
                            if (recent.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Recently Visited</div><div class="space-y-1">';
                                recent.forEach(function(r) {
                                    html += '<a data-qs-item href="' + escHtml(r.url) + '" class="flex items-center justify-between rounded-lg px-3 py-2 hover:bg-slate-800/80 transition">'
                                        + '<span class="font-medium text-slate-100">' + escHtml(r.label) + '</span>'
                                        + '<span class="text-[11px] text-slate-400">' + escHtml(r.meta || '') + '</span></a>';
                                });
                                html += '</div></div>';
                            }
                            if (sidebarPages.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Quick Pages</div><div class="grid grid-cols-1 sm:grid-cols-2 gap-1">';
                                sidebarPages.slice(0, 8).forEach(function(p) {
                                    html += '<a data-qs-item href="' + escHtml(p.url) + '" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-800/80 transition truncate">' + escHtml(p.title) + '</a>';
                                });
                                html += '</div></div>';
                            }
                            resultsEl.innerHTML = html || '<p class="px-2 py-4 text-center text-slate-400">Type to search students, invoices, receipts, or pages.</p>';
                            statusEl.textContent = '';
                            activeIdx = -1;
                        }

                        function renderResults(q, data) {
                            var qLower = q.toLowerCase();
                            var matchedPages = sidebarPages.filter(function(p) { return p.title.toLowerCase().indexOf(qLower) !== -1; }).slice(0, 5);
                            var html = '';

                            if (data.students && data.students.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Students</div><div class="space-y-1">';
                                data.students.forEach(function(s) {
                                    html += '<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/70 transition">'
                                        + '<a data-qs-item data-qs-label="' + escHtml(s.name) + '" data-qs-meta="' + escHtml(s.meta) + '" href="' + escHtml(s.url) + '" class="min-w-0 flex-1">'
                                        + '<div class="font-semibold text-slate-100 truncate">' + escHtml(s.name) + '</div>'
                                        + '<div class="text-[11px] text-slate-400 truncate">' + escHtml(s.meta) + '</div></a>'
                                        + '<div class="flex items-center gap-1.5 shrink-0">'
                                        + '<a href="' + escHtml(s.finance_url) + '" class="rounded-md border border-slate-700 bg-slate-800 px-2 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700">Finance</a>'
                                        + '<a href="' + escHtml(s.statement_url) + '" class="rounded-md border border-slate-700 bg-slate-800 px-2 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700">Statement</a>'
                                        + '</div></div>';
                                });
                                html += '</div></div>';
                            }

                            if (data.invoices && data.invoices.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Invoices</div><div class="space-y-1">';
                                data.invoices.forEach(function(inv) {
                                    html += '<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/70 transition">'
                                        + '<a data-qs-item data-qs-label="' + escHtml(inv.number) + '" data-qs-meta="' + escHtml(inv.student) + '" href="' + escHtml(inv.url) + '" class="min-w-0 flex-1">'
                                        + '<div class="font-semibold text-slate-100 truncate">' + escHtml(inv.number) + ' · ' + escHtml(inv.student) + '</div>'
                                        + '<div class="text-[11px] text-slate-400 truncate">' + escHtml(inv.period) + ' · Total $' + escHtml(inv.total) + ' · Balance $' + escHtml(inv.balance) + ' (' + escHtml(inv.status) + ')</div></a>'
                                        + (inv.pay_url ? '<a href="' + escHtml(inv.pay_url) + '" class="rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500 shrink-0">Pay</a>' : '')
                                        + '</div>';
                                });
                                html += '</div></div>';
                            }

                            if (data.receipts && data.receipts.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Receipts</div><div class="space-y-1">';
                                data.receipts.forEach(function(r) {
                                    html += '<a data-qs-item data-qs-label="' + escHtml(r.number) + '" data-qs-meta="' + escHtml(r.customer) + '" href="' + escHtml(r.url) + '" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-800/70 transition">'
                                        + '<div class="min-w-0"><div class="font-semibold text-slate-100 truncate">' + escHtml(r.number) + ' · ' + escHtml(r.customer) + '</div>'
                                        + '<div class="text-[11px] text-slate-400">' + escHtml(r.date) + '</div></div>'
                                        + '<span class="font-semibold text-emerald-400 shrink-0">$' + escHtml(r.total) + '</span></a>';
                                });
                                html += '</div></div>';
                            }

                            if (matchedPages.length) {
                                html += '<div><div class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Pages</div><div class="space-y-1">';
                                matchedPages.forEach(function(p) {
                                    html += '<a data-qs-item data-qs-label="' + escHtml(p.title) + '" data-qs-meta="Page" href="' + escHtml(p.url) + '" class="block rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-800/70 transition">' + escHtml(p.title) + '</a>';
                                });
                                html += '</div></div>';
                            }

                            resultsEl.innerHTML = html || '<p class="px-2 py-6 text-center text-slate-400">No matches found for &ldquo;' + escHtml(q) + '&rdquo;.</p>';
                            activeIdx = -1;
                        }

                        function openModal() {
                            modal.classList.remove('hidden');
                            modal.classList.add('flex');
                            input.value = '';
                            renderEmptyState();
                            setTimeout(function() { input.focus(); }, 20);
                        }

                        function closeModal() {
                            modal.classList.add('hidden');
                            modal.classList.remove('flex');
                            if (controller) { controller.abort(); controller = null; }
                        }

                        if (openBtn) openBtn.addEventListener('click', openModal);
                        if (closeBtn) closeBtn.addEventListener('click', closeModal);
                        modal.addEventListener('click', function(e) { if (e.target === modal) closeModal(); });

                        resultsEl.addEventListener('click', function(e) {
                            var link = e.target.closest('a[data-qs-item]');
                            if (link && link.getAttribute('data-qs-label')) {
                                saveRecent(link.getAttribute('data-qs-label'), link.getAttribute('data-qs-meta'), link.getAttribute('href'));
                            }
                        });

                        input.addEventListener('input', function() {
                            var q = input.value.trim();
                            clearTimeout(timer);
                            if (q.length < 2) {
                                renderEmptyState();
                                return;
                            }
                            statusEl.textContent = 'Searching…';
                            timer = setTimeout(function() {
                                if (controller) controller.abort();
                                controller = new AbortController();
                                fetch(endpoint + '?q=' + encodeURIComponent(q), {
                                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                    signal: controller.signal
                                })
                                .then(function(r) { return r.ok ? r.json() : { students: [], invoices: [], receipts: [] }; })
                                .then(function(data) {
                                    statusEl.textContent = '';
                                    renderResults(q, data);
                                })
                                .catch(function(err) {
                                    if (err && err.name === 'AbortError') return;
                                    statusEl.textContent = 'Search failed';
                                });
                            }, 180);
                        });

                        input.addEventListener('keydown', function(e) {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                setActive(activeIdx + 1);
                            } else if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                setActive(activeIdx <= 0 ? -1 : activeIdx - 1);
                            } else if (e.key === 'Enter' && activeIdx >= 0) {
                                var items = resultsEl.querySelectorAll('a[data-qs-item]');
                                if (items[activeIdx]) {
                                    e.preventDefault();
                                    items[activeIdx].click();
                                }
                            } else if (e.key === 'Escape') {
                                closeModal();
                            }
                        });

                        document.addEventListener('keydown', function(e) {
                            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                                e.preventDefault();
                                if (modal.classList.contains('hidden')) openModal(); else closeModal();
                            } else if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                                closeModal();
                            }
                        });
                    });
                })();
            </script>
        @endif
        @if($user)
            <!-- Draggable Floating AI Guiding Tour Pop-Up -->
            <div id="erpAiGuidePopup"
                 class="fixed hidden flex-col rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl overflow-hidden"
                 style="z-index: 65; width: min(395px, calc(100vw - 24px)); right: 20px; bottom: 20px; max-height: min(82vh, 640px);"
                 role="dialog" aria-label="Hande High AI Guiding Tour">
                <!-- Draggable Header -->
                <div id="erpAiGuideHeader"
                     class="flex items-center justify-between gap-2 border-b border-slate-800 bg-slate-950/80 px-4 py-3 select-none"
                     style="cursor: move;"
                     title="Drag to move anywhere on screen">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-600/25 border border-indigo-500/40 text-sm shrink-0">✨</span>
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-100 truncate">Hande High AI Guide</div>
                            <div id="erpAiGuideSubtitle" class="text-[10px] text-slate-400 truncate">Drag header to move · Guiding this page</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button" id="erpAiGuideVoiceBtn" class="rounded-md px-2 py-1 text-[11px] font-semibold text-indigo-300 hover:bg-slate-800 hover:text-indigo-200" title="Listen to this guide aloud">🔊 Listen</button>
                        <button type="button" id="erpAiGuideRefreshBtn" class="rounded-md p-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-slate-100" title="Refresh page tour">↻</button>
                        <button type="button" id="erpAiGuideMinBtn" class="rounded-md p-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-slate-100" title="Minimize / Expand">—</button>
                        <button type="button" id="erpAiGuideCloseBtn" class="rounded-md p-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-slate-100" title="Close guide">✕</button>
                    </div>
                </div>

                <!-- Scrollable Body -->
                <div id="erpAiGuideBody" class="flex-1 overflow-y-auto p-4 space-y-3.5 text-xs">
                    <div id="erpAiGuideLoading" class="py-8 text-center text-slate-400 space-y-2">
                        <div class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-indigo-400 border-t-transparent"></div>
                        <p>Preparing a friendly guide for this page…</p>
                    </div>

                    <div id="erpAiGuideContent" class="hidden space-y-3.5">
                        <!-- Custom Q&A Answer Box -->
                        <div id="erpAiGuideAnswerWrap" class="hidden rounded-xl border border-emerald-500/40 bg-emerald-950/30 p-3 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">Answer to Your Question</div>
                                <button type="button" id="erpAiGuideSpeakAnswerBtn" class="rounded-md border border-emerald-500/40 bg-emerald-900/40 px-2 py-0.5 text-[10px] font-semibold text-emerald-200 hover:bg-emerald-800/60 transition" title="Play or stop voice reading">🔊 Play Voice</button>
                            </div>
                            <p id="erpAiGuideAnswerText" class="text-slate-100 leading-relaxed whitespace-pre-line"></p>
                        </div>

                        <!-- Live Read-Only Report Card (when user asks for a listing/report) -->
                        <div id="erpAiGuideReportWrap" class="hidden rounded-xl border border-indigo-500/40 bg-indigo-950/30 p-3 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-300">Read-Only Live Report Ready</div>
                                    <div id="erpAiGuideReportTitle" class="text-xs font-bold text-slate-100 mt-0.5"></div>
                                    <div id="erpAiGuideReportSubtitle" class="text-[11px] text-slate-400"></div>
                                </div>
                            </div>
                            <div id="erpAiGuideReportMetrics" class="grid grid-cols-2 gap-1.5"></div>
                            <div id="erpAiGuideReportPreview" class="overflow-x-auto rounded-lg border border-slate-800 bg-slate-950/60 p-2 text-[10px] text-slate-200"></div>
                            <div class="flex flex-wrap gap-2">
                                <a id="erpAiGuideReportViewBtn" href="#" target="_blank" rel="noopener"
                                   class="flex-1 text-center rounded-lg bg-indigo-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-indigo-500 transition">
                                    🖨 Open / Print / Share ↗
                                </a>
                                <a id="erpAiGuideReportCsvBtn" href="#"
                                   class="rounded-lg border border-emerald-500/50 bg-emerald-600/20 px-3 py-1.5 text-[11px] font-semibold text-emerald-200 hover:bg-emerald-600/35 transition">
                                    ⬇ CSV
                                </a>
                            </div>
                        </div>

                        <!-- Cross-Page Authorized Navigation Links -->
                        <div id="erpAiGuideLinksWrap" class="hidden space-y-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Quick Open Authorized Page</div>
                            <div id="erpAiGuideLinks" class="space-y-1.5"></div>
                        </div>

                        <!-- Page Overview -->
                        <div class="rounded-xl border border-slate-800 bg-slate-950/50 p-3 space-y-1">
                            <div id="erpAiGuidePageTitle" class="text-xs font-bold text-indigo-300"></div>
                            <p id="erpAiGuideSummary" class="text-slate-200 leading-relaxed"></p>
                        </div>

                        <!-- Step-by-Step Walkthrough -->
                        <div class="space-y-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">How to Use This Page</div>
                            <ol id="erpAiGuideSteps" class="space-y-2 pl-4 list-decimal text-slate-200 leading-relaxed"></ol>
                        </div>

                        <!-- Pro Tip -->
                        <div id="erpAiGuideTipWrap" class="rounded-xl border border-amber-500/35 bg-amber-950/25 p-3 space-y-1">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-300">Helpful Tip</div>
                            <p id="erpAiGuideTip" class="text-slate-200 leading-relaxed"></p>
                        </div>

                        <!-- Quick-Ask Follow-Up Chips -->
                        <div id="erpAiGuideChipsWrap" class="space-y-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Quick Questions</div>
                            <div id="erpAiGuideChips" class="flex flex-wrap gap-1.5"></div>
                        </div>
                    </div>
                </div>

                <!-- Interactive Question Input Footer -->
                @php($canDigitizePhotos = ! ($user->hasRole('parent') && ! $user->hasAnyRole(['super-admin', 'admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'bursar', 'accounts-clerk', 'teacher'])))
                <div id="erpAiGuideFooter" class="border-t border-slate-800 bg-slate-950/70 p-3 space-y-2">
                    @if($canDigitizePhotos)
                        <div id="erpAiGuidePhotoBar" class="hidden rounded-lg border border-indigo-500/40 bg-indigo-950/35 px-2.5 py-2 space-y-1.5 text-[11px]">
                            <div class="flex items-center justify-between gap-2">
                                <span id="erpAiGuidePhotoLabel" class="font-semibold text-indigo-200 truncate"></span>
                                <button type="button" id="erpAiGuidePhotoClear" class="text-slate-400 hover:text-rose-300 font-semibold">✕ Clear</button>
                            </div>
                            <div class="flex items-center gap-2">
                                <label class="text-[10px] text-slate-400 shrink-0">Format:</label>
                                <select id="erpAiGuideDocType" class="flex-1 rounded border border-slate-700 bg-slate-900 px-2 py-1 text-[11px] text-slate-100">
                                    <option value="auto">Auto-detect sheet type</option>
                                    <option value="teacher_allocations">Teacher Class &amp; Subject Allocations CSV</option>
                                    <option value="class_register">Class Register CSV (DOB / Gender / Guardians)</option>
                                    <option value="general_table">General School Table CSV</option>
                                </select>
                            </div>
                        </div>
                    @endif
                    <form id="erpAiGuideAskForm" class="flex items-center gap-1.5">
                        @if($canDigitizePhotos)
                            <input type="file" id="erpAiGuidePhotoInput" accept="image/*" multiple class="hidden">
                            <button type="button" id="erpAiGuidePhotoBtn"
                                    class="rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-sm text-indigo-300 hover:bg-slate-800 hover:text-indigo-200 transition shrink-0"
                                    style="min-height: 2.2rem;"
                                    title="Attach 1-3 photos of handwritten sheets to extract a clean CSV">
                                📎
                            </button>
                        @endif
                        <input type="text" id="erpAiGuideQuestionInput" autocomplete="off"
                               placeholder="Ask about any page, request a report, or attach a photo…"
                               class="flex-1 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-100 placeholder:text-slate-500" style="min-height: 2.2rem;">
                        <button type="submit" id="erpAiGuideAskSubmit"
                                class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 transition shrink-0" style="min-height: 2.2rem;">
                            Ask
                        </button>
                    </form>
                    <div class="flex items-center justify-between text-[10px] text-slate-400">
                        <span id="erpAiGuideProvider">Gemini AI · Mistral fallback</span>
                        <span>Drag top bar to move</span>
                    </div>
                </div>
            </div>

            <script>
                (function() {
                    var POS_KEY = 'handehigh_ai_guide_pos_v1';
                    var ENDPOINT = @json(route('assistant.page-guide'));
                    var PHOTO_ENDPOINT = @json(route('assistant.extract-photo'));
                    var CSRF = @json(csrf_token());
                    var pendingPhotoFiles = [];
                    var loadedForPath = null;
                    var isMinimized = false;
                    var lastGuideData = null;
                    var speechSupported = ('speechSynthesis' in window) && ('SpeechSynthesisUtterance' in window);
                    var isSpeaking = false;

                    function stopGuideVoice() {
                        if (speechSupported) {
                            try { window.speechSynthesis.cancel(); } catch (e) {}
                        }
                        isSpeaking = false;
                        var hBtn = document.getElementById('erpAiGuideVoiceBtn');
                        var aBtn = document.getElementById('erpAiGuideSpeakAnswerBtn');
                        if (hBtn) hBtn.textContent = '🔊 Listen';
                        if (aBtn) aBtn.textContent = '🔊 Play Voice';
                    }

                    function speakGuideText(text, source) {
                        if (!speechSupported) {
                            alert('Voice playback is not supported in this browser.');
                            return;
                        }
                        if (isSpeaking) {
                            stopGuideVoice();
                            return;
                        }
                        var clean = String(text || '').replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '').replace(/\s+/g, ' ').trim();
                        if (!clean) return;
                        try {
                            window.speechSynthesis.cancel();
                            var utter = new SpeechSynthesisUtterance(clean);
                            utter.rate = 0.98;
                            utter.pitch = 1.0;
                            utter.onend = stopGuideVoice;
                            utter.onerror = stopGuideVoice;
                            isSpeaking = true;
                            var hBtn = document.getElementById('erpAiGuideVoiceBtn');
                            var aBtn = document.getElementById('erpAiGuideSpeakAnswerBtn');
                            if (source === 'answer' && aBtn) aBtn.textContent = '⏹ Stop';
                            else if (hBtn) hBtn.textContent = '⏹ Stop';
                            window.speechSynthesis.speak(utter);
                        } catch (e) {
                            stopGuideVoice();
                        }
                    }

                    function escGuide(s) {
                        return String(s || '').replace(/[&<>"']/g, function(c) {
                            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
                        });
                    }

                    function collectPageContext() {
                        var h1 = document.querySelector('main h1');
                        var pageTitle = (h1 ? h1.textContent : document.title || '').replace(/\s+/g, ' ').trim();
                        var seen = {};
                        var actions = [];
                        document.querySelectorAll('main a, main button, main [role="tab"]').forEach(function(el) {
                            if (el.closest('#erpAiGuidePopup')) return;
                            var txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
                            if (!txt || txt.length < 2 || txt.length > 42 || seen[txt]) return;
                            // Skip purely numeric pagination labels or currency figures
                            if (/^[\d$,.\s-]+$/.test(txt)) return;
                            seen[txt] = true;
                            actions.push(txt);
                        });
                        return {
                            page_path: window.location.pathname || '/',
                            page_title: pageTitle || 'Dashboard',
                            visible_actions: actions.slice(0, 16)
                        };
                    }

                    document.addEventListener('DOMContentLoaded', function() {
                        var popup = document.getElementById('erpAiGuidePopup');
                        var header = document.getElementById('erpAiGuideHeader');
                        var body = document.getElementById('erpAiGuideBody');
                        var footer = document.getElementById('erpAiGuideFooter');
                        var toggleBtn = document.getElementById('erpAiGuideToggleBtn');
                        var closeBtn = document.getElementById('erpAiGuideCloseBtn');
                        var minBtn = document.getElementById('erpAiGuideMinBtn');
                        var refreshBtn = document.getElementById('erpAiGuideRefreshBtn');
                        var voiceBtn = document.getElementById('erpAiGuideVoiceBtn');
                        var speakAnswerBtn = document.getElementById('erpAiGuideSpeakAnswerBtn');
                        if (!speechSupported) {
                            if (voiceBtn) voiceBtn.classList.add('hidden');
                            if (speakAnswerBtn) speakAnswerBtn.classList.add('hidden');
                        }
                        var loadingEl = document.getElementById('erpAiGuideLoading');
                        var contentEl = document.getElementById('erpAiGuideContent');
                        var askForm = document.getElementById('erpAiGuideAskForm');
                        var questionInput = document.getElementById('erpAiGuideQuestionInput');
                        var askSubmit = document.getElementById('erpAiGuideAskSubmit');
                        if (!popup || !header || !toggleBtn) return;

                        function clampPosition(left, top) {
                            var w = popup.offsetWidth || 380;
                            var h = popup.offsetHeight || 120;
                            var maxLeft = Math.max(8, window.innerWidth - w - 8);
                            var maxTop = Math.max(8, window.innerHeight - Math.min(h, 120) - 8);
                            return {
                                left: Math.min(Math.max(8, left), maxLeft),
                                top: Math.min(Math.max(8, top), maxTop)
                            };
                        }

                        function restorePosition() {
                            try {
                                var saved = JSON.parse(localStorage.getItem(POS_KEY) || 'null');
                                if (saved && typeof saved.left === 'number' && typeof saved.top === 'number') {
                                    var c = clampPosition(saved.left, saved.top);
                                    popup.style.left = c.left + 'px';
                                    popup.style.top = c.top + 'px';
                                    popup.style.right = 'auto';
                                    popup.style.bottom = 'auto';
                                }
                            } catch (e) {}
                        }

                        function renderGuide(data) {
                            stopGuideVoice();
                            lastGuideData = data;
                            loadingEl.classList.add('hidden');
                            contentEl.classList.remove('hidden');

                            document.getElementById('erpAiGuidePageTitle').textContent = data.page_title || 'Page Overview';
                            document.getElementById('erpAiGuideSummary').textContent = data.summary || '';
                            document.getElementById('erpAiGuideProvider').textContent = 'Powered by ' + (data.provider_label || 'Hande High Guide');

                            var ansWrap = document.getElementById('erpAiGuideAnswerWrap');
                            var ansText = document.getElementById('erpAiGuideAnswerText');
                            if (data.answer) {
                                ansText.textContent = data.answer;
                                ansWrap.classList.remove('hidden');
                            } else {
                                ansWrap.classList.add('hidden');
                            }

                            // Live Read-Only Report Card
                            var repWrap = document.getElementById('erpAiGuideReportWrap');
                            if (data.live_report && data.live_report.authorized) {
                                var rep = data.live_report;
                                document.getElementById('erpAiGuideReportTitle').textContent = rep.title || 'Live Report';
                                document.getElementById('erpAiGuideReportSubtitle').textContent = rep.subtitle || '';
                                document.getElementById('erpAiGuideReportViewBtn').href = rep.view_url || '#';
                                document.getElementById('erpAiGuideReportCsvBtn').href = rep.csv_url || '#';

                                var mBox = document.getElementById('erpAiGuideReportMetrics');
                                mBox.innerHTML = (rep.metrics || []).map(function(m) {
                                    return '<div class="rounded-lg border border-slate-800 bg-slate-950/60 px-2.5 py-1.5">'
                                        + '<div class="text-[9px] uppercase tracking-wider text-slate-400">' + escGuide(m.label) + '</div>'
                                        + '<div class="text-xs font-bold text-slate-100">' + escGuide(m.value) + '</div>'
                                        + '</div>';
                                }).join('');

                                var pBox = document.getElementById('erpAiGuideReportPreview');
                                var pRows = rep.preview_rows || [];
                                if (pRows.length) {
                                    var pCols = (rep.columns || []).slice(0, 4);
                                    var html = '<table class="w-full text-left"><thead><tr class="text-slate-400 border-b border-slate-800">';
                                    pCols.forEach(function(c) { html += '<th class="py-1 pr-2 font-semibold">' + escGuide(c) + '</th>'; });
                                    html += '</tr></thead><tbody>';
                                    pRows.forEach(function(r) {
                                        html += '<tr class="border-b border-slate-800/50">';
                                        r.slice(0, 4).forEach(function(val) { html += '<td class="py-1 pr-2 truncate max-w-[110px]">' + escGuide(val) + '</td>'; });
                                        html += '</tr>';
                                    });
                                    html += '</tbody></table>';
                                    if ((rep.total_rows || 0) > pRows.length) {
                                        html += '<div class="mt-1 text-[10px] text-indigo-300">+ ' + (rep.total_rows - pRows.length) + ' more row(s) in full printable/CSV report</div>';
                                    }
                                    pBox.innerHTML = html;
                                    pBox.classList.remove('hidden');
                                } else {
                                    pBox.classList.add('hidden');
                                }
                                repWrap.classList.remove('hidden');
                            } else {
                                repWrap.classList.add('hidden');
                            }

                            // Clickable Cross-Page Authorized Navigation Links
                            var linksWrap = document.getElementById('erpAiGuideLinksWrap');
                            var linksEl = document.getElementById('erpAiGuideLinks');
                            var sLinks = data.suggested_links || [];
                            if (sLinks.length) {
                                linksWrap.classList.remove('hidden');
                                linksEl.innerHTML = sLinks.map(function(lk) {
                                    return '<div class="flex items-center gap-1.5">'
                                        + '<a href="' + escGuide(lk.url) + '" class="flex-1 rounded-lg border border-indigo-500/40 bg-indigo-600/15 px-3 py-1.5 text-[11px] font-semibold text-indigo-200 hover:bg-indigo-600/30 transition truncate" title="' + escGuide(lk.description || '') + '">Open ' + escGuide(lk.label) + ' →</a>'
                                        + '<a href="' + escGuide(lk.url) + '" target="_blank" rel="noopener" class="rounded-lg border border-slate-700 bg-slate-800 px-2 py-1.5 text-[11px] text-slate-300 hover:bg-slate-700 transition" title="Open in new tab">↗</a>'
                                        + '</div>';
                                }).join('');
                            } else {
                                linksWrap.classList.add('hidden');
                            }

                            var stepsEl = document.getElementById('erpAiGuideSteps');
                            stepsEl.innerHTML = (data.steps || []).map(function(st) {
                                return '<li>' + escGuide(st) + '</li>';
                            }).join('');

                            var tipWrap = document.getElementById('erpAiGuideTipWrap');
                            var tipEl = document.getElementById('erpAiGuideTip');
                            if (data.tip) {
                                tipEl.textContent = data.tip;
                                tipWrap.classList.remove('hidden');
                            } else {
                                tipWrap.classList.add('hidden');
                            }

                            var chipsWrap = document.getElementById('erpAiGuideChipsWrap');
                            var chipsEl = document.getElementById('erpAiGuideChips');
                            var qs = data.suggested_questions || [];
                            if (qs.length) {
                                chipsWrap.classList.remove('hidden');
                                chipsEl.innerHTML = '';
                                qs.forEach(function(qText) {
                                    var b = document.createElement('button');
                                    b.type = 'button';
                                    b.className = 'rounded-full border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:border-indigo-500 transition text-left';
                                    b.textContent = qText;
                                    b.addEventListener('click', function() {
                                        questionInput.value = qText;
                                        fetchGuide(qText);
                                    });
                                    chipsEl.appendChild(b);
                                });
                            } else {
                                chipsWrap.classList.add('hidden');
                            }
                        }

                        function fetchGuide(question) {
                            var ctx = collectPageContext();
                            if (question) ctx.question = question;

                            if (!question) {
                                loadingEl.classList.remove('hidden');
                                contentEl.classList.add('hidden');
                            } else {
                                askSubmit.disabled = true;
                                askSubmit.textContent = '…';
                            }

                            fetch(ENDPOINT, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': CSRF
                                },
                                body: JSON.stringify(ctx)
                            })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                loadedForPath = ctx.page_path;
                                renderGuide(data);
                                if (question) {
                                    body.scrollTop = 0;
                                    questionInput.value = '';
                                }
                            })
                            .catch(function() {
                                loadingEl.classList.add('hidden');
                                contentEl.classList.remove('hidden');
                                document.getElementById('erpAiGuideSummary').textContent = 'Could not reach the AI Guide right now. Please try again in a moment.';
                            })
                            .finally(function() {
                                askSubmit.disabled = false;
                                askSubmit.textContent = 'Ask';
                            });
                        }

                        function openGuide() {
                            popup.classList.remove('hidden');
                            popup.classList.add('flex');
                            isMinimized = false;
                            body.classList.remove('hidden');
                            footer.classList.remove('hidden');
                            restorePosition();
                            if (loadedForPath !== window.location.pathname) {
                                fetchGuide(null);
                            }
                        }

                        function closeGuide() {
                            stopGuideVoice();
                            popup.classList.add('hidden');
                            popup.classList.remove('flex');
                        }

                        if (voiceBtn) {
                            voiceBtn.addEventListener('click', function() {
                                if (!lastGuideData) return;
                                var parts = [];
                                if (lastGuideData.answer) {
                                    parts.push(lastGuideData.answer);
                                } else {
                                    if (lastGuideData.summary) parts.push(lastGuideData.summary);
                                    if (lastGuideData.steps && lastGuideData.steps.length) {
                                        parts.push('Steps: ' + lastGuideData.steps.join('. '));
                                    }
                                    if (lastGuideData.tip) parts.push('Tip: ' + lastGuideData.tip);
                                }
                                speakGuideText(parts.join(' '), 'header');
                            });
                        }
                        if (speakAnswerBtn) {
                            speakAnswerBtn.addEventListener('click', function() {
                                if (lastGuideData && lastGuideData.answer) {
                                    speakGuideText(lastGuideData.answer, 'answer');
                                }
                            });
                        }

                        toggleBtn.addEventListener('click', function() {
                            if (popup.classList.contains('hidden')) openGuide(); else closeGuide();
                        });
                        closeBtn.addEventListener('click', closeGuide);
                        refreshBtn.addEventListener('click', function() { fetchGuide(null); });
                        minBtn.addEventListener('click', function() {
                            isMinimized = !isMinimized;
                            body.classList.toggle('hidden', isMinimized);
                            footer.classList.toggle('hidden', isMinimized);
                        });

                        askForm.addEventListener('submit', function(e) {
                            e.preventDefault();
                            var q = questionInput.value.trim();
                            if (pendingPhotoFiles.length > 0) {
                                submitPhotosForCsv(q);
                                return;
                            }
                            if (!q) return;
                            fetchGuide(q);
                        });

                        // Optional Photo-to-CSV attachment + automatic browser image compression
                        var photoInput = document.getElementById('erpAiGuidePhotoInput');
                        var photoBtn = document.getElementById('erpAiGuidePhotoBtn');
                        var photoBar = document.getElementById('erpAiGuidePhotoBar');
                        var photoLabel = document.getElementById('erpAiGuidePhotoLabel');
                        var photoClear = document.getElementById('erpAiGuidePhotoClear');
                        var docTypeSel = document.getElementById('erpAiGuideDocType');

                        function clearPendingPhotos() {
                            pendingPhotoFiles = [];
                            if (photoInput) photoInput.value = '';
                            if (photoBar) photoBar.classList.add('hidden');
                            if (askSubmit) askSubmit.textContent = 'Ask';
                        }

                        function compressPhoto(file) {
                            return new Promise(function(resolve) {
                                if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                                    resolve(file);
                                    return;
                                }
                                var reader = new FileReader();
                                reader.onload = function(ev) {
                                    var img = new Image();
                                    img.onload = function() {
                                        var maxDim = 1600;
                                        var w = img.width, h = img.height;
                                        if (w > maxDim || h > maxDim) {
                                            var scale = Math.min(maxDim / w, maxDim / h);
                                            w = Math.round(w * scale);
                                            h = Math.round(h * scale);
                                        }
                                        var canvas = document.createElement('canvas');
                                        canvas.width = w;
                                        canvas.height = h;
                                        var ctx = canvas.getContext('2d');
                                        ctx.drawImage(img, 0, 0, w, h);
                                        canvas.toBlob(function(blob) {
                                            if (blob) {
                                                resolve(new File([blob], (file.name || 'sheet').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                                            } else {
                                                resolve(file);
                                            }
                                        }, 'image/jpeg', 0.84);
                                    };
                                    img.onerror = function() { resolve(file); };
                                    img.src = ev.target.result;
                                };
                                reader.onerror = function() { resolve(file); };
                                reader.readAsDataURL(file);
                            });
                        }

                        function submitPhotosForCsv(instruction) {
                            if (!pendingPhotoFiles.length) return;
                            askSubmit.disabled = true;
                            askSubmit.textContent = 'Reading…';
                            if (photoLabel) photoLabel.textContent = 'Compressing & reading handwriting with Gemini Vision…';

                            Promise.all(pendingPhotoFiles.slice(0, 3).map(compressPhoto))
                                .then(function(compressedFiles) {
                                    var fd = new FormData();
                                    compressedFiles.forEach(function(f) { fd.append('images[]', f); });
                                    if (instruction) fd.append('instruction', instruction);
                                    if (docTypeSel) fd.append('document_type', docTypeSel.value || 'auto');

                                    return fetch(PHOTO_ENDPOINT, {
                                        method: 'POST',
                                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                                        body: fd
                                    });
                                })
                                .then(function(r) { return r.json(); })
                                .then(function(data) {
                                    if (data && data.ok) {
                                        renderGuide(data);
                                        body.scrollTop = 0;
                                        questionInput.value = '';
                                        clearPendingPhotos();
                                    } else {
                                        var ansWrap = document.getElementById('erpAiGuideAnswerWrap');
                                        var ansText = document.getElementById('erpAiGuideAnswerText');
                                        if (ansWrap && ansText) {
                                            ansText.textContent = (data && (data.answer || data.message)) || 'Could not read that photo. Please try a clearer image.';
                                            ansWrap.classList.remove('hidden');
                                            body.scrollTop = 0;
                                        }
                                        clearPendingPhotos();
                                    }
                                })
                                .catch(function() {
                                    alert('Network error while uploading photo. Please check your connection and try again.');
                                    clearPendingPhotos();
                                })
                                .finally(function() {
                                    askSubmit.disabled = false;
                                    askSubmit.textContent = pendingPhotoFiles.length ? 'Read CSV' : 'Ask';
                                });
                        }

                        if (photoBtn && photoInput) {
                            photoBtn.addEventListener('click', function() { photoInput.click(); });
                            photoInput.addEventListener('change', function() {
                                var files = Array.prototype.slice.call(photoInput.files || [], 0, 3);
                                if (!files.length) return;
                                pendingPhotoFiles = files;
                                if (photoLabel) {
                                    photoLabel.textContent = '📎 ' + files.length + ' photo(s) ready · click Read CSV';
                                }
                                if (photoBar) photoBar.classList.remove('hidden');
                                if (askSubmit) askSubmit.textContent = 'Read CSV';
                            });
                        }
                        if (photoClear) {
                            photoClear.addEventListener('click', clearPendingPhotos);
                        }

                        // Smooth Mouse + Touch Dragging anywhere on screen
                        var dragging = false, offsetX = 0, offsetY = 0;
                        function startDrag(clientX, clientY) {
                            var rect = popup.getBoundingClientRect();
                            dragging = true;
                            offsetX = clientX - rect.left;
                            offsetY = clientY - rect.top;
                            popup.style.right = 'auto';
                            popup.style.bottom = 'auto';
                            popup.style.left = rect.left + 'px';
                            popup.style.top = rect.top + 'px';
                        }
                        function moveDrag(clientX, clientY) {
                            if (!dragging) return;
                            var c = clampPosition(clientX - offsetX, clientY - offsetY);
                            popup.style.left = c.left + 'px';
                            popup.style.top = c.top + 'px';
                        }
                        function endDrag() {
                            if (!dragging) return;
                            dragging = false;
                            var rect = popup.getBoundingClientRect();
                            try { localStorage.setItem(POS_KEY, JSON.stringify({ left: rect.left, top: rect.top })); } catch (e) {}
                        }

                        header.addEventListener('mousedown', function(e) {
                            if (e.target.closest('button')) return;
                            e.preventDefault();
                            startDrag(e.clientX, e.clientY);
                        });
                        document.addEventListener('mousemove', function(e) { moveDrag(e.clientX, e.clientY); });
                        document.addEventListener('mouseup', endDrag);

                        header.addEventListener('touchstart', function(e) {
                            if (e.target.closest('button') || !e.touches.length) return;
                            startDrag(e.touches[0].clientX, e.touches[0].clientY);
                        }, { passive: true });
                        document.addEventListener('touchmove', function(e) {
                            if (!dragging || !e.touches.length) return;
                            moveDrag(e.touches[0].clientX, e.touches[0].clientY);
                        }, { passive: true });
                        document.addEventListener('touchend', endDrag);

                        window.addEventListener('resize', function() {
                            if (popup.classList.contains('hidden')) return;
                            var rect = popup.getBoundingClientRect();
                            if (popup.style.left && popup.style.left !== 'auto') {
                                var c = clampPosition(rect.left, rect.top);
                                popup.style.left = c.left + 'px';
                                popup.style.top = c.top + 'px';
                            }
                        });
                    });
                })();
            </script>
            <script>
                (function() {
                    var FEED_URL = @json(route('notifications.feed'));
                    var MARK_URL = @json(route('notifications.mark-read'));
                    var N_CSRF = @json(csrf_token());

                    function escN(s) {
                        return String(s || '').replace(/[&<>"']/g, function(c) {
                            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
                        });
                    }

                    document.addEventListener('DOMContentLoaded', function() {
                        var btn = document.getElementById('erpNotifBtn');
                        var dd = document.getElementById('erpNotifDropdown');
                        var badge = document.getElementById('erpNotifBadge');
                        var list = document.getElementById('erpNotifList');
                        var markAll = document.getElementById('erpNotifMarkAllBtn');
                        if (!btn || !dd || !badge || !list) return;

                        function renderFeed(data) {
                            var unread = Number(data.unread_count || 0);
                            if (unread > 0) {
                                badge.textContent = unread > 9 ? '9+' : String(unread);
                                badge.classList.remove('hidden');
                            } else {
                                badge.classList.add('hidden');
                            }

                            var items = data.items || [];
                            if (!items.length) {
                                list.innerHTML = '<div class="p-4 text-center text-slate-400">No notifications yet.</div>';
                                return;
                            }

                            list.innerHTML = items.map(function(it) {
                                var bg = it.read ? '' : 'bg-indigo-950/35';
                                var dot = it.read ? '' : '<span class="inline-block h-2 w-2 rounded-full bg-amber-400 mr-1.5"></span>';
                                return '<a href="' + escN(it.url || '#') + '" data-notif-id="' + escN(it.id) + '" class="erp-notif-item block px-3.5 py-2.5 hover:bg-slate-800/70 transition ' + bg + '">'
                                    + '<div class="font-semibold text-slate-100">' + dot + escN(it.title) + '</div>'
                                    + '<div class="text-[11px] text-slate-300 mt-0.5 leading-snug">' + escN(it.message) + '</div>'
                                    + '<div class="text-[10px] text-slate-500 mt-1">' + escN(it.time_ago) + '</div>'
                                    + '</a>';
                            }).join('');

                            list.querySelectorAll('.erp-notif-item').forEach(function(a) {
                                a.addEventListener('click', function() {
                                    var nid = a.getAttribute('data-notif-id');
                                    if (nid && navigator.sendBeacon) {
                                        var fd = new FormData();
                                        fd.append('_token', N_CSRF);
                                        fd.append('id', nid);
                                        navigator.sendBeacon(MARK_URL, fd);
                                    }
                                });
                            });
                        }

                        function pollFeed() {
                            if (document.hidden) return;
                            fetch(FEED_URL, { headers: { 'Accept': 'application/json' } })
                                .then(function(r) { return r.ok ? r.json() : null; })
                                .then(function(d) { if (d) renderFeed(d); })
                                .catch(function() {});
                        }

                        btn.addEventListener('click', function(e) {
                            e.stopPropagation();
                            dd.classList.toggle('hidden');
                            if (!dd.classList.contains('hidden')) pollFeed();
                        });

                        document.addEventListener('click', function(e) {
                            if (!e.target.closest('#erpNotifWrap')) dd.classList.add('hidden');
                        });

                        if (markAll) {
                            markAll.addEventListener('click', function() {
                                fetch(MARK_URL, {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': N_CSRF },
                                    body: JSON.stringify({})
                                }).then(function() { pollFeed(); });
                            });
                        }

                        pollFeed();
                        setInterval(pollFeed, 30000);
                    });
                })();
            </script>
        @endif
    </body>
</html>
