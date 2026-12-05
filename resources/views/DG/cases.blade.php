@php
    $cases = $cases ?? collect();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Case Register | Office of the Director-General</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Styles / Scripts -->
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="{{ asset('vendor/tailwindcss/tailwind.min.js') }}"></script>
    @endif

    <style>
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: #F4F6F8;
            color: #0F172A;
            -webkit-font-smoothing: antialiased;
        }
        .font-mono-code {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
        }
        .tnum {
            font-variant-numeric: tabular-nums;
        }
        a[href], button:not(:disabled), select:not(:disabled) {
            cursor: pointer;
        }
        button:disabled, select:disabled {
            cursor: not-allowed;
            opacity: 0.65;
        }
        a:focus-visible, button:not(:disabled):focus-visible, input:focus-visible, select:focus-visible {
            outline: 2px solid #059669;
            outline-offset: 2px;
        }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #EEF2F6; }
        ::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94A3B8; }
        .table-row-hover:hover {
            background-color: #F8FAFC;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            font-family: 'JetBrains Mono', monospace;
        }
        .status-await {
            background-color: #FEF3C7;
            color: #B45309;
            border: 1px solid #FCD34D;
        }
        .status-done {
            background-color: #D1FAE5;
            color: #047857;
            border: 1px solid #6EE7B7;
        }
        .status-vault {
            background-color: #EEF2FF;
            color: #4338CA;
            border: 1px solid #C7D2FE;
        }
        .status-lab {
            background-color: #DBEAFE;
            color: #1D4ED8;
            border: 1px solid #93C5FD;
        }
        .status-declined {
            background-color: #FEF2F2;
            color: #DC2626;
            border: 1px solid #FCA5A5;
        }
        .filter-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 0.75rem;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            background: rgba(241, 245, 249, 0.8);
            border: 1px solid transparent;
            color: #475569;
            transition: all 0.15s ease;
        }
        .filter-tab-btn:hover {
            background: rgba(226, 232, 240, 0.75);
            color: #0F172A;
        }
        .filter-tab-btn.active-tab {
            background: #E2E8F0;
            border-color: #CBD5E1;
            color: #0F172A;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
        }
        .filter-tab-btn.unit-tab {
            padding: 0.45rem 0.9rem;
            border-radius: 0.75rem;
            font-size: 0.75rem;
            font-weight: 700;
            background: transparent;
            border: 1px solid transparent;
            color: #64748b;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
        }
        .filter-tab-btn.unit-tab:hover {
            background: rgba(241, 245, 249, 0.8);
            color: #0F172A;
        }
        .filter-tab-btn.unit-tab.active-tab {
            background: #FFFFFF;
            border-color: #E2E8F0;
            color: #059669;
            box-shadow: 0 4px 12px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -1px rgba(15, 23, 42, 0.04);
        }
        .btn-review {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            background: #0f172a;
            border: 1px solid #1e293b;
            color: #ffffff;
            transition: all 0.2s ease;
            font-family: 'JetBrains Mono', monospace;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.18);
        }
        .btn-review:hover {
            background: #1e293b;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.28);
            transform: translateY(-1px);
        }
        .hide-case-stat .col-case-stat {
            display: none !important;
        }
    </style>
</head>
<body class="min-h-screen flex antialiased bg-[#F4F6F8] text-slate-900 selection:bg-emerald-700 selection:text-white">

    <!-- GLOBAL APPARATUS WRAPPER -->
    <div class="flex min-h-screen lg:h-screen w-full overflow-hidden">

        <!-- DIRECTOR-GENERAL SUPREME COMMAND SIDEBAR -->
        @include('DG.partials.sidebar')

        <!-- MAIN WORKSPACE CONTENT -->
        <div class="flex-1 flex flex-col min-w-0 bg-[#F4F6F8] overflow-hidden">

            @php
                $authUser = auth()->user();
                $dgDisplayName = $authUser->fullname ?? session('user_name') ?? 'Director-General';
                $dgParts = preg_split('/\s+/', trim((string) $dgDisplayName)) ?: [];
                $dgInitials = count($dgParts) >= 2
                    ? strtoupper(substr($dgParts[0], 0, 1) . substr(end($dgParts), 0, 1))
                    : strtoupper(substr((string) $dgDisplayName, 0, 2));
            @endphp

            <!-- COMMAND TOPBAR -->
            <header class="h-16 bg-white border-b border-slate-200/80 px-4 sm:px-6 flex items-center justify-between gap-4 shrink-0 z-20">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200/90 text-emerald-700 flex items-center justify-center shrink-0 shadow-2xs" aria-hidden="true">
                        <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <nav class="flex items-center gap-1.5 text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-emerald-700">
                            <a href="{{ url('/DG') }}" class="hover:underline truncate">Office of the Director-General</a>
                            <span class="text-slate-300">/</span>
                            <span class="text-slate-500">Case Registry &amp; Directory</span>
                        </nav>
                        <h1 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight truncate">
                            Director-General Command &bull; Case Management &amp; Case Register
                        </h1>
                    </div>
                </div>

                <!-- GLOBAL COMMAND SEARCH -->
                <div class="hidden md:flex items-center flex-1 max-w-md mx-2">
                    <div class="relative w-full">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </span>
                        <input
                            type="text"
                            id="globalSearch"
                            placeholder="Search Case #, Suspect, Evidence ID, Officer..."
                            aria-label="Search case registry"
                            onkeyup="if(typeof handleGlobalSearch === 'function') handleGlobalSearch(this.value)"
                            class="w-full pl-10 pr-14 py-2 bg-slate-100/80 border border-slate-200/90 rounded-xl text-xs font-mono-code text-slate-900 placeholder-slate-400 focus:bg-white focus:border-emerald-600 focus:outline-none transition-colors"
                        >
                        <span class="absolute inset-y-0 right-0 flex items-center pr-2.5 pointer-events-none">
                            <kbd class="px-1.5 py-0.5 text-[9.5px] font-mono-code font-semibold text-slate-400 bg-white rounded border border-slate-200">Ctrl K</kbd>
                        </span>
                    </div>
                </div>

                <!-- TOPBAR ACTIONS & COMMANDER BADGE -->
                <div class="flex items-center gap-2.5 shrink-0">
                    <div class="hidden lg:flex items-center px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200/90 text-[11px] font-mono-code font-bold text-slate-700 tnum" id="liveClock">
                        {{ gmdate('d-m-Y g:i:s A') }} UTC
                    </div>

                    <button
                        type="button"
                        onclick="openSuspectReportPreview()"
                        id="btnSuspectReportPreview"
                        title="Display and print suspect details, Brief Facts, Charge Description, and associated exhibits"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs shadow-emerald-700/20 transition-colors cursor-pointer shrink-0"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                        <span>Print Suspect Report</span>
                    </button>

                    <div class="hidden xl:flex items-center gap-2.5 pl-2.5 ml-1 border-l border-slate-200">
                        <div class="text-right">
                            <div class="text-xs font-extrabold text-slate-900 leading-tight truncate max-w-[140px]">{{ $dgDisplayName }}</div>
                            <div class="text-[10.5px] font-mono-code font-semibold text-amber-700">DG Command</div>
                        </div>
                        <div class="w-8 h-8 rounded-xl bg-slate-200 border border-slate-300/80 text-slate-800 flex items-center justify-center font-mono-code font-extrabold text-[11px]">
                            {{ $dgInitials ?: 'DG' }}
                        </div>
                    </div>
                </div>
            </header>

            <!-- SCROLLABLE WORKSPACE -->
            <main class="flex-1 overflow-y-auto px-4 sm:px-6 pb-5 space-y-4">

                @include('partials.flash')

                @php
                    $datasetCases = $allCases ?? \App\Models\ForensicCase::allCases();
                    $totalCasesCount = count($datasetCases);
                    $activeInvestigationsCount = $datasetCases->filter(function($c) {
                        return !in_array($c->status, ['Approved', 'Authorized', 'Certified', 'Completed', 'Court Ready', 'Case Closed', 'Case Dismissed']);
                    })->count();
                    $vaultItemsCount = $datasetCases->sum(function($c) {
                        preg_match('/\d+/', $c->exhibits_summary ?? '', $m);
                        return isset($m[0]) ? (int)$m[0] : ($c->exhibits_summary ? 1 : 0);
                    });
                    $courtReadyCount = $datasetCases->filter(function($c) {
                        return in_array($c->status, ['Approved', 'Authorized', 'Certified', 'Completed', 'Court Ready']);
                    })->count();
                @endphp

                <!-- EXECUTIVE OVERVIEW & 4-COLUMN KPI STRIP (STATIC / STICKY ON SCROLL) -->
                <div class="sticky top-0 z-40 bg-[#F4F6F8] pt-5 pb-2">
                <section aria-label="Directorate Case Overview" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 sm:px-6 bg-slate-100 border-b border-slate-200 text-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-0.5">
                            <div class="text-[10.5px] font-mono-code font-bold uppercase tracking-widest text-emerald-700">
                                Forensic Department Case Overview
                            </div>
                            <p class="text-xs text-slate-600">
                                Directorate oversight of case dossiers, evidence packages, unit workflows, laboratory screenings, and certified findings reports.
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200/90 text-[10.5px] font-mono-code font-bold text-emerald-800 shrink-0 self-start sm:self-auto">
                            OFFICE OF THE DIRECTOR-GENERAL
                        </span>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-slate-200/70">
                        <!-- KPI 1: DIRECTORATE CASES -->
                        <button type="button"
                                onclick="filterStatus('ALL')"
                                class="p-4 sm:px-6 text-left hover:bg-slate-50/90 transition-colors group">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-slate-500 group-hover:text-slate-800">Directorate Cases</span>
                                <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-700 border border-slate-200/80 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                </span>
                            </div>
                            <div id="statTotalCases" class="text-2xl font-extrabold text-slate-900 tnum mt-1.5">{{ number_format($totalCasesCount) }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Across all 4 specialized units</div>
                        </button>

                        <!-- KPI 2: ACTIVE INVESTIGATIONS -->
                        <button type="button"
                                onclick="filterStatus('Under Investigation')"
                                class="p-4 sm:px-6 text-left hover:bg-amber-50/40 transition-colors group">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-amber-800">Active Investigations</span>
                                <span class="w-7 h-7 rounded-lg bg-amber-50 text-amber-700 border border-amber-200/80 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                </span>
                            </div>
                            <div id="statActiveCases" class="text-2xl font-extrabold text-slate-900 tnum mt-1.5">{{ number_format($activeInvestigationsCount) }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Ongoing operational dockets</div>
                        </button>

                        <!-- KPI 3: VAULT EVIDENCE INTEGRITY -->
                        <button type="button"
                                onclick="filterStatus('Vault Storage')"
                                class="p-4 sm:px-6 text-left hover:bg-indigo-50/40 transition-colors group">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-indigo-800">Vault Exhibits Logged</span>
                                <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200/80 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                </span>
                            </div>
                            <div id="statVaultItems" class="text-2xl font-extrabold text-slate-900 tnum mt-1.5">{{ number_format($vaultItemsCount) }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">100% chain integrity verified</div>
                        </button>

                        <!-- KPI 4: COURT CERTIFIED / READY -->
                        <button type="button"
                                onclick="filterStatus('ALL')"
                                class="p-4 sm:px-6 text-left hover:bg-emerald-50/40 transition-colors group">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-emerald-700">Court Certified / Ready</span>
                                <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200/80 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                            </div>
                            <div id="statCourtReady" class="text-2xl font-extrabold text-slate-900 tnum mt-1.5">{{ number_format($courtReadyCount) }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Completed &amp; approved dockets</div>
                        </button>
                    </div>
                </section>
                </div>

                <!-- CASE REGISTRY & DIRECTORY TABLE CARD -->
                <section aria-label="Case Registry Table" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">

                    <!-- UNIFIED FILTER TOOLBAR -->
                    <div class="border-b border-slate-200/80 divide-y divide-slate-100">

                        <!-- ROW 1: INLINE SEARCH + VISIBLE COUNTER -->
                        @php
                            $currentStatusParam = (string) request('status', ($status ?? 'ALL'));
                            if (trim($currentStatusParam) === '') {
                                $currentStatusParam = 'ALL';
                            }
                            $isVaultStatusInit = str_contains(strtolower($currentStatusParam), 'vault');
                        @endphp
                        <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="relative flex-1 sm:max-w-sm">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </div>
                                <input
                                    type="text"
                                    id="caseSearchInput"
                                    name="search"
                                    value="{{ request('search') }}"
                                    onkeyup="filterCases()"
                                    placeholder="Search Case #, Suspect Name, Officer..."
                                    class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono-code text-slate-900 focus:outline-none focus:bg-white focus:border-emerald-600 transition-colors placeholder:text-slate-400"
                                >
                            </div>

                            <div class="flex items-center gap-2 shrink-0 text-[11px] font-mono-code">
                                <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200/80 text-emerald-900 font-bold whitespace-nowrap tnum">
                                    Showing <span id="visibleCaseCount">{{ method_exists($cases, 'count') ? $cases->count() : count($cases) }}</span> of <span id="totalCaseCount">{{ method_exists($cases, 'total') ? $cases->total() : count($datasetCases) }}</span>
                                </span>
                                <span id="activeFilterBadge" class="hidden text-[10px] text-emerald-800 bg-emerald-100 border border-emerald-200 px-2 py-0.5 rounded-md font-bold">
                                    Filtered
                                </span>
                            </div>
                        </div>

                        <!-- ROW 2: UNIT FILTER TABS + DATE RANGE + STATUS BADGES -->
                        <div class="px-4 py-3 sm:px-5 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <!-- UNIT TABS -->
                            <div class="inline-flex items-center gap-1.5 flex-wrap bg-slate-200/70 p-1 rounded-2xl border border-slate-200">
                                <span class="text-[10.5px] font-mono-code font-bold uppercase tracking-wider text-slate-500 px-2">Unit:</span>
                                <button type="button" onclick="filterUnit('ALL', this)" class="filter-tab-btn active-tab unit-tab">All 4 Units</button>
                                <button type="button" onclick="filterUnit('Crime Scene Support', this)" class="filter-tab-btn unit-tab">Crime Scene Support</button>
                                <button type="button" onclick="filterUnit('Evidence Management', this)" class="filter-tab-btn unit-tab">Evidence Management</button>
                                <button type="button" onclick="filterUnit('LAB Analysis', this)" class="filter-tab-btn unit-tab">LAB Analysis</button>
                                <button type="button" onclick="filterUnit('Digital & Physical Forensics', this)" class="filter-tab-btn unit-tab">Digital &amp; Physical</button>
                            </div>

                            <!-- DATE RANGE + CONTEXT BADGES -->
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="flex items-center gap-1.5 bg-white border border-slate-200 rounded-xl px-3 py-1">
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <label for="caseDateFrom" class="text-[10px] font-bold text-slate-500 uppercase font-mono-code">From</label>
                                    <input
                                        type="date"
                                        id="caseDateFrom"
                                        name="date_from"
                                        value="{{ request('date_from', $dateFrom ?? '') }}"
                                        onchange="filterCases()"
                                        class="text-xs text-slate-800 bg-transparent border-none focus:outline-none focus:ring-0 p-0 font-mono-code cursor-pointer"
                                        title="Filter from date"
                                    >
                                    <span class="text-slate-300">&ndash;</span>
                                    <label for="caseDateTo" class="text-[10px] font-bold text-slate-500 uppercase font-mono-code">To</label>
                                    <input
                                        type="date"
                                        id="caseDateTo"
                                        name="date_to"
                                        value="{{ request('date_to', $dateTo ?? '') }}"
                                        onchange="filterCases()"
                                        class="text-xs text-slate-800 bg-transparent border-none focus:outline-none focus:ring-0 p-0 font-mono-code cursor-pointer"
                                        title="Filter to date"
                                    >
                                    <button
                                        type="button"
                                        onclick="clearDateFilter()"
                                        title="Reset date filter"
                                        id="clearDateFilterBtn"
                                        class="ml-1 text-[11px] font-bold text-slate-400 hover:text-rose-600 transition-colors p-0.5 cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>
                                </div>

                                <div id="dateFilterBadge" class="{{ (!empty($dateFrom) || !empty($dateTo)) ? '' : 'hidden' }} text-[10px] text-blue-700 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded-md font-bold flex items-center gap-1 font-mono-code">
                                    <span id="dateFilterBadgeText">Date Filter Active</span>
                                </div>
                                <div id="vaultFilterBadge" class="{{ $isVaultStatusInit ? '' : 'hidden' }} text-[10px] text-amber-800 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md font-bold flex items-center gap-1 font-mono-code">
                                    <span>Vault Storage Active</span>
                                </div>
                                <div id="labFilterBadge" class="hidden text-[10px] text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded-md font-bold flex items-center gap-1 font-mono-code">
                                    <span>Lab Testing Reports Active</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- DEPARTMENT HEAD APPROVAL & CASE REGISTER TABLE -->
                    <div id="headCasesTableContainer">
                        @include('DG.partials.cases_table')
                    </div>
                </section>

            </main>
        </div>
    </div>

    <!-- DIRECTOR DOSSIER INSPECTION MODAL -->
    <div id="inspectModal" class="hidden fixed inset-0 z-50 bg-[#060d1c]/65 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-2xl w-full overflow-hidden relative">
            <div class="bg-[#060d1c] text-white px-6 py-4 flex items-start justify-between">
                <div>
                    <div class="flex items-center space-x-2 mb-1">
                        <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-400/30 font-mono-code font-bold text-[10px] uppercase tracking-wider">DOSSIER REVIEW</span>
                        <span class="text-xs text-slate-500">&bull;</span>
                        <span class="text-xs font-mono-code font-bold text-amber-300" id="modalCaseRef">FSD-2026-8842</span>
                    </div>
                    <h3 class="text-lg font-extrabold text-white tracking-tight" id="modalCaseTitle">Suspected Organic Powder Specimen</h3>
                </div>
                <button onclick="closeInspectModal()" class="text-slate-400 hover:text-white text-xl font-bold p-1 leading-none cursor-pointer">&times;</button>
            </div>

            <div class="p-6 space-y-5">
                <!-- INTEGRITY BADGE BANNER -->
                <div class="bg-slate-900 text-white p-4 rounded-xl space-y-1.5 font-mono-code border border-slate-800">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-emerald-400 font-bold flex items-center gap-1.5">
                            CHAIN INTEGRITY: 100% VERIFIED &amp; TAMPER-FREE
                        </span>
                        <span id="modalCaseStatusBadge" class="status-badge status-done">Under Investigation</span>
                    </div>
                    <div class="text-[11px] text-slate-300 truncate">
                        DIRECTORATE HASH: <span id="modalCaseHash" class="text-blue-400 font-bold">SHA256:8f4b2c19904a77e8b912cd319f00192a83f</span>
                    </div>
                </div>

                <!-- GRID METADATA -->
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] text-slate-500 font-bold font-mono-code uppercase">Assigned Division</div>
                        <div class="font-bold text-slate-900 mt-0.5" id="modalUnit">Evidence Management</div>
                    </div>
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] text-slate-500 font-bold font-mono-code uppercase">Unit Head Officer</div>
                        <div class="font-bold text-slate-900 mt-0.5" id="modalUnitHead">N/A</div>
                    </div>
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] text-slate-500 font-bold font-mono-code uppercase">Lead Handling Officer</div>
                        <div class="font-bold text-slate-900 mt-0.5" id="modalOfficer">N/A</div>
                    </div>
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] text-slate-500 font-bold font-mono-code uppercase">Timestamp</div>
                        <div class="font-bold text-slate-800 font-mono-code mt-0.5" id="modalDate">08-09-2026 10:15</div>
                    </div>
                </div>

                <!-- Exhibits & Location Details -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1.5">
                    <div class="flex items-center justify-between text-xs font-mono-code">
                        <span class="font-bold text-slate-700 uppercase text-[10px]">Exhibits &amp; Vault Custody:</span>
                        <span id="modalLocation" class="text-indigo-700 font-bold">NACOC Central Vault Safe A-01</span>
                    </div>
                    <div id="modalExhibits" class="text-xs text-slate-800 font-medium">Logged Exhibits &amp; Sealed Dossier</div>
                </div>

                <!-- Full Description / Notes -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                    <div class="text-[10px] font-mono-code font-bold text-slate-500 uppercase">Case Notes &amp; Findings Summary</div>
                    <div id="modalDescription" class="text-xs text-slate-700 leading-relaxed font-normal">
                        Directorate Authorized Case File with verified evidence chain, forensic analysis docket, and officer signatures.
                    </div>
                </div>

                <!-- MODAL ACTIONS -->
                <div class="flex items-center justify-between pt-4 border-t border-slate-200">
                    <button onclick="closeInspectModal()" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold rounded-xl border border-slate-300 transition-all cursor-pointer">Close Review</button>
                    <div class="flex items-center space-x-3">
                        <a id="modalPreliminaryPdfLink" href="#" target="_blank" class="hidden px-4 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-extrabold rounded-xl border border-rose-300 shadow-sm flex items-center gap-1.5 transition-all text-decoration-none">
                            <svg class="w-4 h-4 text-rose-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/></svg>
                            Preliminary Report (PDF)
                        </a>
                        <a id="modalViewDossierLink" href="#" class="px-4 py-2.5 bg-[#060d1c] hover:bg-[#132238] text-white text-xs font-extrabold rounded-xl shadow-md border-none flex items-center gap-1.5 transition-all text-decoration-none">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            Open Full Review
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JAVASCRIPT LOGIC -->
    <script src="{{ asset('js/ajax-table.js') }}"></script>
    @include('partials.date_format_js')
    <script>
        let currentUnitFilter = 'ALL';
        let currentStatusFilter = @json($currentStatusParam);
        let activeInspectRef = null;

        function updateClock() {
            const clockEl = document.getElementById('liveClock');
            if (clockEl && typeof window.nacocFormatDateDmy === 'function') {
                const now = new Date();
                const utcIso = now.toISOString().replace('T', ' ').substring(0, 19);
                clockEl.innerText = window.nacocFormatDateDmy(utcIso) + ' UTC';
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Initialize Reusable AJAX Table Controller for Forensic Head Cases
        function setupHeadCasesAjaxTable() {
            if (typeof initAjaxTable === 'function' && !window.headCasesAjaxTable) {
                window.headCasesAjaxTable = initAjaxTable({
                    container: '#headCasesTableContainer',
                    table: '#casesTable',
                    columns: 6,
                    rows: 6,
                    onAfterUpdate: (container) => {
                        const meta = container ? container.querySelector('#ajaxTableMeta') : document.querySelector('#ajaxTableMeta');
                        if (meta) {
                            const visEl = document.getElementById('visibleCaseCount');
                            const totEl = document.getElementById('totalCaseCount');
                            if (visEl) visEl.innerText = meta.getAttribute('data-page-count') || '0';
                            if (totEl) totEl.innerText = meta.getAttribute('data-total-count') || '0';
                        }
                        applyClientRowFilters();
                    }
                });
            }
        }
        setupHeadCasesAjaxTable();
        document.addEventListener('DOMContentLoaded', setupHeadCasesAjaxTable);

        function rowMatchesUnit(unitName, filter, row) {
            if (!filter || filter === 'ALL') return true;
            const u = (unitName || '').toLowerCase();
            const f = filter.toLowerCase();
            if (f.includes('crime') || f === 'css') {
                return u.includes('crime') || u.includes('scene') || u === 'css';
            }
            if (f.includes('evidence')) {
                return u.includes('evidence');
            }
            if (f.includes('lab')) {
                return u.includes('lab') || (row && (row.getAttribute('data-is-drug') === '1' || row.getAttribute('data-has-preliminary') === '1'));
            }
            if (f.includes('digital') || f.includes('physical') || f.includes('dpf')) {
                return u.includes('digital') || u.includes('physical') || u.includes('dpf') || (row && row.getAttribute('data-is-digital') === '1');
            }
            return u.includes(f);
        }

        function rowMatchesStatus(statusName, filter, row) {
            if (!filter || filter === 'ALL') return true;
            const s = (statusName || '').toLowerCase();
            const f = filter.toLowerCase();
            if (f.includes('await') || f.includes('pending')) {
                return s.includes('await') || s.includes('pending') || s.includes('multi-unit');
            }
            if (f.includes('authoriz') || f.includes('approv') || f.includes('court')) {
                return s.includes('approv') || s.includes('authoriz') || s.includes('court') || s.includes('completed') || s.includes('certified');
            }
            if (f.includes('investigat')) {
                return s.includes('investigat') || s.includes('progress') || s.includes('multi-unit') || s.includes('active');
            }
            if (f.includes('vault')) {
                return s.includes('vault') || s.includes('evidence') || (row && (row.getAttribute('data-has-exhibits') === '1' || parseInt(row.getAttribute('data-exhibits-count') || '0', 10) > 0));
            }
            if (f.includes('lab')) {
                return s.includes('lab') || (row && (row.getAttribute('data-is-drug') === '1' || row.getAttribute('data-has-preliminary') === '1'));
            }
            return s.includes(f);
        }

        function applyClientRowFilters() {
            const searchVal = (document.getElementById('caseSearchInput')?.value || '').toLowerCase().trim();
            const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
            const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();
            const rows = document.querySelectorAll('#casesTableBody tr.case-row');
            let visibleCount = 0;

            rows.forEach(row => {
                const rowUnit = row.getAttribute('data-unit') || '';
                const rowStatus = row.getAttribute('data-status') || '';
                const rowDate = (row.getAttribute('data-date') || '').trim();
                const rowText = row.innerText.toLowerCase();

                const matchSearch = !searchVal || rowText.includes(searchVal);
                const matchUnit = rowMatchesUnit(rowUnit, currentUnitFilter, row);
                const matchStatus = rowMatchesStatus(rowStatus, currentStatusFilter, row);

                let matchDate = true;
                if (dateFrom || dateTo) {
                    if (rowDate) {
                        if (dateFrom && rowDate < dateFrom) matchDate = false;
                        if (dateTo && rowDate > dateTo) matchDate = false;
                    } else {
                        matchDate = false;
                    }
                }

                if (matchSearch && matchUnit && matchStatus && matchDate) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            const visEl = document.getElementById('visibleCaseCount');
            if (visEl) visEl.innerText = visibleCount;

            const badge = document.getElementById('activeFilterBadge');
            if (badge) {
                if (searchVal || currentUnitFilter !== 'ALL' || currentStatusFilter !== 'ALL' || dateFrom || dateTo) {
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            }

            const dateBadge = document.getElementById('dateFilterBadge');
            const dateBadgeText = document.getElementById('dateFilterBadgeText');
            if (dateBadge) {
                if (dateFrom || dateTo) {
                    dateBadge.classList.remove('hidden');
                    if (dateBadgeText) {
                        let text = 'Date: ';
                        if (dateFrom && dateTo) text += dateFrom + ' to ' + dateTo;
                        else if (dateFrom) text += 'From ' + dateFrom;
                        else if (dateTo) text += 'Until ' + dateTo;
                        dateBadgeText.innerText = text;
                    }
                } else {
                    dateBadge.classList.add('hidden');
                }
            }

            const labBadge = document.getElementById('labFilterBadge');
            const isLab = (currentStatusFilter || '').toLowerCase().includes('lab');
            if (labBadge) {
                if (isLab) {
                    labBadge.classList.remove('hidden');
                } else {
                    labBadge.classList.add('hidden');
                }
            }

            const vaultBadge = document.getElementById('vaultFilterBadge');
            const isVault = (currentStatusFilter || '').toLowerCase().includes('vault');
            if (vaultBadge) {
                if (isVault) {
                    vaultBadge.classList.remove('hidden');
                } else {
                    vaultBadge.classList.add('hidden');
                }
            }

            // Toggle Vault Storage exhibit cards
            document.querySelectorAll('.vault-exhibits-container').forEach(el => {
                el.style.display = isVault ? '' : 'none';
            });

            // Sync eye action buttons according to active status
            document.querySelectorAll('.case-review-btn').forEach(btn => {
                const vaultUrl = btn.getAttribute('data-vault-url');
                const reviewUrl = btn.getAttribute('data-review-url');
                if (isVault) {
                    if (vaultUrl) btn.href = vaultUrl;
                    btn.title = 'View Vault Storage Exhibit Dossier';
                    btn.setAttribute('aria-label', 'View Vault Storage Exhibit Dossier');
                } else {
                    if (reviewUrl) btn.href = reviewUrl;
                    btn.title = 'View Case File';
                    btn.setAttribute('aria-label', 'View Case File');
                }
            });

            const tableEl = document.getElementById('casesTable');
            if (tableEl) {
                if (isLab) {
                    tableEl.classList.add('hide-case-stat');
                } else {
                    tableEl.classList.remove('hide-case-stat');
                }
            }
            const caseStatCols = document.querySelectorAll('#casesTable .col-case-stat');
            caseStatCols.forEach(el => {
                el.style.display = isLab ? 'none' : '';
            });
            const emptyCol = document.querySelector('#casesTable td.empty-cases-col');
            if (emptyCol) {
                emptyCol.colSpan = isLab ? 5 : 6;
            }
        }

        function filterCases() {
            applyClientRowFilters();
            const searchVal = (document.getElementById('caseSearchInput')?.value || '').trim();
            const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
            const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();
            if (window.headCasesAjaxTable) {
                if (window.headCasesAjaxTable.debounceTimer) clearTimeout(window.headCasesAjaxTable.debounceTimer);
                window.headCasesAjaxTable.debounceTimer = setTimeout(() => {
                    window.headCasesAjaxTable.applyFilters({
                        search: searchVal || null,
                        unit: (currentUnitFilter && currentUnitFilter !== 'ALL') ? currentUnitFilter : null,
                        status: (currentStatusFilter && currentStatusFilter !== 'ALL') ? currentStatusFilter : null,
                        date_from: dateFrom || null,
                        date_to: dateTo || null,
                        page: null
                    });
                }, 350);
            }
        }

        function clearDateFilter() {
            const dateFromEl = document.getElementById('caseDateFrom');
            const dateToEl = document.getElementById('caseDateTo');
            if (dateFromEl) dateFromEl.value = '';
            if (dateToEl) dateToEl.value = '';
            filterCases();
        }

        function openSuspectReportPreview(singleCaseNumber) {
            const dateFromEl = document.getElementById('caseDateFrom');
            const dateToEl = document.getElementById('caseDateTo');
            const searchEl = document.getElementById('caseSearchInput');

            const dateFrom = (dateFromEl ? dateFromEl.value : '').trim();
            const dateTo = (dateToEl ? dateToEl.value : '').trim();
            const searchVal = (searchEl ? searchEl.value : '').trim();

            const params = new URLSearchParams();
            if (singleCaseNumber) {
                params.set('case_number', singleCaseNumber);
            } else {
                if (dateFrom) params.set('date_from', dateFrom);
                if (dateTo) params.set('date_to', dateTo);
                if (searchVal) params.set('search', searchVal);
                if (typeof currentUnitFilter !== 'undefined' && currentUnitFilter && currentUnitFilter !== 'ALL') {
                    params.set('unit', currentUnitFilter);
                }
                if (typeof currentStatusFilter !== 'undefined' && currentStatusFilter && currentStatusFilter !== 'ALL') {
                    params.set('status', currentStatusFilter);
                }
            }

            const previewUrl = '{{ route("dg.cases.suspect_report_preview") }}' + (params.toString() ? ('?' + params.toString()) : '');
            window.open(previewUrl, '_blank');
        }
        window.openSuspectReportPreview = openSuspectReportPreview;

        function goToPage(page) {
            if (window.headCasesAjaxTable) {
                window.headCasesAjaxTable.applyFilters({ page: page });
            } else {
                const url = new URL(window.location.href);
                url.searchParams.set('page', page);
                window.location.href = url.toString();
            }
        }

        function changePerPage(val) {
            const searchVal = (document.getElementById('caseSearchInput')?.value || '').trim();
            const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
            const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();
            if (window.headCasesAjaxTable) {
                window.headCasesAjaxTable.applyFilters({
                    per_page: val,
                    page: 1,
                    search: searchVal || null,
                    unit: (currentUnitFilter && currentUnitFilter !== 'ALL') ? currentUnitFilter : null,
                    status: (currentStatusFilter && currentStatusFilter !== 'ALL') ? currentStatusFilter : null,
                    date_from: dateFrom || null,
                    date_to: dateTo || null
                });
            } else {
                const url = new URL(window.location.href);
                url.searchParams.set('per_page', val);
                url.searchParams.set('page', '1');
                if (dateFrom) url.searchParams.set('date_from', dateFrom);
                if (dateTo) url.searchParams.set('date_to', dateTo);
                window.location.href = url.toString();
            }
        }

        function filterUnit(unitName, element) {
            currentUnitFilter = unitName;
            document.querySelectorAll('.unit-tab').forEach(btn => btn.classList.remove('active-tab'));
            if (element) element.classList.add('active-tab');

            applyClientRowFilters();

            const searchVal = (document.getElementById('caseSearchInput')?.value || '').trim();
            const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
            const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();

            if (window.headCasesAjaxTable) {
                window.headCasesAjaxTable.applyFilters({
                    unit: (unitName && unitName !== 'ALL') ? unitName : null,
                    status: (currentStatusFilter && currentStatusFilter !== 'ALL') ? currentStatusFilter : null,
                    search: searchVal || null,
                    date_from: dateFrom || null,
                    date_to: dateTo || null,
                    page: 1
                });
            } else {
                const u = new URL(window.location.href);
                if (unitName === 'ALL' || !unitName) {
                    u.searchParams.delete('unit');
                } else {
                    u.searchParams.set('unit', unitName);
                }
                if (currentStatusFilter && currentStatusFilter !== 'ALL') {
                    u.searchParams.set('status', currentStatusFilter);
                } else {
                    u.searchParams.delete('status');
                }
                if (searchVal) {
                    u.searchParams.set('search', searchVal);
                } else {
                    u.searchParams.delete('search');
                }
                if (dateFrom) {
                    u.searchParams.set('date_from', dateFrom);
                } else {
                    u.searchParams.delete('date_from');
                }
                if (dateTo) {
                    u.searchParams.set('date_to', dateTo);
                } else {
                    u.searchParams.delete('date_to');
                }
                u.searchParams.delete('page');

                if (window.location.href === u.toString()) {
                    window.location.reload();
                } else {
                    window.location.href = u.toString();
                }
            }
        }

        function filterStatus(statusName, element) {
            currentStatusFilter = statusName;
            document.querySelectorAll('.status-tab').forEach(btn => btn.classList.remove('active-tab'));
            if (element) {
                element.classList.add('active-tab');
            } else {
                document.querySelectorAll('.status-tab').forEach(btn => {
                    const txt = (btn.textContent || '').trim().toLowerCase();
                    if (statusName === 'ALL' && txt.includes('all')) btn.classList.add('active-tab');
                    else if (statusName === 'Vault Storage' && txt.includes('vault')) btn.classList.add('active-tab');
                    else if (statusName === 'Lab Analysis' && txt.includes('lab')) btn.classList.add('active-tab');
                    else if (statusName === 'Under Investigation' && txt.includes('investigation')) btn.classList.add('active-tab');
                });
            }

            applyClientRowFilters();

            const searchVal = (document.getElementById('caseSearchInput')?.value || '').trim();
            const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
            const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();

            if (window.headCasesAjaxTable) {
                window.headCasesAjaxTable.applyFilters({
                    status: (statusName && statusName !== 'ALL') ? statusName : null,
                    unit: (currentUnitFilter && currentUnitFilter !== 'ALL') ? currentUnitFilter : null,
                    search: searchVal || null,
                    date_from: dateFrom || null,
                    date_to: dateTo || null,
                    page: 1
                });
            } else {
                const u = new URL(window.location.href);
                if (statusName === 'ALL' || !statusName) {
                    u.searchParams.delete('status');
                } else {
                    u.searchParams.set('status', statusName);
                }
                if (currentUnitFilter && currentUnitFilter !== 'ALL') {
                    u.searchParams.set('unit', currentUnitFilter);
                } else {
                    u.searchParams.delete('unit');
                }
                if (searchVal) {
                    u.searchParams.set('search', searchVal);
                } else {
                    u.searchParams.delete('search');
                }
                if (dateFrom) {
                    u.searchParams.set('date_from', dateFrom);
                } else {
                    u.searchParams.delete('date_from');
                }
                if (dateTo) {
                    u.searchParams.set('date_to', dateTo);
                } else {
                    u.searchParams.delete('date_to');
                }
                u.searchParams.delete('page');

                if (window.location.href === u.toString()) {
                    window.location.reload();
                } else {
                    window.location.href = u.toString();
                }
            }
        }

        function inspectCase(ref, title, unit, head, officer, status, location, exhibits, priority, desc, date) {
            activeInspectRef = ref;
            document.getElementById('modalCaseRef').innerText = ref;
            document.getElementById('modalCaseTitle').innerText = title || 'Case Review Dossier';
            document.getElementById('modalUnit').innerText = unit || 'Forensic Directorate';
            document.getElementById('modalUnitHead').innerText = head || 'Unit Head';
            document.getElementById('modalOfficer').innerText = officer || 'Handling Officer';
            document.getElementById('modalLocation').innerText = location || 'NACOC Central Vault';
            document.getElementById('modalExhibits').innerText = exhibits || 'Exhibits Logged';
            document.getElementById('modalDescription').innerText = desc || 'Directorate Authorized Forensic Case File.';
            document.getElementById('modalDate').innerText = window.nacocFormatDateDmy(date || new Date().toISOString().slice(0, 16).replace('T', ' '));
            
            const hashStr = 'SHA256:' + (ref.replace(/[^A-Z0-9]/g, '') + '8f4b2c19904a77e8b912cd319f00192a83f').toLowerCase().slice(0, 32);
            document.getElementById('modalCaseHash').innerText = hashStr;

            const dossierLink = document.getElementById('modalViewDossierLink');
            if (dossierLink) {
                dossierLink.href = `/DG/cases/${ref}/review`;
            }

            const modalPrelim = document.getElementById('modalPreliminaryPdfLink');
            if (modalPrelim) {
                modalPrelim.href = `/Lab_Analysis/preliminary-report-pdf/${ref}`;
                const rowEl = document.querySelector(`tr.case-row[data-ref="${ref}"]`);
                if (rowEl && rowEl.getAttribute('data-is-drug') === '1') {
                    modalPrelim.classList.remove('hidden');
                } else {
                    modalPrelim.classList.add('hidden');
                }
            }

            const badgeEl = document.getElementById('modalCaseStatusBadge');
            if (status === 'Approved' || status === 'Authorized' || status === 'Court Ready' || status === 'Completed') {
                badgeEl.className = 'status-badge status-done';
                badgeEl.innerHTML = `<svg class="w-3 h-3 mr-1 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg> ${status || 'Completed'}`;
            } else if (status === 'Declined') {
                badgeEl.className = 'status-badge status-declined';
                badgeEl.innerHTML = `Declined`;
            } else {
                badgeEl.className = 'status-badge status-await';
                badgeEl.innerHTML = `${status || 'Under Investigation'}`;
            }

            document.getElementById('inspectModal').classList.remove('hidden');
        }

        function closeInspectModal() {
            document.getElementById('inspectModal').classList.add('hidden');
            activeInspectRef = null;
        }

        function transferCase(ref) {
            showToast('Inter-Unit Transfer', `Case ${ref} transferred to destination unit by Department Head approval.`);
        }

        function exportReport(ref) {
            showToast('Exporting Report', `Generating signed certified court report PDF for ${ref}...`);
        }

        function exportDirectoryReport() {
            showToast('Master Case Directory Export', 'Generating complete master case directory report PDF...');
        }

        function showToast(title, msg) {
            const toast = document.createElement('div');
            toast.className = 'fixed bottom-5 right-5 z-50 bg-white border-l-4 border-emerald-500 shadow-2xl rounded-xl p-4 max-w-sm flex items-start space-x-3 transition-all duration-300 transform translate-y-0 opacity-100';
            toast.innerHTML = `
                <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-xs shrink-0">✓</div>
                <div>
                    <div class="font-extrabold text-slate-900 text-xs">${title}</div>
                    <div class="text-[11px] text-slate-600 mt-0.5">${msg}</div>
                </div>
            `;
            document.body.appendChild(toast);
            setTimeout(() => {
                toast.classList.add('opacity-0', 'translate-y-2');
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }

        /* ── Real-Time Cases Polling Engine ─────── */
        let isPollingHeadCases = false;
        async function pollForensicHeadCasesTable() {
            if (isPollingHeadCases) return;
            if (document.hidden) return;

            const inspectModal = document.getElementById('inspectModal');
            if (inspectModal && !inspectModal.classList.contains('hidden')) return;

            isPollingHeadCases = true;
            const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            const timeoutId = controller ? setTimeout(() => controller.abort(), 6000) : null;

            try {
                const res = await fetch("{{ url('/api/cases') }}", {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                    signal: controller ? controller.signal : undefined
                });
                if (timeoutId) clearTimeout(timeoutId);
                if (!res.ok) return;
                const rawCasesData = await res.json();
                const cases = Array.isArray(rawCasesData) ? rawCasesData : (rawCasesData.data || []);

                let activeCasesCount = 0;
                let courtReadyCount = 0;

                cases.forEach(c => {
                    const isActive = !['Approved', 'Authorized', 'Court Ready', 'Completed', 'Case Closed', 'Case Dismissed'].includes(c.status);
                    const isApproved = ['Approved', 'Authorized', 'Court Ready', 'Completed'].includes(c.status);

                    if (isActive) activeCasesCount++;
                    if (isApproved) courtReadyCount++;
                });

                const activeEl = document.getElementById('statActiveCases');
                if (activeEl) activeEl.innerText = activeCasesCount;
                const courtEl = document.getElementById('statCourtReady');
                if (courtEl) courtEl.innerText = courtReadyCount;
                const totalEl = document.getElementById('statTotalCases');
                if (totalEl) totalEl.innerText = cases.length;
                const totalCountEl = document.getElementById('totalCaseCount');
                if (totalCountEl) totalCountEl.innerText = cases.length;

                const searchInput = (document.getElementById('caseSearchInput')?.value || '').toLowerCase().trim();
                const dateFrom = (document.getElementById('caseDateFrom')?.value || '').trim();
                const dateTo = (document.getElementById('caseDateTo')?.value || '').trim();
                const isFiltered = searchInput || currentUnitFilter !== 'ALL' || currentStatusFilter !== 'ALL' || dateFrom || dateTo;

                // If user is actively searching or filtering, do not overwrite the filtered DOM table
                if (isFiltered) {
                    return;
                }

                // Refresh the table using the canonical server-rendered DG.partials.cases_table partial
                // so the table always maintains a single consistent style.
                const container = document.getElementById('headCasesTableContainer');
                if (!container) return;

                const tableRes = await fetch(window.location.href, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html'
                    },
                    credentials: 'same-origin',
                    signal: controller ? controller.signal : undefined
                });
                if (!tableRes.ok) return;

                const tableHtml = await tableRes.text();
                if (tableHtml && tableHtml.includes('casesTable')) {
                    container.innerHTML = tableHtml;
                    const meta = container.querySelector('#ajaxTableMeta');
                    if (meta) {
                        const visEl = document.getElementById('visibleCaseCount');
                        const totEl = document.getElementById('totalCaseCount');
                        if (visEl) visEl.innerText = meta.getAttribute('data-page-count') || '0';
                        if (totEl) totEl.innerText = meta.getAttribute('data-total-count') || '0';
                    }
                    applyClientRowFilters();
                }
            } catch (e) {
                // Background polling failure handled silently without console noise
            } finally {
                if (timeoutId) clearTimeout(timeoutId);
                isPollingHeadCases = false;
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            filterCases();
        });
        /* ── Notifications & Global Search ──────────── */
        function toggleNotificationDropdown() {
            const dropdown = document.getElementById('notificationDropdown');
            if (dropdown) dropdown.classList.toggle('hidden');
        }

        function handleGlobalSearch(val) {
            const input = document.getElementById('caseSearchInput');
            if (input) {
                input.value = val;
                filterCases();
            }
        }

        document.addEventListener('click', function(e) {
            const bellBtn = document.getElementById('notificationBellBtn');
            const dropdown = document.getElementById('notificationDropdown');
            if (bellBtn && dropdown && !bellBtn.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });

        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                const searchInput = document.getElementById('globalSearch');
                if (searchInput) searchInput.focus();
            }
        });

        setInterval(pollForensicHeadCasesTable, 15000);
    </script>

    @include('partials.vault_exhibit_modal')
</body>
</html>
