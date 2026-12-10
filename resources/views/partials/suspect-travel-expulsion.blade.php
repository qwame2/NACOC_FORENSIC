@php
    $isFirstSuspect = (($suspect['resolved_view']['sNum'] ?? 1) == 1);
    $sPassport = $suspect['passport_number'] ?? ($isFirstSuspect ? ($case->passport_number ?? null) : null);
    $sFlight = $suspect['flight_number'] ?? ($isFirstSuspect ? ($case->flight_number ?? null) : null);
    $sAirline = $suspect['airline'] ?? ($isFirstSuspect ? ($case->airline ?? null) : null);
    $sDestination = $suspect['destination'] ?? ($isFirstSuspect ? ($case->destination ?? null) : null);
    $sSubstanceExpelled = $suspect['substance_expelled'] ?? ($isFirstSuspect ? ($case->substance_expelled ?? null) : null);
@endphp
@if (!empty($sPassport))
    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200" data-field-group="passport_number" data-rollback-target="Passport Number">
        <div class="text-[10px] font-mono-code font-bold text-slate-500 uppercase">Passport Number</div>
        <div class="font-bold font-mono-code text-slate-900 text-sm mt-0.5">{{ $sPassport }}</div>
    </div>
@endif
@if (!empty($sFlight))
    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200" data-field-group="flight_number" data-rollback-target="Flight Number">
        <div class="text-[10px] font-mono-code font-bold text-slate-500 uppercase">Flight Number</div>
        <div class="font-bold font-mono-code text-slate-900 text-sm mt-0.5">{{ $sFlight }}</div>
    </div>
@endif
@if (!empty($sAirline))
    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200" data-field-group="airline" data-rollback-target="Airline">
        <div class="text-[10px] font-mono-code font-bold text-slate-500 uppercase">Airline</div>
        <div class="font-bold text-slate-800 text-sm mt-0.5">{{ $sAirline }}</div>
    </div>
@endif
@if (!empty($sDestination))
    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200" data-field-group="destination" data-rollback-target="Destination">
        <div class="text-[10px] font-mono-code font-bold text-slate-500 uppercase">Destination</div>
        <div class="font-bold text-slate-800 text-sm mt-0.5">{{ $sDestination }}</div>
    </div>
@endif
@if (!empty($sSubstanceExpelled))
    <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200" data-field-group="substance_expelled" data-rollback-target="Substance Expelled">
        <div class="text-[10px] font-mono-code font-bold text-amber-800 uppercase">Substance Expelled</div>
        <div class="font-bold text-amber-950 text-sm mt-0.5">{{ $sSubstanceExpelled }}</div>
    </div>
@endif

