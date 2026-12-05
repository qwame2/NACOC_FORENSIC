<div class="overflow-x-auto">
    <table id="expellingReportTable" class="rep-table w-full text-left border-collapse text-xs">
        <thead>
            <tr>
                <th class="py-3.5 px-5">Suspect</th>
                <th class="py-3.5 px-4">Case #</th>
                <th class="py-3.5 px-4">Passport Number</th>
                <th class="py-3.5 px-4">Flight Number</th>
                <th class="py-3.5 px-4">Destination</th>
                <th class="py-3.5 px-4">Substance Expelled</th>
                <th class="py-3.5 px-4 whitespace-nowrap">Arrest Date</th>
                <th class="py-3.5 px-5 text-right no-print">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
            @forelse($records as $row)
                @php
                    $initials = strtoupper(substr(trim((string) ($row['suspect_name'] ?? 'SP')), 0, 2));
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
                                @if(!empty($row['nationality']))
                                    <div class="text-[10.5px] text-slate-500 font-medium">{{ $row['nationality'] }}</div>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="py-3.5 px-4 font-mono-code font-bold text-emerald-800 whitespace-nowrap">{{ $row['case_number'] }}</td>
                    <td class="py-3.5 px-4 font-mono-code font-bold text-slate-900 whitespace-nowrap">{{ $row['passport_number'] }}</td>
                    <td class="py-3.5 px-4 font-mono-code font-bold text-sky-800 whitespace-nowrap">
                        <div>{{ $row['flight_number'] }}</div>
                        @if(!empty($row['airline']) && $row['airline'] !== '—')
                            <div class="text-[10.5px] font-sans font-semibold text-slate-500">{{ $row['airline'] }}</div>
                        @endif
                    </td>
                    <td class="py-3.5 px-4 font-semibold text-slate-800">{{ $row['destination'] }}</td>
                    <td class="py-3.5 px-4">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-amber-50 text-amber-900 border border-amber-200 font-bold text-[11px]">
                            {{ $row['substance_expelled'] }}
                        </span>
                    </td>
                    <td class="py-3.5 px-4 font-mono-code text-slate-600 whitespace-nowrap">{{ $row['arrest_date'] ?: 'N/A' }}</td>
                    <td class="py-3.5 px-5 text-right whitespace-nowrap no-print">
                        <div class="inline-flex items-center justify-end gap-1.5">
                            @if(!empty($row['pdf_url']))
                                <a href="{{ $row['pdf_url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors">
                                    <span>Expelling Report</span>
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
                    <td colspan="8" class="py-14 px-6 text-center text-slate-500">
                        <div class="font-extrabold text-slate-800 text-sm">No Suspect Expelling Records Found</div>
                        <p class="text-xs text-slate-500 mt-1">
                            @if(!empty($search) || !empty($fromDate) || !empty($toDate))
                                No suspect expelling records match your current search or date filters.
                            @else
                                Enter Passport Number, Flight Number, Destination, or Substance Expelled when registering a Lab Analysis case.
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

