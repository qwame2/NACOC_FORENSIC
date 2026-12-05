@php
    $firstEx = is_array($exhibitsList[0] ?? null) ? $exhibitsList[0] : [];
    $firstSz = is_array($docketData['seizures'][0] ?? null) ? $docketData['seizures'][0] : [];
    $curCatRaw = $firstEx['exhibit_category'] ?? ($case->exhibit_category ?: ($firstSz['category'] ?? ''));
    $curCat = strtolower(trim((string)$curCatRaw));
    $curName = $firstEx['seizure_name_drug'] ?? ($case->seizure_name_drug ?: ($case->seizure_name ?: ''));
    $curQty = $firstEx['seizure_quantity'] ?? ($case->seizure_quantity ?: '');
    $curWeight = $firstEx['seizure_weight'] ?? ($case->seizure_weight ?: '');
    $curUnit = $firstEx['seizure_unit'] ?? ($case->seizure_unit ?: ($firstSz['seizure_unit'] ?? ''));
    $curPkg = $firstEx['seizure_packaging'] ?? ($case->seizure_packaging ?: '');
    $curReason = $firstEx['seizure_reason'] ?? ($case->seizure_reason ?: '');
    $curContents = $firstEx['contents'] ?? ($case->contents ?: ($firstSz['contents'] ?? ''));
    $curValue = $firstEx['seizure_value'] ?? ($firstSz['seizure_value'] ?? ($firstSz['estimated_value'] ?? ($case->seizure_value ?? '')));
    $curConcealment = $firstEx['seizure_concealment'] ?? ($firstSz['seizure_concealment'] ?? ($firstSz['concealment'] ?? ($case->seizure_concealment ?? '')));
    $curDate = $firstEx['seizure_date'] ?? ($firstSz['seizure_date'] ?? ($case->seizure_date ?? ''));
    $curTime = $firstEx['seizure_time'] ?? ($firstSz['seizure_time'] ?? ($case->seizure_time ?? ''));
    $curSourceOfExhibits = $firstEx['source_of_exhibits'] ?? ($firstSz['source_of_exhibits'] ?? ($case->source_of_exhibits ?? ''));
    $curInvOfficer = $firstEx['investigating_officer'] ?? ($case->investigating_officer ?: ($firstSz['investigating_officer'] ?? ''));
    $curReqUnit = $firstEx['source_requesting_unit'] ?? ($case->source_requesting_unit ?: ($firstSz['source_requesting_unit'] ?? ''));
    $curRemark = $firstEx['exhibit_remark'] ?? ($firstSz['exhibit_remark'] ?? ($firstSz['remark'] ?? ($case->exhibit_remark ?? '')));
    $curOtherDesc = $firstEx['other_exhibit_description'] ?? ($firstSz['other_exhibit_description'] ?? '');
    $curOfficers = $firstEx['seizing_officers'] ?? ($firstSz['seizing_officers'] ?? ($docketData['seizing_officers'] ?? []));
    if (!is_array($curOfficers) || empty($curOfficers)) {
        $curOfficers = [['name' => $case->seizing_officer ?? '', 'service_id' => '']];
    }
    $firstSz = array_merge($firstSz, $firstEx);

    $isDigitalUnit = !empty($isDigitalForensics);
    $isLabUnit = !empty($isLabAnalysis);
    $isDeviceCat = str_contains($curCat, 'digital') || str_contains($curCat, 'electronic') || str_contains($curCat, 'phone');
    $isWeaponCat = str_contains($curCat, 'weapon') || str_contains($curCat, 'firearm') || str_contains($curCat, 'gun');
    $isAmmoCat = str_contains($curCat, 'ammo') || str_contains($curCat, 'ammunition');
    $isVehicleCat = str_contains($curCat, 'vehicle') || str_contains($curCat, 'car') || str_contains($curCat, 'transport');
    $isCurrencyCat = str_contains($curCat, 'currency') || str_contains($curCat, 'cash') || str_contains($curCat, 'money');
    $isOtherCat = str_contains($curCat, 'other');
    $isDrugCat = !$isDeviceCat && !$isWeaponCat && !$isAmmoCat && !$isVehicleCat && !$isCurrencyCat && !$isOtherCat && (str_contains($curCat, 'drug') || str_contains($curCat, 'narcotic') || empty($curCat));

    $catDisplay = $curCatRaw ?: ($isDigitalUnit ? 'Electronic Devices' : 'Drugs / Narcotics');
    $catHidden = $curCatRaw ?: ($isDigitalUnit ? 'Electronic Devices' : 'Drugs / Narcotics');

    $ammoInit = $exhibitsList[0]['ammunition_details'] ?? ($case->ammunition_details ?? []);
    if (is_string($ammoInit)) { $ammoInit = json_decode($ammoInit, true) ?: []; }
    if (!is_array($ammoInit)) { $ammoInit = []; }
    $ro = !$canEditCrimeScene ? 'readonly' : '';
    $dis = !$canEditCrimeScene ? 'disabled' : '';
@endphp

<!-- SEIZED COMMODITIES & CONTRABAND MANIFEST (UNIT-CONSISTENT CREATE.BLADE LAYOUT) -->
<div id="seizuresDetailsContainer" class="p-5 bg-emerald-50/40 rounded-2xl border border-emerald-200/80 space-y-5 shadow-2xs">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-300/60 pb-3">
        <div class="flex items-center space-x-2.5">
            <div class="w-7 h-7 rounded-lg bg-white text-emerald-600 border border-slate-200/90 flex items-center justify-center text-xs font-bold shadow-sm shadow-slate-200/50 shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <div>
                <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider">Seized Commodities &amp; Contraband Manifest</h4>
                <p class="text-[11px] text-black">Record illicit substance types, Weight/quantity, street valuation, and evidence vault allocation</p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <span id="tab2_live_suspect_role" class="px-2 py-0.5 rounded-lg text-[10px] font-mono-code font-extrabold bg-white text-slate-700 border border-slate-300 uppercase">PRIMARY SUSPECT</span>
            <span id="tab2_live_suspect_name" class="px-2 py-0.5 rounded-lg text-[10px] font-mono-code font-bold bg-white text-emerald-800 border border-emerald-200">{{ $suspectObj['suspect_name'] ?? 'PRIMARY SUSPECT' }}</span>
            <span class="px-2.5 py-1 bg-emerald-100 text-black text-[10px] font-mono-code font-bold rounded-lg border border-slate-300 uppercase">Evidence Tagging Active</span>
        </div>
    </div>

    @if($isLabUnit || !empty($case->description_of_exhibits) || !empty($docketData['description_of_exhibits']))
    <!-- SHARED MANIFEST DESCRIPTION OF EXHIBIT(S) SECTION -->
    <div class="bg-white p-5 rounded-2xl border border-slate-300/80 shadow-2xs space-y-2">
        <div class="flex items-center justify-between">
            <label for="manifestDescriptionOfExhibits" class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h7" />
                </svg>
                <span>Description of Exhibit(s)</span>
                <span class="text-red-600 font-bold">*</span>
            </label>
            <span class="px-2 py-0.5 bg-emerald-50 text-emerald-800 text-[10px] font-mono-code font-bold rounded-md border border-emerald-200 uppercase">
                SHARED MANIFEST DESCRIPTION
            </span>
        </div>
        <p class="text-[11px] text-slate-500 font-medium">Record the overall description, outer packaging, markings, and consignment details applicable to all seized items under this manifest.</p>
        <textarea id="manifestDescriptionOfExhibits" name="description_of_exhibits" rows="3" {{ $ro }}
            placeholder="e.g. Inside the brown carton were multiple individually sealed exhibits, labelled sequentially as received under chain of custody..."
            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs resize-none placeholder:text-slate-400">{{ $case->description_of_exhibits ?: ($docketData['description_of_exhibits'] ?? '') }}</textarea>
    </div>
    @endif

    <!-- SEIZED ITEMS CONTAINER -->
    <div id="seizuresListContainer" class="space-y-4">
        <div class="seizure-block bg-white p-5 rounded-2xl border border-slate-300/80 shadow-2xs relative group/sz transition-all">
            <div class="flex items-center justify-between mb-4 pb-2.5 border-b border-slate-200/80">
                <div class="flex items-center space-x-2">
                    <span class="seizure-badge w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center text-[11px] font-bold">1</span>
                    <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Seized Item</span>
                    <span class="text-[10px] font-mono-code text-slate-500 bg-slate-100 px-2 py-0.5 rounded border border-slate-200">Exhibit</span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <!-- EXHIBIT CATEGORY (SEARCHABLE PANEL) -->
                <div>
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Exhibit Category</label>
                    <div class="relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </span>
                            <input type="text" id="exhibitSearchInput" value="{{ $catDisplay }}" {{ $ro }}
                                placeholder="Select or type exhibit category..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs placeholder:text-slate-500 placeholder:font-normal cursor-text"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('exhibitListPanel')"
                                oninput="filterEditListPanel('exhibitListPanel', this.value); syncEditCategoryInput(this.value);"
                                onfocus="openEditListPanel('exhibitListPanel')"
                                @endif>
                            <input type="hidden" id="exhibitCategorySelect" name="exhibit_category" value="{{ $catHidden }}">
                        </div>
                        @if($canEditCrimeScene)
                        <div id="exhibitListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:260px;overflow-y:auto">
                            <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                <input type="text" placeholder="Type to filter categories..." oninput="filterEditListPanel('exhibitListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400 focus:bg-white focus:ring-1 focus:ring-emerald-600/20">
                            </div>
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @if(!$isDigitalUnit)
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Drugs / Narcotics', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Drugs / Narcotics</div><div class="text-[10px] text-slate-500 font-normal">Cocaine, Cannabis, Heroin, Methamphetamine</div></div><span class="text-[10px] font-mono-code bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded font-bold">DRUG</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Firearm / Ammunition / Weapon', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Weapons / Firearms</div><div class="text-[10px] text-slate-500 font-normal">Firearms, Knives, Improvised Weapons</div></div><span class="text-[10px] font-mono-code bg-red-50 text-red-700 px-2 py-0.5 rounded font-bold">WPN</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Currency / Cash', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Currency / Cash</div><div class="text-[10px] text-slate-500 font-normal">USD, GHS, EUR, Counterfeit Notes</div></div><span class="text-[10px] font-mono-code bg-emerald-50 text-emerald-800 px-2 py-0.5 rounded font-bold">CASH</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Ammunition', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Ammunition</div><div class="text-[10px] text-slate-500 font-normal">Cartridges, Magazines, Explosives</div></div><span class="text-[10px] font-mono-code bg-slate-100 text-slate-800 px-2 py-0.5 rounded font-bold">AMMO</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Vehicle / Transport', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Vehicles / Transport</div><div class="text-[10px] text-slate-500 font-normal">Cars, Trucks, Motorbikes, Vessels</div></div><span class="text-[10px] font-mono-code bg-blue-50 text-blue-700 px-2 py-0.5 rounded font-bold">VEH</span></button></li>
                                @endif
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Electronic Devices', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Electronic Devices</div><div class="text-[10px] text-slate-500 font-normal">Phones, Encrypted Laptops, Drives</div></div><span class="text-[10px] font-mono-code bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded font-bold">ELEC</span></button></li>
                                @if(!$isDigitalUnit)
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Gold / Precious Metals', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Gold / Precious Metals</div><div class="text-[10px] text-slate-500 font-normal">Bullion, Bars, Dore Gold</div></div><span class="text-[10px] font-mono-code bg-slate-100 text-slate-800 px-2 py-0.5 rounded font-bold">MET</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Chemical / Precursor', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Chemical / Precursor</div><div class="text-[10px] text-slate-500 font-normal">Solvents, Reagents, Precursors</div></div><span class="text-[10px] font-mono-code bg-purple-50 text-purple-700 px-2 py-0.5 rounded font-bold">CHEM</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Documents / Identity', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Documents / Identity</div><div class="text-[10px] text-slate-500 font-normal">Passports, Ledgers, Waybills</div></div><span class="text-[10px] font-mono-code bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-bold">DOC</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Counterfeit Goods', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Counterfeit Goods</div><div class="text-[10px] text-slate-500 font-normal">Counterfeit Pharmaceuticals / Goods</div></div><span class="text-[10px] font-mono-code bg-rose-50 text-rose-700 px-2 py-0.5 rounded font-bold">FAKE</span></button></li>
                                <li class="edit-list-item" onclick="selectEditExhibitCategory('Other Seizure', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between"><div><div class="font-extrabold text-slate-900">Other Exhibits</div><div class="text-[10px] text-slate-500 font-normal">Custom or Unlisted Exhibit Type</div></div><span class="text-[10px] font-mono-code bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-bold">MISC</span></button></li>
                                @endif
                            </ul>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- PRIMARY COMMODITY / EXHIBIT NAME (SMART SEARCHABLE FIELD) -->
                <div id="commodityFieldWrapper">
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Primary Commodity Name <span class="text-red-600 font-bold">*</span></label>
                    <input type="hidden" id="input_seizure_name_drug" name="seizure_name_drug" value="{{ $curName }}">

                    <!-- TEXT INPUT (fallback / custom / vehicle / other) -->
                    <div id="commodityTextWrapper" class="{{ ($isDrugCat || $isWeaponCat || $isAmmoCat || $isCurrencyCat || $isDeviceCat) ? 'hidden' : '' }} relative flex items-center group">
                        <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                        </span>
                        <input type="text" id="newSeizureName" value="{{ $curName }}" {{ $ro }}
                            oninput="syncEditCommodityName(this.value)" placeholder="e.g. Exhibit / Commodity Name"
                            class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                    </div>

                    <!-- DRUG SELECT DROPDOWN -->
                    <div id="drugSelectWrapper" class="{{ $isDrugCat ? '' : 'hidden' }} relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                            <input type="text" id="drugSearchInput" value="{{ $isDrugCat ? $curName : '' }}" {{ $ro }}
                                placeholder="Select or type custom drug name..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs placeholder:text-slate-500 placeholder:font-normal cursor-text"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('drugListPanel')"
                                oninput="filterEditListPanel('drugListPanel', this.value); syncEditCommodityName(this.value);"
                                onfocus="openEditListPanel('drugListPanel')"
                                @endif>
                        </div>
                        @if($canEditCrimeScene)
                        <div id="drugListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:240px;overflow-y:auto">
                            <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                <input type="text" placeholder="Type to filter drugs..." oninput="filterEditListPanel('drugListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400">
                            </div>
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @foreach(['Cocaine Hydrochloride','Crack Cocaine','Heroin (Diacetylmorphine)','Cannabis Sativa (Marijuana / Wee)','Hashish / Cannabis Resin','Methamphetamine (Crystal Meth / Ice)','Amphetamine / Speed','MDMA (Ecstasy)','Tramadol Hydrochloride (225mg / High-Dose)','Tapentadol / Royal','Codeine / Promethazine Syrup','Diazepam / Valium','Fentanyl / Synthetic Opioids','Ketamine','LSD (Lysergic Acid Diethylamide)','Khat / Cathinone','Synthetic Cannabinoids (Spice / K2)','Ephedrine / Pseudoephedrine'] as $drugOpt)
                                <li class="edit-list-item" onclick="selectEditCommodityOption('drugSearchInput', 'drugListPanel', '{{ $drugOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $drugOpt }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>

                    <!-- WEAPON SELECT DROPDOWN -->
                    <div id="weaponSelectWrapper" class="{{ $isWeaponCat ? '' : 'hidden' }} relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                            <input type="text" id="weaponSearchInput" value="{{ $isWeaponCat ? $curName : '' }}" {{ $ro }}
                                placeholder="Select or type custom weapon name..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('weaponListPanel')"
                                oninput="filterEditListPanel('weaponListPanel', this.value); syncEditCommodityName(this.value);"
                                onfocus="openEditListPanel('weaponListPanel')"
                                @endif>
                        </div>
                        @if($canEditCrimeScene)
                        <div id="weaponListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:240px;overflow-y:auto">
                            <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                <input type="text" placeholder="Type to filter weapons..." oninput="filterEditListPanel('weaponListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400">
                            </div>
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @foreach(['9mm Semi-Automatic Pistol (Glock / Beretta / SIG)','Locally Manufactured Pistol (Improvised Firearm)','Revolver (.38 Special / .357 Magnum)','AK-47 / Type 56 Assault Rifle','Pump-Action / Single-Barrel Shotgun (12-Gauge)','Submachine Gun / Carbine','Combat Knife / Machete / Dagger','Taser / Stun Gun / Pepper Spray'] as $wpnOpt)
                                <li class="edit-list-item" onclick="selectEditCommodityOption('weaponSearchInput', 'weaponListPanel', '{{ $wpnOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $wpnOpt }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>

                    <!-- CURRENCY SELECT DROPDOWN -->
                    <div id="currencySelectWrapper" class="{{ $isCurrencyCat ? '' : 'hidden' }} relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                            <input type="text" id="currencySearchInput" value="{{ $isCurrencyCat ? $curName : '' }}" {{ $ro }}
                                placeholder="Select or type currency..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('currencyListPanel')"
                                oninput="filterEditListPanel('currencyListPanel', this.value); syncEditCommodityName(this.value);"
                                onfocus="openEditListPanel('currencyListPanel')"
                                @endif>
                        </div>
                        @if($canEditCrimeScene)
                        <div id="currencyListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:220px;overflow-y:auto">
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @foreach(['Ghana Cedi (GHS)','US Dollar (USD)','Euro (EUR)','British Pound Sterling (GBP)','West African CFA Franc (XOF)','Nigerian Naira (NGN)','Counterfeit Currency Notes'] as $curOpt)
                                <li class="edit-list-item" onclick="selectEditCommodityOption('currencySearchInput', 'currencyListPanel', '{{ $curOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $curOpt }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>

                    <!-- AMMUNITION SELECT DROPDOWN -->
                    <div id="ammoSelectWrapper" class="{{ $isAmmoCat ? '' : 'hidden' }} relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                            <input type="text" id="ammoSearchInput" value="{{ $isAmmoCat ? $curName : '' }}" {{ $ro }}
                                placeholder="Select or type ammunition type..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('ammoListPanel')"
                                oninput="filterEditListPanel('ammoListPanel', this.value); syncEditCommodityName(this.value);"
                                onfocus="openEditListPanel('ammoListPanel')"
                                @endif>
                        </div>
                        @if($canEditCrimeScene)
                        <div id="ammoListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:220px;overflow-y:auto">
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @foreach(['9x19mm Parabellum (9mm Luger)','7.62x39mm Rifle Cartridge (AK-47)','5.56x45mm NATO Cartridge','12-Gauge Shotgun Shells (Buckshot / Birdshot)','.38 Special / .357 Magnum','.45 ACP Pistol Cartridge','.22 Long Rifle (.22 LR)'] as $ammoOpt)
                                <li class="edit-list-item" onclick="selectEditCommodityOption('ammoSearchInput', 'ammoListPanel', '{{ $ammoOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $ammoOpt }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>

                    <!-- ELECTRONIC DEVICE SELECT DROPDOWN -->
                    <div id="deviceSelectWrapper" class="{{ $isDeviceCat ? '' : 'hidden' }} relative z-40">
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                            <input type="text" id="deviceSearchInput" value="{{ $isDeviceCat ? $curName : '' }}" {{ $ro }}
                                placeholder="Select or type custom electronic device type..." autocomplete="off"
                                class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                @if($canEditCrimeScene)
                                onclick="openEditListPanel('deviceListPanel')"
                                oninput="filterEditListPanel('deviceListPanel', this.value); syncEditCommodityName(this.value);"
                                onfocus="openEditListPanel('deviceListPanel')"
                                @endif>
                        </div>
                        @if($canEditCrimeScene)
                        <div id="deviceListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:240px;overflow-y:auto">
                            <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                <input type="text" placeholder="Type to filter electronic devices..." oninput="filterEditListPanel('deviceListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400">
                            </div>
                            <ul class="py-1.5 space-y-0.5 px-1.5">
                                @foreach(['Apple iPhone (iOS Smartphone)','Android Smartphone (Samsung / Google Pixel / Xiaomi)','Feature Phone / Burner Keypad Phone','Satellite Phone (Iridium / Thuraya)','Tablet / iPad','Laptop / Notebook Computer (MacBook / Windows / Linux)','Desktop PC / Workstation','External Hard Drive (HDD / SSD)','USB Flash Drive / Memory Card','Drone / Unmanned Aerial Vehicle','CCTV DVR / NVR Unit','Cryptocurrency Hardware Wallet (Ledger / Trezor)'] as $devOpt)
                                <li class="edit-list-item" onclick="selectEditCommodityOption('deviceSearchInput', 'deviceListPanel', '{{ $devOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $devOpt }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- ESTIMATED STREET VALUE -->
                <div>
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Estimated Street Value</label>
                    <div class="relative flex items-center group">
                        <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors font-mono-code font-bold text-xs">₵</span>
                        <input type="text" id="newSeizureValue" name="seizure_value" value="{{ $curValue }}" {{ $ro }}
                            placeholder="e.g. GHS 1,500,000 / $120,000"
                            class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                    </div>
                </div>

                <!-- CONTENTS (VISUAL) -->
                <div id="contentsFieldWrapper" class="col-span-full">
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                        {{ $isLabUnit ? 'Contents (Visual)' : 'Visual Contents / Appearance' }} <span class="text-red-600 font-bold">*</span>
                    </label>
                    <div class="relative flex items-center group">
                        <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </span>
                        <input type="text" id="input_seizure_contents" name="contents" value="{{ $curContents }}" {{ $ro }}
                            placeholder="e.g. White compressed powder / Brown pebbles"
                            class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                    </div>
                </div>

                <!-- OTHER EXHIBIT DESCRIPTION PANEL -->
                <div id="otherExhibitDescriptionWrapper" class="{{ $isOtherCat ? '' : 'hidden' }} col-span-full bg-slate-50/90 p-4 rounded-2xl border border-slate-300/80 shadow-2xs space-y-3">
                    <div class="flex items-center space-x-2 text-slate-800">
                        <div class="w-6 h-6 rounded-md bg-slate-700 text-white flex items-center justify-center font-bold text-xs shadow-2xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 012.828 0L19.828 4.828a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                        </div>
                        <span class="text-xs font-extrabold uppercase tracking-wider text-slate-900">Specify Other Exhibit Description &amp; Details</span>
                    </div>
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Exhibit Description / Specifications</label>
                        <textarea id="newOtherExhibitDescription" name="other_exhibit_description" rows="3" {{ $ro }}
                            placeholder="Type detailed description and specifications of this exhibit..."
                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs placeholder:text-slate-400">{{ $curOtherDesc }}</textarea>
                    </div>
                </div>

                <!-- QUANTITY, PACKAGING TYPE, WEIGHT & UNIT METRICS PANEL -->
                <div class="col-span-full bg-white/90 p-4 rounded-2xl border border-slate-300/80 shadow-2xs space-y-3">
                    <div class="flex items-center space-x-2 text-slate-800">
                        <div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-700 flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                        </div>
                        <span class="text-xs font-extrabold uppercase tracking-wider text-slate-900">Seizure Quantification &amp; Packaging Metrics</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3.5">
                        <!-- 1. QUANTITY -->
                        <div>
                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Quantity</label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors font-mono-code font-bold text-xs">#</span>
                                <input type="text" inputmode="decimal" id="input_seizure_quantity" name="seizure_quantity" value="{{ $curQty }}" {{ $ro }}
                                    oninput="syncExhibitToLabAndSelector()" onchange="syncExhibitToLabAndSelector()" placeholder="e.g. 10 or 50,000"
                                    class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                            </div>
                        </div>

                        <!-- 2. PACKAGING TYPE / PACKAGING AS RECEIVED -->
                        <div class="relative z-30">
                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                                {{ $isLabUnit ? 'Packaging as Received' : 'Packaging Type' }}
                            </label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                                <input type="text" id="pkgSearchInput" value="{{ $curPkg }}" {{ $ro }}
                                    placeholder="Select or type packaging..." autocomplete="off"
                                    class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                    @if($canEditCrimeScene)
                                    onclick="openEditListPanel('pkgListPanel')"
                                    oninput="filterEditListPanel('pkgListPanel', this.value); syncEditPackaging(this.value);"
                                    onfocus="openEditListPanel('pkgListPanel')"
                                    @endif>
                                <input type="hidden" id="input_seizure_packaging" name="seizure_packaging" value="{{ $curPkg }}">
                            </div>
                            @if($canEditCrimeScene)
                            <div id="pkgListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:220px;overflow-y:auto">
                                <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                    <input type="text" placeholder="Type to filter packaging..." oninput="filterEditListPanel('pkgListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400">
                                </div>
                                <ul class="py-1.5 space-y-0.5 px-1.5">
                                    @foreach(['Slabs','Blocks','Bundles','Sacks','Cartons','Boxes','Rounds','Pieces / Units','Wrapped in Brown Masking Tape','Transparent Polythene Bags','Sealed Evidence Bag'] as $pkgOpt)
                                    <li class="edit-list-item" onclick="selectEditPackaging('{{ $pkgOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $pkgOpt }}</button></li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif
                        </div>

                        <!-- 3. WEIGHT -->
                        <div>
                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Weight</label>
                            <div class="relative flex items-center group">
                                <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/></svg></span>
                                <input type="text" inputmode="decimal" id="input_seizure_weight" name="seizure_weight" value="{{ $curWeight }}" {{ $ro }}
                                    oninput="syncExhibitToLabAndSelector()" onchange="syncExhibitToLabAndSelector()" placeholder="e.g. 500 or 12.5"
                                    class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                            </div>
                        </div>

                        <!-- 4. MEASUREMENT UNIT -->
                        <div class="relative z-30">
                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Measurement Unit</label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></span>
                                <input type="text" id="unitSearchInput" value="{{ $curUnit ?: 'Kilograms (kg)' }}" {{ $ro }}
                                    placeholder="Select or type unit..." autocomplete="off"
                                    class="w-full pl-8 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                    @if($canEditCrimeScene)
                                    onclick="openEditListPanel('unitListPanel')"
                                    oninput="filterEditListPanel('unitListPanel', this.value); syncEditUnit(this.value);"
                                    onfocus="openEditListPanel('unitListPanel')"
                                    @endif>
                                <input type="hidden" id="seizureUnitSelect" name="seizure_unit" value="{{ $curUnit ?: 'Kilograms (kg)' }}">
                            </div>
                            @if($canEditCrimeScene)
                            <div id="unitListPanel" class="edit-searchable-panel hidden absolute left-0 right-0 mt-1 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden" style="max-height:220px;overflow-y:auto">
                                <div class="sticky top-0 bg-white px-3 pt-2.5 pb-1.5 border-b border-slate-100">
                                    <input type="text" placeholder="Type to filter units..." oninput="filterEditListPanel('unitListPanel', this.value)" class="w-full px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-medium outline-none placeholder:text-slate-400">
                                </div>
                                <ul class="py-1.5 space-y-0.5 px-1.5">
                                    @foreach(['Kilograms (kg)','Grams (g)','Milligrams (mg)','Litres (L)','Millilitres (ml)','Sacks / Bags','Slabs / Blocks','Packages / Parcels','Barrels / Drums','Containers / Boxes','Pieces / Units'] as $uOpt)
                                    <li class="edit-list-item" onclick="selectEditUnit('{{ $uOpt }}', event)"><button type="button" class="w-full text-left px-3 py-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl transition-colors">{{ $uOpt }}</button></li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- CONCEALMENT METHOD -->
                <div class="col-span-full">
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Concealment &amp; Packaging Notes</label>
                    <div class="relative flex items-center group">
                        <span class="absolute left-3 text-slate-400 group-focus-within:text-black transition-colors pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg></span>
                        <input type="text" id="newSeizureConcealment" name="seizure_concealment" value="{{ $curConcealment }}" {{ $ro }}
                            placeholder="e.g. Vacuum foil wrapped in false trunk bottom"
                            class="w-full min-w-0 pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                    </div>
                </div>

                <!-- DATE, TIME SEIZED & SOURCE OF EXHIBITS -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 col-span-full">
                    <div class="min-w-0">
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Date Seized <span class="text-red-600 font-bold">*</span></label>
                        <div class="relative flex items-center group">
                            <span class="absolute left-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></span>
                            <input type="date" id="newSeizureDate" name="seizure_date" value="{{ $curDate }}" {{ $ro }}
                                class="w-full min-w-0 pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20">
                        </div>
                    </div>
                    <div class="min-w-0">
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Time Seized</label>
                        <div class="relative flex items-center group">
                            <span class="absolute left-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></span>
                            <input type="time" id="newSeizureTime" name="seizure_time" value="{{ $curTime }}" {{ $ro }}
                                class="w-full min-w-0 pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20">
                        </div>
                    </div>
                    <div class="min-w-0">
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Source of Exhibits <span class="text-red-600 font-bold">*</span></label>
                        <div class="relative flex items-center group">
                            <span class="absolute left-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg></span>
                            <input type="text" id="newSeizureSourceOfExhibits" name="source_of_exhibits" value="{{ $curSourceOfExhibits }}" {{ $ro }}
                                placeholder="e.g. Tema Port Warehouse, Vessel Compartment, Suspect Residence..."
                                class="w-full min-w-0 pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                        </div>
                    </div>
                </div>

                <!-- INVESTIGATING OFFICER -->
                <div class="col-span-full">
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Investigating Officer</label>
                    <div class="relative flex items-center group">
                        <span class="absolute left-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg></span>
                        <input type="text" id="newSeizureInvestigatingOfficer" name="investigating_officer" value="{{ $curInvOfficer }}" {{ $ro }}
                            placeholder="e.g. Insp. Emmanuel Mensah / Service ID SD-0199"
                            class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                    </div>
                </div>

                <!-- SEIZING OFFICERS & SOURCE / REQUESTING UNIT -->
                <div class="col-span-full grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase">Seizing Officer(s) <span class="text-red-600 font-bold">*</span></label>
                            @if($canEditCrimeScene)
                            <button type="button" onclick="addEditSeizureOfficerRow()" class="inline-flex items-center text-[10px] font-extrabold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 px-2.5 py-1 rounded-lg transition-colors cursor-pointer shadow-2xs">
                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Add Seizing Officer
                            </button>
                            @endif
                        </div>
                        <div id="editSeizureOfficersContainer" class="space-y-2">
                            @foreach($curOfficers as $oIdx => $off)
                            <div class="edit-seizure-officer-row p-2.5 bg-slate-50 border border-slate-300/80 rounded-xl">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <input type="text" name="seizing_officers[{{ $oIdx }}][name]" value="{{ $off['name'] ?? '' }}" {{ $ro }}
                                        class="edit-officer-name w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600" placeholder="Officer Full Name">
                                    <div class="flex items-center gap-1.5">
                                        <input type="text" name="seizing_officers[{{ $oIdx }}][service_id]" value="{{ $off['service_id'] ?? '' }}" {{ $ro }}
                                            class="edit-officer-id flex-1 px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs font-mono-code focus:outline-none focus:border-emerald-600" placeholder="Service ID (e.g. SD-0042)">
                                        @if($canEditCrimeScene && $oIdx > 0)
                                        <button type="button" onclick="this.closest('.edit-seizure-officer-row').remove()" class="p-2 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer" title="Remove Officer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Source/Requesting Unit</label>
                        <div class="relative flex items-center group">
                            <span class="absolute left-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg></span>
                            <input type="text" id="newSeizureSourceRequestingUnit" name="source_requesting_unit" value="{{ $curReqUnit }}" {{ $ro }}
                                placeholder="e.g. Enforcement and Operations Unit, KIA Command, DLEU..."
                                class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400">
                        </div>
                    </div>
                </div>

                <!-- REASON FOR SEIZURE & REMARKS / OBSERVATIONS -->
                <div class="col-span-full grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Reason for Seizure <span class="text-red-600 font-bold">*</span></label>
                        <div class="relative flex items-start group">
                            <span class="absolute left-3 top-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg></span>
                            <textarea id="input_seizure_reason" name="seizure_reason" rows="3" {{ $ro }}
                                oninput="syncExhibitToLabAndSelector()" onchange="syncExhibitToLabAndSelector()"
                                placeholder="e.g. Suspected drug trafficking — commodity found concealed in vehicle false compartment during routine checkpoint stop."
                                class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400 resize-none">{{ $curReason }}</textarea>
                        </div>
                    </div>
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                            <span>Remarks / Observations <span class="text-slate-400 font-normal lowercase">(optional)</span></span>
                            <span class="text-[9px] font-mono-code font-bold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200 uppercase">REMARK</span>
                        </label>
                        <div class="relative flex items-start group">
                            <span class="absolute left-3 top-3 text-slate-400 pointer-events-none"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg></span>
                            <textarea id="newSeizureRemark" name="exhibit_remark" rows="3" {{ $ro }}
                                placeholder="e.g. Broken seal, sample retrieved under chain-of-custody, custody observations, packaging notes..."
                                class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 placeholder:text-slate-400 resize-none">{{ $curRemark }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ELECTRONIC DEVICES SPECIFIC FIELDS -->
            <div id="editDevicesFieldsPanel" class="{{ $isDeviceCat ? '' : 'hidden' }} col-span-full pt-4 border-t border-slate-300/60 mt-4 space-y-4">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg></div>
                    <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-widest">Electronic Device Specific Details</h4>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Serial Number</label><input type="text" id="newDevSerialNo" name="dev_serial_no" value="{{ $firstSz['dev_serial_no'] ?? '' }}" {{ $ro }} placeholder="e.g. F2LZX984K102" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">IMEI 1</label><input type="text" id="newDevImei1" name="dev_imei_1" value="{{ $firstSz['dev_imei_1'] ?? '' }}" {{ $ro }} placeholder="e.g. 356938035643809" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">IMEI 2</label><input type="text" id="newDevImei2" name="dev_imei_2" value="{{ $firstSz['dev_imei_2'] ?? '' }}" {{ $ro }} placeholder="e.g. 356938035643817" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">MAC Address</label><input type="text" id="newDevMacAddress" name="dev_mac_address" value="{{ $firstSz['dev_mac_address'] ?? '' }}" {{ $ro }} placeholder="e.g. 00:1A:2B:3C:4D:5E" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Storage Capacity</label><input type="text" id="newDevStorage" name="dev_storage" value="{{ $firstSz['dev_storage'] ?? '' }}" {{ $ro }} placeholder="e.g. 256 GB / 1 TB NVMe SSD" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Colour</label><input type="text" id="newDevColour" name="dev_colour" value="{{ $firstSz['dev_colour'] ?? '' }}" {{ $ro }} placeholder="e.g. Space Gray / Midnight Black" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div class="sm:col-span-2"><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Other Identifying Marks</label><input type="text" id="newDevMarks" name="dev_marks" value="{{ $firstSz['dev_marks'] ?? '' }}" {{ $ro }} placeholder="e.g. Cracked back glass, custom sticker" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                </div>
            </div>

            <!-- VEHICLE SPECIFIC FIELDS -->
            <div id="editVehiclesFieldsPanel" class="{{ $isVehicleCat ? '' : 'hidden' }} col-span-full pt-4 border-t border-slate-300/60 mt-4 space-y-5">
                <div class="flex items-center gap-2"><div class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg></div><h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-widest">Vehicle Specific Details</h4></div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Make</label><input type="text" id="vehMake" name="veh_make" value="{{ $firstSz['veh_make'] ?? '' }}" {{ $ro }} placeholder="e.g. Toyota" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Model</label><input type="text" id="vehModel" name="veh_model" value="{{ $firstSz['veh_model'] ?? '' }}" {{ $ro }} placeholder="e.g. Hilux" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Year of Manufacture</label><input type="text" id="vehYear" name="veh_year" value="{{ $firstSz['veh_year'] ?? '' }}" {{ $ro }} placeholder="e.g. 2019" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Colour</label><input type="text" id="vehColour" name="veh_colour" value="{{ $firstSz['veh_colour'] ?? '' }}" {{ $ro }} placeholder="e.g. White" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Registration Number</label><input type="text" id="vehRegNo" name="veh_reg_no" value="{{ $firstSz['veh_reg_no'] ?? '' }}" {{ $ro }} placeholder="e.g. GT 1234-21" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">VIN / Chassis Number</label><input type="text" id="vehVin" name="veh_vin" value="{{ $firstSz['veh_vin'] ?? '' }}" {{ $ro }} placeholder="e.g. 1HGBH41JXMN109186" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Overall Condition</label><input type="text" id="vehCondition" name="veh_condition" value="{{ $firstSz['veh_condition'] ?? '' }}" {{ $ro }} placeholder="e.g. Good / Driveable" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Fuel Level</label><input type="text" id="vehFuel" name="veh_fuel" value="{{ $firstSz['veh_fuel'] ?? '' }}" {{ $ro }} placeholder="e.g. Half (1/2)" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Reg/Title Doc Reference</label><input type="text" id="vehDocRef" name="veh_doc_ref" value="{{ $firstSz['veh_doc_ref'] ?? '' }}" {{ $ro }} placeholder="e.g. DVLA Title #998877" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div class="md:col-span-3"><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Existing Damage &amp; Visible Modifications</label><input type="text" id="vehDamage" name="veh_damage" value="{{ $firstSz['veh_damage'] ?? '' }}" {{ $ro }} placeholder="e.g. False floor welded in trunk, scratches on bumper" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                </div>
            </div>

            <!-- WEAPON / FIREARM SPECIFIC DETAILS -->
            <div id="editWeaponsFieldsPanel" class="{{ $isWeaponCat ? '' : 'hidden' }} col-span-full pt-4 border-t border-slate-300/60 mt-4 space-y-5">
                <div class="flex items-center gap-2"><div class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg></div><h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-widest">Weapon / Firearm Specific Details</h4></div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Model</label><input type="text" id="wpnModel" name="wpn_model" value="{{ $firstSz['wpn_model'] ?? '' }}" {{ $ro }} placeholder="e.g. 19 Gen 5, Type 56, Glock 17" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Serial Number</label><input type="text" id="wpnSerialNo" name="wpn_serial_no" value="{{ $firstSz['wpn_serial_no'] ?? '' }}" {{ $ro }} placeholder="e.g. G17-984210X / Defaced" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs font-mono-code"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Calibre / Gauge</label><input type="text" id="wpnCalibre" name="wpn_calibre" value="{{ $firstSz['wpn_calibre'] ?? '' }}" {{ $ro }} placeholder="e.g. 9mm, 7.62x39mm, 12-Gauge" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Colour</label><input type="text" id="wpnColour" name="wpn_colour" value="{{ $firstSz['wpn_colour'] ?? '' }}" {{ $ro }} placeholder="e.g. Matte Black, Silver" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Approx. Size / Length</label><input type="text" id="wpnSize" name="wpn_size" value="{{ $firstSz['wpn_size'] ?? '' }}" {{ $ro }} placeholder="e.g. 18.5 cm" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Loaded Status</label>
                        <select id="wpnLoadedStatus" name="wpn_loaded_status" {{ $dis }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs">
                            <option value="">Select...</option>
                            @foreach(['Unloaded (Cleared & Safe)','Loaded (Chamber / Magazine)','Unknown / Not Inspected'] as $lsOpt)
                            <option value="{{ $lsOpt }}" {{ ($firstSz['wpn_loaded_status'] ?? '') === $lsOpt ? 'selected' : '' }}>{{ $lsOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Condition at Recovery</label>
                        <select id="wpnCondition" name="wpn_condition" {{ $dis }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs">
                            <option value="">Select...</option>
                            @foreach(['Serviceable / Good','Rusted / Corroded','Damaged / Inoperable','Modified / Defaced'] as $wcOpt)
                            <option value="{{ $wcOpt }}" {{ ($firstSz['wpn_condition'] ?? '') === $wcOpt ? 'selected' : '' }}>{{ $wcOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2"><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Visible Damage / Accessories</label><input type="text" id="wpnDamage" name="wpn_damage" value="{{ $firstSz['wpn_damage'] ?? '' }}" {{ $ro }} placeholder="e.g. Scratched slide, extra 15-round magazine" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                </div>
            </div>

            <!-- AMMUNITION SPECIFIC DETAILS -->
            <div id="card_ammunition_details" class="{{ $isAmmoCat ? '' : 'hidden' }} col-span-full pt-4 border-t border-slate-300/60 mt-4 space-y-4">
                <div class="flex items-center gap-2"><div class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg></div><h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-widest">Ammunition Specific Details</h4></div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Cartridge Appearance</label><input type="text" id="input_ammo_cartridge_appearance" name="ammo_cartridge_appearance" value="{{ $ammoInit['cartridge_appearance'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Projectile / Bullet Type</label><input type="text" id="input_ammo_projectile_bullet_type" name="ammo_projectile_bullet_type" value="{{ $ammoInit['projectile_bullet_type'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Cartridge Case Material</label><input type="text" id="input_ammo_cartridge_case_material" name="ammo_cartridge_case_material" value="{{ $ammoInit['cartridge_case_material'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Colour / Markings / Headstamp</label><input type="text" id="input_ammo_colour_markings" name="ammo_colour_markings" value="{{ $ammoInit['colour_markings'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div>
                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Condition</label>
                        <select id="input_ammo_condition" name="ammo_condition" {{ $dis }} onchange="toggleEditAmmoOtherCondition(this)" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs">
                            <option value="">Select...</option>
                            @foreach(['Live / Unfired','Spent / Fired Case','Corroded / Damaged','Other'] as $acOpt)
                            <option value="{{ $acOpt }}" {{ ($ammoInit['condition'] ?? '') === $acOpt ? 'selected' : '' }}>{{ $acOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="wrapper_edit_ammo_other_condition" class="{{ ($ammoInit['condition'] ?? '') === 'Other' ? '' : 'hidden' }}"><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Other Condition</label><input type="text" id="input_ammo_other_condition" name="ammo_other_condition" value="{{ $ammoInit['other_condition'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Ammo Packaging Type</label><input type="text" id="input_ammo_packaging_type" name="ammo_packaging_type" value="{{ $ammoInit['packaging_type'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Seal / Tamper-Evident Condition</label><input type="text" id="input_ammo_seal_condition" name="ammo_seal_tamper_evident_condition" value="{{ $ammoInit['seal_tamper_evident_condition'] ?? ($ammoInit['seal_condition'] ?? '') }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Package Reference No.</label><input type="text" id="input_ammo_package_reference_number" name="ammo_package_reference_number" value="{{ $ammoInit['package_reference_number'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                    <div><label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Condition When Received</label><input type="text" id="input_ammo_condition_when_received" name="ammo_condition_when_received" value="{{ $ammoInit['condition_when_received'] ?? '' }}" {{ $ro }} class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 text-xs"></div>
                </div>
            </div>

            <!-- SEIZURE / EXHIBIT VISUAL EVIDENCE GALLERY -->
            <div class="col-span-full pt-4 border-t border-slate-300/60 mt-4 space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-700 flex items-center justify-center"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></div>
                        <div>
                            <span class="text-xs font-extrabold uppercase tracking-wider text-slate-900 block">Seizure / Exhibit Visual Evidence Gallery</span>
                            <span class="text-[10px] text-slate-500">Upload multiple photos (angles, packaging, contents, serial numbers) for this exhibit</span>
                        </div>
                        <span id="tab2_exhibit_photo_count_badge" class="px-2 py-0.5 rounded-full text-[10px] font-mono-code font-extrabold bg-emerald-100 text-emerald-900 border border-emerald-300">0 Photos</span>
                    </div>
                </div>

                @if($canEditCrimeScene)
                <div class="p-4 bg-slate-50 rounded-xl border border-slate-200/80 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <label for="fileExhibitPhotoUpload" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <span>Upload Exhibit Photo</span>
                        </label>
                        <input type="file" id="fileExhibitPhotoUpload" accept="image/*" multiple class="hidden" onchange="handleExhibitPhotoUpload(event)">
                        <span class="text-[11px] font-medium text-slate-500">Supports JPG, PNG, WEBP</span>
                    </div>
                    <input type="hidden" id="input_evidence_photos_json" name="evidence_photos" value="{{ json_encode($casePhotos) }}">
                </div>
                @endif

                <div id="exhibitPhotosGridContainer" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4 min-h-[120px]"></div>
            </div>
        </div>
    </div>
</div>

