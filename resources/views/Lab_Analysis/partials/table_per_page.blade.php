<div class="flex items-center gap-2">
    <select name="per_page"
            aria-label="Rows per page"
            @if(!empty($tableContainerSelector)) data-table-filter="{{ $tableContainerSelector }}" @endif
            class="px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-[11px] font-mono-code font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 no-print">
        @foreach([15, 25, 50, 100] as $pp)
            <option value="{{ $pp }}" {{ (int) request('per_page', 15) === $pp ? 'selected' : '' }}>{{ $pp }} / page</option>
        @endforeach
    </select>
    <span id="recordsTotalBadge" class="px-2.5 py-0.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 font-mono-code text-[10.5px] font-bold tnum">{{ method_exists($records, 'total') ? $records->total() : $records->count() }} records</span>
</div>
