<div class="overflow-x-auto">
    <table id="preliminaryReportTable" class="rep-table w-full text-left border-collapse text-xs">
        <thead>
            <tr>
                <th class="py-3.5 px-5">Suspect</th>
                <th class="py-3.5 px-4">Case #</th>
                <th class="py-3.5 px-4">Lab / Report Ref</th>
                <th class="py-3.5 px-4">Exhibit / Commodity</th>
                <th class="py-3.5 px-4">Presumptive Findings</th>
                <th class="py-3.5 px-4 whitespace-nowrap">Report Date</th>
                <th class="py-3.5 px-5 text-right no-print">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
            @forelse($records as $row)
                @php
                    $initials = strtoupper(substr(trim((string) ($row['suspect_name'] ?? 'SP')), 0, 2));
                    $resUpper = strtoupper(trim((string) ($row['presumptive_result'] ?? 'Pending')));
                    $badgeClass = match ($resUpper) {
                        'POSITIVE', 'YES' => 'bg-rose-50 text-rose-800 border-rose-200',
                        'NEGATIVE', 'NO'  => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        default           => 'bg-amber-50 text-amber-900 border-amber-200',
                    };
                @endphp
                <tr>
                    <td class="py-3.5 px-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 flex items-center justify-center shrink-0">
                                @if(!empty($row['mugshot_url']))
                                    <img src="{{ $row['mugshot_url'] }}" alt="{{ $row['suspect_name'] }}" class="w-full h-full object-cover" onerror="this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.classList.remove('hidden');}">
                                    <span class="hidden text-[11px] font-extrabold font-mono-code text-slate-700">{{ $initials }}</span>
                                @else
                                    <span class="text-[11px] font-extrabold font-mono-code text-slate-700">{{ $initials }}</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="font-extrabold text-slate-900 truncate">{{ $row['suspect_name'] }}</div>
                                @if(!empty($row['nationality']) && $row['nationality'] !== 'N/A')
                                    <div class="text-[10.5px] text-slate-500 font-medium">{{ $row['nationality'] }}</div>
                                @elseif(!empty($row['suspect_alias']) && $row['suspect_alias'] !== 'N/A')
                                    <div class="text-[10.5px] text-slate-500 font-medium italic">Alias: {{ $row['suspect_alias'] }}</div>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="py-3.5 px-4 font-mono-code font-bold text-emerald-800 whitespace-nowrap">{{ $row['case_number'] }}</td>
                    <td class="py-3.5 px-4 font-mono-code whitespace-nowrap">
                        <div class="font-bold text-slate-900">{{ $row['lab_number'] }}</div>
                        @if(!empty($row['report_ref']) && $row['report_ref'] !== '—')
                            <div class="text-[10.5px] text-sky-700 font-semibold">{{ $row['report_ref'] }}</div>
                        @endif
                    </td>
                    <td class="py-3.5 px-4 font-semibold text-slate-800">{{ $row['commodities'] }}</td>
                    <td class="py-3.5 px-4">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg border font-bold text-[11px] {{ $badgeClass }}">
                            {{ $row['presumptive_result'] }}
                        </span>
                        @if(!empty($row['detected_substances']))
                            <div class="text-[10.5px] font-mono-code font-semibold text-slate-600 mt-1">{{ $row['detected_substances'] }}</div>
                        @endif
                    </td>
                    <td class="py-3.5 px-4 font-mono-code text-slate-600 whitespace-nowrap">{{ $row['report_date'] ?: 'N/A' }}</td>
                    <td class="py-3.5 px-5 text-right whitespace-nowrap no-print">
                        <div class="inline-flex items-center justify-end gap-1.5">
                            @if(!empty($row['pdf_url']))
                                <a href="{{ $row['pdf_url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors">
                                    <span>Preliminary Report</span>
                                </a>
                            @endif
                            @if(!empty($row['review_url']))
                                <a href="{{ $row['review_url'] }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200 text-[11px] font-bold transition-colors">
                                    <span>View Case</span>
                                </a>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="py-14 px-6 text-center text-slate-500">
                        <div class="font-extrabold text-slate-800 text-sm">No Suspect Preliminary Reports Found</div>
                        <p class="text-xs text-slate-500 mt-1">
                            @if(!empty($search) || !empty($fromDate) || !empty($toDate))
                                No suspect preliminary reports match your current search or date filters.
                            @else
                                Preliminary Exhibit Analysis Reports generated or linked to drug-case suspects will appear here automatically.
                            @endif
                        </p>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if(method_exists($records, 'links') && $records->hasPages())
    <div class="no-print">
        {{ $records->links() }}
    </div>
@endif

