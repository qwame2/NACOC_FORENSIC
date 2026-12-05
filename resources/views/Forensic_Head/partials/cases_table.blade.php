@php
    $cases = $cases ?? collect();
    $statusParam = strtolower((string) request()->input('status', ($status ?? '')));
    $isLabTestingFilter = str_contains($statusParam, 'lab');
    $isVaultStatusActive = str_contains($statusParam, 'vault');
@endphp

<!-- FORENSIC DIRECTORATE NATIONAL CASE REGISTER TABLE -->
<div class="overflow-x-auto">
    <table class="w-full text-left border-collapse text-xs text-slate-700 {{ $isLabTestingFilter ? 'hide-case-stat' : '' }}" id="casesTable">
        <thead>
            <tr class="bg-slate-50/95 border-b border-slate-200/90 text-slate-500 font-mono-code font-bold uppercase text-[10.5px] tracking-wider select-none">
                <th class="py-3.5 px-5 whitespace-nowrap">Case Ref &amp; Logged</th>
                <th class="py-3.5 px-4">Case Dossier &amp; Unit</th>
                <th class="py-3.5 px-4">Custodial Subject(s)</th>
                <th class="py-3.5 px-4">Suspect Disposition</th>
                @if(!$isLabTestingFilter)
                    <th class="py-3.5 px-4 text-center whitespace-nowrap col-case-stat">Case Status</th>
                @endif
                <th class="py-3.5 px-5 text-right whitespace-nowrap">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white" id="casesTableBody">
            @forelse($cases as $case)
                @php
                    $priorityUpper = \App\Models\ForensicCase::normalizePriority($case->priority ?? 'HIGH');
                    $priorityClass = $priorityUpper === 'HIGH'
                        ? 'bg-amber-100 text-amber-800 border-amber-200'
                        : 'bg-slate-100 text-slate-700 border-slate-300';

                    $dDataHead = is_array($case->docket_data)
                        ? $case->docket_data
                        : (json_decode($case->docket_data ?? '[]', true) ?: []);

                    $rawCaseDate = !empty($case->incident_date)
                        ? (string) $case->incident_date
                        : ($case->created_at ? $case->created_at->format('Y-m-d') : date('Y-m-d'));
                    $caseTs = strtotime($rawCaseDate);
                    $caseDateDisplay = ($caseTs && $caseTs > 0) ? date('d-m-Y', $caseTs) : date('d-m-Y');
                    $sceneLoc = trim((string) ($case->raid_location ?: ($case->seizure_location ?? ($case->incident_scene ?? ''))));

                    $suspectDisplayName = $case->suspect_name ?? 'Unassigned Target';
                    $frontPic = $case->mugshot_front
                        ?? ($case->photo
                        ?? ($dDataHead['mugshot_front']
                        ?? ($dDataHead['photo']
                        ?? ($dDataHead['mugshots']['front']
                        ?? ($dDataHead['suspects'][0]['mugshot_front']
                        ?? ($dDataHead['suspects'][0]['photo'] ?? null))))));
                    if (!$frontPic && !empty($case->evidence_photos)) {
                        $evArr = is_array($case->evidence_photos)
                            ? $case->evidence_photos
                            : (json_decode($case->evidence_photos ?? '[]', true) ?: []);
                        if (!empty($evArr[0])) {
                            $frontPic = $evArr[0];
                        }
                    }
                    $frontPic = \App\Services\CasePhotoResolver::resolveMugshotUrl($frontPic);

                    $suspectsArray = !empty($dDataHead['suspects']) && is_array($dDataHead['suspects'])
                        ? array_values(array_filter($dDataHead['suspects'], fn($s) => !empty($s['suspect_name'])))
                        : [];
                    if (empty($suspectsArray)) {
                        $suspectsArray = [[
                            'suspect_name'  => $suspectDisplayName,
                            'suspect_alias' => $case->suspect_alias ?? 'N/A',
                            'mugshot_front' => $frontPic,
                            'is_associate'  => false,
                        ]];
                    }

                    $suspectPics = [];
                    foreach ($suspectsArray as $sIdx => $sItem) {
                        $p = $sItem['mugshot_front']
                            ?? ($sItem['photo']
                            ?? ($sItem['mugshots']['front']
                            ?? ($sIdx === 0 ? $frontPic : null)));
                        if (!$p && $sIdx === 0 && !empty($case->evidence_photos)) {
                            $evArr = is_array($case->evidence_photos)
                                ? $case->evidence_photos
                                : (json_decode($case->evidence_photos ?? '[]', true) ?: []);
                            if (!empty($evArr[0])) {
                                $p = $evArr[0];
                            }
                        }
                        $p = \App\Services\CasePhotoResolver::resolveMugshotUrl($p);
                        $suspectPics[] = [
                            'name'         => $sItem['suspect_name'] ?? ('Suspect #' . ($sIdx + 1)),
                            'alias'        => $sItem['suspect_alias'] ?? 'N/A',
                            'pic'          => $p,
                            'is_associate' => !empty($sItem['is_associate'])
                                || (!empty($sItem['association_role']) && strtolower($sItem['association_role']) !== 'primary suspect'),
                        ];
                    }
                    $allAliases = array_values(array_filter(array_map(
                        fn($sp) => !empty($sp['alias']) && $sp['alias'] !== 'N/A' ? $sp['alias'] : null,
                        $suspectPics
                    )));
                    $aliasDisplay = !empty($allAliases) ? implode(', ', $allAliases) : ($case->suspect_alias ?? 'N/A');

                    $isDrugCase = false;
                    if (method_exists($case, 'isDrugCase')) {
                        $isDrugCase = $case->isDrugCase();
                    }
                    if (!$isDrugCase && method_exists($case, 'classifyExhibits')) {
                        $flags = $case->classifyExhibits();
                        $isDrugCase = !empty($flags['has_drug']);
                    }
                    if (!$isDrugCase) {
                        $txtCheck = strtolower(($case->title ?? '') . ' ' . ($case->exhibits_summary ?? '') . ' ' . ($case->commodity_name ?? '') . ' ' . ($case->substance_name ?? ''));
                        foreach (['cocaine', 'heroin', 'cannabis', 'weed', 'meth', 'substance', 'narcotic', 'drug', 'powder', 'organic powder', 'white powder', 'crystal'] as $kw) {
                            if (str_contains($txtCheck, $kw)) {
                                $isDrugCase = true;
                                break;
                            }
                        }
                    }

                    $hasPrelimReport = false;
                    try {
                        $hasPrelimReport = \App\Models\SuspectPreliminaryReport::forCase($case->case_number, $case->id)->exists();
                    } catch (\Throwable $e) {
                        $hasPrelimReport = false;
                    }
                    $showPrelimReport = ($isDrugCase || $hasPrelimReport);

                    $isDigitalCase = false;
                    if (method_exists($case, 'isDigitalCase')) {
                        $isDigitalCase = $case->isDigitalCase();
                    }
                    if (!$isDigitalCase && method_exists($case, 'classifyExhibits')) {
                        $flags = $case->classifyExhibits();
                        $isDigitalCase = !empty($flags['has_electronic']);
                    }
                    if (!$isDigitalCase) {
                        $cUnitLower = strtolower($case->unit_name ?? '');
                        if (str_contains($cUnitLower, 'digital') || str_contains($cUnitLower, 'physical') || str_contains($cUnitLower, 'dpf')) {
                            $isDigitalCase = true;
                        }
                    }
                    if (!$isDigitalCase) {
                        try {
                            $isDigitalCase = \App\Models\DpfReport::forCase($case->id, $case->case_number) !== null;
                        } catch (\Throwable $e) {}
                    }

                    $sDispRaw = $case->suspect_disposition ?? 'Active — Under Investigation';
                    $sDispNorm = \App\Models\ForensicCase::normalizeSuspectDisposition($sDispRaw);

                    $caseExhibits = method_exists($case, 'getAllCaseExhibits') ? $case->getAllCaseExhibits() : [];
                    $detailedExhibits = method_exists($case, 'getDetailedSuspectExhibits') ? $case->getDetailedSuspectExhibits() : [];
                    $dgVaultUrl = url('/Forensic_Head/cases/' . $case->case_number . '/vault-exhibits');
                    $dgReviewUrl = url('/Forensic_Head/cases/' . $case->case_number . '/review');
                    $eyeHref = $isVaultStatusActive ? $dgVaultUrl : $dgReviewUrl;
                    $eyeTitle = $isVaultStatusActive ? 'View Vault Storage Exhibit Dossier' : 'View Suspect Case File';

                    $suspectModalPayload = [
                        'case_number' => $case->case_number,
                        'title' => $case->title ?? 'Case File',
                        'unit_name' => $case->unit_name ?? 'Evidence Management',
                        'priority' => $case->priority ?? 'HIGH',
                        'suspect_name' => $suspectDisplayName,
                        'suspect_alias' => $aliasDisplay ?? 'N/A',
                        'suspect_disposition' => $sDispNorm ?? 'Under Investigation',
                        'suspect_pic' => $frontPic,
                        'raid_location' => $case->raid_location ?: 'Location Undisclosed',
                        'review_url' => $dgReviewUrl,
                        'exhibits' => $detailedExhibits,
                    ];
                    $rowDateRaw = $case->created_at
                        ?: ($case->incident_date ? \Carbon\Carbon::parse($case->incident_date) : ($case->seizure_date ? \Carbon\Carbon::parse($case->seizure_date) : null));
                    $rowDateStr = $rowDateRaw ? (\Carbon\Carbon::parse($rowDateRaw)->format('Y-m-d')) : '';
                @endphp
                <tr class="group hover:bg-slate-50/90 transition-colors case-row"
                    data-ref="{{ $case->case_number }}"
                    data-unit="{{ $case->unit_name }}"
                    data-status="{{ $case->status }}"
                    data-date="{{ $rowDateStr }}"
                    data-is-digital="{{ $isDigitalCase ? '1' : '0' }}"
                    data-is-drug="{{ $showPrelimReport ? '1' : '0' }}"
                    data-has-preliminary="{{ $hasPrelimReport ? '1' : '0' }}"
                    data-has-exhibits="{{ count($caseExhibits) > 0 ? '1' : '0' }}"
                    data-exhibits-count="{{ count($caseExhibits) }}"
                    data-vault-payload="{{ base64_encode(json_encode($suspectModalPayload, JSON_UNESCAPED_UNICODE)) }}">

                    {{-- COL 1: CASE REF & LOGGED DATE --}}
                    <td class="py-4 px-5 align-top whitespace-nowrap">
                        <div class="flex items-center gap-1.5">
                            <a href="{{ $eyeHref }}"
                               data-vault-url="{{ $dgVaultUrl }}"
                               data-review-url="{{ $dgReviewUrl }}"
                               onclick="handleCaseEyeClick(event, this)"
                               class="case-review-btn font-bold font-mono-code text-emerald-800 hover:text-emerald-600 hover:underline text-xs tracking-tight">
                                {{ $case->case_number }}
                            </a>
                        </div>

                        <div class="flex items-center gap-1.5 mt-1.5">
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-mono-code font-bold border {{ $priorityClass }}">
                                {{ $priorityUpper }}
                            </span>
                            @if(!empty($case->is_multiple) || count($suspectPics) > 1)
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-mono-code font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                    MULTI ({{ count($suspectPics) }})
                                </span>
                            @endif
                        </div>

                        <div class="mt-1.5 text-[11px] font-mono-code font-semibold text-slate-700">
                            {{ $caseDateDisplay }}
                        </div>
                    </td>

                    {{-- COL 2: CASE DOSSIER & UNIT --}}
                    <td class="py-4 px-4 align-top min-w-[220px] max-w-[300px]">
                        <div class="font-bold text-slate-900 text-xs leading-snug line-clamp-2">
                            {{ $case->title ?: 'Forensic Investigation Docket' }}
                        </div>
                        <div class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200/90 text-slate-700 font-mono-code text-[10px] font-semibold">
                                {{ $case->unit_name ?? 'Crime Scene Support' }}
                            </span>
                            @if(!empty($case->laboratory_number))
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-800 font-mono-code text-[10px] font-bold">
                                    {{ $case->laboratory_number }}
                                </span>
                            @endif
                        </div>
                        @if($sceneLoc !== '')
                            <div class="text-[10.5px] text-slate-500 truncate max-w-[260px] mt-1" title="{{ $sceneLoc }}">
                                Scene: <span class="text-slate-700 font-medium">{{ $sceneLoc }}</span>
                            </div>
                        @elseif(!empty($case->submitting_officer))
                            <div class="text-[10.5px] text-slate-500 truncate max-w-[260px] mt-1">
                                Officer: <span class="text-slate-700 font-medium">{{ $case->submitting_officer }}</span>
                            </div>
                        @endif

                        @if(!empty($caseExhibits))
                            <div class="mt-2.5 pt-2 border-t border-slate-200/80 space-y-1.5 vault-exhibits-container {{ $isVaultStatusActive ? '' : 'hidden' }}" style="{{ $isVaultStatusActive ? '' : 'display: none;' }}">
                                <div class="flex items-center justify-between text-[10px] font-mono-code font-bold text-slate-600">
                                    <span class="flex items-center gap-1 text-amber-700">
                                        <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                        </svg>
                                        <span>Vault Exhibits ({{ count($caseExhibits) }})</span>
                                    </span>
                                    <span class="text-[8.5px] px-1.5 py-0.2 rounded font-black bg-amber-50 text-amber-800 border border-amber-200 uppercase tracking-wider">In Vault Custody</span>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($caseExhibits as $exItem)
                                        @php
                                            $exCat = strtolower($exItem['category'] ?? 'general');
                                            $catBadge = match(true) {
                                                str_contains($exCat, 'drug') || str_contains($exCat, 'narcotic') => 'bg-rose-50 text-rose-800 border-rose-200',
                                                str_contains($exCat, 'weapon') || str_contains($exCat, 'firearm') => 'bg-amber-50 text-amber-900 border-amber-200',
                                                str_contains($exCat, 'device') || str_contains($exCat, 'electron') || str_contains($exCat, 'phone') => 'bg-purple-50 text-purple-800 border-purple-200',
                                                str_contains($exCat, 'vehic') || str_contains($exCat, 'car') => 'bg-blue-50 text-blue-800 border-blue-200',
                                                str_contains($exCat, 'money') || str_contains($exCat, 'cash') || str_contains($exCat, 'currency') => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                                default => 'bg-slate-100 text-slate-800 border-slate-200',
                                            };
                                            $exNo = $exItem['exhibit_number'] ?? null;
                                            $exName = $exItem['commodity_name'] ?? 'Exhibit Item';
                                            $exQty = $exItem['quantity_or_weight'] ?? null;
                                        @endphp
                                        <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-mono-code border {{ $catBadge }} shadow-2xs"
                                             title="{{ $exName }} &bull; {{ $exItem['category'] ?? 'General' }} &bull; {{ $exItem['custodial_status'] ?? 'In Vault Custody' }}">
                                            @if($exNo)
                                                <span class="font-black text-slate-900">{{ $exNo }}:</span>
                                            @endif
                                            <span class="font-bold truncate max-w-[170px]">{{ $exName }}</span>
                                            @if($exQty)
                                                <span class="opacity-75 font-semibold">({{ $exQty }})</span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </td>

                    {{-- COL 3: CUSTODIAL SUBJECTS --}}
                    <td class="py-4 px-4 align-top min-w-[230px]">
                        <div class="flex items-start gap-3">
                            <div class="flex items-center {{ count($suspectPics) > 1 ? '-space-x-3 hover:space-x-1 transition-all duration-200' : '' }} shrink-0 pt-0.5">
                                @foreach(array_slice($suspectPics, 0, 4) as $spIdx => $sp)
                                    <div class="shrink-0 relative group/mug"
                                         style="z-index: {{ 10 + $spIdx }};"
                                         title="{{ $sp['name'] }}{{ $sp['alias'] !== 'N/A' ? ' ('.$sp['alias'].')' : '' }}{{ $sp['is_associate'] ? ' [Associate]' : ' [Primary]' }}">
                                        @if($sp['is_associate'])
                                            <span class="absolute -top-1 -right-1 z-30 w-4 h-4 bg-amber-500 border-2 border-white rounded-full flex items-center justify-center text-[8px] font-black text-white shadow-2xs font-mono-code"
                                                  title="Associate Suspect">A</span>
                                        @endif
                                        <div class="w-10 h-11 rounded-xl bg-slate-100 border border-slate-200/90 shadow-2xs flex items-center justify-center font-bold text-slate-600 text-xs overflow-hidden group-hover/mug:ring-2 group-hover/mug:ring-emerald-600 transition-all">
                                            @if(!empty($sp['pic']))
                                                <img src="{{ $sp['pic'] }}"
                                                     alt="{{ $sp['name'] }}"
                                                     width="40"
                                                     height="44"
                                                     class="w-full h-full object-cover object-center">
                                            @else
                                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                                </svg>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="min-w-0">
                                @if(count($suspectPics) > 1)
                                    <div class="space-y-1">
                                        @foreach(array_slice($suspectPics, 0, 3) as $sp)
                                            <div class="flex items-center gap-1.5 leading-tight">
                                                <span class="font-bold text-xs {{ $sp['is_associate'] ? 'text-slate-700' : 'text-slate-900 font-extrabold' }} truncate max-w-[165px]" title="{{ $sp['name'] }}">
                                                    {{ $sp['name'] }}
                                                </span>
                                                @if($sp['is_associate'])
                                                    <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono-code font-extrabold bg-amber-50 text-amber-800 border border-amber-200 shrink-0">ASSOC</span>
                                                @else
                                                    <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono-code font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0">PRIMARY</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if(count($suspectPics) > 3)
                                            <div class="text-[10px] font-mono-code font-semibold text-slate-500">+{{ count($suspectPics) - 3 }} more</div>
                                        @endif
                                    </div>
                                    @if(!empty($aliasDisplay) && $aliasDisplay !== 'N/A')
                                        <div class="text-[10px] text-slate-500 font-mono-code mt-1 truncate max-w-[195px]">
                                            <span class="text-slate-400">Alias:</span> {{ $aliasDisplay }}
                                        </div>
                                    @endif
                                @else
                                    <div class="font-bold text-slate-900 text-xs leading-tight truncate max-w-[180px]" title="{{ $suspectDisplayName }}">
                                        {{ $suspectDisplayName }}
                                    </div>
                                    @if(!empty($aliasDisplay) && $aliasDisplay !== 'N/A')
                                        <div class="text-[10px] text-slate-500 font-mono-code mt-1 truncate max-w-[180px]">
                                            <span class="text-slate-400">Alias:</span> {{ $aliasDisplay }}
                                        </div>
                                    @else
                                        <div class="text-[10px] text-slate-400 font-mono-code mt-1">Primary Subject</div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </td>

                    {{-- COL 4: SUSPECT DISPOSITION --}}
                    <td class="py-4 px-4 align-top whitespace-nowrap">
                        @php
                            $sDispListDg = method_exists($case, 'getSuspectsList') ? $case->getSuspectsList() : [];
                        @endphp
                        @if(!empty($sDispListDg))
                            <div class="space-y-1.5">
                                @foreach(array_slice($sDispListDg, 0, 3) as $sObj)
                                    @php
                                        $rawDispVal = (string) ($sObj['suspect_disposition'] ?? 'Active: Under Investigation');
                                        $dispVal = str_replace('—', ':', $rawDispVal);
                                        $dispReason = $sObj['disposition_reason'] ?? '';
                                        $dispBadge = match(true) {
                                            str_contains($dispVal, 'Cleared')      => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                            str_contains($dispVal, 'Released')     => 'bg-sky-50 text-sky-800 border-sky-200',
                                            str_contains($dispVal, 'Reclassified') => 'bg-teal-50 text-teal-800 border-teal-200',
                                            str_contains($dispVal, 'Referred')     => 'bg-amber-50 text-amber-900 border-amber-200',
                                            default                                => 'bg-slate-100 text-slate-700 border-slate-200',
                                        };
                                    @endphp
                                    <div class="flex items-center gap-1" title="{{ !empty($dispReason) ? 'Reason: ' . $dispReason : $dispVal }}">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold font-mono-code border {{ $dispBadge }}">
                                            @if(count($sDispListDg) > 1)
                                                <span class="font-extrabold text-slate-900 mr-1">{{ \Illuminate\Support\Str::limit($sObj['suspect_name'] ?? 'Subj', 14) }}:</span>
                                            @endif
                                            {{ $dispVal }}
                                        </span>
                                    </div>
                                @endforeach
                                @if(count($sDispListDg) > 3)
                                    <div class="text-[10px] font-mono-code font-semibold text-slate-500">
                                        +{{ count($sDispListDg) - 3 }} more in dossier
                                    </div>
                                @endif
                            </div>
                        @else
                            @php
                                $sDispNormColon = str_replace('—', ':', $sDispNorm);
                                $sDispBadge = match($sDispNorm) {
                                    'Cleared / No Further Action' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                    'Released from Case'          => 'bg-sky-50 text-sky-800 border-sky-200',
                                    'Reclassified'                => 'bg-teal-50 text-teal-800 border-teal-200',
                                    'Referred for Further Review' => 'bg-amber-50 text-amber-900 border-amber-200',
                                    default                       => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold font-mono-code border {{ $sDispBadge }}">
                                {{ $sDispNormColon }}
                            </span>
                        @endif
                    </td>

                    {{-- COL 5: JUDICIAL / CASE STATUS --}}
                    @php
                        $cStatHead = $case->case_status ?? 'Under Investigation';
                        $cStatDisplay = str_replace('—', ':', $cStatHead);
                        $cStatHeadBadge = match($cStatHead) {
                            'Under Investigation'         => 'bg-amber-50 text-amber-800 border-amber-200',
                            'On Remand'                   => 'bg-teal-50 text-teal-800 border-teal-200',
                            'On Bail'                     => 'bg-sky-50 text-sky-800 border-sky-200',
                            'In Court'                    => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                            'Verdict Passed — Imprisoned' => 'bg-rose-50 text-rose-800 border-rose-200',
                            'Verdict Passed — Acquitted'  => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                            'Case Dismissed'              => 'bg-slate-100 text-slate-700 border-slate-200',
                            'Case Closed'                 => 'bg-slate-200 text-slate-800 border-slate-300',
                            default                       => 'bg-amber-50 text-amber-800 border-amber-200',
                        };
                    @endphp
                    @if(!$isLabTestingFilter)
                        <td class="py-4 px-4 align-top text-center whitespace-nowrap col-case-stat">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-mono-code font-extrabold border {{ $cStatHeadBadge }}">
                                {{ $cStatDisplay }}
                            </span>
                        </td>
                    @endif

                    {{-- COL 6: COMMAND ACTIONS --}}
                    <td class="py-4 px-5 align-top text-right whitespace-nowrap">
                        <div class="inline-flex items-center justify-end gap-1.5">
                            <button type="button"
                                    onclick="openSuspectReportPreview('{{ $case->case_number }}')"
                                    title="Print Suspect &amp; Exhibit Report ({{ $case->case_number }})"
                                    aria-label="Print Suspect Report"
                                    class="inline-flex items-center justify-center w-8 h-8 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors shadow-2xs cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                </svg>
                            </button>

                            <a href="{{ $eyeHref }}"
                               data-vault-url="{{ $dgVaultUrl }}"
                               data-review-url="{{ $dgReviewUrl }}"
                               title="{{ $eyeTitle }}"
                               aria-label="{{ $eyeTitle }}"
                               class="case-review-btn inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-200/90 hover:bg-slate-300 text-slate-800 border border-slate-300/80 font-bold text-[11px] transition-colors"
                               onclick="handleCaseEyeClick(event, this)">
                                <span>Review</span>
                            </a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $isLabTestingFilter ? 5 : 6 }}" class="py-16 px-6 text-center text-slate-500 text-xs empty-cases-col">
                        <div class="max-w-md mx-auto space-y-3">
                            <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 text-slate-400 flex items-center justify-center mx-auto">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </div>
                            <div class="text-sm font-extrabold text-slate-900">
                                No case register dockets found
                            </div>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                There are no records matching your query or awaiting directorate review.
                            </p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- AJAX TABLE METADATA SYNC -->
<div id="ajaxTableMeta" class="hidden"
     data-page-count="{{ count($cases) }}"
     data-total-count="{{ method_exists($cases, 'total') ? $cases->total() : count($cases) }}"
     data-per-page="{{ method_exists($cases, 'perPage') ? $cases->perPage() : 15 }}"
     data-current-page="{{ method_exists($cases, 'currentPage') ? $cases->currentPage() : 1 }}"></div>

@if(method_exists($cases, 'total'))
    <div class="px-5 py-3.5 border-t border-slate-200/80 bg-slate-50/60 flex flex-col sm:flex-row items-center justify-between gap-3">
        <div class="flex items-center gap-3 text-xs text-slate-500 font-mono-code flex-wrap">
            <div>
                Showing <span class="font-bold text-slate-900">{{ $cases->firstItem() ?? 0 }}</span> to <span class="font-bold text-slate-900">{{ $cases->lastItem() ?? 0 }}</span> of <span class="font-bold text-slate-900">{{ $cases->total() }}</span> case register dockets
            </div>
            <div class="flex items-center gap-1.5 pl-3 border-l border-slate-300">
                <label for="perPageSelect" class="text-[11px] text-slate-500 font-medium">Per page:</label>
                <select id="perPageSelect" onchange="changePerPage(this.value)" class="bg-white border border-slate-200 text-slate-800 text-xs rounded-lg px-2.5 py-1 focus:border-emerald-600 focus:outline-none cursor-pointer">
                    <option value="15" {{ $cases->perPage() == 15 ? 'selected' : '' }}>15</option>
                    <option value="25" {{ $cases->perPage() == 25 ? 'selected' : '' }}>25</option>
                    <option value="50" {{ $cases->perPage() == 50 ? 'selected' : '' }}>50</option>
                    <option value="100" {{ $cases->perPage() == 100 ? 'selected' : '' }}>100</option>
                </select>
            </div>
        </div>
        <div class="case-pagination-links">
            @if($cases->hasPages())
                {{ $cases->links() }}
            @endif
        </div>
    </div>
@elseif(method_exists($cases, 'links') && $cases->hasPages())
    <div class="px-5 py-3.5 border-t border-slate-200/80 bg-slate-50/60">
        {{ $cases->links() }}
    </div>
@endif
