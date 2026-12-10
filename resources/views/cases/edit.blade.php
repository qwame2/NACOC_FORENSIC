@php
    $authUser = auth()->user();
    $isHof = ($authUser && $authUser->is_head && (
        $authUser->unit === 'Forensic Directorate' ||
        $authUser->unit === 'Forensic Head' ||
        $authUser->unit === 'Directorate Head' ||
        str_contains($authUser->unit ?? '', 'Forensic')
    )) || request()->is('Forensic_Head*') || (session('user_role') === 'HOF');

    $editUserUnit = strtolower(trim($authUser->unit ?? ''));
    $editIsHead = !empty($authUser->is_head);

    $docketData = is_array($case->docket_data) ? $case->docket_data : (json_decode($case->docket_data ?? '[]', true) ?: []);
    $isForensicHeadContext = request()->is('Forensic_Head*') || session('user_role') === 'HOF';

    // Resolve active unit / page context - strictly for Lab Analysis
    $fromParam = request()->query('from') ?? request()->query('unit') ?? '';
    $fromLower = strtolower(trim((string)$fromParam));
    $userUnit = strtolower(trim($authUser->unit ?? ''));

    $permContext = $fromParam ?: ($case->unit_name ?: null);
    $hasEditCasePermission = $editIsHead
        || (method_exists($authUser, 'hasPermission') ? $authUser->hasPermission('edit_cases', $permContext) : true);
    $hasManageExhibitsPermission = $editIsHead
        || (method_exists($authUser, 'hasPermission') ? $authUser->hasPermission('manage_exhibits', $permContext) : true);
    $hasLabPermission = $editIsHead
        || (method_exists($authUser, 'hasPermission') ? $authUser->hasPermission('record_lab_analysis', $permContext) : true);

    $canEditCrimeScene = $editIsHead 
        || $hasEditCasePermission 
        || $hasManageExhibitsPermission 
        || str_contains($editUserUnit, 'crime') 
        || str_contains($editUserUnit, 'scene') 
        || str_contains($editUserUnit, 'support') 
        || empty($editUserUnit);

    // Rollback Mode Detection for Edited Cases
    $rollbackSubmission = null;
    if (request()->filled('rollback_id')) {
        $rollbackSubmission = \App\Models\StaffCaseSubmission::find(request()->input('rollback_id'));
    }
    if (!$rollbackSubmission && !empty($case->case_number)) {
        $rollbackSubmission = \App\Models\StaffCaseSubmission::where('case_number_preview', $case->case_number)
            ->where('status', 'Rolled Back')
            ->latest()
            ->first();
    }
    $isRollbackMode = !empty($rollbackSubmission);
    $rollbackCorrections = $isRollbackMode && is_array($rollbackSubmission->rollback_corrections) ? $rollbackSubmission->rollback_corrections : [];
    $rollbackNotes = $isRollbackMode ? ($rollbackSubmission->review_notes ?? '') : '';

    $canEditLab = $editIsHead 
        || $hasLabPermission 
        || $hasEditCasePermission
        || str_contains($editUserUnit, 'lab') 
        || str_contains($editUserUnit, 'chemistry') 
        || str_contains($editUserUnit, 'narcotics');

    if ($fromLower !== '') {
        $isLabAnalysis = str_contains($fromLower, 'lab') || str_contains($fromLower, 'chemistry') || str_contains($fromLower, 'narcotics');
    } else {
        $isLabAnalysis = request()->is('Lab_Analysis*') ||
            request()->is('lab-analysis*') ||
            (
                !$isForensicHeadContext && (
                    str_contains($userUnit, 'lab') ||
                    str_contains($userUnit, 'chemistry') ||
                    str_contains($userUnit, 'narcotics')
                )
            );
    }

    $isDigitalForensics = $fromLower !== ''
        ? (str_contains($fromLower, 'digital') || str_contains($fromLower, 'forensic_it'))
        : (request()->is('Digital_Forensics*') || str_contains($userUnit, 'digital'));
    $isCrimeScene = $fromLower !== ''
        ? (str_contains($fromLower, 'crime') || str_contains($fromLower, 'scene'))
        : (request()->is('Crime_Scene_Support*') || str_contains($userUnit, 'crime') || str_contains($userUnit, 'scene'));
    $isEvidenceManagement = $fromLower !== ''
        ? (str_contains($fromLower, 'evidence') || str_contains($fromLower, 'custody') || str_contains($fromLower, 'store'))
        : (request()->is('Evidence_Management*') || str_contains($userUnit, 'evidence') || str_contains($userUnit, 'custody'));

    $backReviewUrl = $isLabAnalysis
        ? ('/Lab_Analysis/cases/' . ($case->case_number ?: $case->id) . '/review')
        : ('/cases/' . ($case->case_number ?: $case->id) . '/review' . ($fromParam ? '?from=' . urlencode($fromParam) : ''));

    // MULTI-SUSPECT & EXHIBIT EXTRACTION & MATCHING
    $caseSuspectsList = method_exists($case, 'getSuspectsList') ? $case->getSuspectsList() : [];
    $rawSuspects = !empty($caseSuspectsList) ? $caseSuspectsList : ($docketData['suspects'] ?? []);
    if (empty($rawSuspects) && !empty($case->suspect_name)) {
        $names = array_map('trim', explode(',', $case->suspect_name));
        foreach ($names as $idx => $n) {
            $rawSuspects[] = [
                'suspect_name'     => $n,
                'association_role' => $idx === 0 ? 'Primary Suspect' : 'Co-Suspect',
            ];
        }
    }
    if (empty($rawSuspects)) {
        $rawSuspects = [['suspect_name' => $case->suspect_name ?: 'Primary Suspect', 'association_role' => 'Primary Suspect']];
    }

    // Fetch DB exhibits for this case if available
    $dbCaseExhibits = collect();
    if (isset($case->underlyingRecord) && isset($case->underlyingRecord->exhibits)) {
        $dbCaseExhibits = collect($case->underlyingRecord->exhibits);
    } elseif (isset($case->underlyingRecord) && method_exists($case->underlyingRecord, 'exhibits')) {
        $dbCaseExhibits = $case->underlyingRecord->exhibits()->get();
    }

    if ($dbCaseExhibits->isEmpty() && !empty($case->id)) {
        $isMulti = method_exists($case, 'isMultipleSuspect') ? $case->isMultipleSuspect() : !empty($case->is_multiple);
        $fk = $isMulti ? 'multiple_suspect_case_id' : 'single_suspect_case_id';
        $dbCaseExhibits = \App\Models\Exhibit::where($fk, $case->id)->get();
    }

    if ($dbCaseExhibits->isEmpty() && !empty($case->id)) {
        $dbCaseExhibits = \App\Models\Exhibit::where('single_suspect_case_id', $case->id)
            ->orWhere('multiple_suspect_case_id', $case->id)
            ->get();
    }

    if ($dbCaseExhibits->isEmpty() && !empty($case->case_number)) {
        $dbCaseExhibits = \App\Models\Exhibit::whereHas('singleCase', function($q) use ($case) {
            $q->where('case_number', $case->case_number);
        })->orWhereHas('multipleCase', function($q) use ($case) {
            $q->where('case_number', $case->case_number);
        })->get();
    }

    // Extract case photos array safely
    $photoResolver = new \App\Services\CasePhotoResolver();
    $casePhotos = is_array($case->evidence_photos) ? $case->evidence_photos : (json_decode($case->evidence_photos ?? '[]', true) ?: ($docketData['evidence_photos'] ?? []));
    if (!is_array($casePhotos)) $casePhotos = [];

    if (!function_exists('parseEditSeizingOfficers')) {
        function parseEditSeizingOfficers($rawOfficers, $rawString = '') {
            $parsed = [];
            $splitItem = function ($text) {
                $t = trim((string) $text);
                if ($t === '') return null;
                if (preg_match('/^\(ID:\s*([^()]+)\)$/i', $t, $m)) {
                    return ['name' => '', 'service_id' => trim($m[1])];
                }
                if (preg_match('/^(.*?)\s*\((?:ID:\s*)?([^()]+)\)\s*$/i', $t, $m)) {
                    return ['name' => trim($m[1]), 'service_id' => trim($m[2])];
                }
                if (preg_match('/^(.*?)\s*\/\s*(?:Service\s*ID[:\s]*)?([A-Za-z0-9\-]+)\s*$/i', $t, $m)) {
                    return ['name' => trim($m[1]), 'service_id' => trim($m[2])];
                }
                return ['name' => $t, 'service_id' => ''];
            };

            if (is_string($rawOfficers)) {
                $decoded = json_decode($rawOfficers, true);
                if (is_array($decoded)) {
                    $rawOfficers = $decoded;
                } else {
                    $rawString = $rawOfficers;
                    $rawOfficers = [];
                }
            }

            if (is_array($rawOfficers) && !empty($rawOfficers)) {
                foreach ($rawOfficers as $item) {
                    if (is_array($item)) {
                        $n = trim((string) ($item['name'] ?? ''));
                        $id = trim((string) ($item['service_id'] ?? ($item['badge_number'] ?? '')));
                        if ($id === '' && $n !== '') {
                            $sp = $splitItem($n);
                            if ($sp) {
                                $parsed[] = $sp;
                                continue;
                            }
                        }
                        if ($n !== '' || $id !== '') {
                            $parsed[] = ['name' => $n, 'service_id' => $id];
                        }
                    } elseif (is_string($item)) {
                        $sp = $splitItem($item);
                        if ($sp) $parsed[] = $sp;
                    }
                }
            }

            if (empty($parsed) && trim((string) $rawString) !== '') {
                $parts = preg_split('/\s*;\s*|\s*,\s*(?=[^,()]*\([^()]+\))/', trim((string) $rawString));
                foreach ($parts as $p) {
                    $sp = $splitItem($p);
                    if ($sp) $parsed[] = $sp;
                }
            }

            return $parsed;
        }
    }

    $mappedDbExhibits = [];
    foreach ($dbCaseExhibits as $dbEx) {
        $pArr = $dbEx->evidence_photos;
        if (is_string($pArr)) {
            $pArr = json_decode($pArr, true) ?: [];
        }
        if (!is_array($pArr)) $pArr = [];
        $resolvedPhotos = array_map(function($p) use ($photoResolver) {
            return $photoResolver->formatPhotoUrl($p);
        }, array_values($pArr));

        $szOfficers = parseEditSeizingOfficers($dbEx->seizing_officers ?? null, $dbEx->seizure_officer ?? '');
        $rawDate = $dbEx->seizure_date ?? '';
        $fmtDate = '';
        if (!empty($rawDate)) {
            try { $fmtDate = \Carbon\Carbon::parse($rawDate)->format('Y-m-d'); } catch (\Throwable $e) { $fmtDate = (string)$rawDate; }
        }
        $rawTime = $dbEx->seizure_time ?? '';
        $fmtTime = '';
        if (!empty($rawTime)) {
            try { $fmtTime = \Carbon\Carbon::parse($rawTime)->format('H:i'); } catch (\Throwable $e) { $fmtTime = substr((string)$rawTime, 0, 5); }
        }

        $mappedDbExhibits[] = [
            'id'                        => $dbEx->id,
            'exhibit_number'            => $dbEx->exhibit_number,
            'associated_person'         => $dbEx->associated_person,
            'seizure_name_drug'         => $dbEx->commodity_name ?: ($dbEx->seizure_name_drug ?? ''),
            'commodity_name'            => $dbEx->commodity_name ?: ($dbEx->seizure_name_drug ?? ''),
            'exhibit_category'          => $dbEx->exhibit_category,
            'seizure_quantity'          => $dbEx->seizure_quantity,
            'seizure_weight'            => $dbEx->seizure_weight,
            'seizure_unit'              => $dbEx->seizure_unit,
            'seizure_packaging'         => $dbEx->seizure_packaging,
            'seizure_reason'            => $dbEx->seizure_reason,
            'contents'                  => $dbEx->contents ?? '',
            'seizure_value'             => $dbEx->seizure_value ?? '',
            'seizure_concealment'       => $dbEx->seizure_concealment ?? '',
            'seizure_date'              => $fmtDate,
            'seizure_time'              => $fmtTime,
            'source_of_exhibits'        => $dbEx->source_of_exhibits ?? ($dbEx->source_of_exhibit ?? ''),
            'investigating_officer'     => $dbEx->investigating_officer ?? '',
            'source_requesting_unit'    => $dbEx->source_requesting_unit ?? '',
            'exhibit_remark'            => $dbEx->exhibit_remark ?? '',
            'other_exhibit_description' => $dbEx->other_exhibit_description ?? '',
            'seizing_officers'          => $szOfficers,
            'dev_serial_no'             => $dbEx->dev_serial_no ?? '',
            'dev_imei_1'                => $dbEx->dev_imei1 ?? ($dbEx->dev_imei_1 ?? ''),
            'dev_imei_2'                => $dbEx->dev_imei2 ?? ($dbEx->dev_imei_2 ?? ''),
            'dev_mac_address'           => $dbEx->dev_mac_address ?? '',
            'dev_storage'               => $dbEx->dev_storage ?? '',
            'dev_colour'                => $dbEx->dev_colour ?? '',
            'dev_marks'                 => $dbEx->dev_marks ?? '',
            'veh_make'                  => $dbEx->veh_make ?? '',
            'veh_model'                 => $dbEx->veh_model ?? '',
            'veh_year'                  => $dbEx->veh_year ?? '',
            'veh_colour'                => $dbEx->veh_colour ?? '',
            'veh_reg_no'                => $dbEx->veh_reg_no ?? '',
            'veh_vin'                   => $dbEx->veh_vin ?? '',
            'veh_condition'             => $dbEx->veh_condition ?? '',
            'veh_fuel'                  => $dbEx->veh_fuel ?? '',
            'veh_doc_ref'               => $dbEx->veh_doc_ref ?? '',
            'veh_damage'                => $dbEx->veh_damage ?? '',
            'wpn_model'                 => $dbEx->wpn_model ?? '',
            'wpn_serial_no'             => $dbEx->wpn_serial_no ?? '',
            'wpn_calibre'               => $dbEx->wpn_calibre ?? '',
            'wpn_colour'                => $dbEx->wpn_colour ?? '',
            'wpn_size'                  => $dbEx->wpn_size ?? '',
            'wpn_loaded_status'         => $dbEx->wpn_loaded_status ?? '',
            'wpn_condition'             => $dbEx->wpn_condition ?? '',
            'wpn_damage'                => $dbEx->wpn_marks ?? ($dbEx->wpn_damage ?? ''),
            'presumptive_result'        => $dbEx->presumptive_test_result,
            'ammunition_details'        => $dbEx->ammunition_details,
            'evidence_photos'           => array_values($resolvedPhotos),
        ];
    }

    $seizures = $docketData['seizures'] ?? [];
    $associateExhibits = $docketData['associate_exhibits'] ?? [];
    $allExhibits = array_merge($mappedDbExhibits, $seizures, $associateExhibits);

    $labExamList = $docketData['lab_examinations_list'] ?? [];
    $mainLabExam = $docketData['lab_examination'] ?? [];
    $dbAssociateLabExams = \App\Models\AssociateLabExamination::where('case_id', $case->id)->get();

    // Build unique Exhibits List
    $exhibitsList = [];
    $seenExhibitKeys = [];
    foreach ($allExhibits as $exIdx => $ex) {
        $exName = $ex['seizure_name_drug'] ?? ($ex['commodity_name'] ?? ($ex['seizure_name'] ?? ($ex['name'] ?? ($exIdx === 0 ? ($case->seizure_name_drug ?: $case->seizure_name) : ''))));
        $exPerson = $ex['associated_person'] ?? ($ex['suspect_name'] ?? ($ex['owner_name'] ?? ''));
        $exNo = $ex['exhibit_number'] ?? ($ex['id'] ?? '');
        $dedupKey = $exNo ? ('num_' . $exNo) : ('name_' . strtolower(trim((string)$exName)) . '_' . strtolower(trim((string)$exPerson)));
        
        if (!empty($exName) && isset($seenExhibitKeys[$dedupKey])) {
            continue;
        }
        $seenExhibitKeys[$dedupKey] = true;

        $exPhotos = $ex['evidence_photos'] ?? ($ex['photos'] ?? ($exIdx === 0 ? $casePhotos : []));
        if (is_string($exPhotos)) {
            $exPhotos = json_decode($exPhotos, true) ?: [];
        }
        if (!is_array($exPhotos)) $exPhotos = [];
        $resolvedPhotos = array_map(function($p) use ($photoResolver) {
            return $photoResolver->formatPhotoUrl($p);
        }, array_values($exPhotos));

        $exOfficers = parseEditSeizingOfficers(
            $ex['seizing_officers'] ?? ($exIdx === 0 ? ($docketData['seizing_officers'] ?? null) : null),
            $ex['seizure_officer'] ?? ($ex['seizing_officer'] ?? ($exIdx === 0 ? ($case->seizing_officer ?? '') : ''))
        );

        $exRawDate = $ex['seizure_date'] ?? ($exIdx === 0 ? ($case->seizure_date ?? '') : '');
        $exFmtDate = '';
        if (!empty($exRawDate)) {
            try { $exFmtDate = \Carbon\Carbon::parse($exRawDate)->format('Y-m-d'); } catch (\Throwable $e) { $exFmtDate = (string)$exRawDate; }
        }
        $exRawTime = $ex['seizure_time'] ?? ($exIdx === 0 ? ($case->seizure_time ?? '') : '');
        $exFmtTime = '';
        if (!empty($exRawTime)) {
            try { $exFmtTime = \Carbon\Carbon::parse($exRawTime)->format('H:i'); } catch (\Throwable $e) { $exFmtTime = substr((string)$exRawTime, 0, 5); }
        }

        $exhibitsList[] = [
            'exhibit_index'             => count($exhibitsList),
            'id'                        => $ex['id'] ?? null,
            'exhibit_number'            => $ex['exhibit_number'] ?? null,
            'associated_person'         => $exPerson,
            'seizure_name_drug'         => $exName,
            'exhibit_category'          => $ex['category'] ?? ($ex['exhibit_category'] ?? ($exIdx === 0 ? ($case->exhibit_category ?: 'Drugs / Narcotics') : 'Drugs / Narcotics')),
            'seizure_quantity'          => $ex['seizure_quantity'] ?? ($ex['quantity'] ?? ($ex['units'] ?? ($exIdx === 0 ? $case->seizure_quantity : ''))),
            'seizure_weight'            => $ex['seizure_weight'] ?? ($ex['weight'] ?? ($exIdx === 0 ? $case->seizure_weight : '')),
            'seizure_unit'              => $ex['seizure_unit'] ?? ($ex['unit'] ?? ($exIdx === 0 ? ($case->seizure_unit ?: 'Kilograms (kg)') : 'Kilograms (kg)')),
            'seizure_packaging'         => $ex['seizure_packaging'] ?? ($ex['packaging'] ?? ($exIdx === 0 ? $case->seizure_packaging : '')),
            'seizure_reason'            => $ex['seizure_reason'] ?? ($ex['reason'] ?? ($exIdx === 0 ? $case->seizure_reason : '')),
            'contents'                  => $ex['contents'] ?? ($exIdx === 0 ? ($case->contents ?? '') : ''),
            'seizure_value'             => $ex['seizure_value'] ?? ($ex['estimated_value'] ?? ($exIdx === 0 ? ($case->seizure_value ?? '') : '')),
            'seizure_concealment'       => $ex['seizure_concealment'] ?? ($ex['concealment'] ?? ($exIdx === 0 ? ($case->seizure_concealment ?? '') : '')),
            'seizure_date'              => $exFmtDate,
            'seizure_time'              => $exFmtTime,
            'source_of_exhibits'        => $ex['source_of_exhibits'] ?? ($ex['source_of_exhibit'] ?? ($exIdx === 0 ? ($case->source_of_exhibits ?? '') : '')),
            'investigating_officer'     => $ex['investigating_officer'] ?? ($exIdx === 0 ? ($case->investigating_officer ?? '') : ''),
            'source_requesting_unit'    => $ex['source_requesting_unit'] ?? ($exIdx === 0 ? ($case->source_requesting_unit ?? '') : ''),
            'exhibit_remark'            => $ex['exhibit_remark'] ?? ($ex['remark'] ?? ($exIdx === 0 ? ($case->exhibit_remark ?? '') : '')),
            'other_exhibit_description' => $ex['other_exhibit_description'] ?? '',
            'seizing_officers'          => $exOfficers,
            'dev_serial_no'             => $ex['dev_serial_no'] ?? '',
            'dev_imei_1'                => $ex['dev_imei_1'] ?? ($ex['dev_imei1'] ?? ''),
            'dev_imei_2'                => $ex['dev_imei_2'] ?? ($ex['dev_imei2'] ?? ''),
            'dev_mac_address'           => $ex['dev_mac_address'] ?? '',
            'dev_storage'               => $ex['dev_storage'] ?? '',
            'dev_colour'                => $ex['dev_colour'] ?? '',
            'dev_marks'                 => $ex['dev_marks'] ?? '',
            'veh_make'                  => $ex['veh_make'] ?? '',
            'veh_model'                 => $ex['veh_model'] ?? '',
            'veh_year'                  => $ex['veh_year'] ?? '',
            'veh_colour'                => $ex['veh_colour'] ?? '',
            'veh_reg_no'                => $ex['veh_reg_no'] ?? '',
            'veh_vin'                   => $ex['veh_vin'] ?? '',
            'veh_condition'             => $ex['veh_condition'] ?? '',
            'veh_fuel'                  => $ex['veh_fuel'] ?? '',
            'veh_doc_ref'               => $ex['veh_doc_ref'] ?? '',
            'veh_damage'                => $ex['veh_damage'] ?? '',
            'wpn_model'                 => $ex['wpn_model'] ?? '',
            'wpn_serial_no'             => $ex['wpn_serial_no'] ?? '',
            'wpn_calibre'               => $ex['wpn_calibre'] ?? '',
            'wpn_colour'                => $ex['wpn_colour'] ?? '',
            'wpn_size'                  => $ex['wpn_size'] ?? '',
            'wpn_loaded_status'         => $ex['wpn_loaded_status'] ?? '',
            'wpn_condition'             => $ex['wpn_condition'] ?? '',
            'wpn_damage'                => $ex['wpn_damage'] ?? ($ex['wpn_marks'] ?? ''),
            'presumptive_result'        => $ex['presumptive_result'] ?? ($exIdx === 0 ? $case->presumptive_test_result : ''),
            'ammunition_details'        => $ex['ammunition_details'] ?? ($exIdx === 0 ? $case->ammunition_details : null),
            'evidence_photos'           => array_values($resolvedPhotos),
        ];
    }
    if (empty($exhibitsList)) {
        $resolvedCasePhotos = array_map(function($p) use ($photoResolver) {
            return $photoResolver->formatPhotoUrl($p);
        }, array_values($casePhotos));

        $fallbackDate = '';
        if (!empty($case->seizure_date)) {
            try { $fallbackDate = \Carbon\Carbon::parse($case->seizure_date)->format('Y-m-d'); } catch (\Throwable $e) { $fallbackDate = (string)$case->seizure_date; }
        }
        $fallbackTime = '';
        if (!empty($case->seizure_time)) {
            try { $fallbackTime = \Carbon\Carbon::parse($case->seizure_time)->format('H:i'); } catch (\Throwable $e) { $fallbackTime = substr((string)$case->seizure_time, 0, 5); }
        }

        $exhibitsList[] = [
            'exhibit_index'             => 0,
            'id'                        => null,
            'exhibit_number'            => null,
            'associated_person'         => $case->suspect_name ?? '',
            'seizure_name_drug'         => $case->seizure_name_drug ?: ($case->seizure_name ?: ''),
            'exhibit_category'          => $case->exhibit_category ?: 'Drugs / Narcotics',
            'seizure_quantity'          => $case->seizure_quantity,
            'seizure_weight'            => $case->seizure_weight,
            'seizure_unit'              => $case->seizure_unit ?: 'Kilograms (kg)',
            'seizure_packaging'         => $case->seizure_packaging,
            'seizure_reason'            => $case->seizure_reason,
            'contents'                  => $case->contents ?? '',
            'seizure_value'             => $case->seizure_value ?? '',
            'seizure_concealment'       => $case->seizure_concealment ?? '',
            'seizure_date'              => $fallbackDate,
            'seizure_time'              => $fallbackTime,
            'source_of_exhibits'        => $case->source_of_exhibits ?? '',
            'investigating_officer'     => $case->investigating_officer ?? '',
            'source_requesting_unit'    => $case->source_requesting_unit ?? '',
            'exhibit_remark'            => $case->exhibit_remark ?? '',
            'other_exhibit_description' => '',
            'seizing_officers'          => parseEditSeizingOfficers($docketData['seizing_officers'] ?? null, $case->seizing_officer ?? ''),
            'presumptive_result'        => $case->presumptive_test_result,
            'ammunition_details'        => $case->ammunition_details,
            'evidence_photos'           => array_values($resolvedCasePhotos),
        ];
    }

    if (!function_exists('parseEditDetectedSubstances')) {
        function parseEditDetectedSubstances($raw, $rawPercentages = null) {
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : array_values(array_filter(array_map('trim', preg_split('/\s*[,;\n\r]+\s*/', $raw))));
            }
            if (!is_array($raw)) return [];

            $pcts = $rawPercentages;
            if (is_string($pcts)) {
                $decodedP = json_decode($pcts, true);
                $pcts = is_array($decodedP) ? $decodedP : array_values(array_map('trim', preg_split('/\s*[,;\n\r]+\s*/', $pcts)));
            }
            $pctList = is_array($pcts) ? array_values($pcts) : [];

            $result = [];
            foreach (array_values($raw) as $idx => $ds) {
                if (is_array($ds)) {
                    $name = trim((string) ($ds['name'] ?? ($ds['substance'] ?? ($ds['compound'] ?? ($ds['drug_name'] ?? '')))));
                    $pct  = $ds['percentage'] ?? ($ds['purity'] ?? ($ds['pct'] ?? ($pctList[$idx] ?? '')));
                    $pctClean = rtrim(trim((string) $pct), '%');
                    if (strtoupper($pctClean) === 'N/A' || $pctClean === 'â€”') $pctClean = '';
                    if ($name !== '' || $pctClean !== '') {
                        $result[] = [
                            'name'       => $name,
                            'substance'  => $name,
                            'percentage' => $pctClean,
                            'purity'     => $pctClean,
                        ];
                    }
                } elseif (is_scalar($ds)) {
                    $name = trim((string) $ds);
                    $pct  = $pctList[$idx] ?? '';
                    if (preg_match('/\(\s*([0-9]+(?:\.[0-9]+)?)\s*%?\s*\)/', $name, $mP)) {
                        if ($pct === '') {
                            $pct = $mP[1];
                        }
                        $name = trim(preg_replace('/\s*\(\s*[0-9]+(?:\.[0-9]+)?\s*%?\s*\)/', '', $name));
                    }
                    $pctClean = rtrim(trim((string) $pct), '%');
                    if (strtoupper($pctClean) === 'N/A' || $pctClean === 'â€”') $pctClean = '';
                    if ($name !== '' || $pctClean !== '') {
                        $result[] = [
                            'name'       => $name,
                            'substance'  => $name,
                            'percentage' => $pctClean,
                            'purity'     => $pctClean,
                        ];
                    }
                }
            }
            return $result;
        }
    }

    if (!function_exists('parseEditPresumptiveRows')) {
        function parseEditPresumptiveRows($pRaw, $explicitPresence = null, $explicitPercentage = null) {
            $parsed = \App\Models\ForensicCase::parsePresumptiveData(
                is_scalar($pRaw) ? (string) $pRaw : null,
                $explicitPresence,
                $explicitPercentage
            );
            $rows = [];
            foreach ($parsed['rows'] ?? [] as $row) {
                $pres = trim((string) ($row['presence'] ?? ''));
                $pur  = rtrim(trim((string) ($row['purity'] ?? ($row['percentage'] ?? ''))), '%');
                if (strtoupper($pres) === 'N/A' || $pres === 'â€”') $pres = '';
                if (strtoupper($pur) === 'N/A' || $pur === 'â€”') $pur = '';
                if ($pres !== '' || $pur !== '') {
                    $rows[] = ['presence' => $pres, 'purity' => $pur];
                }
            }
            return $rows;
        }
    }

    // Build unique Lab Examinations List
    $labsList = [];
    $isMultiCase = ($case instanceof \App\Models\ForensicCase)
        ? $case->isMultipleSuspect()
        : (($case->underlyingRecord ?? null) instanceof \App\Models\MultipleSuspectCase || ($case instanceof \App\Models\MultipleSuspectCase));

    $dbPrimaryLabRecord = \App\Models\LaboratoryExaminationResult::where(function($q) use ($case, $isMultiCase) {
        if ($isMultiCase) {
            $q->where('multiple_suspect_case_id', $case->id);
        } else {
            $q->where('single_suspect_case_id', $case->id);
        }
    })->latest('id')->first();

    // Primary Suspect Lab Exam (Index 0)
    $swPrimary = $mainLabExam['sample_weight'] ?? [];
    $primaryPresRaw = $dbPrimaryLabRecord ? $dbPrimaryLabRecord->presumptive_result : ($mainLabExam['presumptive_result'] ?? ($case->presumptive_test_result ?? ''));
    $primaryPresPresence = $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->presumptive_presence ?? null) : ($mainLabExam['presumptive_presence'] ?? null);
    $primaryPresPct = $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->presumptive_percentage ?? null) : ($mainLabExam['presumptive_percentage'] ?? null);
    $primaryDetRaw = $dbPrimaryLabRecord ? $dbPrimaryLabRecord->detected_substances : ($mainLabExam['detected_substances'] ?? ($docketData['confirmatory_detected_substances'] ?? ($case->detected_substances ?? [])));
    $primaryDetPcts = $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->detected_subtances_percentage ?? ($dbPrimaryLabRecord->detected_substances_percentage ?? null)) : ($mainLabExam['detected_subtances_percentage'] ?? ($mainLabExam['detected_substances_percentage'] ?? null));
    $labsList[] = [
        'lab_index'                 => 0,
        'db_id'                     => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->id : null,
        'exhibit_owner_name'        => $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->suspect->suspect_name ?? ($case->suspect_name ?? 'Primary Suspect')) : ($mainLabExam['exhibit_owner_name'] ?? ($case->suspect_name ?? 'Primary Suspect')),
        'laboratory_number'         => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->laboratory_number : ($mainLabExam['laboratory_number'] ?? ($case->laboratory_number ?? '')),
        'presumptive_result'        => $primaryPresRaw,
        'presumptive_presence'      => $primaryPresPresence,
        'presumptive_percentage'    => $primaryPresPct,
        'presumptive_rows'          => parseEditPresumptiveRows($primaryPresRaw, $primaryPresPresence, $primaryPresPct),
        'confirmatory_test_result'  => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->confirmatory_result : ($mainLabExam['confirmatory_result'] ?? ($case->confirmatory_test_result ?? 'YES')),
        'sample_weight_description' => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->sample_weight_description : ($swPrimary['description'] ?? ($mainLabExam['substance_identification'] ?? ($case->sample_weight_description ?? ''))),
        'sample_weight_units'       => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->sample_weight_units : ($swPrimary['units_packaging'] ?? ($case->sample_weight_units ?? '')),
        'sample_weight_gross'       => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->sample_weight_gross : ($swPrimary['gross_weight'] ?? ($case->sample_weight_gross ?? '')),
        'sample_weight_taken'       => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->sample_weight_taken : ($swPrimary['sample_taken'] ?? ($case->sample_weight_taken ?? '')),
        'sample_weight_reserved'    => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->sample_weight_reserved : ($swPrimary['reserved_samples'] ?? ($case->sample_weight_reserved ?? '')),
        'substance_identification'  => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->substance_identification : ($mainLabExam['substance_identification'] ?? ($case->confirmatory_substance_identification ?? '')),
        'detected_substances'       => parseEditDetectedSubstances($primaryDetRaw, $primaryDetPcts),
        'test_methods'              => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->test_methods : ($mainLabExam['test_methods'] ?? ($case->confirmatory_test_methods ?? '')),
        'specifications'            => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->specifications : ($mainLabExam['specifications'] ?? ($case->confirmatory_specifications ?? '')),
        'remark'                    => $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->remark ?? '') : ($mainLabExam['remark'] ?? ($case->confirmatory_remark ?? '')),
        'findings'                  => $dbPrimaryLabRecord ? $dbPrimaryLabRecord->findings : ($mainLabExam['findings'] ?? ($case->laboratory_analytical_findings ?? '')),
        'lab_exam_reference'        => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exam_reference)) ? $dbPrimaryLabRecord->exam_reference : ($mainLabExam['lab_exam_reference'] ?? ($mainLabExam['exam_reference'] ?? ($case->case_number ? 'EXM-' . $case->case_number : ''))),
        'lab_exhibit_number'        => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exhibit_number)) ? $dbPrimaryLabRecord->exhibit_number : ($mainLabExam['lab_exhibit_number'] ?? ($mainLabExam['exhibit_number'] ?? ($docketData['seizures'][0]['lab_exhibit_no'] ?? ($docketData['seizures'][0]['exhibit_number'] ?? '')))),
        'lab_exhibit_description'   => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exhibit_description)) ? $dbPrimaryLabRecord->exhibit_description : ($mainLabExam['lab_exhibit_description'] ?? ($mainLabExam['exhibit_description'] ?? ($case->sample_weight_description ?: ($case->seizure_name_drug ?: ($case->seizure_name ?? ''))))),
        'lab_analyst'               => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->analyst)) ? $dbPrimaryLabRecord->analyst : ($mainLabExam['lab_analyst'] ?? ($mainLabExam['analyst'] ?? (auth()->user()->fullname ?? ''))),
        'lab_date_received'         => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_received)) ? date('Y-m-d', strtotime($dbPrimaryLabRecord->date_received)) : (!empty($mainLabExam['lab_date_received']) ? date('Y-m-d', strtotime($mainLabExam['lab_date_received'])) : (!empty($mainLabExam['date_received']) ? date('Y-m-d', strtotime($mainLabExam['date_received'])) : '')),
        'lab_date_started'          => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_started)) ? date('Y-m-d', strtotime($dbPrimaryLabRecord->date_started)) : (!empty($mainLabExam['lab_date_started']) ? date('Y-m-d', strtotime($mainLabExam['lab_date_started'])) : (!empty($mainLabExam['date_started']) ? date('Y-m-d', strtotime($mainLabExam['date_started'])) : '')),
        'lab_date_completed'        => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_completed)) ? date('Y-m-d', strtotime($dbPrimaryLabRecord->date_completed)) : (!empty($mainLabExam['lab_date_completed']) ? date('Y-m-d', strtotime($mainLabExam['lab_date_completed'])) : (!empty($mainLabExam['date_completed']) ? date('Y-m-d', strtotime($mainLabExam['date_completed'])) : '')),
        'purpose_of_examination'    => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->purpose_of_examination)) ? $dbPrimaryLabRecord->purpose_of_examination : ($mainLabExam['purpose_of_examination'] ?? ''),
        'preliminary_exam_procedure'=> ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->preliminary_exam_procedure)) ? $dbPrimaryLabRecord->preliminary_exam_procedure : ($mainLabExam['preliminary_exam_procedure'] ?? ''),
        'screening_method'          => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->screening_method)) ? $dbPrimaryLabRecord->screening_method : ($mainLabExam['screening_method'] ?? []),
        'disposition_of_exhibit'    => ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->disposition_of_exhibit)) ? $dbPrimaryLabRecord->disposition_of_exhibit : ($mainLabExam['disposition_of_exhibit'] ?? ''),
    ];

    // Associate Suspects Lab Exams (Index >= 1)
    if (!$dbAssociateLabExams->isEmpty()) {
        foreach ($dbAssociateLabExams as $dbLab) {
            $assocName = strtolower(trim($dbLab->suspect_name ?? ''));
            if ($assocName === 'primary suspect' || $assocName === strtolower(trim($case->suspect_name ?? ''))) {
                continue; // Do NOT add primary suspect to associate lab exams list
            }
            $labsList[] = [
                'lab_index'                 => count($labsList),
                'db_id'                     => $dbLab->id,
                'exhibit_owner_name'        => $dbLab->suspect_name,
                'laboratory_number'         => $dbLab->laboratory_number,
                'presumptive_result'        => $dbLab->presumptive_result,
                'presumptive_presence'      => $dbLab->presumptive_presence ?? null,
                'presumptive_percentage'    => $dbLab->presumptive_percentage ?? null,
                'presumptive_rows'          => parseEditPresumptiveRows($dbLab->presumptive_result, $dbLab->presumptive_presence ?? null, $dbLab->presumptive_percentage ?? null),
                'confirmatory_test_result'  => $dbLab->confirmatory_result,
                'sample_weight_description' => $dbLab->sample_weight_description,
                'sample_weight_units'       => $dbLab->sample_weight_units,
                'sample_weight_gross'       => $dbLab->sample_weight_gross,
                'sample_weight_taken'       => $dbLab->sample_weight_taken,
                'sample_weight_reserved'    => $dbLab->sample_weight_reserved,
                'substance_identification'  => $dbLab->substance_identification,
                'detected_substances'       => parseEditDetectedSubstances($dbLab->detected_substances ?? [], $dbLab->detected_subtances_percentage ?? ($dbLab->detected_substances_percentage ?? null)),
                'test_methods'              => $dbLab->test_methods,
                'specifications'            => $dbLab->specifications,
                'remark'                    => $dbLab->remark ?? '',
                'findings'                  => $dbLab->findings,
                'lab_exam_reference'        => $dbLab->exam_reference ?? ($case->case_number ? 'EXM-' . $case->case_number : ''),
                'lab_exhibit_number'        => $dbLab->exhibit_number ?? '',
                'lab_exhibit_description'   => $dbLab->exhibit_description ?? ($dbLab->sample_weight_description ?? ''),
                'lab_analyst'               => $dbLab->analyst ?? (auth()->user()->fullname ?? ''),
                'lab_date_received'         => !empty($dbLab->date_received) ? date('Y-m-d', strtotime($dbLab->date_received)) : '',
                'lab_date_started'          => !empty($dbLab->date_started) ? date('Y-m-d', strtotime($dbLab->date_started)) : '',
                'lab_date_completed'        => !empty($dbLab->date_completed) ? date('Y-m-d', strtotime($dbLab->date_completed)) : '',
                'purpose_of_examination'    => $dbLab->purpose_of_examination ?? '',
                'preliminary_exam_procedure'=> $dbLab->preliminary_exam_procedure ?? '',
                'screening_method'          => $dbLab->screening_method ?? [],
                'disposition_of_exhibit'    => $dbLab->disposition_of_exhibit ?? '',
            ];
        }
    }

    $suspectsList = [];

    foreach ($rawSuspects as $idx => $s) {
        $sName = trim($s['suspect_name'] ?? ($s['name'] ?? ''));
        if (empty($sName) && $idx === 0) {
            $sName = $case->suspect_name ?? 'Primary Suspect';
        }
        if (str_contains($sName, ',') && count($rawSuspects) > 1) {
            $sName = trim(explode(',', $sName)[0]);
        }

        $roleRaw = strtolower($s['association_role'] ?? ($s['role'] ?? ''));
        $isCo = str_contains($roleRaw, 'co-') || ($idx === 1 && !str_contains($roleRaw, 'associate'));
        $isAssoc = str_contains($roleRaw, 'associate') || str_contains($roleRaw, 'accomplice') || ($idx > 1 && !$isCo);
        $role = $isCo ? 'Co-Suspect' : ($isAssoc ? 'Associate Suspect' : 'Primary Suspect');

            $rawFront = isset($s['mugshots']['front']) ? $s['mugshots']['front'] : (isset($s['mugshots']['front-profile']) ? $s['mugshots']['front-profile'] : (isset($s['mugshot_front']) ? $s['mugshot_front'] : (isset($s['photo']) ? $s['photo'] : ($idx === 0 ? ($case->mugshot_front ?? ($case->photo ?? '')) : ''))));
            $rawLeft = isset($s['mugshots']['left-profile']) ? $s['mugshots']['left-profile'] : (isset($s['mugshots']['left']) ? $s['mugshots']['left'] : (isset($s['mugshot_left']) ? $s['mugshot_left'] : ($idx === 0 ? ($case->mugshot_left ?? '') : '')));
            $rawRight = isset($s['mugshots']['right-profile']) ? $s['mugshots']['right-profile'] : (isset($s['mugshots']['right']) ? $s['mugshots']['right'] : (isset($s['mugshot_right']) ? $s['mugshot_right'] : ($idx === 0 ? ($case->mugshot_right ?? '') : '')));

            $resFront = \App\Services\CasePhotoResolver::resolveMugshotUrl($rawFront) ?? ($rawFront ?: '');
            $resLeft  = \App\Services\CasePhotoResolver::resolveMugshotUrl($rawLeft) ?? ($rawLeft ?: '');
            $resRight = \App\Services\CasePhotoResolver::resolveMugshotUrl($rawRight) ?? ($rawRight ?: '');

            $suspectData = [
                'index'               => $idx,
                'suspect_name'        => $sName,
                'suspect_alias'       => $s['suspect_alias'] ?? ($s['alias'] ?? ($idx === 0 ? ($case->suspect_alias ?? '') : '')),
                'ghana_card'          => $s['ghana_card'] ?? ($idx === 0 ? ($case->ghana_card ?? '') : ''),
                'gender'              => $s['gender'] ?? ($idx === 0 ? ($case->gender ?? 'Male') : 'Male'),
                'age'                 => $s['age'] ?? ($idx === 0 ? ($case->age ?? '') : ''),
                'phone'               => $s['phone'] ?? ($idx === 0 ? ($case->phone ?? '') : ''),
                'address'             => $s['address'] ?? ($idx === 0 ? ($case->address ?? '') : ''),
                'offense_description' => $s['offense'] ?? ($s['offense_description'] ?? ($idx === 0 ? ($case->offense_description ?? '') : '')),
                'arrest_date'         => $s['date_of_arrest'] ?? ($s['arrest_date'] ?? ($idx === 0 ? ($case->arrest_date ?? '') : '')),
                'arrest_time'         => $s['time_of_arrest'] ?? ($s['arrest_time'] ?? ($idx === 0 ? ($case->arrest_time ?? '') : '')),
                'raid_location'       => $s['raid_location'] ?? ($s['location_of_arrest'] ?? ($idx === 0 ? ($case->raid_location ?? '') : '')),
                'holding_facility'    => $s['holding_facility'] ?? ($idx === 0 ? ($case->holding_facility ?? '') : ''),
                'dob'                 => $s['dob'] ?? ($idx === 0 ? ($case->dob ?? '') : ''),
                'height'              => $s['height'] ?? ($idx === 0 ? ($case->height ?? '') : ''),
                'height_unit'         => $s['height_unit'] ?? ($idx === 0 ? ($case->height_unit ?? 'CM') : 'CM'),
                'eye_color'           => $s['eye_color'] ?? ($idx === 0 ? ($case->eye_color ?? '') : ''),
                'nationality'         => $s['nationality'] ?? ($idx === 0 ? ($case->nationality ?? '') : ''),
                'place_of_birth'      => $s['place_of_birth'] ?? ($s['pob'] ?? ($idx === 0 ? ($case->place_of_birth ?: ($case->pob ?: ($docketData['place_of_birth'] ?? ($docketData['pob'] ?? '')))) : '')),
                'pob'                 => $s['place_of_birth'] ?? ($s['pob'] ?? ($idx === 0 ? ($case->place_of_birth ?: ($case->pob ?: ($docketData['place_of_birth'] ?? ($docketData['pob'] ?? '')))) : '')),
                'hometown'            => $s['hometown'] ?? ($idx === 0 ? ($case->hometown ?: ($docketData['hometown'] ?? '')) : ''),
                'marital_status'      => $s['marital_status'] ?? ($s['marital'] ?? ($s['relationship_status'] ?? ($idx === 0 ? ($case->marital_status ?: ($docketData['marital_status'] ?? '')) : ''))),
                'children_count'      => $s['children_count'] ?? ($s['children'] ?? ($s['kids'] ?? ($idx === 0 ? ($case->children_count ?: ($docketData['children_count'] ?? ($docketData['dependents'] ?? ''))) : ''))),
                'has_children'        => !empty($s['has_children']) || (!empty($s['children_count']) && $s['children_count'] !== '0'),
                'spouse_name'         => $s['spouse_name'] ?? ($s['partner_name'] ?? ($idx === 0 ? ($case->spouse_name ?: ($case->partner_name ?: ($docketData['spouse_name'] ?? ($docketData['partner_name'] ?? '')))) : '')),
                'spouse_phone'        => $s['spouse_phone'] ?? ($s['partner_phone'] ?? ($idx === 0 ? ($case->spouse_phone ?: ($case->partner_phone ?: ($docketData['spouse_phone'] ?? ($docketData['partner_phone'] ?? '')))) : '')),
                'spouse_info'         => $s['spouse_info'] ?? ($s['partner_info'] ?? ($idx === 0 ? ($case->spouse_info ?: ($case->partner_info ?: ($docketData['spouse_info'] ?? ($docketData['partner_info'] ?? '')))) : '')),
                'spouse_summary'      => $s['spouse_summary'] ?? ($idx === 0 ? ($case->spouse_summary ?: ($docketData['spouse_summary'] ?? '')) : ''),
                'dependents'          => $s['dependents'] ?? ($idx === 0 ? ($case->dependents ?: ($docketData['dependents'] ?? '')) : ''),
                'mugshots'            => [
                    'front'         => $resFront,
                    'front-profile' => $resFront,
                    'left'          => $resLeft,
                    'left-profile'  => $resLeft,
                    'right'         => $resRight,
                    'right-profile' => $resRight,
                ],
                'mugshot_front'       => $resFront,
                'mugshot_left'        => $resLeft,
                'mugshot_right'       => $resRight,
                'role'                => $role,
                'is_associate'        => $isAssoc,
                'associate_id'        => $s['associate_id'] ?? ($s['suspect_id'] ?? ''),
            ];

        // Linked Exhibit Index
        $matchedExIdx = null;
        foreach ($exhibitsList as $eIdx => $ex) {
            $owner = trim($ex['associated_person'] ?? '');
            if (!empty($owner) && !empty($sName)) {
                if (str_contains(strtolower($owner), strtolower($sName)) || str_contains(strtolower($sName), strtolower($owner))) {
                    $matchedExIdx = $eIdx;
                    break;
                }
            }
        }
        if ($matchedExIdx === null) {
            $matchedExIdx = ($isAssoc && isset($exhibitsList[1])) ? 1 : 0;
        }

        // Linked Lab Examination Index
        $matchedLabIdx = null;
        foreach ($labsList as $lIdx => $lItem) {
            $lOwner = trim($lItem['exhibit_owner_name'] ?? '');
            if (!empty($lOwner) && !empty($sName)) {
                if (str_contains(strtolower($lOwner), strtolower($sName)) || str_contains(strtolower($sName), strtolower($owner ?? ''))) {
                    $matchedLabIdx = $lIdx;
                    break;
                }
            }
        }
        if ($matchedLabIdx === null) {
            $matchedLabIdx = (isset($labsList[$matchedExIdx])) ? $matchedExIdx : 0;
        }

        $suspectData['exhibit_index'] = $matchedExIdx;
        $suspectData['lab_index']     = $matchedLabIdx;
        $suspectData['exhibit']       = $exhibitsList[$matchedExIdx];
        $suspectData['lab']           = $labsList[$matchedLabIdx];

        $suspectsList[] = $suspectData;
    }

    $suspectObj = $suspectsList[0] ?? [];
    $mugshotFront = \App\Services\CasePhotoResolver::resolveMugshotUrl($suspectObj['mugshots']['front'] ?? ($case->mugshot_front ?? ($case->photo ?? ''))) ?: ($suspectObj['mugshots']['front'] ?? ($case->mugshot_front ?? ($case->photo ?? '')));
    $mugshotLeft = \App\Services\CasePhotoResolver::resolveMugshotUrl($suspectObj['mugshots']['left-profile'] ?? ($suspectObj['mugshots']['left'] ?? ($case->mugshot_left ?? ''))) ?: ($suspectObj['mugshots']['left-profile'] ?? ($suspectObj['mugshots']['left'] ?? ($case->mugshot_left ?? '')));
    $mugshotRight = \App\Services\CasePhotoResolver::resolveMugshotUrl($suspectObj['mugshots']['right-profile'] ?? ($suspectObj['mugshots']['right'] ?? ($case->mugshot_right ?? ''))) ?: ($suspectObj['mugshots']['right-profile'] ?? ($suspectObj['mugshots']['right'] ?? ($case->mugshot_right ?? '')));

    $suspectDob = $suspectObj['dob'] ?? ($case->dob ?: ($docketData['dob'] ?? ''));
    $calcAgeFromDob = null;
    if (!empty($suspectDob)) {
        try {
            $calcAgeFromDob = \Carbon\Carbon::parse($suspectDob)->age;
        } catch (\Exception $e) {
            $calcAgeFromDob = null;
        }
    }
    $suspectAge = $calcAgeFromDob !== null ? $calcAgeFromDob : ($suspectObj['age'] ?? ($case->age ?: ($docketData['age'] ?? '')));
    $suspectHeight = $suspectObj['height'] ?? ($case->height ?? '');
    $suspectHeightUnit = $suspectObj['height_unit'] ?? ($case->height_unit ?? 'CM');
    $suspectEyeColor = $suspectObj['eye_color'] ?? ($case->eye_color ?? '');
    $suspectNationality = $suspectObj['nationality'] ?? ($case->nationality ?? '');
    $suspectPob = $suspectObj['place_of_birth'] ?? ($suspectObj['pob'] ?? ($case->place_of_birth ?: ($case->pob ?: ($docketData['place_of_birth'] ?? ($docketData['pob'] ?? '')))));
    $suspectMarital = $suspectObj['marital_status'] ?? ($case->marital_status ?: ($docketData['marital_status'] ?? ''));
    $suspectChildrenRaw = $suspectObj['children_count'] ?? ($case->children_count ?: ($docketData['children_count'] ?? ($docketData['dependents'] ?? '')));
    $suspectChildren = is_numeric($suspectChildrenRaw) ? $suspectChildrenRaw : preg_replace('/[^0-9]/', '', (string)$suspectChildrenRaw);
    $suspectSpouseName = $suspectObj['spouse_name'] ?? ($case->spouse_name ?: ($case->partner_name ?: ($docketData['spouse_name'] ?? ($docketData['partner_name'] ?? ''))));
    $suspectSpousePhone = $suspectObj['spouse_phone'] ?? ($case->spouse_phone ?: ($case->partner_phone ?: ($docketData['spouse_phone'] ?? ($docketData['partner_phone'] ?? ''))));
    $suspectSpouseInfo = $suspectObj['spouse_info'] ?? ($case->spouse_info ?: ($case->partner_info ?: ($docketData['spouse_info'] ?? ($docketData['partner_info'] ?? ''))));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Case File {{ $case->case_number }} â€” NACOC Forensic Directorate</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind / Vite -->
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="{{ asset('vendor/tailwindcss/tailwind.min.js') }}"></script>
    @endif

    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: #0f172a;
            color: #0f172a;
        }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }

        /* Stylish Input Styling */
        .stylish-input {
            width: 100%;
            padding: 0.625rem 0.875rem;
            font-size: 0.8125rem;
            font-weight: 600;
            color: #0f172a;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 0.75rem;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.03);
        }
        .stylish-input:hover:not([readonly]):not([disabled]) {
            border-color: #94a3b8;
        }
        .stylish-input:focus:not([readonly]):not([disabled]) {
            outline: none;
            border-color: #d97706;
            background-color: #ffffff;
            box-shadow: 0 0 0 4px rgba(217, 119, 6, 0.12);
        }
        .stylish-input[readonly], .stylish-input[disabled] {
            background-color: #f8fafc;
            border-color: #e2e8f0;
            color: #64748b;
            cursor: not-allowed;
            user-select: none;
        }

        /* Ultra-Nicer & Modern Dropdown Select Styling */
        .stylish-select {
            width: 100%;
            padding: 0.6875rem 2.75rem 0.6875rem 0.875rem;
            font-size: 0.8125rem;
            font-weight: 700;
            color: #0f172a;
            background-color: #ffffff;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2.5' stroke='%23d97706'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19.5 8.25l-7.5 7.5-7.5-7.5' /%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.875rem center;
            background-size: 1.125rem 1.125rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.75rem;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 1px 3px 0 rgba(15, 23, 42, 0.04);
            cursor: pointer;
        }
        .stylish-select:hover:not([disabled]) {
            border-color: #f59e0b;
            background-color: #fffdfa;
            box-shadow: 0 4px 12px -2px rgba(245, 158, 11, 0.12);
        }
        .stylish-select:focus:not([disabled]) {
            outline: none;
            border-color: #d97706;
            background-color: #ffffff;
            box-shadow: 0 0 0 4px rgba(217, 119, 6, 0.18), 0 2px 4px 0 rgba(0, 0, 0, 0.05);
        }
        .stylish-select[disabled] {
            background-color: #f8fafc;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2' stroke='%2394a3b8'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19.5 8.25l-7.5 7.5-7.5-7.5' /%3E%3C/svg%3E");
            border-color: #e2e8f0;
            color: #64748b;
            cursor: not-allowed;
            opacity: 0.85;
        }
        .stylish-select option {
            font-weight: 600;
            color: #0f172a;
            background-color: #ffffff;
            padding: 0.5rem 0.75rem;
        }

        .stylish-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
            margin-bottom: 0.375rem;
        }

        .glass-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.04), 0 8px 10px -6px rgba(15, 23, 42, 0.02);
        }

        .hero-banner {
            background: #e2e8f0;
            border-bottom: 1px solid #cbd5e1;
        }
    </style>
</head>

<body class="min-h-screen flex flex-col antialiased bg-slate-100">

<div class="flex h-screen overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @if($isForensicHeadContext)
        @include('Forensic_Head.partials.sidebar')
    @else
        @include('Crime_Scene_Support.partials.sidebar')
    @endif

    <!-- MAIN WORKSPACE CONTAINER -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden bg-slate-100">

        <!-- STICKY TOP TOOLBAR & ACTION BAR -->
        <header class="hero-banner text-slate-900 h-16 px-6 flex items-center justify-between shrink-0 z-30 shadow-xs">
            <div class="flex items-center gap-4 min-w-0">
                <a href="{{ $backReviewUrl }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-white hover:bg-slate-100 text-slate-700 hover:text-slate-900 text-xs font-bold rounded-xl border border-slate-300 hover:border-slate-400 transition-all text-decoration-none shadow-xs">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Back to Case Review</span>
                </a>
                <div class="h-5 w-px bg-slate-300 hidden sm:block"></div>
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="px-2.5 py-0.5 rounded-lg text-xs font-mono-code font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 shadow-2xs">
                        {{ $case->case_number }}
                    </span>
                    <span class="text-xs font-mono-code font-extrabold text-slate-700 uppercase tracking-wider hidden lg:block">
                        NACOC FORENSIC DOSSIER EDITOR
                    </span>
                </div>
            </div>

            <!-- TOP RIGHT QUICK SAVE ACTIONS -->
            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ $backReviewUrl }}" class="px-4 py-2 text-xs font-bold text-slate-700 hover:text-slate-900 bg-white hover:bg-slate-100 border border-slate-300 hover:border-slate-400 rounded-xl transition-all text-decoration-none shadow-xs">
                    Cancel
                </a>
                <button type="button" onclick="document.getElementById('editCaseForm').submit();" class="px-5 py-2 text-xs font-extrabold text-white bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 rounded-xl shadow-md shadow-emerald-600/20 border border-emerald-500/50 transition-all cursor-pointer inline-flex items-center gap-2 active:scale-95">
                    <span>{{ !$editIsHead ? ($isRollbackMode ? 'Resubmit Corrections to Head' : 'Submit Edits for Head Approval') : 'Save Changes' }}</span>
                </button>
            </div>
        </header>

        <!-- MAIN SCROLLABLE WORKSPACE -->
        <main class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-6">

            <!-- STYLISH HERO STRIP -->
            <div class="bg-slate-200/90 text-slate-900 rounded-2xl p-6 border border-slate-300 shadow-sm relative overflow-hidden">
                <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h1 class="text-xl font-black text-slate-900 tracking-tight">Edit Case/Update Case Records</h1>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono-code font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                    ACTIVE DOCKET
                                </span>
                            </div>
                            <p class="text-xs text-slate-600 mt-1 max-w-2xl leading-relaxed font-medium">
                                Modify registered case docket metadata, suspect identification facts, exhibit manifests, or chemical laboratory findings with full audit logging.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STATUS NOTIFICATIONS -->
            @if(session('status'))
                <div class="p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-900 rounded-xl text-xs font-bold flex items-center gap-3 shadow-xs">
                    <span>{{ session('status') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="p-4 bg-red-500/10 border border-red-500/30 text-red-900 rounded-xl text-xs font-bold flex items-center gap-3 shadow-xs">
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($isRollbackMode)
            <!-- ACTIVE CASE ROLLBACK BANNER -->
            <div id="rollbackActiveBanner" class="p-5 rounded-2xl bg-slate-100 border border-slate-300 shadow-sm space-y-3 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-2 border-b border-slate-200">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-black shadow-xs shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="font-black text-slate-900 text-sm flex items-center gap-2">
                                <span>Active Case Rollback &mdash; Fix Requested Corrections</span>
                                <span class="font-mono-code text-xs px-2 py-0.5 rounded bg-emerald-100 text-emerald-900 border border-emerald-300">
                                    {{ $rollbackSubmission->case_number_preview ?: ('SUB-' . str_pad((string)$rollbackSubmission->id, 4, '0', STR_PAD_LEFT)) }}
                                </span>
                            </h3>
                            <p class="text-xs text-slate-600 font-medium">Your Unit Head has requested corrections on this case edit submission. Update the requested details below and resubmit for approval.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-3 py-1 rounded-full text-xs font-mono-code font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">
                            {{ count($rollbackCorrections) }} Section{{ count($rollbackCorrections) === 1 ? '' : 's' }} Flagged
                        </span>
                    </div>
                </div>

                @if(!empty($rollbackNotes))
                <div class="p-3 bg-white/90 rounded-xl border border-slate-200 text-xs text-slate-900">
                    <strong>Unit Head Directives:</strong> {{ $rollbackNotes }}
                </div>
                @endif

                @if(count($rollbackCorrections) > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
                    @foreach($rollbackCorrections as $corr)
                        <div class="p-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs text-xs">
                            <div class="font-bold text-slate-900 font-mono-code text-[11px] flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                {{ $corr['field'] ?? 'Field Correction' }}
                            </div>
                            <div class="text-slate-700 mt-1 font-sans text-xs">{{ $corr['note'] ?? 'Please update requested corrections.' }}</div>
                        </div>
                    @endforeach
                </div>
                @endif
            </div>
            @endif

            <!-- MAIN FORM CONTAINER CARD -->
            <div class="glass-card overflow-hidden">
                
                <!-- SUSPECT & LINKED EXHIBIT DOCKET SELECTOR BAR -->
                <div class="bg-slate-200/80 p-4 sm:p-5 border-b border-slate-300 shadow-xs">
                    <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="text-slate-900 font-extrabold text-xs uppercase font-mono-code flex items-center gap-2">
                                Suspect(s) &amp; Linked Exhibit(s)
                            </span>
                            <span class="text-[10px] bg-emerald-100 text-emerald-800 px-2.5 py-0.5 rounded-full font-mono-code font-bold border border-emerald-300">
                                {{ count($suspectsList) }} Suspect(s)
                            </span>
                        </div>
                        <span class="text-[10px] text-slate-600 font-mono-code font-bold bg-white/90 px-3 py-1 rounded-lg border border-slate-300 shadow-2xs">
                            Select a suspect to switch suspect details, exhibit manifest &amp; lab results across all tabs
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 overflow-visible py-1" id="suspectSelectorContainer">
                        @foreach($suspectsList as $sIdx => $sItem)
                            <button type="button" 
                                onclick="switchSuspect({{ $sIdx }})" 
                                id="suspectSelectBtn_{{ $sIdx }}" 
                                class="suspect-select-btn px-4 py-2.5 rounded-xl border-0 text-left transition-all cursor-pointer flex items-center gap-3 shrink-0 {{ $sIdx === 0 ? 'bg-white text-slate-900 shadow-[0_8px_22px_rgba(15,23,42,0.22)] relative z-10' : 'bg-slate-100/90 text-slate-700 hover:bg-white hover:text-slate-900' }}">
                                <div class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-900 font-bold font-mono-code text-xs flex items-center justify-center border border-emerald-300 shrink-0">
                                    {{ $sIdx + 1 }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-black text-slate-900 truncate max-w-[160px]">{{ $sItem['suspect_name'] }}</span>
                                        <span class="text-[9px] px-1.5 py-0.2 rounded font-mono-code font-bold uppercase {{ $sItem['is_associate'] ? 'bg-purple-100 text-purple-800 border border-purple-200' : ($sIdx > 0 ? 'bg-blue-100 text-blue-800 border border-blue-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200') }}">
                                            {{ $sItem['role'] }}
                                        </span>
                                    </div>
                                    <div class="text-[10px] text-slate-600 truncate max-w-[220px] flex items-center gap-1 mt-0.5 font-mono-code font-medium">
                                        <span>{{ $sItem['exhibit']['seizure_name_drug'] ?: 'No Exhibit' }}</span>
                                        @if(!empty($sItem['exhibit']['seizure_weight']))
                                            <span>({{ $sItem['exhibit']['seizure_weight'] }} {{ $sItem['exhibit']['seizure_unit'] ?: 'kg' }})</span>
                                        @endif
                                    </div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- STYLISH TAB STRIP -->
                <div class="w-full px-6 pt-4 pb-3 border-b border-slate-200 bg-white flex items-center justify-between">
                    <div class="inline-flex flex-wrap items-center gap-1.5 bg-slate-200/70 p-1 rounded-2xl border border-slate-200">
                        <button type="button" id="editTabBtn1" onclick="switchEditTab(1)" class="edit-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border bg-white text-emerald-600 border-slate-200 shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>1. Case &amp; Suspect Details</span>
                            @if(!$canEditCrimeScene)
                                <span class="text-[9px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md font-mono-code font-bold">Read-Only</span>
                            @endif
                        </button>
                        <button type="button" id="editTabBtn2" onclick="switchEditTab(2)" class="edit-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            <span>2. Seized Exhibits Manifest</span>
                            @if(!$canEditCrimeScene)
                                <span class="text-[9px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md font-mono-code font-bold">Read-Only</span>
                            @endif
                        </button>
                        @if($isLabAnalysis)
                        <button type="button" id="editTabBtn3" onclick="switchEditTab(3)" class="edit-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80">
                            <svg class="w-4 h-4 text-teal-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
                            <span>3. Laboratory Chemical Results</span>
                            @if(!$canEditLab)
                                <span class="text-[9px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md font-mono-code font-bold">Read-Only</span>
                            @endif
                        </button>
                        @endif
                    </div>
                </div>

                <!-- EDIT FORM -->
                <form id="editCaseForm" action="/cases/{{ $case->case_number }}/update" method="POST" class="p-6 sm:p-8 space-y-8">
                    @csrf
                    @if($isRollbackMode)
                        <input type="hidden" name="rollback_id" id="rollbackSubmissionIdInput" value="{{ $rollbackSubmission->id }}">
                    @endif
                    <input type="hidden" name="suspects_data_json" id="suspectsDataJson">
                    <input type="hidden" name="active_suspect_index" id="activeSuspectIndex" value="0">

                    <!-- TAB 1: CASE & SUSPECT DETAILS -->
                    <div id="editTabContent1" class="edit-tab-content space-y-8">
                        @if(!$canEditCrimeScene)
                            <div class="p-4 bg-slate-100 border border-slate-300 text-slate-800 rounded-xl text-xs font-bold flex items-center gap-3 shadow-2xs">
                                <span><strong>Read-Only Mode</strong> â€” Crime Scene Support fields are restricted for your current unit account. You may review all fields below.</span>
                            </div>
                        @endif

                        <!-- SECTION 1: MASTER CASE TITLE & DOCKET CLASSIFICATION -->
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/90 shadow-sm space-y-5 relative z-50">
                            <div class="pb-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-600/30 shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="font-extrabold text-slate-900 text-base">Section 1: Case Title &amp; Classification</h3>
                                        <p class="text-xs text-slate-500">Specify the official legal case title and operational docket classification</p>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <span id="caseTypeBadge" class="px-2.5 py-1 bg-emerald-50 text-emerald-700 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                        {{ count($suspectsList) > 1 ? 'Multiple Suspects Mode' : 'Single Person Mode' }}
                                    </span>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                                <div>
                                    <label class="stylish-label">
                                        <span>Case Name / Legal Title <span class="text-red-600 font-bold">*</span></span>
                                        @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                    </label>
                                    <input type="text" name="title" value="{{ $case->title }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold text-slate-900" placeholder="e.g. Republic Vs Atto & Ors">
                                </div>
                                <div>
                                    <label class="stylish-label">
                                        <span>Operation Type</span>
                                        @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                    </label>
                                    @php
                                        $rawOpType = $case->operation_type 
                                            ?: ($case->operation_code_name 
                                            ?: ($case->operation_code 
                                            ?: ($docketData['operation_type'] ?? '')));
                                        $curOpType = strtolower(trim($rawOpType));
                                        $opTypeDisplay = 'Select Operation Type...';
                                        if (str_contains($curOpType, 'cargo') || str_contains($curOpType, 'parcel')) {
                                            $opTypeDisplay = 'Cargo / Parcel';
                                        } elseif (str_contains($curOpType, 'raid')) {
                                            $opTypeDisplay = 'Raid';
                                        } elseif (str_contains($curOpType, 'warrant') || str_contains($curOpType, 'search')) {
                                            $opTypeDisplay = 'Search Warrant';
                                        } elseif (str_contains($curOpType, 'intel')) {
                                            $opTypeDisplay = 'Intel-led Ops';
                                        } elseif (str_contains($curOpType, 'transfer')) {
                                            $opTypeDisplay = 'Transferred Case';
                                        } elseif (!empty($rawOpType)) {
                                            $opTypeDisplay = $rawOpType;
                                        }
                                    @endphp
                                    <div class="relative z-30">
                                        <button 
                                            type="button" 
                                            id="operationTypeDropdownTrigger" 
                                            onclick="toggleEditOperationTypeDropdown(event)" 
                                            {{ !$canEditCrimeScene ? 'disabled' : '' }} 
                                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 flex items-center justify-between hover:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 transition-all shadow-2xs cursor-pointer disabled:bg-slate-100 disabled:border-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed"
                                        >
                                            <span id="selectedOpTypeLabel" class="{{ (empty($rawOpType) || $opTypeDisplay === 'Select Operation Type...') ? 'font-bold text-slate-400 text-xs' : 'font-extrabold text-slate-900 text-xs' }}">
                                                {{ $opTypeDisplay }}
                                            </span>
                                            <input type="hidden" id="operationTypeSelect" name="operation_type" value="{{ $rawOpType ?: ($opTypeDisplay !== 'Select Operation Type...' ? $opTypeDisplay : '') }}">
                                            <svg id="opTypeChevron" class="w-4 h-4 text-emerald-600 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                        </button>

                                        @if($canEditCrimeScene)
                                            <div id="operationTypeDropdownMenu" class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 p-2 space-y-1">
                                                <button type="button" onclick="selectEditOperationType('', 'Select Operation Type...', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-500 hover:bg-slate-50 rounded-xl flex items-center justify-between transition-all border-b border-slate-100 mb-1 cursor-pointer">
                                                    <div>
                                                        <div class="font-bold text-slate-500 hover:text-slate-800">Select Operation Type...</div>
                                                        <div class="text-[10px] text-slate-400 font-normal">Clear operation classification</div>
                                                    </div>
                                                </button>

                                                <button type="button" onclick="selectEditOperationType('Raid', 'Raid', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-red-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div>
                                                        <div class="font-extrabold text-slate-900 group-hover:text-red-700">Raid</div>
                                                        <div class="text-[10px] text-slate-500 font-normal">Tactical strike &amp; field arrest ops</div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-red-50 text-red-700 text-[10px] font-mono-code font-bold rounded-lg border border-red-200 uppercase">Raid</span>
                                                </button>

                                                <button type="button" onclick="selectEditOperationType('Search Warrant', 'Search Warrant', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-blue-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div>
                                                        <div class="font-extrabold text-slate-900 group-hover:text-blue-700">Search Warrant</div>
                                                        <div class="text-[10px] text-slate-500 font-normal">Court-ordered property search</div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-blue-50 text-blue-700 text-[10px] font-mono-code font-bold rounded-lg border border-blue-200 uppercase">Warrant</span>
                                                </button>

                                                <button type="button" onclick="selectEditOperationType('Intel-led Ops', 'Intel-led Ops', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div>
                                                        <div class="font-extrabold text-slate-900 group-hover:text-emerald-700">Intel-led Ops</div>
                                                        <div class="text-[10px] text-slate-500 font-normal">Intelligence &amp; surveillance operation</div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase">Intel</span>
                                                </button>

                                                <button type="button" onclick="selectEditOperationType('Transferred Case', 'Transferred Case', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-purple-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div>
                                                        <div class="font-extrabold text-slate-900 group-hover:text-purple-700">Transferred Case</div>
                                                        <div class="text-[10px] text-slate-500 font-normal">External agency / police referral</div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-purple-50 text-purple-700 text-[10px] font-mono-code font-bold rounded-lg border border-purple-200 uppercase">Transfer</span>
                                                </button>

                                                <button type="button" onclick="selectEditOperationType('Cargo / Parcel', 'Cargo / Parcel', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div>
                                                        <div class="font-extrabold text-slate-900 group-hover:text-amber-800">Cargo / Parcel</div>
                                                        <div class="text-[10px] text-slate-500 font-normal">Freight, courier &amp; airport cargo seizures</div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase">Cargo</span>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div>
                                    <label class="stylish-label">
                                        <span>Case Priority Level</span>
                                        @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                    </label>
                                    @php
                                        $curPriority = \App\Models\ForensicCase::normalizePriority($case->priority ?? 'HIGH');
                                        if ($curPriority === 'LOW') {
                                            $priorityLabel = 'Low Priority';
                                            $priorityDotClass = 'bg-slate-400';
                                        } else {
                                            $priorityLabel = 'High Priority';
                                            $priorityDotClass = 'bg-red-600';
                                        }
                                    @endphp
                                    <div class="relative z-30">
                                        <button 
                                            type="button" 
                                            id="priorityDropdownTrigger" 
                                            onclick="toggleEditPriorityDropdown(event)" 
                                            {{ !$canEditCrimeScene ? 'disabled' : '' }} 
                                            class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 flex items-center justify-between hover:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 transition-all shadow-2xs cursor-pointer disabled:bg-slate-100 disabled:border-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed"
                                        >
                                            <div class="flex items-center space-x-2">
                                                <span id="selectedPriorityDot" class="w-2.5 h-2.5 rounded-full {{ $priorityDotClass }} shrink-0 shadow-xs"></span>
                                                <span id="selectedPriorityLabel" class="font-extrabold text-slate-900 text-xs">
                                                    {{ $priorityLabel }}
                                                </span>
                                            </div>
                                            <input type="hidden" id="casePrioritySelect" name="priority" value="{{ $curPriority }}">
                                            <svg id="priorityChevron" class="w-4 h-4 text-emerald-600 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                        </button>

                                        @if($canEditCrimeScene)
                                            <div id="priorityDropdownMenu" class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 p-2 space-y-1">
                                                <button type="button" onclick="selectEditPriority('HIGH', 'High Priority', 'bg-red-600', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-red-50 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div class="flex items-center space-x-2">
                                                        <span class="w-2.5 h-2.5 rounded-full bg-red-600 shrink-0"></span>
                                                        <div>
                                                            <div class="font-extrabold text-slate-900 group-hover:text-red-700">High Priority</div>
                                                            <div class="text-[10px] text-slate-500 font-normal">Urgent multi-unit processing &amp; priority review</div>
                                                        </div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-red-100 text-red-700 text-[10px] font-mono-code font-bold rounded-lg border border-red-200 uppercase">HIGH</span>
                                                </button>

                                                <button type="button" onclick="selectEditPriority('LOW', 'Low Priority', 'bg-slate-400', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-slate-100 rounded-xl flex items-center justify-between transition-all group cursor-pointer">
                                                    <div class="flex items-center space-x-2">
                                                        <span class="w-2.5 h-2.5 rounded-full bg-slate-400 shrink-0"></span>
                                                        <div>
                                                            <div class="font-extrabold text-slate-900 group-hover:text-slate-800">Low Priority</div>
                                                            <div class="text-[10px] text-slate-500 font-normal">Standard routine docket</div>
                                                        </div>
                                                    </div>
                                                    <span class="px-2 py-0.5 bg-slate-100 text-slate-600 text-[10px] font-mono-code font-bold rounded-lg border border-slate-200 uppercase">LOW</span>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="relative z-30">
                                    <label class="stylish-label">
                                        <span>Suspect Docket Mode</span>
                                    </label>
                                    <div class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-extrabold text-slate-800 text-xs flex items-center justify-between">
                                        <span>{{ count($suspectsList) > 1 ? 'Multiple Suspects (' . count($suspectsList) . ')' : 'Single Person Mode' }}</span>
                                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-mono-code uppercase">{{ count($suspectsList) > 1 ? 'MULTI' : 'SINGLE' }}</span>
                                    </div>
                                </div>
                                <input type="hidden" name="location" value="{{ $case->location }}">
                                <input type="hidden" name="arresting_officer" value="{{ $case->arresting_officer ?? $case->submitting_officer }}">
                                <input type="hidden" name="submitting_officer" value="{{ $case->arresting_officer ?? $case->submitting_officer }}">
                            </div>
                        </div>

                        <!-- SECTION 2: MUGSHOT (MULTI-ANGLE PHOTO CAPTURE) -->
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/90 shadow-sm space-y-5 relative z-40">
                            <div class="pb-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-600/30 shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="font-extrabold text-slate-900 text-base">Section 2: Mugshot (Multi-Angle Photo Capture)</h3>
                                        <p class="text-xs text-slate-500">Mandatory suspect facial photo uploads for 3 required angles (Excluding back angle per protocol)</p>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 bg-slate-100 text-slate-700 text-[10px] font-mono-code font-bold rounded-lg uppercase tracking-wider">
                                    3 Angles Required
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                                <!-- ANGLE 1: FRONTAL VIEW -->
                                <div class="bg-white p-4 rounded-2xl border border-slate-200 text-center space-y-3 flex flex-col justify-between hover:border-emerald-500 transition-colors shadow-2xs">
                                    <div class="flex items-center justify-between">
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold font-mono-code bg-emerald-600 text-white uppercase">Angle 1</span>
                                        <span class="text-[10px] font-bold text-slate-700 font-mono-code">Front View (0&deg;)</span>
                                        <span id="badge-front" class="text-[9px] font-mono-code font-bold {{ !empty($mugshotFront) ? 'text-emerald-600' : 'text-slate-400' }} uppercase">
                                            {{ !empty($mugshotFront) ? 'Uploaded' : 'Not Uploaded' }}
                                        </span>
                                    </div>
                                    <div 
                                        id="dropzone-front"
                                        onclick="triggerMugshotUpload('front')"
                                        ondragover="handleArrestMugshotDragOver(event, this)"
                                        ondragleave="handleArrestMugshotDragLeave(event, this)"
                                        ondrop="handleArrestMugshotDrop(event, 'front')"
                                        class="h-48 w-full bg-slate-50 hover:bg-emerald-50/60 rounded-2xl border-2 border-dashed border-slate-300 hover:border-emerald-500 flex flex-col items-center justify-center overflow-hidden relative group transition-all duration-200 cursor-pointer shadow-2xs"
                                    >
                                        <img id="preview-front" class="{{ !empty($mugshotFront) ? '' : 'hidden' }} w-full h-full object-contain p-1 transition-all duration-200" src="{{ $mugshotFront }}" alt="Front Mugshot">
                                        <div id="placeholder-front" class="{{ !empty($mugshotFront) ? 'hidden' : 'flex' }} flex-col items-center justify-center p-3 text-slate-400 space-y-2 pointer-events-none">
                                            <span class="text-xs font-bold text-slate-700">Click or Drag &amp; Drop Photo</span>
                                            <span class="text-[9px] font-mono-code text-slate-400">Full Face Direct View (0&deg;)</span>
                                        </div>
                                        <div id="actions-front" class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs opacity-0 group-hover:opacity-100 flex items-center justify-center space-x-2 transition-opacity duration-200 {{ !empty($mugshotFront) ? 'flex' : 'hidden' }}" onclick="event.stopPropagation()">
                                            <button type="button" onclick="openArrestMugshotModal(document.getElementById('preview-front').src, 'Front View (0&deg;) Mugshot')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-extrabold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>View Full</span>
                                            </button>
                                            <button type="button" onclick="clearArrestMugshotPhoto('front')" class="px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white text-[10px] font-bold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>Clear</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="space-y-1.5 pt-1">
                                        <input type="file" id="file-front" accept="image/*" class="hidden" onchange="previewMugshot(event, 'front')">
                                        <button type="button" onclick="triggerMugshotUpload('front')" {{ !$canEditCrimeScene ? 'disabled' : '' }} class="w-full py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-extrabold rounded-xl border border-emerald-200 transition-colors flex items-center justify-center space-x-1 cursor-pointer">
                                            <span>Choose Front Photo</span>
                                        </button>
                                        <input type="hidden" name="mugshot_front" id="hidden-front" value="{{ $mugshotFront }}">
                                    </div>
                                </div>

                                <!-- ANGLE 2: LEFT PROFILE -->
                                <div class="bg-white p-4 rounded-2xl border border-slate-200 text-center space-y-3 flex flex-col justify-between hover:border-emerald-500 transition-colors shadow-2xs">
                                    <div class="flex items-center justify-between">
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold font-mono-code bg-slate-800 text-white uppercase">Angle 2</span>
                                        <span class="text-[10px] font-bold text-slate-700 font-mono-code">Left Profile (90&deg;)</span>
                                        <span id="badge-left-profile" class="text-[9px] font-mono-code font-bold {{ !empty($mugshotLeft) ? 'text-emerald-600' : 'text-slate-400' }} uppercase">
                                            {{ !empty($mugshotLeft) ? 'Uploaded' : 'Not Uploaded' }}
                                        </span>
                                    </div>
                                    <div 
                                        id="dropzone-left-profile"
                                        onclick="triggerMugshotUpload('left-profile')"
                                        ondragover="handleArrestMugshotDragOver(event, this)"
                                        ondragleave="handleArrestMugshotDragLeave(event, this)"
                                        ondrop="handleArrestMugshotDrop(event, 'left-profile')"
                                        class="h-48 w-full bg-slate-50 hover:bg-emerald-50/60 rounded-2xl border-2 border-dashed border-slate-300 hover:border-emerald-500 flex flex-col items-center justify-center overflow-hidden relative group transition-all duration-200 cursor-pointer shadow-2xs"
                                    >
                                        <img id="preview-left-profile" class="{{ !empty($mugshotLeft) ? '' : 'hidden' }} w-full h-full object-contain p-1 transition-all duration-200" src="{{ $mugshotLeft }}" alt="Left Profile Mugshot">
                                        <div id="placeholder-left-profile" class="{{ !empty($mugshotLeft) ? 'hidden' : 'flex' }} flex-col items-center justify-center p-3 text-slate-400 space-y-2 pointer-events-none">
                                            <span class="text-xs font-bold text-slate-700">Click or Drag &amp; Drop Photo</span>
                                            <span class="text-[9px] font-mono-code text-slate-400">90&deg; Full Left Side Profile</span>
                                        </div>
                                        <div id="actions-left-profile" class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs opacity-0 group-hover:opacity-100 flex items-center justify-center space-x-2 transition-opacity duration-200 {{ !empty($mugshotLeft) ? 'flex' : 'hidden' }}" onclick="event.stopPropagation()">
                                            <button type="button" onclick="openArrestMugshotModal(document.getElementById('preview-left-profile').src, 'Left Profile (90&deg;) Mugshot')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-extrabold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>View Full</span>
                                            </button>
                                            <button type="button" onclick="clearArrestMugshotPhoto('left-profile')" class="px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white text-[10px] font-bold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>Clear</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="space-y-1.5 pt-1">
                                        <input type="file" id="file-left-profile" accept="image/*" class="hidden" onchange="previewMugshot(event, 'left-profile')">
                                        <button type="button" onclick="triggerMugshotUpload('left-profile')" {{ !$canEditCrimeScene ? 'disabled' : '' }} class="w-full py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-extrabold rounded-xl border border-emerald-200 transition-colors flex items-center justify-center space-x-1 cursor-pointer">
                                            <span>Choose Left Profile</span>
                                        </button>
                                        <input type="hidden" name="mugshot_left" id="hidden-left-profile" value="{{ $mugshotLeft }}">
                                    </div>
                                </div>

                                <!-- ANGLE 3: RIGHT PROFILE -->
                                <div class="bg-white p-4 rounded-2xl border border-slate-200 text-center space-y-3 flex flex-col justify-between hover:border-emerald-500 transition-colors shadow-2xs">
                                    <div class="flex items-center justify-between">
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold font-mono-code bg-slate-800 text-white uppercase">Angle 3</span>
                                        <span class="text-[10px] font-bold text-slate-700 font-mono-code">Right Profile (90&deg;)</span>
                                        <span id="badge-right-profile" class="text-[9px] font-mono-code font-bold {{ !empty($mugshotRight) ? 'text-emerald-600' : 'text-slate-400' }} uppercase">
                                            {{ !empty($mugshotRight) ? 'Uploaded' : 'Not Uploaded' }}
                                        </span>
                                    </div>
                                    <div 
                                        id="dropzone-right-profile"
                                        onclick="triggerMugshotUpload('right-profile')"
                                        ondragover="handleArrestMugshotDragOver(event, this)"
                                        ondragleave="handleArrestMugshotDragLeave(event, this)"
                                        ondrop="handleArrestMugshotDrop(event, 'right-profile')"
                                        class="h-48 w-full bg-slate-50 hover:bg-emerald-50/60 rounded-2xl border-2 border-dashed border-slate-300 hover:border-emerald-500 flex flex-col items-center justify-center overflow-hidden relative group transition-all duration-200 cursor-pointer shadow-2xs"
                                    >
                                        <img id="preview-right-profile" class="{{ !empty($mugshotRight) ? '' : 'hidden' }} w-full h-full object-contain p-1 transition-all duration-200" src="{{ $mugshotRight }}" alt="Right Profile Mugshot">
                                        <div id="placeholder-right-profile" class="{{ !empty($mugshotRight) ? 'hidden' : 'flex' }} flex-col items-center justify-center p-3 text-slate-400 space-y-2 pointer-events-none">
                                            <span class="text-xs font-bold text-slate-700">Click or Drag &amp; Drop Photo</span>
                                            <span class="text-[9px] font-mono-code text-slate-400">90&deg; Full Right Side Profile</span>
                                        </div>
                                        <div id="actions-right-profile" class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs opacity-0 group-hover:opacity-100 flex items-center justify-center space-x-2 transition-opacity duration-200 {{ !empty($mugshotRight) ? 'flex' : 'hidden' }}" onclick="event.stopPropagation()">
                                            <button type="button" onclick="openArrestMugshotModal(document.getElementById('preview-right-profile').src, 'Right Profile (90&deg;) Mugshot')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-extrabold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>View Full</span>
                                            </button>
                                            <button type="button" onclick="clearArrestMugshotPhoto('right-profile')" class="px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white text-[10px] font-bold rounded-xl transition-all shadow-md flex items-center space-x-1 cursor-pointer border-none">
                                                <span>Clear</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="space-y-1.5 pt-1">
                                        <input type="file" id="file-right-profile" accept="image/*" class="hidden" onchange="previewMugshot(event, 'right-profile')">
                                        <button type="button" onclick="triggerMugshotUpload('right-profile')" {{ !$canEditCrimeScene ? 'disabled' : '' }} class="w-full py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-extrabold rounded-xl border border-emerald-200 transition-colors flex items-center justify-center space-x-1 cursor-pointer">
                                            <span>Choose Right Profile</span>
                                        </button>
                                        <input type="hidden" name="mugshot_right" id="hidden-right-profile" value="{{ $mugshotRight }}">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: SUSPECT PERSONAL DETAILS & BOOKING DOCKET -->
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/90 shadow-sm space-y-6 relative z-30">
                            <div class="pb-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-600/30 shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="font-extrabold text-slate-900 text-base">Section 3: Suspect Personal Details</h3>
                                        <p class="text-xs text-slate-500">Enter suspect legal identity, origin, residential address, marital records, and custody cell allocation</p>
                                    </div>
                                </div>
                                <span class="text-xs font-mono-code font-bold text-slate-400">NACOC DOCKET FORM #AR-2026</span>
                            </div>

                            <!-- SUB-SECTION 3A: LEGAL IDENTITY -->
                            <div class="space-y-4">
                                <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-1 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                    <span>3A. Legal Identity &amp; Physical Specifications</span>
                                </div>

                                <!-- ROW 1: PRIMARY IDENTITY & NAME (3 COLS) -->
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 relative z-10">
                                    <div>
                                        <label class="stylish-label flex items-center justify-between">
                                            <span>Raid Incident Reference</span>
                                            <span class="text-[9px] font-mono-code text-slate-600 bg-slate-200 px-2 py-0.5 rounded font-bold">READONLY</span>
                                        </label>
                                        <input type="text" value="{{ $case->raid_reference ?: $case->case_number }}" readonly class="stylish-input font-mono-code font-bold text-slate-700 bg-slate-100 cursor-not-allowed select-none">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Suspect Full Legal Name <span class="text-red-600 font-bold">*</span></span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_suspect_name" name="suspect_name" value="{{ $suspectObj['suspect_name'] ?? $case->suspect_name }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold text-slate-900" placeholder="e.g. Kwame Mensah">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Alias / Street Name</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_suspect_alias" name="suspect_alias" value="{{ $suspectObj['suspect_alias'] ?? $case->suspect_alias }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input" placeholder="e.g. Cobra / Jaguar">
                                    </div>
                                </div>

                                <!-- ROW 2: IDENTIFICATION, DEMOGRAPHICS & BIOMETRICS (3 COLS) -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-5 relative z-40">
                                    <div>
                                        <label class="stylish-label">
                                            <span>Ghana Card #</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_ghana_card" name="ghana_card" value="{{ $suspectObj['ghana_card'] ?? $case->ghana_card }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-mono-code font-bold" placeholder="GHA-8840291-3">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Gender <span class="text-red-600 font-bold">*</span></span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                        </label>
                                        @php
                                            $curGender = strtolower(trim($suspectObj['gender'] ?? ($case->gender ?? 'Male')));
                                            $genderVal = 'Male';
                                            $genderLabel = 'Male';
                                            $genderBadgeClass = 'bg-emerald-100 text-emerald-700';

                                            if ($curGender === 'female' || str_contains($curGender, 'female')) {
                                                $genderVal = 'Female';
                                                $genderLabel = 'Female';
                                                $genderBadgeClass = 'bg-rose-100 text-rose-700';
                                            } elseif (str_contains($curGender, 'other') || str_contains($curGender, 'binary')) {
                                                $genderVal = 'Other';
                                                $genderLabel = 'Other / Non-Binary';
                                                $genderBadgeClass = 'bg-purple-100 text-purple-700';
                                            } elseif ($curGender === 'unspecified') {
                                                $genderVal = 'N/A';
                                                $genderLabel = 'N/A';
                                                $genderBadgeClass = 'bg-slate-100 text-slate-600';
                                            } elseif (empty($curGender)) {
                                                $genderVal = '';
                                                $genderLabel = 'Select Gender...';
                                                $genderBadgeClass = 'bg-slate-100 text-slate-600';
                                            }
                                        @endphp
                                        <div class="relative z-30">
                                            <button 
                                                type="button" 
                                                id="genderDropdownTrigger" 
                                                onclick="toggleEditGenderDropdown(event)" 
                                                {{ !$canEditCrimeScene ? 'disabled' : '' }} 
                                                class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 flex items-center justify-between hover:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 transition-all shadow-2xs cursor-pointer disabled:bg-slate-100 disabled:border-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed"
                                            >
                                                <div class="flex items-center space-x-2">
                                                    <span id="selectedGenderLabel" class="{{ empty($genderVal) ? 'font-bold text-slate-400 text-xs' : 'font-extrabold text-slate-900 text-xs' }}">
                                                        {{ $genderLabel }}
                                                    </span>
                                                </div>
                                                <input type="hidden" id="genderSelect" name="gender" value="{{ $genderVal }}">
                                            </button>

                                            @if($canEditCrimeScene)
                                                <div id="genderDropdownMenu" class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 p-2 space-y-1">
                                                    <button type="button" onclick="selectEditGender('', 'Select Gender...', '', 'bg-slate-100 text-slate-600', event)" class="w-full text-left p-2 text-xs font-bold text-slate-500 hover:bg-slate-50 rounded-xl flex items-center space-x-2 transition-all border-b border-slate-100 mb-1 cursor-pointer">
                                                        <span>Select Gender...</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditGender('Male', 'Male', '', 'bg-emerald-100 text-emerald-700', event)" class="w-full text-left p-2 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center space-x-2 transition-colors cursor-pointer">
                                                        <span>Male</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditGender('Female', 'Female', '', 'bg-rose-100 text-rose-700', event)" class="w-full text-left p-2 text-xs font-bold text-slate-800 hover:bg-rose-50 rounded-xl flex items-center space-x-2 transition-colors cursor-pointer">
                                                        <span>Female</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditGender('Other', 'Other / Non-Binary', '', 'bg-purple-100 text-purple-700', event)" class="w-full text-left p-2 text-xs font-bold text-slate-800 hover:bg-purple-50 rounded-xl flex items-center space-x-2 transition-colors cursor-pointer">
                                                        <span>Other / Non-Binary</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditGender('N/A', 'N/A', '', 'bg-slate-100 text-slate-600', event)" class="w-full text-left p-2 text-xs font-bold text-slate-800 hover:bg-slate-100 rounded-xl flex items-center space-x-2 transition-colors cursor-pointer">
                                                        <span>N/A</span>
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Date of Birth</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="date" id="newArrestedDOB" name="dob" value="{{ $suspectDob }}" onchange="calculateAgeFromDOB()" oninput="calculateAgeFromDOB()" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-mono-code">
                                    </div>
                                    <div>
                                        <label class="stylish-label flex items-center justify-between">
                                            <span>Age (Years)</span>
                                            <span class="text-[9px] font-mono-code text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded font-bold uppercase">Read-Only (Auto-Calc)</span>
                                        </label>
                                        <input type="number" id="newArrestedAge" name="age" value="{{ $suspectAge }}" readonly class="stylish-input font-bold text-slate-800 bg-slate-100/90 cursor-not-allowed select-none" placeholder="Auto-calculated age...">
                                    </div>
                                    <div>
                                        <label class="stylish-label flex items-center justify-between">
                                            <span>Height (cm / ft-in)</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                        </label>
                                        <div class="relative flex items-center bg-white border border-slate-300 rounded-xl shadow-2xs focus-within:border-emerald-600 focus-within:ring-2 focus-within:ring-emerald-600/20 transition-all overflow-hidden">
                                            <div class="px-3 py-2.5 bg-slate-100/80 border-r border-slate-200 text-slate-600 font-mono-code font-extrabold text-[10px] uppercase tracking-wider flex items-center gap-1 shrink-0">
                                                <span>HT</span>
                                            </div>
                                            <input type="text" id="input_height" name="height" value="{{ $suspectHeight }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="w-full px-3 py-2.5 font-mono-code font-black text-slate-900 text-xs focus:outline-none bg-transparent" placeholder="e.g. 175 or 5'11&quot;">
                                            <div class="pr-1 shrink-0 border-l border-slate-200 bg-slate-50/50">
                                                <select id="input_height_unit" name="height_unit" {{ !$canEditCrimeScene ? 'disabled' : '' }} class="px-2.5 py-2 font-mono-code font-black text-[11px] text-emerald-900 bg-transparent focus:outline-none cursor-pointer uppercase border-none">
                                                    <option value="CM" {{ (empty($suspectHeightUnit) || strtoupper($suspectHeightUnit) === 'CM') ? 'selected' : '' }}>CM</option>
                                                    <option value="FT" {{ strtoupper($suspectHeightUnit) === 'FT' ? 'selected' : '' }}>FT</option>
                                                    <option value="IN" {{ strtoupper($suspectHeightUnit) === 'IN' ? 'selected' : '' }}>IN</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Eye Color</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_eye_color" name="eye_color" value="{{ $suspectEyeColor }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input" placeholder="e.g. Brown / Black / Blue">
                                    </div>
                                </div>

                                <!-- ROW 3: ORIGIN & RESIDENTIAL ADDRESS (3 COLS) -->
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 relative z-30">
                                    <div>
                                        <label class="stylish-label">
                                            <span>Nationality <span class="text-red-600 font-bold">*</span></span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_nationality" name="nationality" value="{{ $suspectNationality }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold text-slate-900" placeholder="e.g. Ghanaian">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Hometown / Place of Birth</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_place_of_birth" name="place_of_birth" value="{{ $suspectPob }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input" placeholder="e.g. Kumasi, Ashanti Region">
                                        <input type="hidden" id="input_hometown" name="hometown" value="{{ $suspectHometown ?? ($suspectObj['hometown'] ?? ($case->hometown ?? '')) }}">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Residential Address / GPS</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_address" name="address" value="{{ $suspectObj['address'] ?? $case->address }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input" placeholder="e.g. H/No 14 East Legon, Accra (GA-142-8809)">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Contact Phone Number(s)</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_phone" name="phone" value="{{ $suspectObj['phone'] ?? $case->phone }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-mono-code" placeholder="+233 24 000 0000">
                                    </div>
                                </div>
                            </div>

                            <!-- SUB-SECTION 3B: MARITAL & DEPENDENTS -->
                            <div class="space-y-4 pt-4 border-t border-slate-100">
                                <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-1 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                    <span>3B. Marital Record, Spouse / Partner Details &amp; Dependents</span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 relative z-30">
                                    <div>
                                        <label class="stylish-label">
                                            <span>Marital Status</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                        </label>
                                        @php
                                            $curMar = strtolower(trim($suspectMarital));
                                            $maritalVal = 'Single';
                                            $maritalCode = 'SGL';
                                            $maritalLabel = 'Single';
                                            $maritalBadgeClass = 'bg-emerald-100 text-emerald-700';

                                            if (str_contains($curMar, 'married')) {
                                                $maritalVal = 'Married';
                                                $maritalCode = 'MRD';
                                                $maritalLabel = 'Married';
                                                $maritalBadgeClass = 'bg-blue-100 text-blue-700';
                                            } elseif (str_contains($curMar, 'dating') || str_contains($curMar, 'relationship')) {
                                                $maritalVal = 'Dating / In Relationship';
                                                $maritalCode = 'DAT';
                                                $maritalLabel = 'Dating / In Relationship';
                                                $maritalBadgeClass = 'bg-purple-100 text-purple-700';
                                            } elseif (str_contains($curMar, 'divorced')) {
                                                $maritalVal = 'Divorced';
                                                $maritalCode = 'DIV';
                                                $maritalLabel = 'Divorced';
                                                $maritalBadgeClass = 'bg-amber-100 text-amber-700';
                                            } elseif (str_contains($curMar, 'widowed')) {
                                                $maritalVal = 'Widowed';
                                                $maritalCode = 'WID';
                                                $maritalLabel = 'Widowed';
                                                $maritalBadgeClass = 'bg-slate-200 text-slate-700';
                                            } elseif (empty($curMar)) {
                                                $maritalVal = '';
                                                $maritalCode = 'MS';
                                                $maritalLabel = 'Select Status...';
                                                $maritalBadgeClass = 'bg-slate-100 text-slate-600';
                                            }
                                        @endphp
                                        <div class="relative z-30">
                                            <button 
                                                type="button" 
                                                id="maritalDropdownTrigger" 
                                                onclick="toggleEditMaritalDropdown(event)" 
                                                {{ !$canEditCrimeScene ? 'disabled' : '' }} 
                                                class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-bold text-slate-900 flex items-center justify-between hover:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 transition-all shadow-2xs cursor-pointer disabled:bg-slate-100 disabled:border-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed"
                                            >
                                                <div class="flex items-center space-x-2">
                                                    <span id="selectedMaritalCode" class="w-6 h-5 rounded-md {{ $maritalBadgeClass }} flex items-center justify-center text-[9px] font-mono-code font-extrabold shrink-0">
                                                        {{ $maritalCode }}
                                                    </span>
                                                    <span id="selectedMaritalLabel" class="{{ empty($maritalVal) ? 'font-bold text-slate-400 text-xs' : 'font-extrabold text-slate-900 text-xs' }}">
                                                        {{ $maritalLabel }}
                                                    </span>
                                                </div>
                                                <input type="hidden" id="maritalSelect" name="marital_status" value="{{ $maritalVal }}">
                                            </button>

                                            @if($canEditCrimeScene)
                                                <div id="maritalDropdownMenu" class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 p-2 space-y-1">
                                                    <button type="button" onclick="selectEditMarital('', 'Select Status...', 'MS', 'bg-slate-100 text-slate-600', event)" class="w-full text-left p-2 text-xs font-bold text-slate-500 hover:bg-slate-50 rounded-xl flex items-center space-x-2 transition-all border-b border-slate-100 mb-1 cursor-pointer">
                                                        <span class="w-6 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center text-[9px] font-mono-code font-bold">MS</span>
                                                        <span>Select Status...</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditMarital('Single', 'Single', 'SGL', 'bg-emerald-100 text-emerald-700', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-emerald-50 rounded-xl flex items-center justify-between transition-colors cursor-pointer">
                                                        <div class="flex items-center space-x-2">
                                                            <span class="w-6 h-5 rounded-md bg-emerald-100 text-emerald-700 flex items-center justify-center text-[9px] font-mono-code font-bold">SGL</span>
                                                            <span class="font-extrabold text-slate-900">Single</span>
                                                        </div>
                                                        <span class="text-[10px] font-mono-code text-slate-400 font-bold">SGL</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditMarital('Married', 'Married', 'MRD', 'bg-blue-100 text-blue-700', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-blue-50 rounded-xl flex items-center justify-between transition-colors cursor-pointer">
                                                        <div class="flex items-center space-x-2">
                                                            <span class="w-6 h-5 rounded-md bg-blue-100 text-blue-700 flex items-center justify-center text-[9px] font-mono-code font-bold">MRD</span>
                                                            <span class="font-extrabold text-slate-900">Married</span>
                                                        </div>
                                                        <span class="text-[10px] font-mono-code text-slate-400 font-bold">MRD</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditMarital('Dating / In Relationship', 'Dating / In Relationship', 'DAT', 'bg-purple-100 text-purple-700', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-purple-50 rounded-xl flex items-center justify-between transition-colors cursor-pointer">
                                                        <div class="flex items-center space-x-2">
                                                            <span class="w-6 h-5 rounded-md bg-purple-100 text-purple-700 flex items-center justify-center text-[9px] font-mono-code font-bold">DAT</span>
                                                            <span class="font-extrabold text-slate-900">Dating / In Relationship</span>
                                                        </div>
                                                        <span class="text-[10px] font-mono-code text-slate-400 font-bold">DAT</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditMarital('Divorced', 'Divorced', 'DIV', 'bg-amber-100 text-amber-700', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-amber-50 rounded-xl flex items-center justify-between transition-colors cursor-pointer">
                                                        <div class="flex items-center space-x-2">
                                                            <span class="w-6 h-5 rounded-md bg-amber-100 text-amber-700 flex items-center justify-center text-[9px] font-mono-code font-bold">DIV</span>
                                                            <span class="font-extrabold text-slate-900">Divorced</span>
                                                        </div>
                                                        <span class="text-[10px] font-mono-code text-slate-400 font-bold">DIV</span>
                                                    </button>
                                                    <button type="button" onclick="selectEditMarital('Widowed', 'Widowed', 'WID', 'bg-slate-200 text-slate-700', event)" class="w-full text-left p-2.5 text-xs font-bold text-slate-800 hover:bg-slate-100 rounded-xl flex items-center justify-between transition-colors cursor-pointer">
                                                        <div class="flex items-center space-x-2">
                                                            <span class="w-6 h-5 rounded-md bg-slate-200 text-slate-700 flex items-center justify-center text-[9px] font-mono-code font-bold">WID</span>
                                                            <span class="font-extrabold text-slate-900">Widowed</span>
                                                        </div>
                                                        <span class="text-[10px] font-mono-code text-slate-400 font-bold">WID</span>
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Number of Children / Dependents</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="number" id="input_children_count" name="children_count" value="{{ $suspectChildren }}" min="0" max="20" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold" placeholder="e.g. 2">
                                    </div>
                                    <!-- DYNAMIC CONDITIONAL SPOUSE / PARTNER RECORD CARD -->
                                    <div id="relationshipDetailsBox" class="{{ (str_contains(strtolower($suspectMarital), 'married') || str_contains(strtolower($suspectMarital), 'dating') || str_contains(strtolower($suspectMarital), 'relationship')) ? '' : 'hidden' }} md:col-span-2 p-5 bg-emerald-50/50 rounded-2xl border border-slate-200/90 space-y-4">
                                        <div class="flex items-center space-x-2.5">
                                            <div class="w-7 h-7 rounded-lg bg-white text-emerald-600 border border-slate-200/90 flex items-center justify-center text-xs font-bold shadow-sm shadow-slate-200/50">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                            </div>
                                            <div>
                                                <h4 id="relationshipTitle" class="font-extrabold text-slate-900 text-xs uppercase tracking-wider">
                                                    {{ str_contains(strtolower($suspectMarital), 'dating') ? 'Dating / Relationship Partner Details' : 'Spouse Information (Marriage Record)' }}
                                                </h4>
                                                <p id="relationshipSubtitle" class="text-[11px] text-slate-500 font-medium">
                                                    Mandatory record for suspect legal spouse / partner identity, contact phone, and occupation
                                                </p>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                            <div>
                                                <label class="stylish-label">
                                                    <span>Spouse / Partner Full Legal Name</span>
                                                    @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                                </label>
                                                <input type="text" id="input_spouse_name" name="spouse_name" value="{{ $suspectSpouseName }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold" placeholder="e.g. Abena Mensah">
                                            </div>
                                            <div>
                                                <label class="stylish-label">
                                                    <span>Spouse / Partner Contact Phone</span>
                                                    @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                                </label>
                                                <input type="text" id="input_spouse_phone" name="spouse_phone" value="{{ $suspectSpousePhone }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold font-mono-code" placeholder="e.g. +233 20 884 0129">
                                            </div>
                                            <div>
                                                <label class="stylish-label">
                                                    <span>Spouse / Partner Occupation &amp; Info</span>
                                                    @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                                </label>
                                                <input type="text" id="input_spouse_info" name="spouse_info" value="{{ $suspectSpouseInfo }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold" placeholder="e.g. Trader, Tema Sector 1">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- SUB-SECTION 3C: OFFENCE CHARGES & CUSTODY HOLDING FACILITY -->
                            <div class="space-y-4 pt-4 border-t border-slate-100">
                                <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-1 flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                    <span>3C. Offence Charges &amp; Custody Holding Facility</span>
                                </div>

                                <div>
                                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                        <span>PLACE OF ARREST <span class="text-red-600 font-bold">*</span></span>
                                        @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700 font-mono-code font-bold">READ-ONLY</span>@endif
                                    </label>
                                    <div class="flex flex-col lg:flex-row items-stretch lg:items-center gap-3">
                                        <div class="relative flex items-center group flex-1 min-w-0">
                                            <span class="absolute left-3.5 text-slate-400 group-focus-within:text-black transition-colors pointer-events-none">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            </span>
                                            <input type="text" id="input_raid_location" name="raid_location" value="{{ $suspectObj['raid_location'] ?? $case->raid_location }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} placeholder="e.g. East Legon Sector 4, Accra" class="w-full min-w-0 pl-10 pr-3.5 py-3 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs placeholder:text-slate-400">
                                        </div>

                                        @if($canEditCrimeScene)
                                            @include('partials.incident_location_picker')
                                        @endif
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="stylish-label">
                                            <span>Date of Arrest</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="date" id="input_arrest_date" name="arrest_date" value="{{ $suspectObj['arrest_date'] ?? ($case->arrest_date ? (is_string($case->arrest_date) ? substr($case->arrest_date, 0, 10) : $case->arrest_date->format('Y-m-d')) : '') }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-mono-code">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Time of Arrest</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="time" id="input_arrest_time" name="arrest_time" value="{{ $suspectObj['arrest_time'] ?? $case->arrest_time }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-mono-code">
                                    </div>
                                    <div>
                                        <label class="stylish-label">
                                            <span>Holding Facility / Custody Cell</span>
                                            @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                        </label>
                                        <input type="text" id="input_holding_facility" name="holding_facility" value="{{ $suspectObj['holding_facility'] ?? $case->holding_facility }}" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input font-bold" placeholder="e.g. NACOC High-Security Holding Cell Sector B">
                                    </div>
                                </div>

                                <div>
                                    <label class="stylish-label">
                                        <span>Offense Narrative &amp; Allegations</span>
                                        @if(!$canEditCrimeScene)<span class="text-[9px] text-amber-700">READ-ONLY</span>@endif
                                    </label>
                                    <textarea id="input_offense_description" name="offense_description" rows="3" {{ !$canEditCrimeScene ? 'readonly' : '' }} class="stylish-input leading-relaxed" placeholder="Enter detailed field offense report and arrest narrative...">{{ $suspectObj['offense_description'] ?? $case->offense_description }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: SEIZED COMMODITIES & CONTRABAND MANIFEST -->
                    <div id="editTabContent2" class="edit-tab-content space-y-6 hidden">
                        @if(!$canEditCrimeScene)
                            <div class="p-4 bg-slate-100 border border-slate-300 text-slate-800 rounded-xl text-xs font-bold flex items-center gap-3 shadow-2xs">
                                <span><strong>Read-Only Mode</strong> â€” Seized exhibit specifications are restricted for your current unit account.</span>
                            </div>
                        @endif

                        @include('partials.edit_seized_item_manifest')
                    </div>

                    @if($isLabAnalysis)
                    <!-- TAB 3: LABORATORY CHEMICAL RESULTS -->
                    <div id="editTabContent3" class="edit-tab-content space-y-6 hidden">
                        @if(!$canEditLab)
                            <div class="p-4 bg-slate-100 border border-slate-300 text-slate-800 rounded-xl text-xs font-bold flex items-center gap-3 shadow-2xs">
                                <span><strong>Read-Only Mode</strong> â€” Laboratory examination findings are restricted for Crime Scene Support officers.</span>
                            </div>
                        @endif

                        <!-- LIVE LAB DOSSIER HERO BANNER -->
                        <div class="relative overflow-hidden rounded-2xl bg-white p-5 text-slate-900 border border-slate-200/90 shadow-md shadow-slate-200/60">
                            <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
                                <!-- Left Section Info -->
                                <div class="flex items-start gap-3.5">
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-xs font-black font-mono-code uppercase tracking-widest text-teal-700">LABORATORY CHEMICAL EXAMINATION DOSSIER</span>
                                            <span id="tab3_live_suspect_role" class="px-2.5 py-0.5 rounded text-[10px] font-mono-code font-extrabold bg-teal-50 text-teal-800 border border-teal-200 uppercase">
                                                PRIMARY SUSPECT
                                            </span>
                                        </div>
                                        <div class="text-sm font-extrabold text-slate-900 flex items-center gap-1.5 mt-0.5">
                                            <span>Linked Suspect:</span>
                                            <span id="tab3_live_suspect_name" class="text-teal-700 underline decoration-teal-500/40 underline-offset-4">
                                                {{ $suspectObj['suspect_name'] ?? 'PRIMARY SUSPECT' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Right Dynamic Data Badges -->
                                <div class="flex items-center gap-2.5 flex-wrap sm:flex-nowrap shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-slate-200">
                                    <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-center min-w-[130px]">
                                        <span class="text-[9px] font-mono-code font-bold text-slate-500 uppercase tracking-wider">Lab Docket No.</span>
                                        <span id="tab3_live_lab_no" class="text-xs font-black text-teal-700 font-mono-code truncate max-w-[150px]">
                                            {{ $case->laboratory_number ?: 'Pending Assignment' }}
                                        </span>
                                    </div>

                                    <div class="px-3 py-2 rounded-xl bg-slate-800/80 border border-slate-700/80 flex flex-col justify-center min-w-[120px]">
                                        <span class="text-[9px] font-mono-code font-bold text-slate-400 uppercase tracking-wider">Confirmatory Status</span>
                                        <span id="tab3_live_conf_status" class="text-xs font-black text-emerald-400 font-mono-code">
                                            {{ strtoupper($case->confirmatory_test_result) === 'NO' ? 'UNCONFIRMED' : 'CONFIRMED POSITIVE' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 5: FORENSIC EXAMINATION & LABORATORY ANALYSIS (MATCHING LAB CREATE DESIGN) -->
                        <div id="labAnalysisExclusiveSections" class="bg-white p-6 rounded-2xl border border-emerald-200/90 shadow-sm space-y-6 relative z-20">
                            <!-- SECTION 5 MAIN CONTAINER HEADER -->
                            <div class="pb-3 border-b border-emerald-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-600/30 shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 class="font-extrabold text-slate-900 text-base">Section 5: Forensic Examination &amp; Laboratory Analysis</h3>
                                        <p class="text-xs text-emerald-700 font-semibold">Laboratory Analysis Directorate â€” Forensic Examination, Screening &amp; Confirmatory Testing Log</p>
                                    </div>
                                </div>
                                <div class="flex items-center flex-wrap gap-2 shrink-0">
                                    <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                        LAB ANALYSIS EXCLUSIVE
                                    </span>
                                </div>
                            </div>

                            @php
                                $labExamData = is_array($docketData['lab_examination'] ?? null) ? $docketData['lab_examination'] : [];
                                $editLabExamRef = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exam_reference))
                                    ? $dbPrimaryLabRecord->exam_reference
                                    : ($labExamData['lab_exam_reference'] ?? ($labExamData['exam_reference'] ?? ($case->case_number ? 'EXM-' . $case->case_number : '')));
                                $editLabExhibitNo = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exhibit_number))
                                    ? $dbPrimaryLabRecord->exhibit_number
                                    : ($labExamData['lab_exhibit_number'] ?? ($labExamData['exhibit_number'] ?? ($docketData['seizures'][0]['lab_exhibit_no'] ?? ($docketData['seizures'][0]['exhibit_number'] ?? ''))));
                                $editLabExhibitDesc = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->exhibit_description))
                                    ? $dbPrimaryLabRecord->exhibit_description
                                    : ($labExamData['lab_exhibit_description'] ?? ($labExamData['exhibit_description'] ?? ($case->sample_weight_description ?: ($case->seizure_name_drug ?: ($case->seizure_name ?? '')))));
                                $editLabAnalyst = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->analyst))
                                    ? $dbPrimaryLabRecord->analyst
                                    : ($labExamData['lab_analyst'] ?? ($labExamData['analyst'] ?? (auth()->user()->fullname ?? '')));
                                $rawDateRec = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_received)) ? $dbPrimaryLabRecord->date_received : ($labExamData['lab_date_received'] ?? ($labExamData['date_received'] ?? ''));
                                $rawDateStart = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_started)) ? $dbPrimaryLabRecord->date_started : ($labExamData['lab_date_started'] ?? ($labExamData['date_started'] ?? ''));
                                $rawDateComp = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->date_completed)) ? $dbPrimaryLabRecord->date_completed : ($labExamData['lab_date_completed'] ?? ($labExamData['date_completed'] ?? ''));
                                $editLabDateReceived = !empty($rawDateRec) ? date('Y-m-d', strtotime($rawDateRec)) : '';
                                $editLabDateStarted = !empty($rawDateStart) ? date('Y-m-d', strtotime($rawDateStart)) : '';
                                $editLabDateCompleted = !empty($rawDateComp) ? date('Y-m-d', strtotime($rawDateComp)) : '';
                                $editPurposeOfExam = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->purpose_of_examination))
                                    ? $dbPrimaryLabRecord->purpose_of_examination
                                    : ($labExamData['purpose_of_examination'] ?? '');
                                $editPrelimProcedure = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->preliminary_exam_procedure))
                                    ? $dbPrimaryLabRecord->preliminary_exam_procedure
                                    : ($labExamData['preliminary_exam_procedure'] ?? '');
                                $editDispositionOfExhibit = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->disposition_of_exhibit))
                                    ? $dbPrimaryLabRecord->disposition_of_exhibit
                                    : ($labExamData['disposition_of_exhibit'] ?? '');
                                $rawScreeningMethods = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->screening_method))
                                    ? $dbPrimaryLabRecord->screening_method
                                    : ($labExamData['screening_method'] ?? []);
                                if (is_string($rawScreeningMethods)) {
                                    $decodedSm = json_decode($rawScreeningMethods, true);
                                    $editScreeningMethods = is_array($decodedSm) ? $decodedSm : array_values(array_filter(array_map('trim', explode(',', $rawScreeningMethods))));
                                } elseif (is_array($rawScreeningMethods)) {
                                    $editScreeningMethods = array_values(array_filter(array_map('trim', $rawScreeningMethods)));
                                } else {
                                    $editScreeningMethods = [];
                                }
                                if (empty($editScreeningMethods)) {
                                    $editScreeningMethods = [''];
                                }
                            @endphp

                            <div id="section5FormContainer" class="space-y-5">
                                <!-- SUB-SECTION 5A: EXAMINATION INFORMATION -->
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-5">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5A</span>
                                            <span>Examination Information</span>
                                        </h4>
                                    </div>

                                    @php
                                        $editFirstSeizure = is_array($docketData['seizures'][0] ?? null) ? $docketData['seizures'][0] : [];
                                        $editCardCat = $editFirstSeizure['exhibit_category'] ?? ($case->exhibit_category ?? 'Drugs');
                                        $editCardSysId = $editFirstSeizure['exhibit_number'] ?? ($editFirstSeizure['property_id'] ?? ($case->case_number ? 'EXH-' . $case->case_number : 'EXH-001'));
                                        $editCardName = $editLabExhibitDesc ?: ($editFirstSeizure['commodity_name'] ?? ($case->seizure_name_drug ?: ($case->seizure_name ?? 'Primary Exhibit')));
                                        $editCardContents = $editFirstSeizure['contents'] ?? ($editFirstSeizure['seizure_contents'] ?? ($case->seizure_concealment ?? ''));
                                        $editCardQty = $editFirstSeizure['seizure_quantity'] ?? ($case->seizure_quantity ?? '');
                                        $editCardPkg = $editFirstSeizure['seizure_packaging'] ?? ($case->seizure_packaging ?? '');
                                        $editCardWeight = $editFirstSeizure['seizure_weight'] ?? ($case->seizure_weight ?? '');
                                        $editCardUnit = $editFirstSeizure['seizure_unit'] ?? ($case->seizure_unit ?? '');
                                        $editCardMetric = trim(($editCardQty ? trim($editCardQty . ' ' . $editCardPkg) : $editCardPkg) . (($editCardWeight || $editCardUnit) ? ' | ' . trim($editCardWeight . ' ' . $editCardUnit) : ''), ' |');
                                        if ($editCardMetric === '') $editCardMetric = 'No metrics specified';
                                        $editCardOwner = $suspectObj['suspect_name'] ?? ($case->suspect_name ?? 'Primary Suspect');
                                    @endphp

                                    <!-- DYNAMIC EXHIBIT SELECTOR CARD FROM MANIFEST -->
                                    <div class="p-4 bg-emerald-50/70 rounded-xl border border-emerald-200/90 space-y-3 shadow-2xs">
                                        <div class="space-y-2">
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span class="flex items-center space-x-2">
                                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                                    </svg>
                                                    <span>Select Seized Exhibit (Manifest Sync)</span>
                                                    <span class="text-red-600 font-bold">*</span>
                                                </span>
                                                <span class="text-[10px] font-mono-code font-extrabold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-md border border-emerald-200">
                                                    1 Exhibit Linked
                                                </span>
                                            </label>

                                            <div id="labExhibitCardsContainer" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 pt-1">
                                                <div class="p-3.5 bg-white rounded-xl border-2 border-emerald-500 shadow-sm ring-2 ring-emerald-500/20">
                                                    <div class="flex items-center justify-between mb-1.5 gap-1.5">
                                                        <div class="flex items-center gap-1.5 min-w-0">
                                                            <span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-md uppercase shrink-0">Exhibit #1</span>
                                                            <span class="text-[10px] text-slate-400 font-medium truncate max-w-[110px]">{{ $editCardCat }}</span>
                                                        </div>
                                                        <span class="text-emerald-700 text-[10px] font-mono-code font-extrabold tracking-wider uppercase shrink-0" title="System-Generated Exhibit ID">{{ $editCardSysId }}</span>
                                                    </div>
                                                    <div class="font-extrabold text-slate-900 text-xs truncate mb-1" title="{{ $editCardName }}">{{ $editCardName }}</div>
                                                    <div class="text-[11px] text-slate-600 font-medium flex items-center gap-1 mb-1 truncate">
                                                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                        <span class="truncate"><strong class="font-semibold text-slate-700">Contents:</strong> {{ $editCardContents ?: 'N/A' }}</span>
                                                    </div>
                                                    <div class="flex items-center justify-between text-[10px] text-slate-500 font-mono-code border-t border-slate-100 pt-1.5 mt-1">
                                                        <span class="truncate font-semibold text-emerald-800">{{ $editCardMetric }}</span>
                                                        <span class="truncate text-slate-400 max-w-[90px]">{{ $editCardOwner }}</span>
                                                    </div>
                                                    <div class="mt-2.5 pt-2 border-t border-slate-100">
                                                        <label class="block text-slate-800 font-extrabold text-[10px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                            <span>Lab Exhibit No.</span>
                                                            <span class="text-[8px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Lab No.</span>
                                                        </label>
                                                        <input type="text"
                                                            id="labCardExhibitNo_1"
                                                            value="{{ $editLabExhibitNo }}"
                                                            {{ !$canEditLab ? 'readonly' : '' }}
                                                            placeholder="A, B...Ai, Aii, Bi, Bii...., A1, A2, B1, B2"
                                                            oninput="if(document.getElementById('labExhibitNumberInput')) document.getElementById('labExhibitNumberInput').value = this.value;"
                                                            class="card-exhibit-no-input w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-slate-900 font-mono-code font-bold text-xs outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600/30 shadow-2xs"
                                                        >
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="text-[11px] text-emerald-900 font-semibold flex items-center space-x-1">
                                            <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <span>Each seized exhibit is synchronized from the manifest. Update the Lab Exhibit No. directly on the card above.</span>
                                        </p>
                                    </div>
                                    <input type="hidden" id="labExhibitNumberInput" name="lab_exhibit_number" value="{{ $editLabExhibitNo }}">

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span>Analysis / Examination Reference</span>
                                                <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Auto-Generated</span>
                                            </label>
                                            <input type="text" id="labExamReferenceInput" name="lab_exam_reference" value="{{ $editLabExamRef }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-3 bg-emerald-50/70 border border-emerald-200 rounded-xl text-emerald-900 font-mono-code font-extrabold outline-none shadow-2xs text-xs" placeholder="EXM-...">
                                        </div>

                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span>Case Reference</span>
                                                <span class="text-[9px] font-mono-code text-blue-700 bg-blue-100 px-1.5 py-0.5 rounded font-bold uppercase">Auto-Linked</span>
                                            </label>
                                            <input type="text" id="labCaseReferenceInput" name="lab_case_reference" value="{{ $case->case_number }}" readonly class="w-full px-3.5 py-3 bg-blue-50/70 border border-blue-200 rounded-xl text-blue-900 font-mono-code font-extrabold outline-none shadow-2xs text-xs">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span>Exhibit Description</span>
                                                <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Fetched from Manifest</span>
                                            </label>
                                            <textarea id="labExhibitDescriptionInput" name="lab_exhibit_description" rows="3" {{ !$canEditLab ? 'readonly' : '' }} placeholder="Describe the exhibit examined in the laboratory..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs placeholder:text-slate-400">{{ $editLabExhibitDesc }}</textarea>
                                        </div>

                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span>Laboratory Number</span>
                                                <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Auto-Generated</span>
                                            </label>
                                            <input type="text" id="input_laboratory_number" name="laboratory_number" value="{{ $case->laboratory_number ?: ($docketData['lab_examination']['laboratory_number'] ?? '') }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-3 bg-emerald-50/70 border border-emerald-200 rounded-xl text-emerald-900 font-mono-code font-extrabold outline-none shadow-2xs text-xs" placeholder="Lab No. 12/FS09/2026">
                                        </div>

                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5 flex items-center justify-between">
                                                <span>Analyst / Examiner</span>
                                                <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Examiner Name</span>
                                            </label>
                                            <input type="text" id="labAnalystInput" name="lab_analyst" value="{{ $editLabAnalyst }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-3 bg-white border border-slate-300 rounded-xl text-slate-900 font-extrabold outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs text-xs" placeholder="Examiner / Analyst Name">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-5 pt-2 border-t border-slate-100">
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5">
                                                Date Received <span class="text-red-600 font-bold">*</span>
                                            </label>
                                            <input type="date" id="labDateReceivedInput" name="lab_date_received" value="{{ $editLabDateReceived }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold font-mono-code outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs">
                                        </div>
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5">
                                                Date Examination Started <span class="text-red-600 font-bold">*</span>
                                            </label>
                                            <input type="date" id="labDateStartedInput" name="lab_date_started" value="{{ $editLabDateStarted }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold font-mono-code outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs">
                                        </div>
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1.5">
                                                Date Examination Completed <span class="text-red-600 font-bold">*</span>
                                            </label>
                                            <input type="date" id="labDateCompletedInput" name="lab_date_completed" value="{{ $editLabDateCompleted }}" {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold font-mono-code outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs">
                                        </div>
                                    </div>
                                </div>

                                <!-- SUB-SECTION 5B: PURPOSE OF EXAMINATION -->
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5B</span>
                                            <span>Purpose of Examination</span>
                                        </h4>
                                        <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                            MANDATORY / SCOPE
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-medium">State the formal purpose, scope, and specific analytical objectives of the forensic laboratory examination.</p>

                                    <div class="p-4 bg-white rounded-xl border border-slate-200 shadow-2xs space-y-2">
                                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                            <span>Purpose of Examination</span>
                                            <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Mandatory / Scope</span>
                                        </label>
                                        <textarea id="labPurposeOfExaminationInput" name="purpose_of_examination" rows="3" {{ !$canEditLab ? 'readonly' : '' }} placeholder="State the purpose of examination (e.g. Qualitative and quantitative chemical analysis to identify controlled substances and determine purity percentage)..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs resize-none placeholder:text-slate-400">{{ $editPurposeOfExam }}</textarea>
                                    </div>
                                </div>

                                <!-- SUB-SECTION 5C: PRESUMPTIVE TEST (SCREENING ANALYSIS) -->
                                @php
                                    $rawPresumptive = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->presumptive_result))
                                        ? $dbPrimaryLabRecord->presumptive_result
                                        : ($docketData['lab_examination']['presumptive_result'] ?? ($case->presumptive_test_result ?: ($docketData['seizures'][0]['presumptive_result'] ?? '')));
                                    $rawPresPresence = $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->presumptive_presence ?? null) : ($labExamData['presumptive_presence'] ?? null);
                                    $rawPresPct = $dbPrimaryLabRecord ? ($dbPrimaryLabRecord->presumptive_percentage ?? null) : ($labExamData['presumptive_percentage'] ?? null);
                                    $upperPres = strtoupper(trim((string) $rawPresumptive));
                                    $canEditPresumptive = $canEditLab || $canEditCrimeScene;

                                    $parsedPresumptiveRows = parseEditPresumptiveRows($rawPresumptive, $rawPresPresence, $rawPresPct);
                                    $isPresNo = str_contains($upperPres, 'NO (') || str_contains($upperPres, 'NEGATIVE') || $upperPres === 'NO';
                                    $isPresYes = !$isPresNo && (str_contains($upperPres, 'YES') || str_contains($upperPres, 'POSITIVE') || !empty($parsedPresumptiveRows));
                                    $presReactionVal = $isPresNo ? 'NO (Negative Reaction)' : ($isPresYes ? ($rawPresumptive ?: 'YES (Positive Colorimetric Reaction)') : 'NO (Negative Reaction)');

                                    if (empty($parsedPresumptiveRows)) {
                                        $parsedPresumptiveRows[] = ['presence' => '', 'purity' => ''];
                                    }
                                @endphp
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5C</span>
                                            <span>Presumptive Test (Screening Analysis)</span>
                                        </h4>
                                        <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                            DYNAMIC PER-EXHIBIT SCREENING
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-medium">Independent presumptive chemical reaction test containers generated for the seized exhibit in the manifest.</p>

                                    <div class="p-5 bg-white rounded-2xl border border-slate-300/80 shadow-2xs space-y-4">
                                        <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
                                            <div class="flex items-center space-x-2">
                                                <span class="w-6 h-6 rounded-full bg-emerald-600 text-white font-extrabold text-xs flex items-center justify-center">1</span>
                                                <h5 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider">Presumptive Test â€” Exhibit #1: <span class="text-emerald-700">{{ $editLabExhibitDesc ?: ($case->seizure_name_drug ?: ($case->seizure_name ?: 'Primary Exhibit')) }}</span></h5>
                                            </div>
                                            <span class="px-2.5 py-0.5 bg-emerald-50 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase">EXHIBIT #1</span>
                                        </div>

                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-2">
                                                Presumptive Test Reaction Result <span class="text-red-600 font-bold">*</span>
                                                @if(!$canEditPresumptive)<span class="text-[9px] text-slate-700 font-mono-code font-bold ml-2">READ-ONLY</span>@endif
                                            </label>
                                            <div class="inline-flex items-center gap-1.5 bg-slate-200/70 p-1 rounded-2xl border border-slate-200 {{ !$canEditPresumptive ? 'opacity-60 pointer-events-none' : '' }}">
                                                <input type="checkbox" id="editPresumptiveYes" value="YES" {{ $isPresYes ? 'checked' : '' }} {{ !$canEditPresumptive ? 'disabled' : '' }} class="hidden">
                                                <input type="checkbox" id="editPresumptiveNo" value="NO" {{ !$isPresYes ? 'checked' : '' }} {{ !$canEditPresumptive ? 'disabled' : '' }} class="hidden">
                                                <button type="button" id="editPresumptiveYesBtn" onclick="selectEditPresumptivePill('YES')" {{ !$canEditPresumptive ? 'disabled' : '' }}
                                                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border {{ $isPresYes ? 'bg-white text-emerald-600 border-slate-200 shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]' : 'border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80' }}">
                                                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>YES</span>
                                                </button>
                                                <button type="button" id="editPresumptiveNoBtn" onclick="selectEditPresumptivePill('NO')" {{ !$canEditPresumptive ? 'disabled' : '' }}
                                                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border {{ !$isPresYes ? 'bg-white text-red-600 border-slate-200 shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]' : 'border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80' }}">
                                                    <svg class="w-4 h-4 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>NO</span>
                                                </button>
                                            </div>

                                            <input type="hidden" id="presReactionSelect" name="presumptive_reaction_val" value="{{ $presReactionVal }}">
                                            <input type="hidden" id="presumptiveResultTextarea" name="presumptive_result" value="{{ $rawPresumptive }}">

                                            <div id="editPresumptiveDetailsContainer" class="mt-3.5 p-4 bg-emerald-50/70 rounded-xl border border-emerald-200 space-y-3 {{ $isPresYes ? '' : 'hidden' }}">
                                                <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2">
                                                    <div class="flex items-center space-x-2 text-emerald-800 font-extrabold text-xs uppercase tracking-wider">
                                                        <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
                                                        <span>Presumptive Test Reaction Result Details &amp; Field Spec</span>
                                                    </div>
                                                    <span class="text-[10px] font-mono-code font-bold text-emerald-700 bg-emerald-100/80 px-2 py-0.5 rounded-md border border-emerald-200 uppercase">
                                                        MULTIPLE SPECIMEN SUPPORT
                                                    </span>
                                                </div>

                                                <div id="editPresumptiveTestRowsContainer" class="space-y-2.5">
                                                    @foreach($parsedPresumptiveRows as $rIdx => $pRow)
                                                        <div class="edit-presumptive-row p-3 bg-white rounded-xl border border-slate-200 shadow-2xs space-y-2">
                                                            <div class="flex items-center justify-between text-[11px] font-extrabold text-slate-700 uppercase font-mono-code">
                                                                <span class="edit-test-row-title">Test Result #{{ $rIdx + 1 }}</span>
                                                                @if($canEditPresumptive)
                                                                    <button type="button" onclick="removeEditPresumptiveTestRow(this)" class="remove-edit-test-row-btn {{ count($parsedPresumptiveRows) <= 1 ? 'hidden' : '' }} px-2 py-0.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg text-[10px] font-bold border border-transparent hover:border-red-200 transition-colors cursor-pointer">&times; Remove</button>
                                                                @endif
                                                            </div>
                                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                                <div>
                                                                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Presence of <span class="text-red-600 font-bold">*</span></label>
                                                                    <input type="text" class="edit-pres-presence-input w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs"
                                                                        value="{{ $pRow['presence'] }}" {{ !$canEditPresumptive ? 'readonly' : '' }}
                                                                        oninput="syncPresumptiveSummaryText()" onchange="syncPresumptiveSummaryText()" placeholder="e.g. Cocaine, Heroin, THC, Methamphetamine">
                                                                </div>
                                                                <div>
                                                                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">Percentage (%) <span class="text-red-600 font-bold">*</span></label>
                                                                    <div class="flex items-center rounded-xl shadow-2xs overflow-hidden">
                                                                        <input type="text" class="edit-pres-purity-input w-full pl-3 pr-2 py-2 bg-white border border-y border-l border-slate-300 rounded-l-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 font-mono-code"
                                                                            value="{{ $pRow['purity'] }}" {{ !$canEditPresumptive ? 'readonly' : '' }}
                                                                            oninput="syncPresumptiveSummaryText()" onchange="syncPresumptiveSummaryText()" placeholder="e.g. 85.5">
                                                                        <span class="inline-flex items-center px-3 py-2 bg-slate-100 border border-slate-300 rounded-r-xl text-slate-700 font-extrabold text-xs font-mono-code shrink-0">%</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                @if($canEditPresumptive)
                                                    <div class="pt-1 flex items-center justify-between">
                                                        <button type="button" onclick="addEditPresumptiveTestRow()" class="inline-flex items-center px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-xs transition-all cursor-pointer border-none space-x-1.5">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                                            <span>Add More Test Result</span>
                                                        </button>
                                                        <span class="text-[10px] text-slate-500 font-medium italic">Log additional reaction tests for Exhibit #1</span>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- SUB-SECTION 5D: CONFIRMATORY TEST (LABORATORY VERIFICATION) -->
                                @php
                                    $curConf = strtoupper(trim($case->confirmatory_test_result ?? ($docketData['lab_examination']['confirmatory_result'] ?? '')));
                                    $confVal = ($curConf === 'NO') ? 'NO' : 'YES';
                                    $isConfYes = ($confVal === 'YES');
                                @endphp
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-6">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5D</span>
                                            <span>Confirmatory Test (Laboratory Verification)</span>
                                        </h4>
                                        <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                            DYNAMIC PER-EXHIBIT LAB VERIFICATION
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-medium">Independent confirmatory analysis, metrology &amp; mass, substance identification, and purity determination for the seized exhibit.</p>

                                    <div class="p-5 bg-white rounded-2xl border border-slate-300/80 shadow-2xs space-y-4">
                                        <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
                                            <div class="flex items-center space-x-2">
                                                <span class="w-6 h-6 rounded-full bg-emerald-600 text-white font-extrabold text-xs flex items-center justify-center">1</span>
                                                <h5 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider">Confirmatory Test â€” Exhibit #1: <span class="text-emerald-700">{{ $editLabExhibitDesc ?: ($case->seizure_name_drug ?: ($case->seizure_name ?: 'Primary Exhibit')) }}</span></h5>
                                            </div>
                                            <span class="px-2.5 py-0.5 bg-emerald-50 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase">EXHIBIT #1</span>
                                        </div>

                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-2">
                                                Confirmatory Test Conducted <span class="text-red-600 font-bold">*</span>
                                                @if(!$canEditLab)<span class="text-[9px] text-slate-700 font-mono-code font-bold ml-2">READ-ONLY</span>@endif
                                            </label>
                                            <div class="inline-flex items-center gap-1.5 bg-slate-200/70 p-1 rounded-2xl border border-slate-200 {{ !$canEditLab ? 'opacity-60 pointer-events-none' : '' }}">
                                                <input type="checkbox" id="editConfirmatoryYes" value="YES" {{ $isConfYes ? 'checked' : '' }} {{ !$canEditLab ? 'disabled' : '' }} class="hidden">
                                                <input type="checkbox" id="editConfirmatoryNo" value="NO" {{ !$isConfYes ? 'checked' : '' }} {{ !$canEditLab ? 'disabled' : '' }} class="hidden">
                                                <button type="button" id="editConfirmatoryYesBtn" onclick="selectEditConfirmatoryPill('YES')" {{ !$canEditLab ? 'disabled' : '' }}
                                                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border {{ $isConfYes ? 'bg-white text-emerald-600 border-slate-200 shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]' : 'border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80' }}">
                                                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>YES</span>
                                                </button>
                                                <button type="button" id="editConfirmatoryNoBtn" onclick="selectEditConfirmatoryPill('NO')" {{ !$canEditLab ? 'disabled' : '' }}
                                                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer border {{ !$isConfYes ? 'bg-white text-red-600 border-slate-200 shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]' : 'border-transparent text-slate-500 hover:text-slate-900 hover:bg-slate-100/80' }}">
                                                    <svg class="w-4 h-4 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>NO</span>
                                                </button>
                                            </div>
                                            <input type="hidden" id="confirmatoryStatusSelect" name="confirmatory_test_result" value="{{ $confVal }}">
                                        </div>
                                @php
                                    $rawDetSubs = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->detected_substances))
                                        ? $dbPrimaryLabRecord->detected_substances
                                        : ($docketData['lab_examination']['detected_substances'] ?? ($case->detected_substances ?: []));
                                    $rawDetPcts = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->detected_subtances_percentage))
                                        ? $dbPrimaryLabRecord->detected_subtances_percentage
                                        : ($docketData['lab_examination']['detected_subtances_percentage'] ?? ($docketData['lab_examination']['detected_substances_percentage'] ?? null));
                                    $existingDetectedSubstances = parseEditDetectedSubstances($rawDetSubs, $rawDetPcts);
                                    if (empty($existingDetectedSubstances)) {
                                        $defaultSubName = ($dbPrimaryLabRecord && !empty($dbPrimaryLabRecord->substance_identification))
                                            ? $dbPrimaryLabRecord->substance_identification
                                            : ($case->confirmatory_substance_identification ?: ($docketData['lab_examination']['substance_identification'] ?? ($case->seizure_name_drug ?: $case->seizure_name ?: '')));
                                        if (!empty($defaultSubName)) {
                                            $existingDetectedSubstances[] = [
                                                'name'       => $defaultSubName,
                                                'substance'  => $defaultSubName,
                                                'percentage' => ''
                                            ];
                                        }
                                    }
                                @endphp

                                <div id="sampleWeightContainer" class="mt-3.5 p-4 bg-emerald-50/70 rounded-xl border border-emerald-200 space-y-4 {{ $isConfYes ? '' : 'hidden' }}">
                                    <!-- SAMPLE WEIGHT / METROLOGY HEADER -->
                                    <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2">
                                        <div class="flex items-center space-x-2 text-emerald-900 font-extrabold text-xs uppercase tracking-wider">
                                            <span>SAMPLE WEIGHT</span>
                                        </div>
                                        <span class="text-[10px] font-mono-code font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-md border border-emerald-200 uppercase">
                                            CONFIRMATORY METROLOGY &amp; MASS
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <!-- DESCRIPTION -->
                                        <div class="md:col-span-2">
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Description <span class="text-red-600 font-bold">*</span></span>
                                                <span class="text-[9px] font-mono-code font-bold text-emerald-700 bg-emerald-100/90 px-1.5 py-0.5 rounded border border-emerald-200 uppercase">AUTO-FETCHED</span>
                                            </label>
                                            <input 
                                                type="text" 
                                                id="sampleWeightDescription" 
                                                name="sample_weight_description" 
                                                value="{{ $case->sample_weight_description ?: ($docketData['lab_examination']['sample_weight_description'] ?? ($case->seizure_name_drug ?: $case->seizure_name)) }}"
                                                readonly
                                                placeholder="Fetched from drug manifest"
                                                class="w-full px-3.5 py-2.5 bg-slate-100/90 border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs outline-none shadow-2xs font-sans cursor-not-allowed"
                                            >
                                        </div>

                                        <!-- NUMBER OF UNITS -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Number of Units <span class="text-red-600 font-bold">*</span></span>
                                                <span class="text-[9px] font-mono-code font-bold text-emerald-700 bg-emerald-100/90 px-1.5 py-0.5 rounded border border-emerald-200 uppercase">AUTO-FETCHED</span>
                                            </label>
                                            <input 
                                                type="text" 
                                                id="sampleWeightUnits" 
                                                name="sample_weight_units" 
                                                value="{{ $case->sample_weight_units ?: ($docketData['lab_examination']['sample_weight_units'] ?? $case->seizure_quantity) }}"
                                                readonly
                                                placeholder="Fetched from drug manifest"
                                                class="w-full px-3.5 py-2.5 bg-slate-100/90 border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs outline-none shadow-2xs font-mono-code cursor-not-allowed"
                                            >
                                        </div>

                                        <!-- GROSS WEIGHT -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Gross Weight <span class="text-red-600 font-bold">*</span></span>
                                                <span class="text-[9px] font-mono-code font-bold text-emerald-700 bg-emerald-100/90 px-1.5 py-0.5 rounded border border-emerald-200 uppercase">AUTO-FETCHED</span>
                                            </label>
                                            <input 
                                                type="text" 
                                                id="sampleWeightGross" 
                                                name="sample_weight_gross" 
                                                value="{{ $case->sample_weight_gross ?: ($docketData['lab_examination']['sample_weight_gross'] ?? $case->seizure_weight) }}"
                                                readonly
                                                placeholder="Fetched from drug manifest"
                                                class="w-full px-3.5 py-2.5 bg-slate-100/90 border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs outline-none shadow-2xs font-mono-code cursor-not-allowed"
                                            >
                                        </div>

                                        <!-- SAMPLE TAKEN -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                                                Sample Taken <span class="text-red-600 font-bold">*</span>
                                            </label>
                                            <div class="relative flex rounded-xl shadow-2xs">
                                                <input 
                                                    type="text" 
                                                    id="sampleWeightTaken" 
                                                    name="sample_weight_taken" 
                                                    value="{{ $case->sample_weight_taken ?: ($docketData['lab_examination']['sample_weight_taken'] ?? '') }}"
                                                    placeholder="e.g. 10"
                                                    {{ !$canEditLab ? 'readonly' : '' }}
                                                    oninput="updateSampleWeightReserved()"
                                                    onchange="updateSampleWeightReserved()"
                                                    class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-l-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 font-mono-code placeholder:text-slate-400 border-r-0"
                                                >
                                                <span 
                                                    id="sampleWeightTakenUnitAddon"
                                                    class="inline-flex items-center px-3 py-2.5 rounded-r-xl border border-slate-300 bg-slate-100/90 text-slate-700 font-mono-code font-bold text-xs shrink-0 select-none cursor-not-allowed border-l-0 transition-colors duration-200"
                                                >
                                                    {{ $case->seizure_unit ?: 'Kilograms (kg)' }}
                                                </span>
                                            </div>
                                            <p id="sampleWeightTakenError" class="text-[11px] text-red-600 font-extrabold mt-1.5 hidden flex items-center space-x-1 animate-in fade-in duration-200">
                                                <span>Sample taken cannot exceed the gross weight</span>
                                            </p>
                                        </div>

                                        <!-- RESERVED SAMPLES -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Reserved Samples <span class="text-red-600 font-bold">*</span></span>
                                                <span class="text-[9px] font-mono-code font-bold text-emerald-700 bg-emerald-100/90 px-1.5 py-0.5 rounded border border-emerald-200 uppercase">AUTO-CALCULATED</span>
                                            </label>
                                            <input 
                                                type="text" 
                                                id="sampleWeightReserved" 
                                                name="sample_weight_reserved" 
                                                readonly
                                                placeholder="Auto-calculated (Gross Weight - Sample Taken)"
                                                value="{{ $case->sample_weight_reserved ?: ($docketData['lab_examination']['sample_weight_reserved'] ?? '0') }}"
                                                class="w-full px-3.5 py-2.5 bg-slate-100/90 border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none shadow-2xs font-mono-code placeholder:text-slate-400 cursor-not-allowed"
                                            >
                                        </div>

                                        <!-- RESULT / CONFIRMATORY ANALYSIS SECTION -->
                                        <div class="md:col-span-2 pt-4 border-t border-emerald-200/80 space-y-4">
                                            <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2">
                                                <div class="flex items-center space-x-2 text-emerald-900 font-extrabold text-xs uppercase tracking-wider">
                                                    <span>RESULT / CONFIRMATORY ANALYSIS</span>
                                                </div>
                                                <span class="text-[10px] font-mono-code font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-md border border-emerald-200 uppercase">
                                                    ANALYTICAL FINDINGS &amp; SPECS
                                                </span>
                                            </div>

                                            <div class="space-y-4">
                                                <input type="hidden" id="confirmatorySubstanceIdentification" name="confirmatory_substance_identification" value="{{ $case->confirmatory_substance_identification ?: ($docketData['lab_examination']['substance_identification'] ?? ($case->seizure_name_drug ?: $case->seizure_name)) }}">

                                                <!-- 2. RESULT (INPUT BOX WITH ADD MORE) -->
                                                <div class="space-y-2">
                                                    <div class="flex items-center justify-between">
                                                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase">
                                                            Result (Detected Substances &amp; Purity %) <span class="text-red-600 font-bold">*</span>
                                                        </label>
                                                        @if($canEditLab)
                                                            <button 
                                                                type="button" 
                                                                onclick="addDetectedSubstanceRow()" 
                                                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] rounded-xl shadow-2xs transition-all flex items-center space-x-1 border-none cursor-pointer"
                                                            >
                                                                <span>Add More</span>
                                                            </button>
                                                        @endif
                                                    </div>
                                                    <div id="detectedSubstancesListContainer" class="space-y-2.5">
                                                        @foreach($existingDetectedSubstances as $dIdx => $dSub)
                                                            <div class="detected-substance-row flex flex-col sm:flex-row items-center gap-3 bg-white p-3 rounded-xl border border-slate-300 shadow-2xs">
                                                                <div class="flex-1 w-full">
                                                                    <label class="block text-slate-700 font-bold text-[10px] uppercase mb-1">Substance / Compound Detected <span class="text-red-600 font-bold">*</span></label>
                                                                    <input 
                                                                        type="text" 
                                                                        name="detected_substances[][name]" 
                                                                        class="detected-substance-name w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-900 font-extrabold text-xs focus:outline-none focus:border-emerald-600 font-sans" 
                                                                        placeholder="e.g. Cocaine Hydrochloride" 
                                                                        value="{{ $dSub['name'] }}"
                                                                        {{ !$canEditLab ? 'readonly' : '' }}
                                                                    >
                                                                </div>
                                                                <div class="w-full sm:w-48">
                                                                    <label class="block text-slate-700 font-bold text-[10px] uppercase mb-1">Purity / Percentage <span class="text-red-600 font-bold">*</span></label>
                                                                    <div class="flex items-center rounded-lg overflow-hidden shadow-2xs">
                                                                        <input 
                                                                            type="text" 
                                                                            name="detected_substances[][percentage]" 
                                                                            class="detected-substance-percent w-full pl-3 pr-2 py-2 bg-slate-50 border border-y border-l border-slate-300 rounded-l-lg text-slate-900 font-extrabold text-xs focus:outline-none focus:border-emerald-600 font-mono-code" 
                                                                            placeholder="e.g. 85.4" 
                                                                            value="{{ $dSub['percentage'] }}"
                                                                            {{ !$canEditLab ? 'readonly' : '' }}
                                                                        >
                                                                        <span class="inline-flex items-center px-2.5 py-2 bg-slate-200/80 border border-slate-300 rounded-r-lg text-slate-700 font-extrabold text-xs font-mono-code shrink-0">%</span>
                                                                    </div>
                                                                </div>
                                                                @if($canEditLab)
                                                                    <button 
                                                                        type="button" 
                                                                        onclick="removeDetectedSubstanceRow(this)" 
                                                                        class="mt-2 sm:mt-5 px-2.5 py-1 bg-red-50 hover:bg-red-100 text-red-600 rounded-lg border border-red-200 font-bold text-xs transition-colors shrink-0 cursor-pointer" 
                                                                        title="Remove Row"
                                                                    >
                                                                        Remove
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>

                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                </div>

                                <!-- SUB-SECTION 5E: PRELIMINARY EXAMINATION PROCEDURE -->
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5E</span>
                                            <span>Preliminary Examination Procedure</span>
                                        </h4>
                                        <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                            APPLICABLE TO ALL EXHIBITS
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-medium">Record the detailed preliminary examination procedures, physical inspection protocols, and visual screening methodology applied to the exhibit(s).</p>

                                    <div class="p-4 bg-white rounded-xl border border-slate-200 shadow-2xs space-y-2">
                                        <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                            <span>PRELIMINARY EXAMINATION PROCEDURE</span>
                                            <span class="text-[9px] font-mono-code text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded font-bold uppercase">Procedure</span>
                                        </label>
                                        <textarea id="labPreliminaryExamProcedureInput" name="preliminary_exam_procedure" rows="3" {{ !$canEditLab ? 'readonly' : '' }} placeholder="Enter the preliminary examination procedure..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-slate-900 font-bold outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 transition-all shadow-2xs text-xs resize-none placeholder:text-slate-400">{{ $editPrelimProcedure }}</textarea>
                                    </div>
                                </div>

                                <!-- SUB-SECTION 5F: SHARED CONFIRMATORY TEST INFORMATION -->
                                <div class="bg-slate-50/60 p-5 rounded-2xl border border-slate-200 space-y-4">
                                    <div class="pb-2 border-b border-slate-200 flex items-center justify-between">
                                        <h4 class="font-extrabold text-slate-900 text-xs uppercase tracking-wider flex items-center space-x-2">
                                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] flex items-center justify-center font-bold">5F</span>
                                            <span>Shared Confirmatory Test Information</span>
                                        </h4>
                                        <span class="px-2.5 py-1 bg-emerald-100 text-emerald-800 text-[10px] font-mono-code font-bold rounded-lg border border-emerald-200 uppercase tracking-wider">
                                            APPLICABLE TO ALL EXHIBITS
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-medium">Standard test methods, specifications, and overall remarks applicable across all examined exhibits.</p>

                                    <div class="p-5 bg-white rounded-2xl border border-emerald-300 shadow-2xs space-y-4">
                                        <!-- 0. SCREENING METHOD / INSTRUMENT USED -->
                                        <div class="space-y-2">
                                            <div class="flex items-center justify-between">
                                                <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                                                    <span>Screening method/Instrument Used</span>
                                                </label>
                                                @if($canEditLab)
                                                    <button type="button" onclick="addEditScreeningMethodRow()" class="inline-flex items-center px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] rounded-lg shadow-xs transition-all cursor-pointer border-none space-x-1">
                                                        <span>+ Add More</span>
                                                    </button>
                                                @endif
                                            </div>
                                            <div id="editScreeningMethodsContainer" class="space-y-2">
                                                @foreach($editScreeningMethods as $smVal)
                                                    <div class="edit-screening-method-row flex items-center space-x-2">
                                                        <input type="text" name="screening_method[]" value="{{ $smVal }}" {{ !$canEditLab ? 'readonly' : '' }} placeholder="e.g. Gas Chromatography-Mass Spectrometry (GC-MS), FTIR, Raman..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-mono-code placeholder:text-slate-400">
                                                        @if($canEditLab)
                                                            <button type="button" onclick="removeEditScreeningMethodRow(this)" class="remove-edit-screening-method-btn {{ count($editScreeningMethods) <= 1 ? 'hidden' : '' }} px-2.5 py-2 bg-red-50 hover:bg-red-100 text-red-600 rounded-xl border border-red-200 text-xs font-bold shrink-0 cursor-pointer">
                                                                Remove
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>

                                        <!-- 1. TEST METHODS INPUT -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Test Methods <span class="text-red-600 font-bold">*</span></span>
                                                <span class="text-[9px] font-mono-code text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded font-bold uppercase">Standard Protocol</span>
                                            </label>
                                            <input type="text" id="confirmatoryTestMethods" name="confirmatory_test_methods" value="{{ $case->confirmatory_test_methods ?: ($docketData['lab_examination']['test_methods'] ?? '') }}" placeholder="e.g. GSA-SM-T***-A, Clarks analysis of..." {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-mono-code placeholder:text-slate-400">
                                        </div>

                                        <!-- 2. SPECIFICATIONS TEXTAREA INPUT -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Specifications <span class="text-slate-400 font-normal text-[10px] lowercase normal-case">(optional)</span></span>
                                                <span class="text-[9px] font-mono-code text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded font-bold uppercase">Standards Matched</span>
                                            </label>
                                            <textarea id="confirmatorySpecifications" name="confirmatory_specifications" rows="2" placeholder="e.g. Analytical reference standards verified against NIST library database. Sample purity meets regulatory specifications." {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-sans placeholder:text-slate-400">{{ $case->confirmatory_specifications ?: ($docketData['lab_examination']['specifications'] ?? '') }}</textarea>
                                        </div>

                                        <!-- 3. REMARK TEXTAREA INPUT -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Remark <span class="text-slate-400 font-normal text-[10px] lowercase normal-case">(optional)</span></span>
                                                <span class="text-[9px] font-mono-code text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded font-bold uppercase">General Observations</span>
                                            </label>
                                            <textarea id="confirmatoryRemark" name="confirmatory_remark" rows="2" placeholder="Enter any overall remarks or observations regarding the confirmatory analysis across all exhibits..." {{ !$canEditLab ? 'readonly' : '' }} class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-sans placeholder:text-slate-400">{{ $case->confirmatory_remark ?: ($docketData['lab_examination']['remark'] ?? '') }}</textarea>
                                        </div>

                                        <!-- 4. DISPOSITION OF EXHIBIT(S) TEXTAREA INPUT -->
                                        <div>
                                            <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1 flex items-center justify-between">
                                                <span>Disposition Of Exhibit(s) <span class="text-slate-400 font-normal text-[10px] lowercase normal-case">(optional)</span></span>
                                                <span class="text-[9px] font-mono-code text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded font-bold uppercase">Chain of Custody / Vault</span>
                                            </label>
                                            <textarea id="confirmatoryDispositionOfExhibit" name="disposition_of_exhibit" rows="2" {{ !$canEditLab ? 'readonly' : '' }} placeholder="Enter the disposition of exhibit(s) (e.g. Retained in forensic vault, Returned to seizing agency, Scheduled for destruction)..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-sans placeholder:text-slate-400">{{ $editDispositionOfExhibit }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- FOOTER ACTIONS -->
                    <div class="pt-6 border-t border-slate-200 flex items-center justify-between shrink-0">
                        <a href="{{ $backReviewUrl }}" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl border border-slate-300 transition-all text-decoration-none">
                            Cancel &amp; Return to Review
                        </a>
                        <button type="submit" class="px-6 py-2.5 text-xs font-extrabold text-white bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 rounded-xl shadow-md shadow-emerald-600/20 border border-emerald-500/50 transition-all cursor-pointer inline-flex items-center gap-2 active:scale-95">
                            <span>{{ !$editIsHead ? ($isRollbackMode ? 'Resubmit Corrections to Head' : 'Submit Edits for Head Approval') : 'Save Changes' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>
</div>

<!-- MUGSHOT LIGHTBOX MODAL -->
<div id="arrestMugshotLightboxModal" class="hidden fixed inset-0 bg-slate-950/90 backdrop-blur-md z-[99999] flex items-center justify-center p-4" onclick="closeArrestMugshotModal()">
    <div class="bg-white rounded-2xl max-w-3xl w-full p-6 shadow-2xl space-y-4 relative border border-slate-200" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h4 id="arrestMugshotModalTitle" class="text-xs font-black font-mono-code uppercase text-slate-900 tracking-wider">Facial Biometric High-Res View</h4>
            <button type="button" onclick="closeArrestMugshotModal()" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center text-xs font-bold border border-slate-300 transition-colors cursor-pointer">
                Close
            </button>
        </div>
        <div class="flex items-center justify-center bg-slate-900 rounded-xl p-3 min-h-[350px] max-h-[70vh] overflow-hidden">
            <img id="arrestMugshotModalImage" src="" alt="Full Mugshot View" class="max-h-[65vh] max-w-full object-contain rounded-lg shadow-lg">
        </div>
        <div class="flex justify-end pt-2">
            <button type="button" onclick="closeArrestMugshotModal()" class="px-5 py-2 bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold rounded-xl transition-all cursor-pointer">
                Close Preview
            </button>
        </div>
    </div>
</div>

<script>
    function switchEditTab(tabNum) {
        const activeClasses = ['bg-white', 'text-emerald-600', 'border-slate-200', 'shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]'];
        const inactiveClasses = ['border-transparent', 'text-slate-500', 'hover:text-slate-900', 'hover:bg-slate-100/80'];

        document.querySelectorAll('.edit-tab-btn').forEach(btn => {
            btn.classList.remove(...activeClasses);
            btn.classList.add(...inactiveClasses);
        });

        document.querySelectorAll('.edit-tab-content').forEach(content => {
            content.classList.add('hidden');
        });

        const activeBtn = document.getElementById('editTabBtn' + tabNum);
        const activeContent = document.getElementById('editTabContent' + tabNum);
        if (activeBtn) {
            activeBtn.classList.remove(...inactiveClasses);
            activeBtn.classList.add(...activeClasses);
        }
        if (activeContent) {
            activeContent.classList.remove('hidden');
        }
    }

    function calculateAgeFromDOB() {
        const dobInput = document.getElementById('newArrestedDOB');
        const ageInput = document.getElementById('newArrestedAge');
        if (dobInput && ageInput) {
            if (dobInput.value) {
                const birthDate = new Date(dobInput.value);
                const today = new Date();
                let age = today.getFullYear() - birthDate.getFullYear();
                const monthDiff = today.getMonth() - birthDate.getMonth();
                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                    age--;
                }
                if (age >= 0 && !isNaN(age)) {
                    ageInput.value = age;
                }
            } else if (!ageInput.value) {
                ageInput.value = '';
            }
        }
    }

    function handleArrestMugshotDragOver(e, dropzoneEl) {
        e.preventDefault();
        e.stopPropagation();
        if (dropzoneEl) dropzoneEl.classList.add('border-emerald-500', 'bg-emerald-50/50');
    }

    function handleArrestMugshotDragLeave(e, dropzoneEl) {
        e.preventDefault();
        e.stopPropagation();
        if (dropzoneEl) dropzoneEl.classList.remove('border-emerald-500', 'bg-emerald-50/50');
    }

    function handleArrestMugshotDrop(e, angleKey) {
        e.preventDefault();
        e.stopPropagation();
        const dropzoneEl = e.currentTarget;
        if (dropzoneEl) dropzoneEl.classList.remove('border-emerald-500', 'bg-emerald-50/50');

        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            const fileInput = document.getElementById(`file-${angleKey}`);
            if (fileInput) {
                fileInput.files = e.dataTransfer.files;
                previewMugshotFileArrest(fileInput, angleKey);
            }
        }
    }

    function triggerMugshotUpload(angleKey) {
        const input = document.getElementById(`file-${angleKey}`);
        if (input) input.click();
    }

    function previewMugshot(event, angleKey) {
        previewMugshotFileArrest(event.target, angleKey);
    }

    function previewMugshotFileArrest(fileInput, angleKey) {
        if (fileInput.files && fileInput.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const dataUrl = e.target.result;
                applyArrestMugshotPreview(dataUrl, angleKey);
            };
            reader.readAsDataURL(fileInput.files[0]);
        }
    }

    function previewMugshotUrlArrest(urlStr, angleKey) {
        const val = (urlStr || '').trim();
        if (val) {
            applyArrestMugshotPreview(val, angleKey);
        } else {
            clearArrestMugshotState(angleKey);
        }
    }

    function applyArrestMugshotPreview(srcUrl, angleKey) {
        const img = document.getElementById(`preview-${angleKey}`);
        const placeholder = document.getElementById(`placeholder-${angleKey}`);
        const actions = document.getElementById(`actions-${angleKey}`);
        const badge = document.getElementById(`badge-${angleKey}`);
        const hidden = document.getElementById(`hidden-${angleKey}`);

        if (img) {
            img.src = srcUrl;
            img.classList.remove('hidden');
        }
        if (placeholder) placeholder.classList.add('hidden');
        if (actions) actions.classList.remove('hidden');
        if (hidden) hidden.value = srcUrl;
        if (badge) {
            badge.innerText = 'Uploaded';
            badge.className = 'text-[9px] font-mono-code font-bold text-emerald-600 uppercase';
        }

        if (typeof activeSuspectIndex !== 'undefined' && activeSuspectIndex >= 0 && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
            const s = suspectsData[activeSuspectIndex];
            s.mugshots = s.mugshots || {};
            if (angleKey === 'front') {
                s.mugshots.front = srcUrl;
                s.mugshots['front-profile'] = srcUrl;
                s.mugshot_front = srcUrl;
            } else if (angleKey === 'left' || angleKey === 'left-profile') {
                s.mugshots.left = srcUrl;
                s.mugshots['left-profile'] = srcUrl;
                s.mugshot_left = srcUrl;
            } else if (angleKey === 'right' || angleKey === 'right-profile') {
                s.mugshots.right = srcUrl;
                s.mugshots['right-profile'] = srcUrl;
                s.mugshot_right = srcUrl;
            }
        }
    }

    function clearArrestMugshotPhoto(angleKey) {
        const fileInput = document.getElementById(`file-${angleKey}`);
        const urlInput = document.getElementById(`url-${angleKey}`);
        if (fileInput) fileInput.value = '';
        if (urlInput) urlInput.value = '';
        clearArrestMugshotState(angleKey);
    }

    function clearArrestMugshotState(angleKey) {
        const img = document.getElementById(`preview-${angleKey}`);
        const placeholder = document.getElementById(`placeholder-${angleKey}`);
        const actions = document.getElementById(`actions-${angleKey}`);
        const badge = document.getElementById(`badge-${angleKey}`);
        const hidden = document.getElementById(`hidden-${angleKey}`);

        if (img) {
            img.src = '';
            img.classList.add('hidden');
        }
        if (placeholder) placeholder.classList.remove('hidden');
        if (actions) actions.classList.add('hidden');
        if (hidden) hidden.value = '';
        if (badge) {
            badge.innerText = 'Not Uploaded';
            badge.className = 'text-[9px] font-mono-code font-bold text-slate-400 uppercase';
        }

        if (typeof activeSuspectIndex !== 'undefined' && activeSuspectIndex >= 0 && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
            const s = suspectsData[activeSuspectIndex];
            s.mugshots = s.mugshots || {};
            if (angleKey === 'front') {
                s.mugshots.front = '';
                s.mugshots['front-profile'] = '';
                s.mugshot_front = '';
            } else if (angleKey === 'left' || angleKey === 'left-profile') {
                s.mugshots.left = '';
                s.mugshots['left-profile'] = '';
                s.mugshot_left = '';
            } else if (angleKey === 'right' || angleKey === 'right-profile') {
                s.mugshots.right = '';
                s.mugshots['right-profile'] = '';
                s.mugshot_right = '';
            }
        }
    }

    function openArrestMugshotModal(imgSrc, titleText) {
        const modal = document.getElementById('arrestMugshotLightboxModal');
        const modalImg = document.getElementById('arrestMugshotModalImage');
        const modalTitle = document.getElementById('arrestMugshotModalTitle');
        if (modal && modalImg) {
            modalImg.src = imgSrc;
            if (modalTitle) modalTitle.innerText = titleText || 'Facial Biometric High-Res View';
            modal.classList.remove('hidden');
            modal.style.display = 'flex';
        }
    }

    function closeArrestMugshotModal() {
        const modal = document.getElementById('arrestMugshotLightboxModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.style.display = 'none';
        }
    }

    function toggleEditOperationTypeDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('operationTypeDropdownMenu');
        const chevron = document.getElementById('opTypeChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('operationTypeDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditOperationType(val, label, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('operationTypeSelect');
        const labelEl = document.getElementById('selectedOpTypeLabel');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            if (!val) {
                labelEl.className = 'font-bold text-slate-400 text-xs';
            } else {
                labelEl.className = 'font-extrabold text-slate-900 text-xs';
            }
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* PRIORITY DROPDOWN HANDLERS */
    function toggleEditPriorityDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('priorityDropdownMenu');
        const chevron = document.getElementById('priorityChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('priorityDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditPriority(val, label, dotClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('casePrioritySelect');
        const labelEl = document.getElementById('selectedPriorityLabel');
        const dotEl = document.getElementById('selectedPriorityDot');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) labelEl.textContent = label;
        if (dotEl) dotEl.className = `w-2.5 h-2.5 rounded-full ${dotClass} shrink-0 shadow-xs`;
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* GENDER DROPDOWN HANDLERS */
    function toggleEditGenderDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('genderDropdownMenu');
        const chevron = document.getElementById('genderChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('genderDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditGender(val, label, symbol, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('genderSelect');
        const labelEl = document.getElementById('selectedGenderLabel');
        const symbolEl = document.getElementById('selectedGenderSymbol');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (symbolEl) {
            symbolEl.textContent = symbol;
            symbolEl.className = `w-5 h-5 rounded-full ${badgeClass} flex items-center justify-center text-[10px] font-bold shrink-0`;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* MARITAL STATUS DROPDOWN HANDLERS */
    function toggleEditMaritalDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('maritalDropdownMenu');
        const chevron = document.getElementById('maritalChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('maritalDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditMarital(val, label, code, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('maritalSelect');
        const labelEl = document.getElementById('selectedMaritalLabel');
        const codeEl = document.getElementById('selectedMaritalCode');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (codeEl) {
            codeEl.textContent = code;
            codeEl.className = `w-6 h-5 rounded-md ${badgeClass} flex items-center justify-center text-[9px] font-mono-code font-extrabold shrink-0`;
        }

        const relBox = document.getElementById('relationshipDetailsBox');
        const relTitle = document.getElementById('relationshipTitle');
        const relSubtitle = document.getElementById('relationshipSubtitle');
        const mLower = (val || '').toLowerCase();

        if (relBox) {
            if (mLower.includes('married') || mLower.includes('dating') || mLower.includes('relationship')) {
                relBox.classList.remove('hidden');
                if (relTitle) {
                    relTitle.innerText = (mLower.includes('dating') || mLower.includes('relationship')) ? 'Dating / Relationship Partner Details' : 'Spouse Information (Marriage Record)';
                }
                if (relSubtitle) {
                    relSubtitle.innerText = (mLower.includes('dating') || mLower.includes('relationship')) ? 'Mandatory record for suspect dating partner identity, phone contact, and residence' : 'Mandatory record for suspect legal spouse identity, phone contact, and occupation';
                }
            } else {
                relBox.classList.add('hidden');
            }
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* EXHIBIT CATEGORY DROPDOWN HANDLERS */
    function toggleEditCategoryDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('categoryDropdownMenu');
        const chevron = document.getElementById('categoryChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('categoryDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditCategory(val, label, badge, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('exhibitCategorySelect');
        const labelEl = document.getElementById('selectedCategoryLabel');
        const badgeEl = document.getElementById('selectedCategoryBadge');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (badgeEl) {
            badgeEl.textContent = badge;
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass} shrink-0`;
        }

        const liveCatBadge = document.getElementById('tab2_live_cat_badge');
        const liveCatText = document.getElementById('tab2_live_cat_text');
        if (liveCatBadge) {
            liveCatBadge.textContent = badge;
            liveCatBadge.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass}`;
        }
        if (liveCatText) {
            liveCatText.textContent = label;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* PACKAGING UNIT TYPE DROPDOWN HANDLERS */
    function toggleEditUnitDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('unitDropdownMenu');
        const chevron = document.getElementById('unitChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('unitDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditUnit(val, label, code, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('seizureUnitSelect');
        const labelEl = document.getElementById('selectedUnitLabel');
        const badgeEl = document.getElementById('selectedUnitBadge');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (badgeEl) {
            badgeEl.textContent = code;
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass} shrink-0`;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
        if (typeof syncExhibitToLabAndSelector === 'function') {
            syncExhibitToLabAndSelector();
        }
    }

    /* CONFIRMATORY TEST STATUS DROPDOWN HANDLERS */
    function toggleEditConfirmatoryStatusDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('confirmatoryStatusDropdownMenu');
        const chevron = document.getElementById('confirmatoryStatusChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('confirmatoryStatusDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function syncYesNoPillStyles(yesBtnId, noBtnId, isYes) {
        const yesBtn = document.getElementById(yesBtnId);
        const noBtn = document.getElementById(noBtnId);
        const activeYes = ['bg-white', 'text-emerald-600', 'border-slate-200', 'shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]'];
        const activeNo = ['bg-white', 'text-red-600', 'border-slate-200', 'shadow-[0_4px_12px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)]'];
        const inactive = ['border-transparent', 'text-slate-500', 'hover:text-slate-900', 'hover:bg-slate-100/80'];

        if (yesBtn) {
            yesBtn.classList.remove(...activeYes, ...activeNo, ...inactive);
            yesBtn.classList.add(...(isYes ? activeYes : inactive));
        }
        if (noBtn) {
            noBtn.classList.remove(...activeYes, ...activeNo, ...inactive);
            noBtn.classList.add(...(!isYes ? activeNo : inactive));
        }
    }

    function selectEditConfirmatoryPill(choice) {
        const isYes = choice === 'YES';
        const yesBox = document.getElementById('editConfirmatoryYes');
        const noBox = document.getElementById('editConfirmatoryNo');
        if (yesBox) yesBox.checked = isYes;
        if (noBox) noBox.checked = !isYes;
        toggleEditConfirmatoryCheckbox(choice);
    }

    function selectEditPresumptivePill(choice) {
        const isYes = choice === 'YES';
        const yesBox = document.getElementById('editPresumptiveYes');
        const noBox = document.getElementById('editPresumptiveNo');
        if (yesBox) yesBox.checked = isYes;
        if (noBox) noBox.checked = !isYes;
        toggleEditPresumptiveCheckbox(choice);
    }

    function toggleEditConfirmatoryCheckbox(choice) {
        const yesBox = document.getElementById('editConfirmatoryYes');
        const noBox = document.getElementById('editConfirmatoryNo');
        const hiddenInput = document.getElementById('confirmatoryStatusSelect');
        const sampleWeightBox = document.getElementById('sampleWeightContainer');
        const liveConfStatus = document.getElementById('tab3_live_conf_status');

        if (choice === 'YES') {
            if (yesBox && !yesBox.checked && noBox && !noBox.checked) {
                yesBox.checked = true;
            }
            if (yesBox && yesBox.checked) {
                if (noBox) noBox.checked = false;
                if (hiddenInput) hiddenInput.value = 'YES';
                if (sampleWeightBox) sampleWeightBox.classList.remove('hidden');
                if (liveConfStatus) liveConfStatus.textContent = 'CONFIRMED POSITIVE';
                syncYesNoPillStyles('editConfirmatoryYesBtn', 'editConfirmatoryNoBtn', true);
            } else {
                if (noBox) noBox.checked = true;
                if (hiddenInput) hiddenInput.value = 'NO';
                if (sampleWeightBox) sampleWeightBox.classList.add('hidden');
                if (liveConfStatus) liveConfStatus.textContent = 'UNCONFIRMED';
                syncYesNoPillStyles('editConfirmatoryYesBtn', 'editConfirmatoryNoBtn', false);
            }
        } else {
            if (noBox && !noBox.checked && yesBox && !yesBox.checked) {
                noBox.checked = true;
            }
            if (noBox && noBox.checked) {
                if (yesBox) yesBox.checked = false;
                if (hiddenInput) hiddenInput.value = 'NO';
                if (sampleWeightBox) sampleWeightBox.classList.add('hidden');
                if (liveConfStatus) liveConfStatus.textContent = 'UNCONFIRMED';
                syncYesNoPillStyles('editConfirmatoryYesBtn', 'editConfirmatoryNoBtn', false);
            } else {
                if (yesBox) yesBox.checked = true;
                if (hiddenInput) hiddenInput.value = 'YES';
                if (sampleWeightBox) sampleWeightBox.classList.remove('hidden');
                if (liveConfStatus) liveConfStatus.textContent = 'CONFIRMED POSITIVE';
                syncYesNoPillStyles('editConfirmatoryYesBtn', 'editConfirmatoryNoBtn', true);
            }
        }
    }

    function toggleEditPresumptiveCheckbox(choice) {
        const yesBox = document.getElementById('editPresumptiveYes');
        const noBox = document.getElementById('editPresumptiveNo');
        const hiddenInput = document.getElementById('presReactionSelect');

        if (choice === 'YES') {
            if (yesBox && !yesBox.checked && noBox && !noBox.checked) {
                yesBox.checked = true;
            }
            if (yesBox && yesBox.checked) {
                if (noBox) noBox.checked = false;
                if (hiddenInput) hiddenInput.value = 'YES (Positive Colorimetric Reaction)';
                syncYesNoPillStyles('editPresumptiveYesBtn', 'editPresumptiveNoBtn', true);
            } else {
                if (noBox) noBox.checked = true;
                if (hiddenInput) hiddenInput.value = 'NO (Negative Reaction)';
                syncYesNoPillStyles('editPresumptiveYesBtn', 'editPresumptiveNoBtn', false);
            }
        } else {
            if (noBox && !noBox.checked && yesBox && !yesBox.checked) {
                noBox.checked = true;
            }
            if (noBox && noBox.checked) {
                if (yesBox) yesBox.checked = false;
                if (hiddenInput) hiddenInput.value = 'NO (Negative Reaction)';
                syncYesNoPillStyles('editPresumptiveYesBtn', 'editPresumptiveNoBtn', false);
            } else {
                if (yesBox) yesBox.checked = true;
                if (hiddenInput) hiddenInput.value = 'YES (Positive Colorimetric Reaction)';
                syncYesNoPillStyles('editPresumptiveYesBtn', 'editPresumptiveNoBtn', true);
            }
        }
        syncPresumptiveSummaryText();
    }

    function selectEditConfirmatoryStatus(val, label, dotClass, e) {
        if (e) e.stopPropagation();
        const isYes = String(val || '').toUpperCase() !== 'NO';
        const yesBox = document.getElementById('editConfirmatoryYes');
        const noBox = document.getElementById('editConfirmatoryNo');
        if (yesBox) yesBox.checked = isYes;
        if (noBox) noBox.checked = !isYes;
        toggleEditConfirmatoryCheckbox(isYes ? 'YES' : 'NO');
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* CONFIRMED SUBSTANCE DROPDOWN HANDLERS */
    function toggleEditSubstanceDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('substanceDropdownMenu');
        const chevron = document.getElementById('substanceChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('substanceDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditSubstance(val, label, code, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('confirmatorySubstanceSelect');
        const labelEl = document.getElementById('selectedSubstanceLabel');
        const badgeEl = document.getElementById('selectedSubstanceBadge');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (badgeEl) {
            badgeEl.textContent = code;
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass} shrink-0`;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    /* PRESUMPTIVE TEST REACTION DROPDOWN HANDLERS */
    function toggleEditPresReactionDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('presReactionDropdownMenu');
        const chevron = document.getElementById('presReactionChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('presReactionDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditPresReaction(val, label, dotClass, e) {
        if (e) e.stopPropagation();
        const isNo = String(val || '').toUpperCase().startsWith('NO');
        const yesBox = document.getElementById('editPresumptiveYes');
        const noBox = document.getElementById('editPresumptiveNo');
        if (yesBox) yesBox.checked = !isNo;
        if (noBox) noBox.checked = isNo;
        const hiddenInput = document.getElementById('presReactionSelect');
        if (hiddenInput) hiddenInput.value = val;
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
        syncPresumptiveSummaryText();
    }

    /* PRESUMPTIVE PRESENCE OF DROPDOWN HANDLERS */
    function toggleEditPresPresenceDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('presPresenceDropdownMenu');
        const chevron = document.getElementById('presPresenceChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('presPresenceDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditPresPresence(val, label, code, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('presPresenceSelect');
        const labelEl = document.getElementById('selectedPresPresenceLabel');
        const badgeEl = document.getElementById('selectedPresPresenceBadge');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (badgeEl) {
            badgeEl.textContent = code;
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass} shrink-0`;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
        syncPresumptiveSummaryText();
    }

    /* MULTI-SPECIMEN PRESUMPTIVE TEST ROW HANDLERS */
    function addEditPresumptiveTestRow() {
        const container = document.getElementById('editPresumptiveTestRowsContainer');
        if (!container) return;

        const rows = container.querySelectorAll('.edit-presumptive-row');
        const newIdx = rows.length + 1;

        const rowDiv = document.createElement('div');
        rowDiv.className = 'edit-presumptive-row p-3 bg-white rounded-xl border border-slate-200 shadow-2xs space-y-2';
        rowDiv.innerHTML = `
            <div class="flex items-center justify-between text-[11px] font-extrabold text-slate-700 uppercase font-mono-code">
                <span class="edit-test-row-title">Test Result #${newIdx}</span>
                <button type="button" onclick="removeEditPresumptiveTestRow(this)" class="remove-edit-test-row-btn px-2 py-0.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg text-[10px] font-bold border border-transparent hover:border-red-200 transition-colors cursor-pointer">
                    &times; Remove
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                        Presence of <span class="text-red-600 font-bold">*</span>
                    </label>
                    <input 
                        type="text" 
                        class="edit-pres-presence-input w-full px-3 py-2 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs" 
                        oninput="syncPresumptiveSummaryText()" 
                        onchange="syncPresumptiveSummaryText()" 
                        placeholder="e.g. Cocaine, Heroin, THC, Methamphetamine"
                    >
                </div>
                <div>
                    <label class="block text-slate-800 font-extrabold text-[11px] tracking-wider uppercase mb-1">
                        Percentage (%) <span class="text-red-600 font-bold">*</span>
                    </label>
                    <div class="flex items-center rounded-xl shadow-2xs overflow-hidden">
                        <input 
                            type="text" 
                            class="edit-pres-purity-input w-full pl-3 pr-2 py-2 bg-white border border-y border-l border-slate-300 rounded-l-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 font-mono-code" 
                            oninput="syncPresumptiveSummaryText()" 
                            onchange="syncPresumptiveSummaryText()" 
                            placeholder="e.g. 85.5"
                        >
                        <span class="inline-flex items-center px-3 py-2 bg-slate-100 border border-slate-300 rounded-r-xl text-slate-700 font-extrabold text-xs font-mono-code shrink-0">%</span>
                    </div>
                </div>
            </div>
        `;
        container.appendChild(rowDiv);
        updateEditPresumptiveRemoveButtons();
        syncPresumptiveSummaryText();
    }

    function removeEditPresumptiveTestRow(btn) {
        const row = btn.closest('.edit-presumptive-row');
        if (row) {
            row.remove();
            reindexEditPresumptiveTestRows();
            updateEditPresumptiveRemoveButtons();
            syncPresumptiveSummaryText();
        }
    }

    function reindexEditPresumptiveTestRows() {
        const container = document.getElementById('editPresumptiveTestRowsContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.edit-presumptive-row');
        rows.forEach((row, idx) => {
            const titleSpan = row.querySelector('.edit-test-row-title');
            if (titleSpan) titleSpan.innerText = `Test Result #${idx + 1}`;
        });
    }

    function updateEditPresumptiveRemoveButtons() {
        const container = document.getElementById('editPresumptiveTestRowsContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.edit-presumptive-row');
        rows.forEach(row => {
            const btn = row.querySelector('.remove-edit-test-row-btn');
            if (btn) {
                if (rows.length > 1) {
                    btn.classList.remove('hidden');
                } else {
                    btn.classList.add('hidden');
                }
            }
        });
    }

    function syncPresumptiveSummaryText() {
        const reactionInput = document.getElementById('presReactionSelect');
        const reaction = reactionInput ? reactionInput.value : '';
        const textarea = document.getElementById('presumptiveResultTextarea');
        const detailsContainer = document.getElementById('editPresumptiveDetailsContainer');
        
        if (reaction.startsWith('NO')) {
            if (textarea) textarea.value = 'NO (Negative Reaction)';
            if (detailsContainer) detailsContainer.classList.add('hidden');
            return;
        } else {
            if (detailsContainer) detailsContainer.classList.remove('hidden');
        }

        if (!textarea) return;

        const container = document.getElementById('editPresumptiveTestRowsContainer');
        if (!container) return;

        const rows = container.querySelectorAll('.edit-presumptive-row');
        let results = [];

        rows.forEach((row, idx) => {
            const presenceInput = row.querySelector('.edit-pres-presence-input');
            const purityInput = row.querySelector('.edit-pres-purity-input');

            const presence = presenceInput ? presenceInput.value.trim() : '';
            let purity = purityInput ? purityInput.value.trim() : '';

            let parts = [];
            if (presence) parts.push(`Presence of: ${presence}`);
            if (purity) parts.push(`Purity/Percentage: ${purity}`);

            if (parts.length > 0) {
                if (rows.length > 1) {
                    results.push(`[${idx + 1}] ${parts.join(' - ')}`);
                } else {
                    results.push(parts.join(' - '));
                }
            }
        });

        if (results.length > 0) {
            textarea.value = `YES (${results.join('; ')})`;
        } else {
            textarea.value = '';
        }
    }

    /* TEST METHODS USED DROPDOWN HANDLERS */
    function toggleEditTestMethodDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('testMethodDropdownMenu');
        const chevron = document.getElementById('testMethodChevron');
        if (!menu) return;
        const isHidden = menu.classList.contains('hidden');
        closeAllEditCustomDropdowns('testMethodDropdownMenu');
        if (isHidden) {
            menu.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
        }
    }

    function selectEditTestMethod(val, label, code, badgeClass, e) {
        if (e) e.stopPropagation();
        const hiddenInput = document.getElementById('testMethodSelect');
        const labelEl = document.getElementById('selectedTestMethodLabel');
        const badgeEl = document.getElementById('selectedTestMethodBadge');
        
        if (hiddenInput) hiddenInput.value = val;
        if (labelEl) {
            labelEl.textContent = label;
            labelEl.className = val ? 'font-extrabold text-slate-900 text-xs' : 'font-bold text-slate-400 text-xs';
        }
        if (badgeEl) {
            badgeEl.textContent = code;
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-mono-code font-extrabold border ${badgeClass} shrink-0`;
        }
        
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    }

    function closeAllEditCustomDropdowns(exceptId = null) {
        const dropdowns = ['operationTypeDropdownMenu', 'priorityDropdownMenu', 'genderDropdownMenu', 'maritalDropdownMenu', 'categoryDropdownMenu', 'unitDropdownMenu', 'confirmatoryStatusDropdownMenu', 'substanceDropdownMenu', 'presReactionDropdownMenu', 'testMethodDropdownMenu'];
        const chevrons = {
            'operationTypeDropdownMenu': 'opTypeChevron', 
            'priorityDropdownMenu': 'priorityChevron', 
            'genderDropdownMenu': 'genderChevron', 
            'maritalDropdownMenu': 'maritalChevron',
            'categoryDropdownMenu': 'categoryChevron',
            'unitDropdownMenu': 'unitChevron',
            'confirmatoryStatusDropdownMenu': 'confirmatoryStatusChevron',
            'substanceDropdownMenu': 'substanceChevron',
            'presReactionDropdownMenu': 'presReactionChevron',
            'testMethodDropdownMenu': 'testMethodChevron'
        };
        
        dropdowns.forEach(id => {
            if (id !== exceptId) {
                const menu = document.getElementById(id);
                const chevron = document.getElementById(chevrons[id]);
                if (menu) menu.classList.add('hidden');
                if (chevron) chevron.classList.remove('rotate-180');
            }
        });
    }

    /* DETECTED SUBSTANCES DYNAMIC ROWS & AUTO-CALCULATED RESERVED WEIGHT HANDLERS */
    function updateDetectedSubstanceRemoveButtons() {
        const container = document.getElementById('detectedSubstancesListContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.detected-substance-row');
        rows.forEach(r => {
            const btn = r.querySelector('button[onclick*="removeDetectedSubstanceRow"]');
            if (btn) {
                if (rows.length <= 1) {
                    btn.classList.add('hidden');
                    btn.style.display = 'none';
                } else {
                    btn.classList.remove('hidden');
                    btn.style.display = '';
                }
            }
        });
    }

    function addEditScreeningMethodRow(value = '') {
        const container = document.getElementById('editScreeningMethodsContainer');
        if (!container) return;
        const canEdit = @json($canEditLab);
        const readonlyAttr = canEdit ? '' : 'readonly';
        const removeBtnHtml = canEdit ? `<button type="button" onclick="removeEditScreeningMethodRow(this)" class="remove-edit-screening-method-btn px-2.5 py-2 bg-red-50 hover:bg-red-100 text-red-600 rounded-xl border border-red-200 text-xs font-bold shrink-0 cursor-pointer">Remove</button>` : '';
        const row = document.createElement('div');
        row.className = 'edit-screening-method-row flex items-center space-x-2';
        row.innerHTML = `
            <input type="text" name="screening_method[]" ${readonlyAttr} placeholder="e.g. Gas Chromatography-Mass Spectrometry (GC-MS), FTIR, Raman..." class="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl font-extrabold text-slate-900 text-xs focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 shadow-2xs font-mono-code placeholder:text-slate-400">
            ${removeBtnHtml}
        `;
        row.querySelector('input').value = value || '';
        container.appendChild(row);
        syncEditScreeningMethodRemoveButtons();
    }

    function removeEditScreeningMethodRow(btn) {
        const container = document.getElementById('editScreeningMethodsContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.edit-screening-method-row');
        if (rows.length <= 1) return;
        btn.closest('.edit-screening-method-row')?.remove();
        syncEditScreeningMethodRemoveButtons();
    }

    function syncEditScreeningMethodRemoveButtons() {
        const container = document.getElementById('editScreeningMethodsContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.edit-screening-method-row');
        rows.forEach(r => {
            const btn = r.querySelector('.remove-edit-screening-method-btn');
            if (btn) btn.classList.toggle('hidden', rows.length <= 1);
        });
    }

    function addDetectedSubstanceRow(substance = '', percentage = '') {
        const container = document.getElementById('detectedSubstancesListContainer');
        if (!container) return;
        const canEdit = @json($canEditLab);
        const readonlyAttr = canEdit ? '' : 'readonly';
        const removeBtnHtml = canEdit ? `
            <button type="button" onclick="removeDetectedSubstanceRow(this)" class="mt-2 sm:mt-5 px-2.5 py-1 bg-red-50 hover:bg-red-100 text-red-600 rounded-lg border border-red-200 font-bold text-xs transition-colors shrink-0 cursor-pointer" title="Remove Row">
                Remove
            </button>
        ` : '';

        const rowDiv = document.createElement('div');
        rowDiv.className = 'detected-substance-row flex flex-col sm:flex-row items-center gap-3 bg-white p-3 rounded-xl border border-slate-300 shadow-2xs animate-in fade-in duration-200';
        rowDiv.innerHTML = `
            <div class="flex-1 w-full">
                <label class="block text-slate-700 font-bold text-[10px] uppercase mb-1">Substance / Compound Detected <span class="text-red-600 font-bold">*</span></label>
                <input type="text" name="detected_substances[][name]" class="detected-substance-name w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-lg text-slate-900 font-extrabold text-xs focus:outline-none focus:border-emerald-600 font-sans" placeholder="e.g. Cocaine Hydrochloride" value="${substance}" ${readonlyAttr}>
            </div>
            <div class="w-full sm:w-48">
                <label class="block text-slate-700 font-bold text-[10px] uppercase mb-1">Purity / Percentage <span class="text-red-600 font-bold">*</span></label>
                <div class="flex items-center rounded-lg overflow-hidden shadow-2xs">
                    <input type="text" name="detected_substances[][percentage]" class="detected-substance-percent w-full pl-3 pr-2 py-2 bg-slate-50 border border-y border-l border-slate-300 rounded-l-lg text-slate-900 font-extrabold text-xs focus:outline-none focus:border-emerald-600 font-mono-code" placeholder="e.g. 85.4" value="${percentage}" ${readonlyAttr}>
                    <span class="inline-flex items-center px-2.5 py-2 bg-slate-200/80 border border-slate-300 rounded-r-lg text-slate-700 font-extrabold text-xs font-mono-code shrink-0">%</span>
                </div>
            </div>
            ${removeBtnHtml}
        `;
        container.appendChild(rowDiv);
        updateDetectedSubstanceRemoveButtons();
    }

    function removeDetectedSubstanceRow(btn) {
        const container = document.getElementById('detectedSubstancesListContainer');
        if (container) {
            const rows = container.querySelectorAll('.detected-substance-row');
            if (rows.length <= 1) return;
        }
        const row = btn.closest('.detected-substance-row');
        if (row) {
            row.remove();
            updateDetectedSubstanceRemoveButtons();
        }
    }

    function toKg(num, unit) {
        if (!unit) return null;
        const u = unit.toLowerCase();
        if (u === 'kg') return num;
        if (u === 'g') return num / 1000;
        if (u === 'mg') return num / 1000000;
        if (u === 'lb') return num * 0.453592;
        return null;
    }

    function formatNum(num) {
        if (num < 0) num = 0;
        const rounded = Math.round(num * 10000) / 10000;
        return rounded.toString();
    }

    function findWeightChunk(parts) {
        if (!parts || parts.length === 0) return '';
        for (let i = parts.length - 1; i >= 0; i--) {
            const lower = parts[i].toLowerCase();
            if (/\b(kg|kgs|kilogram|kilograms|g|gm|gms|gram|grams|mg|mgs|milligram|milligrams|lb|lbs|pound|pounds)\b/i.test(lower) || /\d\s*(kg|g|mg|lb)\b/i.test(lower)) {
                return parts[i];
            }
        }
        for (let i = parts.length - 1; i >= 0; i--) {
            if (/[\d]+/.test(parts[i])) {
                return parts[i];
            }
        }
        return parts[parts.length - 1];
    }

    function parseParts(str) {
        return str.split('/').map(p => p.trim()).filter(p => p.length > 0);
    }

    function parseQtyAndUnit(chunk) {
        if (!chunk) return null;
        const numMatch = chunk.match(/([\d]+(?:\.[\d]+)?)/);
        if (!numMatch) return null;
        const num = parseFloat(numMatch[1]);
        if (isNaN(num)) return null;

        const lower = chunk.toLowerCase();
        let unit = '';

        if (/\b(kg|kgs|kilogram|kilograms)\b/i.test(lower) || /\d\s*kg\b/i.test(lower)) {
            unit = 'kg';
        } else if (/\b(mg|mgs|milligram|milligrams)\b/i.test(lower) || /\d\s*mg\b/i.test(lower)) {
            unit = 'mg';
        } else if (/\b(g|gm|gms|gram|grams)\b/i.test(lower) || /\d\s*g\b/i.test(lower)) {
            unit = 'g';
        } else if (/\b(lb|lbs|pound|pounds)\b/i.test(lower) || /\d\s*lb\b/i.test(lower)) {
            unit = 'lb';
        } else {
            const idx = chunk.indexOf(numMatch[1]);
            if (idx !== -1) {
                const afterNum = chunk.substring(idx + numMatch[1].length).trim();
                if (afterNum) unit = afterNum;
            }
        }
        return { num, unit };
    }

    function computeReservedSample(grossStr, takenStr) {
        if (!grossStr || typeof grossStr !== 'string' || !grossStr.trim()) {
            return { reserved: '0', isOverflow: false };
        }

        const grossParts = parseParts(grossStr);
        let targetGrossChunk = findWeightChunk(grossParts);
        const gParsed = parseQtyAndUnit(targetGrossChunk);

        const defaultReserved = (gParsed && gParsed.unit) ? `0 ${gParsed.unit}` : '0';

        if (!takenStr || typeof takenStr !== 'string' || !takenStr.trim()) {
            return { reserved: defaultReserved, isOverflow: false };
        }

        const takenParts = parseParts(takenStr);
        let targetTakenChunk = findWeightChunk(takenParts);
        const tParsed = parseQtyAndUnit(targetTakenChunk);

        if (!gParsed || !tParsed) {
            return { reserved: defaultReserved, isOverflow: false };
        }

        let gKg = toKg(gParsed.num, gParsed.unit);
        let tKg = toKg(tParsed.num, tParsed.unit);

        if (gKg !== null && tKg === null && !tParsed.unit) {
            tKg = toKg(tParsed.num, gParsed.unit);
        }

        if (gKg !== null && tKg !== null) {
            if (tKg > gKg) {
                return { reserved: defaultReserved, isOverflow: true };
            }
            const diffKg = gKg - tKg;
            const gU = gParsed.unit.toLowerCase();
            let resVal = '0';
            if (gU === 'g' || gU === 'gm' || gU === 'gram' || gU === 'grams') {
                resVal = formatNum(diffKg * 1000) + (gParsed.unit ? ' ' + gParsed.unit : '');
            } else if (gU === 'mg' || gU === 'milligram' || gU === 'milligrams') {
                resVal = formatNum(diffKg * 1000000) + (gParsed.unit ? ' ' + gParsed.unit : '');
            } else {
                resVal = formatNum(diffKg) + (gParsed.unit ? ' ' + gParsed.unit : '');
            }
            return { reserved: resVal, isOverflow: false };
        } else {
            if (tParsed.num > gParsed.num) {
                return { reserved: defaultReserved, isOverflow: true };
            }
            const diff = gParsed.num - tParsed.num;
            const unit = gParsed.unit || tParsed.unit;
            return { reserved: formatNum(diff) + (unit ? ' ' + unit : ''), isOverflow: false };
        }
    }

    function updateSampleWeightReserved() {
        const grossInput = document.getElementById('sampleWeightGross');
        const takenInput = document.getElementById('sampleWeightTaken');
        const reservedInput = document.getElementById('sampleWeightReserved');
        const errorMsgEl = document.getElementById('sampleWeightTakenError');

        if (!grossInput || !reservedInput) return;

        const grossStr = grossInput.value || '';
        const takenStr = takenInput ? takenInput.value : '';

        const result = computeReservedSample(grossStr, takenStr);

        reservedInput.value = result.reserved;

        if (result.isOverflow) {
            if (errorMsgEl) errorMsgEl.classList.remove('hidden');
            if (takenInput) {
                takenInput.classList.add('border-red-500', 'ring-2', 'ring-red-500/20');
            }
        } else {
            if (errorMsgEl) errorMsgEl.classList.add('hidden');
            if (takenInput) {
                takenInput.classList.remove('border-red-500', 'ring-2', 'ring-red-500/20');
            }
        }
    }

    document.addEventListener('click', function(e) {
        const catLow = String(val || '').toLowerCase();
        const devicesPanel = document.getElementById('editDevicesFieldsPanel');
        const weaponsPanel = document.getElementById('editWeaponsFieldsPanel');
        const ammoCard = document.getElementById('card_ammunition_details');
        const vehiclesPanel = document.getElementById('editVehiclesFieldsPanel');

        if (devicesPanel) devicesPanel.classList.toggle('hidden', !(catLow.includes('digital') || catLow.includes('electronic') || catLow.includes('phone')));
        if (weaponsPanel) weaponsPanel.classList.toggle('hidden', !(catLow.includes('weapon') || catLow.includes('firearm') || catLow.includes('gun')));
        if (ammoCard) ammoCard.classList.toggle('hidden', !(catLow.includes('ammo') || catLow.includes('ammunition')));
        if (vehiclesPanel) vehiclesPanel.classList.toggle('hidden', !(catLow.includes('vehicle') || catLow.includes('car') || catLow.includes('transport')));

        closeAllEditCustomDropdowns();
    });

    /* MULTI-SUSPECT & LINKED EXHIBIT STATE MANAGEMENT */
    const suspectsData = @json($suspectsList);
    const exhibitsData = @json($exhibitsList);
    const labsData = @json($labsList);
    let activeSuspectIndex = -1;

    function saveCurrentSuspectState() {
        if (!suspectsData[activeSuspectIndex]) return;
        const s = suspectsData[activeSuspectIndex];

        // 1. Personal details (independent per suspect)
        const newName = document.getElementById('input_suspect_name')?.value || '';
        const titleInput = document.querySelector('input[name="title"]');

        if (titleInput && s.last_known_name && s.last_known_name !== newName) {
            const oldName = s.last_known_name;
            let curTitle = titleInput.value;
            if (curTitle && oldName) {
                const escapeRegex = (str) => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const re = new RegExp('\\b' + escapeRegex(oldName) + '\\b', 'g');
                if (re.test(curTitle)) {
                    curTitle = curTitle.replace(re, newName);
                } else if (curTitle.includes(oldName)) {
                    curTitle = curTitle.replaceAll(oldName, newName);
                }
                titleInput.value = curTitle;
            }
        }

        s.suspect_name = newName;
        s.last_known_name = newName;
        s.suspect_alias = document.getElementById('input_suspect_alias')?.value || '';
        s.ghana_card = document.getElementById('input_ghana_card')?.value || '';
        s.gender = document.getElementById('genderSelect')?.value || 'Male';
        s.dob = document.getElementById('newArrestedDOB')?.value || '';
        s.age = document.getElementById('newArrestedAge')?.value || '';
        s.height = document.getElementById('input_height')?.value || '';
        s.height_unit = document.getElementById('input_height_unit')?.value || 'CM';
        s.eye_color = document.getElementById('input_eye_color')?.value || '';
        s.nationality = document.getElementById('input_nationality')?.value || '';
        s.place_of_birth = document.getElementById('input_place_of_birth')?.value || '';
        s.pob = document.getElementById('input_place_of_birth')?.value || '';
        s.hometown = document.getElementById('input_hometown')?.value || '';
        s.phone = document.getElementById('input_phone')?.value || '';
        s.arrest_date = document.getElementById('input_arrest_date')?.value || '';
        s.arrest_time = document.getElementById('input_arrest_time')?.value || '';
        s.address = document.getElementById('input_address')?.value || '';
        s.raid_location = document.getElementById('input_raid_location')?.value || '';
        s.marital_status = document.getElementById('maritalSelect')?.value || 'Single';
        s.spouse_name = document.getElementById('input_spouse_name')?.value || '';
        s.spouse_phone = document.getElementById('input_spouse_phone')?.value || '';
        s.spouse_info = document.getElementById('input_spouse_info')?.value || '';
        s.partner_name = s.spouse_name;
        s.partner_phone = s.spouse_phone;
        s.partner_info = s.spouse_info;
        s.children_count = document.getElementById('input_children_count')?.value || '0';
        s.has_children = parseInt(s.children_count) > 0;
        s.dependents = parseInt(s.children_count) > 0 ? (s.children_count + ' Kids') : 'N/A';
        s.spouse_summary = s.spouse_name ? (`Spouse: ${s.spouse_name}` + (s.spouse_phone ? ` (${s.spouse_phone})` : '') + (s.spouse_info ? ` - ${s.spouse_info}` : '')) : 'N/A';
        s.holding_facility = document.getElementById('input_holding_facility')?.value || '';
        s.offense_description = document.getElementById('input_offense_description')?.value || '';

        // Mugshots
        s.mugshots = s.mugshots || {};
        const frontVal = document.getElementById('hidden-front')?.value || '';
        const leftVal = document.getElementById('hidden-left-profile')?.value || '';
        const rightVal = document.getElementById('hidden-right-profile')?.value || '';

        s.mugshots.front = frontVal;
        s.mugshots['front-profile'] = frontVal;
        s.mugshot_front = frontVal;

        s.mugshots.left = leftVal;
        s.mugshots['left-profile'] = leftVal;
        s.mugshot_left = leftVal;

        s.mugshots.right = rightVal;
        s.mugshots['right-profile'] = rightVal;
        s.mugshot_right = rightVal;

        // 2. Exhibit details (saved to shared exhibitsData[exIdx])
        const exIdx = typeof s.exhibit_index !== 'undefined' ? s.exhibit_index : 0;
        if (exhibitsData[exIdx]) {
            const ex = exhibitsData[exIdx];
            ex.seizure_name_drug = document.getElementById('input_seizure_name_drug')?.value || '';
            ex.exhibit_category = document.getElementById('exhibitCategorySelect')?.value || '';
            ex.seizure_quantity = document.getElementById('input_seizure_quantity')?.value || '';
            ex.seizure_weight = document.getElementById('input_seizure_weight')?.value || '';
            ex.seizure_unit = document.getElementById('seizureUnitSelect')?.value || '';
            ex.seizure_packaging = document.getElementById('input_seizure_packaging')?.value || '';
            ex.seizure_reason = document.getElementById('input_seizure_reason')?.value || '';
            ex.contents = document.getElementById('input_seizure_contents')?.value || '';
            ex.seizure_value = document.getElementById('newSeizureValue')?.value || '';
            ex.seizure_concealment = document.getElementById('newSeizureConcealment')?.value || '';
            ex.seizure_date = document.getElementById('newSeizureDate')?.value || '';
            ex.seizure_time = document.getElementById('newSeizureTime')?.value || '';
            ex.source_of_exhibits = document.getElementById('newSeizureSourceOfExhibits')?.value || '';
            ex.investigating_officer = document.getElementById('newSeizureInvestigatingOfficer')?.value || '';
            ex.source_requesting_unit = document.getElementById('newSeizureSourceRequestingUnit')?.value || '';
            ex.exhibit_remark = document.getElementById('newSeizureRemark')?.value || '';
            ex.other_exhibit_description = document.getElementById('newOtherExhibitDescription')?.value || '';
            ex.dev_serial_no = document.getElementById('newDevSerialNo')?.value || '';
            ex.dev_imei_1 = document.getElementById('newDevImei1')?.value || '';
            ex.dev_imei_2 = document.getElementById('newDevImei2')?.value || '';
            ex.dev_mac_address = document.getElementById('newDevMacAddress')?.value || '';
            ex.dev_storage = document.getElementById('newDevStorage')?.value || '';
            ex.dev_colour = document.getElementById('newDevColour')?.value || '';
            ex.dev_marks = document.getElementById('newDevMarks')?.value || '';
            ex.veh_make = document.getElementById('vehMake')?.value || '';
            ex.veh_model = document.getElementById('vehModel')?.value || '';
            ex.veh_year = document.getElementById('vehYear')?.value || '';
            ex.veh_colour = document.getElementById('vehColour')?.value || '';
            ex.veh_reg_no = document.getElementById('vehRegNo')?.value || '';
            ex.veh_vin = document.getElementById('vehVin')?.value || '';
            ex.veh_condition = document.getElementById('vehCondition')?.value || '';
            ex.veh_fuel = document.getElementById('vehFuel')?.value || '';
            ex.veh_doc_ref = document.getElementById('vehDocRef')?.value || '';
            ex.veh_damage = document.getElementById('vehDamage')?.value || '';
            ex.wpn_model = document.getElementById('wpnModel')?.value || '';
            ex.wpn_serial_no = document.getElementById('wpnSerialNo')?.value || '';
            ex.wpn_calibre = document.getElementById('wpnCalibre')?.value || '';
            ex.wpn_colour = document.getElementById('wpnColour')?.value || '';
            ex.wpn_size = document.getElementById('wpnSize')?.value || '';
            ex.wpn_loaded_status = document.getElementById('wpnLoadedStatus')?.value || '';
            ex.wpn_condition = document.getElementById('wpnCondition')?.value || '';
            ex.wpn_damage = document.getElementById('wpnDamage')?.value || '';
            ex.seizing_officers = Array.from(document.querySelectorAll('#editSeizureOfficersContainer .edit-seizure-officer-row')).map(r => ({
                name: r.querySelector('.edit-officer-name')?.value || '',
                service_id: r.querySelector('.edit-officer-id')?.value || ''
            })).filter(o => o.name || o.service_id);
            ex.evidence_photos = ex.evidence_photos || [];
            ex.ammunition_details = {
                cartridge_appearance: document.getElementById('input_ammo_cartridge_appearance')?.value || '',
                projectile_bullet_type: document.getElementById('input_ammo_projectile_bullet_type')?.value || '',
                cartridge_case_material: document.getElementById('input_ammo_cartridge_case_material')?.value || '',
                colour_markings: document.getElementById('input_ammo_colour_markings')?.value || '',
                condition: document.getElementById('input_ammo_condition')?.value || '',
                other_condition: document.getElementById('input_ammo_other_condition')?.value || '',
                packaging_type: document.getElementById('input_ammo_packaging_type')?.value || '',
                seal_tamper_evident_condition: document.getElementById('input_ammo_seal_condition')?.value || '',
                package_reference_number: document.getElementById('input_ammo_package_reference_number')?.value || '',
                condition_when_received: document.getElementById('input_ammo_condition_when_received')?.value || ''
            };

            // Mirror shared exhibit to all suspects linking to exIdx
            suspectsData.forEach(sp => {
                if ((sp.exhibit_index ?? 0) === exIdx) {
                    sp.exhibit = Object.assign({}, ex);
                }
            });
            syncEvidencePhotosHiddenInput();
        }

        // 3. Lab details (saved to shared labsData[labIdx])
        const labIdx = typeof s.lab_index !== 'undefined' ? s.lab_index : 0;
        if (labsData[labIdx] && document.getElementById('editTabContent3')) {
            const lab = labsData[labIdx];
            lab.laboratory_number = document.getElementById('input_laboratory_number')?.value || '';
            lab.confirmatory_test_result = document.getElementById('confirmatoryStatusSelect')?.value || '';
            lab.presumptive_reaction_val = document.getElementById('presReactionSelect')?.value || '';
            lab.presumptive_result = document.getElementById('presumptiveResultTextarea')?.value || '';
            lab.presumptive_rows = Array.from(document.querySelectorAll('#editPresumptiveTestRowsContainer .edit-presumptive-row')).map(row => ({
                presence: (row.querySelector('.edit-pres-presence-input')?.value || '').trim(),
                purity: (row.querySelector('.edit-pres-purity-input')?.value || '').trim(),
            })).filter(r => r.presence || r.purity);
            lab.sample_weight_description = document.getElementById('sampleWeightDescription')?.value || '';
            lab.sample_weight_units = document.getElementById('sampleWeightUnits')?.value || '';
            lab.sample_weight_gross = document.getElementById('sampleWeightGross')?.value || '';
            lab.sample_weight_taken = document.getElementById('sampleWeightTaken')?.value || '';
            lab.sample_weight_reserved = document.getElementById('sampleWeightReserved')?.value || '';
            lab.confirmatory_substance_identification = document.getElementById('confirmatorySubstanceIdentification')?.value || '';
            lab.confirmatory_test_methods = document.getElementById('confirmatoryTestMethods')?.value || '';
            lab.confirmatory_specifications = document.getElementById('confirmatorySpecifications')?.value || '';
            lab.remark = document.getElementById('confirmatoryRemark')?.value || '';
            lab.lab_exam_reference = document.getElementById('labExamReferenceInput')?.value || '';
            lab.lab_exhibit_number = document.getElementById('labExhibitNumberInput')?.value || '';
            lab.lab_exhibit_description = document.getElementById('labExhibitDescriptionInput')?.value || '';
            lab.lab_analyst = document.getElementById('labAnalystInput')?.value || '';
            lab.lab_date_received = document.getElementById('labDateReceivedInput')?.value || '';
            lab.lab_date_started = document.getElementById('labDateStartedInput')?.value || '';
            lab.lab_date_completed = document.getElementById('labDateCompletedInput')?.value || '';
            lab.purpose_of_examination = document.getElementById('labPurposeOfExaminationInput')?.value || '';
            lab.preliminary_exam_procedure = document.getElementById('labPreliminaryExamProcedureInput')?.value || '';
            lab.disposition_of_exhibit = document.getElementById('confirmatoryDispositionOfExhibit')?.value || '';
            lab.screening_method = Array.from(document.querySelectorAll('#editScreeningMethodsContainer input[name="screening_method[]"]'))
                .map(el => (el.value || '').trim())
                .filter(Boolean);

            // Detected substances
            const detSubRows = document.querySelectorAll('#detectedSubstancesListContainer .detected-substance-row');
            const detSubs = [];
            detSubRows.forEach(row => {
                const name = row.querySelector('.detected-substance-name')?.value || '';
                const pct = row.querySelector('.detected-substance-percent')?.value || '';
                if (name || pct) {
                    detSubs.push({ name: name, substance: name, percentage: pct, purity: pct });
                }
            });
            lab.detected_substances = detSubs;

            // Mirror shared lab to all suspects linking to labIdx
            suspectsData.forEach(sp => {
                if ((sp.lab_index ?? 0) === labIdx) {
                    sp.lab = Object.assign({}, lab);
                }
            });
        }
    }

    function toggleEditAmmoOtherCondition(el) {
        const wrapper = document.getElementById('wrapper_edit_ammo_other_condition');
        if (wrapper) {
            if (el && el.value === 'Other') {
                wrapper.classList.remove('hidden');
            } else {
                wrapper.classList.add('hidden');
            }
        }
    }

    /* REAL-TIME TAB 2 EXHIBIT SYNC & UI DROPDOWN MAP HELPERS */
    /* SEARCHABLE DROPDOWN PANEL HELPERS FOR TAB 2 SEIZED ITEM */
    function closeAllEditSearchablePanels(exceptId) {
        document.querySelectorAll('.edit-searchable-panel').forEach(p => {
            if (!exceptId || p.id !== exceptId) p.classList.add('hidden');
        });
    }

    function openEditListPanel(panelId) {
        closeAllEditSearchablePanels(panelId);
        const panel = document.getElementById(panelId);
        if (!panel) return;
        panel.classList.remove('hidden');
        panel.querySelectorAll('.edit-list-item').forEach(li => li.classList.remove('hidden'));
    }

    function filterEditListPanel(panelId, query) {
        const panel = document.getElementById(panelId);
        if (!panel) return;
        panel.classList.remove('hidden');
        const q = (query || '').toLowerCase().trim();
        panel.querySelectorAll('.edit-list-item').forEach(li => {
            li.classList.toggle('hidden', q !== '' && !li.textContent.toLowerCase().includes(q));
        });
    }

    function syncEditCategoryInput(val) {
        const hidden = document.getElementById('exhibitCategorySelect');
        if (hidden) hidden.value = val;
        toggleEditCategoryPanels(val);
        if (typeof syncExhibitToLabAndSelector === 'function') syncExhibitToLabAndSelector();
    }

    function selectEditExhibitCategory(val, e) {
        if (e) e.stopPropagation();
        const search = document.getElementById('exhibitSearchInput');
        if (search) search.value = val;
        syncEditCategoryInput(val);
        closeAllEditSearchablePanels();
    }

    function toggleEditCategoryPanels(catVal) {
        const c = (catVal || '').toLowerCase().trim();
        const isDevice = c.includes('digital') || c.includes('electronic') || c.includes('phone');
        const isWeapon = c.includes('weapon') || c.includes('firearm') || c.includes('gun');
        const isAmmo = c.includes('ammo') || c.includes('ammunition');
        const isVehicle = c.includes('vehicle') || c.includes('car') || c.includes('transport');
        const isCurrency = c.includes('currency') || c.includes('cash') || c.includes('money');
        const isOther = c.includes('other');
        const isDrug = !isDevice && !isWeapon && !isAmmo && !isVehicle && !isCurrency && !isOther && (c.includes('drug') || c.includes('narcotic') || !c);

        const toggle = (id, show) => {
            const el = document.getElementById(id);
            if (el) el.classList.toggle('hidden', !show);
        };

        toggle('drugSelectWrapper', isDrug);
        toggle('weaponSelectWrapper', isWeapon);
        toggle('currencySelectWrapper', isCurrency);
        toggle('ammoSelectWrapper', isAmmo);
        toggle('deviceSelectWrapper', isDevice);
        toggle('commodityTextWrapper', !(isDrug || isWeapon || isCurrency || isAmmo || isDevice));

        toggle('editDevicesFieldsPanel', isDevice);
        toggle('editWeaponsFieldsPanel', isWeapon);
        toggle('card_ammunition_details', isAmmo);
        toggle('editVehiclesFieldsPanel', isVehicle);
        toggle('otherExhibitDescriptionWrapper', isOther);
    }

    function syncEditCommodityName(val) {
        const hidden = document.getElementById('input_seizure_name_drug');
        if (hidden) hidden.value = val || '';
        const textFallback = document.getElementById('newSeizureName');
        if (textFallback && textFallback.value !== val) textFallback.value = val || '';
        if (typeof syncExhibitToLabAndSelector === 'function') syncExhibitToLabAndSelector();
    }

    function selectEditCommodityOption(inputId, panelId, val, e) {
        if (e) e.stopPropagation();
        const inp = document.getElementById(inputId);
        if (inp) inp.value = val;
        syncEditCommodityName(val);
        closeAllEditSearchablePanels();
    }

    function syncEditPackaging(val) {
        const hidden = document.getElementById('input_seizure_packaging');
        if (hidden) hidden.value = val || '';
        if (typeof syncExhibitToLabAndSelector === 'function') syncExhibitToLabAndSelector();
    }

    function selectEditPackaging(val, e) {
        if (e) e.stopPropagation();
        const inp = document.getElementById('pkgSearchInput');
        if (inp) inp.value = val;
        syncEditPackaging(val);
        closeAllEditSearchablePanels();
    }

    function syncEditUnit(val) {
        const hidden = document.getElementById('seizureUnitSelect');
        if (hidden) hidden.value = val || '';
        if (typeof syncExhibitToLabAndSelector === 'function') syncExhibitToLabAndSelector();
    }

    function selectEditUnit(val, e) {
        if (e) e.stopPropagation();
        const inp = document.getElementById('unitSearchInput');
        if (inp) inp.value = val;
        syncEditUnit(val);
        closeAllEditSearchablePanels();
    }

    function addEditSeizureOfficerRow() {
        const container = document.getElementById('editSeizureOfficersContainer');
        if (!container) return;
        const idx = container.querySelectorAll('.edit-seizure-officer-row').length;
        const row = document.createElement('div');
        row.className = 'edit-seizure-officer-row p-2.5 bg-slate-50 border border-slate-300/80 rounded-xl';
        row.innerHTML = `<div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <input type="text" name="seizing_officers[${idx}][name]" class="edit-officer-name w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600" placeholder="Officer Full Name">
            <div class="flex items-center gap-1.5">
                <input type="text" name="seizing_officers[${idx}][service_id]" class="edit-officer-id flex-1 px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs font-mono-code focus:outline-none focus:border-emerald-600" placeholder="Service ID (e.g. SD-0042)">
                <button type="button" onclick="this.closest('.edit-seizure-officer-row').remove()" class="p-2 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer" title="Remove Officer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
        </div>`;
        container.appendChild(row);
    }

    document.addEventListener('click', function(ev) {
        if (!ev.target.closest('#seizuresDetailsContainer .relative')) {
            closeAllEditSearchablePanels();
        }
    });

    function updateCategoryDropdownUI(catVal) {
        const val = catVal || 'Drugs / Narcotics';
        const search = document.getElementById('exhibitSearchInput');
        if (search) search.value = val;
        const hidden = document.getElementById('exhibitCategorySelect');
        if (hidden) hidden.value = val;
        toggleEditCategoryPanels(val);
    }

    function updateUnitDropdownUI(unitVal) {
        const val = unitVal || 'Kilograms (kg)';
        const search = document.getElementById('unitSearchInput');
        if (search) search.value = val;
        const hidden = document.getElementById('seizureUnitSelect');
        if (hidden) hidden.value = val;
    }

    function updateGenderDropdownUI(genderVal) {
        const g = (genderVal || '').toLowerCase().trim();
        let val = 'Male'; let symbol = ''; let label = 'Male'; let badgeClass = 'bg-emerald-100 text-emerald-700';
        if (g === 'female' || g.includes('female')) {
            val = 'Female'; symbol = ''; label = 'Female'; badgeClass = 'bg-rose-100 text-rose-700';
        } else if (g.includes('other') || g.includes('binary')) {
            val = 'Other'; symbol = ''; label = 'Other / Non-Binary'; badgeClass = 'bg-purple-100 text-purple-700';
        } else if (g === 'unspecified') {
            val = 'N/A'; symbol = ''; label = 'N/A'; badgeClass = 'bg-slate-100 text-slate-600';
        } else if (!g) {
            val = ''; symbol = ''; label = 'Select Gender...'; badgeClass = 'bg-slate-100 text-slate-600';
        }
        selectEditGender(val, label, symbol, badgeClass);
    }

    function updateMaritalDropdownUI(maritalVal) {
        const m = (maritalVal || '').toLowerCase().trim();
        let val = 'Single'; let code = 'SGL'; let label = 'Single'; let badgeClass = 'bg-emerald-100 text-emerald-700';
        if (m.includes('married')) {
            val = 'Married'; code = 'MRD'; label = 'Married'; badgeClass = 'bg-blue-100 text-blue-700';
        } else if (m.includes('dating') || m.includes('relationship')) {
            val = 'Dating / In Relationship'; code = 'DAT'; label = 'Dating / In Relationship'; badgeClass = 'bg-purple-100 text-purple-700';
        } else if (m.includes('divorced')) {
            val = 'Divorced'; code = 'DIV'; label = 'Divorced'; badgeClass = 'bg-amber-100 text-amber-700';
        } else if (m.includes('widowed')) {
            val = 'Widowed'; code = 'WID'; label = 'Widowed'; badgeClass = 'bg-slate-200 text-slate-700';
        } else if (!m) {
            val = ''; code = 'MS'; label = 'Select Status...'; badgeClass = 'bg-slate-100 text-slate-600';
        }
        selectEditMarital(val, label, code, badgeClass);
    }

    function syncExhibitToLabAndSelector() {
        const nameVal = document.getElementById('input_seizure_name_drug')?.value || '';
        const qtyVal  = document.getElementById('input_seizure_quantity')?.value || '';
        const wgtVal  = document.getElementById('input_seizure_weight')?.value || '';
        const unitVal = document.getElementById('seizureUnitSelect')?.value || '';

        // Update Tab 3 auto-fetched inputs
        const swDesc = document.getElementById('sampleWeightDescription');
        const swUnits = document.getElementById('sampleWeightUnits');
        const swGross = document.getElementById('sampleWeightGross');
        const confSub = document.getElementById('confirmatorySubstanceIdentification');
        const unitAddon = document.getElementById('sampleWeightTakenUnitAddon');

        if (swDesc) swDesc.value = nameVal;
        if (swUnits) swUnits.value = qtyVal;
        if (swGross) swGross.value = wgtVal;
        if (confSub) confSub.value = nameVal;
        if (unitAddon) unitAddon.innerText = unitVal || 'Kilograms (kg)';

        // Update Tab 2 Live Dossier Hero Banner
        const liveDrug = document.getElementById('tab2_live_drug');
        const liveMet = document.getElementById('tab2_live_metrology');
        const liveSuspectName = document.getElementById('tab2_live_suspect_name');
        const liveSuspectRole = document.getElementById('tab2_live_suspect_role');

        if (liveDrug) liveDrug.innerText = nameVal || 'No Commodity';
        if (liveMet) liveMet.innerText = `${qtyVal || '0'} / ${wgtVal || '0 kg'}`;
        if (liveSuspectName && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
            liveSuspectName.innerText = suspectsData[activeSuspectIndex].suspect_name || `Suspect #${activeSuspectIndex + 1}`;
        }
        if (liveSuspectRole) {
            liveSuspectRole.innerText = activeSuspectIndex === 0 ? 'PRIMARY SUSPECT' : (activeSuspectIndex === 1 ? 'CO-SUSPECT' : 'ASSOCIATE SUSPECT');
        }

        // Recalculate reserved sample in Tab 3
        if (typeof updateSampleWeightReserved === 'function') {
            updateSampleWeightReserved();
        }

        // Update top suspect selector button badge for active suspect
        const activeBtn = document.getElementById(`suspectSelectBtn_${activeSuspectIndex}`);
        if (activeBtn) {
            const badgeEl = activeBtn.querySelector('.text-amber-300\\/90');
            if (badgeEl) {
                let labelText = `${nameVal || 'No Exhibit'}`;
                if (wgtVal) {
                    labelText += ` (${wgtVal} ${unitVal || 'kg'})`;
                }
                badgeEl.innerText = labelText;
            }
        }
    }

    function switchSuspect(newIdx) {
        if (newIdx === activeSuspectIndex) return;
        
        saveCurrentSuspectState();

        activeSuspectIndex = newIdx;
        const activeIdxEl = document.getElementById('activeSuspectIndex');
        if (activeIdxEl) activeIdxEl.value = newIdx;

        const s = suspectsData[newIdx];
        if (!s) return;

        // Update selector button styles
        document.querySelectorAll('.suspect-select-btn').forEach((btn, i) => {
            if (i === newIdx) {
                btn.className = 'suspect-select-btn px-4 py-2.5 rounded-xl border-0 text-left transition-all cursor-pointer flex items-center gap-3 shrink-0 bg-white text-slate-900 shadow-[0_8px_22px_rgba(15,23,42,0.22)] relative z-10';
            } else {
                btn.className = 'suspect-select-btn px-4 py-2.5 rounded-xl border-0 text-left transition-all cursor-pointer flex items-center gap-3 shrink-0 bg-slate-100/90 text-slate-700 hover:bg-white hover:text-slate-900';
            }
        });

        // Tab 1 fields (Biodata)
        if (document.getElementById('input_suspect_name')) document.getElementById('input_suspect_name').value = s.suspect_name || '';
        if (document.getElementById('input_suspect_alias')) document.getElementById('input_suspect_alias').value = s.suspect_alias || '';
        if (document.getElementById('input_ghana_card')) document.getElementById('input_ghana_card').value = s.ghana_card || '';
        
        // Gender dropdown
        updateGenderDropdownUI(s.gender || 'Male');

        if (document.getElementById('newArrestedDOB')) document.getElementById('newArrestedDOB').value = s.dob || '';
        if (document.getElementById('newArrestedAge')) document.getElementById('newArrestedAge').value = s.age || '';
        if (document.getElementById('input_height')) document.getElementById('input_height').value = s.height || '';
        if (document.getElementById('input_height_unit')) document.getElementById('input_height_unit').value = s.height_unit || 'CM';
        if (document.getElementById('input_eye_color')) document.getElementById('input_eye_color').value = s.eye_color || '';
        if (document.getElementById('input_nationality')) document.getElementById('input_nationality').value = s.nationality || '';
        if (document.getElementById('input_place_of_birth')) document.getElementById('input_place_of_birth').value = s.place_of_birth || (s.pob || '');
        if (document.getElementById('input_hometown')) document.getElementById('input_hometown').value = s.hometown || '';
        if (document.getElementById('input_phone')) document.getElementById('input_phone').value = s.phone || '';
        if (document.getElementById('input_arrest_date')) document.getElementById('input_arrest_date').value = s.arrest_date || '';
        if (document.getElementById('input_arrest_time')) document.getElementById('input_arrest_time').value = s.arrest_time || '';
        if (document.getElementById('input_address')) document.getElementById('input_address').value = s.address || '';
        if (document.getElementById('input_raid_location')) document.getElementById('input_raid_location').value = s.raid_location || '';
        
        // Spouse / Partner fields
        if (document.getElementById('input_spouse_name')) document.getElementById('input_spouse_name').value = s.spouse_name || (s.partner_name || '');
        if (document.getElementById('input_spouse_phone')) document.getElementById('input_spouse_phone').value = s.spouse_phone || (s.partner_phone || '');
        if (document.getElementById('input_spouse_info')) document.getElementById('input_spouse_info').value = s.spouse_info || (s.partner_info || '');

        // Marital status dropdown
        updateMaritalDropdownUI(s.marital_status || 'Single');
        
        let childVal = (s.children_count || '0').toString();
        if (!/^\d+$/.test(childVal)) {
            const digits = childVal.replace(/\D/g, '');
            childVal = digits || '0';
        }
        if (document.getElementById('input_children_count')) document.getElementById('input_children_count').value = childVal;
        if (document.getElementById('input_holding_facility')) document.getElementById('input_holding_facility').value = s.holding_facility || '';
        if (document.getElementById('input_offense_description')) document.getElementById('input_offense_description').value = s.offense_description || '';

        // Mugshots
        const mug = s.mugshots || {};
        function getDefinedMugUrl(...vals) {
            for (let v of vals) {
                if (typeof v === 'string' && v.trim() !== '') {
                    let u = v.trim();
                    if (!u.startsWith('http://') && !u.startsWith('https://') && !u.startsWith('data:') && !u.startsWith('/')) {
                        u = '/storage/' + u.replace(/^\/?storage\//, '');
                    }
                    return u;
                }
            }
            return '';
        }

        const frontUrl = getDefinedMugUrl(mug.front, mug['front-profile'], mug.mugshot_front, s.mugshot_front);
        const leftUrl = getDefinedMugUrl(mug['left-profile'], mug.left, mug.mugshot_left, s.mugshot_left);
        const rightUrl = getDefinedMugUrl(mug['right-profile'], mug.right, mug.mugshot_right, s.mugshot_right);

        if (frontUrl && frontUrl.trim()) {
            applyArrestMugshotPreview(frontUrl, 'front');
        } else {
            clearArrestMugshotState('front');
        }

        if (leftUrl && leftUrl.trim()) {
            applyArrestMugshotPreview(leftUrl, 'left-profile');
        } else {
            clearArrestMugshotState('left-profile');
        }

        if (rightUrl && rightUrl.trim()) {
            applyArrestMugshotPreview(rightUrl, 'right-profile');
        } else {
            clearArrestMugshotState('right-profile');
        }

        // Tab 2 fields (Exhibit loaded from shared exhibitsData[s.exhibit_index])
        const exIdx = typeof s.exhibit_index !== 'undefined' ? s.exhibit_index : 0;
        const ex = exhibitsData[exIdx] || s.exhibit || {};
        if (document.getElementById('input_seizure_name_drug')) document.getElementById('input_seizure_name_drug').value = ex.seizure_name_drug || '';
        ['drugSearchInput','weaponSearchInput','currencySearchInput','ammoSearchInput','deviceSearchInput','newSeizureName'].forEach(cid => {
            const cel = document.getElementById(cid);
            if (cel) cel.value = ex.seizure_name_drug || '';
        });
        updateCategoryDropdownUI(ex.exhibit_category || 'Drugs / Narcotics');
        if (document.getElementById('input_seizure_quantity')) document.getElementById('input_seizure_quantity').value = ex.seizure_quantity || '';
        if (document.getElementById('input_seizure_weight')) document.getElementById('input_seizure_weight').value = ex.seizure_weight || '';
        updateUnitDropdownUI(ex.seizure_unit || 'Kilograms (kg)');
        if (document.getElementById('input_seizure_packaging')) document.getElementById('input_seizure_packaging').value = ex.seizure_packaging || '';
        if (document.getElementById('pkgSearchInput')) document.getElementById('pkgSearchInput').value = ex.seizure_packaging || '';
        if (document.getElementById('input_seizure_reason')) document.getElementById('input_seizure_reason').value = ex.seizure_reason || '';
        if (document.getElementById('input_seizure_contents')) document.getElementById('input_seizure_contents').value = ex.contents || '';
        if (document.getElementById('newSeizureValue')) document.getElementById('newSeizureValue').value = ex.seizure_value || '';
        if (document.getElementById('newSeizureConcealment')) document.getElementById('newSeizureConcealment').value = ex.seizure_concealment || '';
        if (document.getElementById('newSeizureDate')) document.getElementById('newSeizureDate').value = ex.seizure_date || '';
        if (document.getElementById('newSeizureTime')) document.getElementById('newSeizureTime').value = ex.seizure_time || '';
        if (document.getElementById('newSeizureSourceOfExhibits')) document.getElementById('newSeizureSourceOfExhibits').value = ex.source_of_exhibits || '';
        if (document.getElementById('newSeizureInvestigatingOfficer')) document.getElementById('newSeizureInvestigatingOfficer').value = ex.investigating_officer || '';
        if (document.getElementById('newSeizureSourceRequestingUnit')) document.getElementById('newSeizureSourceRequestingUnit').value = ex.source_requesting_unit || '';
        if (document.getElementById('newSeizureRemark')) document.getElementById('newSeizureRemark').value = ex.exhibit_remark || '';
        if (document.getElementById('newOtherExhibitDescription')) document.getElementById('newOtherExhibitDescription').value = ex.other_exhibit_description || '';
        const setIf = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
        setIf('newDevSerialNo', ex.dev_serial_no); setIf('newDevImei1', ex.dev_imei_1); setIf('newDevImei2', ex.dev_imei_2);
        setIf('newDevMacAddress', ex.dev_mac_address); setIf('newDevStorage', ex.dev_storage); setIf('newDevColour', ex.dev_colour); setIf('newDevMarks', ex.dev_marks);
        setIf('vehMake', ex.veh_make); setIf('vehModel', ex.veh_model); setIf('vehYear', ex.veh_year); setIf('vehColour', ex.veh_colour);
        setIf('vehRegNo', ex.veh_reg_no); setIf('vehVin', ex.veh_vin); setIf('vehCondition', ex.veh_condition); setIf('vehFuel', ex.veh_fuel);
        setIf('vehDocRef', ex.veh_doc_ref); setIf('vehDamage', ex.veh_damage);
        setIf('wpnModel', ex.wpn_model); setIf('wpnSerialNo', ex.wpn_serial_no); setIf('wpnCalibre', ex.wpn_calibre); setIf('wpnColour', ex.wpn_colour);
        setIf('wpnSize', ex.wpn_size); setIf('wpnLoadedStatus', ex.wpn_loaded_status); setIf('wpnCondition', ex.wpn_condition); setIf('wpnDamage', ex.wpn_damage);
        const offCont = document.getElementById('editSeizureOfficersContainer');
        if (offCont && Array.isArray(ex.seizing_officers)) {
            const list = ex.seizing_officers.length ? ex.seizing_officers : [{ name: '', service_id: '' }];
            const canEditSz = {{ $canEditCrimeScene ? 'true' : 'false' }};
            const esc = (str) => String(str || '').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            offCont.innerHTML = list.map((o, idx) => `
                <div class="edit-seizure-officer-row p-2.5 bg-slate-50 border border-slate-300/80 rounded-xl">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <input type="text" name="seizing_officers[${idx}][name]" value="${esc(o.name)}" ${canEditSz ? '' : 'readonly'}
                            class="edit-officer-name w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs focus:outline-none focus:border-emerald-600" placeholder="Officer Full Name">
                        <div class="flex items-center gap-1.5">
                            <input type="text" name="seizing_officers[${idx}][service_id]" value="${esc(o.service_id)}" ${canEditSz ? '' : 'readonly'}
                                class="edit-officer-id flex-1 px-3 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-900 text-xs font-mono-code focus:outline-none focus:border-emerald-600" placeholder="Service ID (e.g. SD-0042)">
                            ${(canEditSz && idx > 0) ? `<button type="button" onclick="this.closest('.edit-seizure-officer-row').remove()" class="p-2 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer" title="Remove Officer"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>` : ''}
                        </div>
                    </div>
                </div>`).join('');
        }
        
        let ammo = ex.ammunition_details || {};
        if (typeof ammo === 'string') {
            try { ammo = JSON.parse(ammo); } catch (e) { ammo = {}; }
        }
        if (document.getElementById('input_ammo_cartridge_appearance')) document.getElementById('input_ammo_cartridge_appearance').value = ammo.cartridge_appearance || '';
        if (document.getElementById('input_ammo_projectile_bullet_type')) document.getElementById('input_ammo_projectile_bullet_type').value = ammo.projectile_bullet_type || '';
        if (document.getElementById('input_ammo_cartridge_case_material')) document.getElementById('input_ammo_cartridge_case_material').value = ammo.cartridge_case_material || '';
        if (document.getElementById('input_ammo_colour_markings')) document.getElementById('input_ammo_colour_markings').value = ammo.colour_markings || '';
        if (document.getElementById('input_ammo_condition')) {
            document.getElementById('input_ammo_condition').value = ammo.condition || '';
            toggleEditAmmoOtherCondition(document.getElementById('input_ammo_condition'));
        }
        if (document.getElementById('input_ammo_other_condition')) document.getElementById('input_ammo_other_condition').value = ammo.other_condition || '';
        if (document.getElementById('input_ammo_packaging_type')) document.getElementById('input_ammo_packaging_type').value = ammo.packaging_type || '';
        if (document.getElementById('input_ammo_seal_condition')) document.getElementById('input_ammo_seal_condition').value = ammo.seal_tamper_evident_condition || ammo.seal_condition || '';
        if (document.getElementById('input_ammo_package_reference_number')) document.getElementById('input_ammo_package_reference_number').value = ammo.package_reference_number || '';
        if (document.getElementById('input_ammo_condition_when_received')) document.getElementById('input_ammo_condition_when_received').value = ammo.condition_when_received || '';

        renderExhibitPhotosGrid(ex.evidence_photos || []);

        // Tab 3 fields (Lab Results loaded from shared labsData[s.lab_index])
        const labIdx = typeof s.lab_index !== 'undefined' ? s.lab_index : 0;
        const lab = labsData[labIdx] || s.lab || {};
        if (document.getElementById('input_laboratory_number')) document.getElementById('input_laboratory_number').value = lab.laboratory_number || '';
        const confRes = lab.confirmatory_test_result || 'YES';
        selectEditConfirmatoryStatus(confRes, (confRes === 'NO' ? 'NO â€” Negative / Unconfirmed' : 'YES â€” Confirmed Positive'), (confRes === 'NO' ? 'bg-slate-400' : 'bg-emerald-500'));
        
        // Presumptive test rows & status
        const presVal = lab.presumptive_reaction_val || lab.presumptive_result || '';
        const presRowsContainer = document.getElementById('editPresumptiveTestRowsContainer');
        if (presRowsContainer) {
            let parsedRows = Array.isArray(lab.presumptive_rows) ? lab.presumptive_rows.filter(r => r && (r.presence || r.purity)) : [];
            if (parsedRows.length === 0 && typeof lab.presumptive_result === 'string') {
                const rawPres = lab.presumptive_result.trim();
                const upperPres = rawPres.toUpperCase();
                if (rawPres && !upperPres.startsWith('NO') && !upperPres.includes('NEGATIVE')) {
                    const cleanStr = rawPres.replace(/^YES\s*\((.*)\)$/i, '$1').trim();
                    const segments = cleanStr.split(';').map(s => s.trim()).filter(Boolean);
                    segments.forEach(seg => {
                        const mP = seg.match(/Presence of:\s*([^\-\;\)]+)/i);
                        const mPur = seg.match(/Purity\/Percentage:\s*([^\;\)]+)/i);
                        if (mP || mPur) {
                            parsedRows.push({
                                presence: mP ? mP[1].trim() : '',
                                purity: mPur ? mPur[1].trim().replace(/%$/, '') : ''
                            });
                        }
                    });
                    if (parsedRows.length === 0 && cleanStr && !cleanStr.toUpperCase().includes('POSITIVE COLORIMETRIC') && cleanStr.toUpperCase() !== 'YES') {
                        parsedRows.push({ presence: cleanStr, purity: '' });
                    }
                }
            }
            if (parsedRows.length > 0) {
                presRowsContainer.innerHTML = '';
                parsedRows.forEach(() => addEditPresumptiveTestRow());
                const domRows = presRowsContainer.querySelectorAll('.edit-presumptive-row');
                parsedRows.forEach((pRow, idx) => {
                    if (domRows[idx]) {
                        const pIn = domRows[idx].querySelector('.edit-pres-presence-input');
                        const purIn = domRows[idx].querySelector('.edit-pres-purity-input');
                        if (pIn) pIn.value = pRow.presence || '';
                        if (purIn) purIn.value = String(pRow.purity || '').replace(/%$/, '').trim();
                    }
                });
                updateEditPresumptiveRemoveButtons();
            }
        }
        const hasPresData = (Array.isArray(lab.presumptive_rows) && lab.presumptive_rows.length > 0) || (presVal && !presVal.toUpperCase().startsWith('NO') && !presVal.toUpperCase().includes('NEGATIVE'));
        if (hasPresData) {
            selectEditPresReaction(presVal || 'YES (Positive Colorimetric Reaction)', 'YES â€” Positive Reaction', 'bg-emerald-500');
        } else {
            selectEditPresReaction('NO (Negative Reaction)', 'NO â€” Negative Reaction', 'bg-slate-400');
        }

        if (document.getElementById('presumptiveResultTextarea')) document.getElementById('presumptiveResultTextarea').value = lab.presumptive_result || '';
        
        // Sample weight metrology
        if (document.getElementById('sampleWeightDescription')) document.getElementById('sampleWeightDescription').value = lab.sample_weight_description || ex.seizure_name_drug || '';
        if (document.getElementById('sampleWeightUnits')) document.getElementById('sampleWeightUnits').value = lab.sample_weight_units || ex.seizure_quantity || '';
        if (document.getElementById('sampleWeightGross')) document.getElementById('sampleWeightGross').value = lab.sample_weight_gross || ex.seizure_weight || '';
        if (document.getElementById('sampleWeightTaken')) document.getElementById('sampleWeightTaken').value = lab.sample_weight_taken || '';
        if (document.getElementById('sampleWeightReserved')) document.getElementById('sampleWeightReserved').value = lab.sample_weight_reserved || '0';
        
        // Confirmatory & Section 5 details
        if (document.getElementById('confirmatorySubstanceIdentification')) document.getElementById('confirmatorySubstanceIdentification').value = lab.confirmatory_substance_identification || lab.substance_identification || ex.seizure_name_drug || '';
        if (document.getElementById('confirmatoryTestMethods')) document.getElementById('confirmatoryTestMethods').value = lab.confirmatory_test_methods || lab.test_methods || '';
        if (document.getElementById('confirmatorySpecifications')) document.getElementById('confirmatorySpecifications').value = lab.confirmatory_specifications || lab.specifications || '';
        if (document.getElementById('confirmatoryRemark')) document.getElementById('confirmatoryRemark').value = lab.confirmatory_remark || lab.remark || '';
        if (document.getElementById('confirmatoryDispositionOfExhibit')) document.getElementById('confirmatoryDispositionOfExhibit').value = lab.disposition_of_exhibit || '';
        if (document.getElementById('labExamReferenceInput')) document.getElementById('labExamReferenceInput').value = lab.lab_exam_reference || lab.exam_reference || '';
        if (document.getElementById('labExhibitNumberInput')) document.getElementById('labExhibitNumberInput').value = lab.lab_exhibit_number || lab.exhibit_number || '';
        if (document.getElementById('labCardExhibitNo_1')) document.getElementById('labCardExhibitNo_1').value = lab.lab_exhibit_number || lab.exhibit_number || '';
        if (document.getElementById('labExhibitDescriptionInput')) document.getElementById('labExhibitDescriptionInput').value = lab.lab_exhibit_description || lab.exhibit_description || lab.sample_weight_description || ex.seizure_name_drug || '';
        if (document.getElementById('labAnalystInput')) document.getElementById('labAnalystInput').value = lab.lab_analyst || lab.analyst || '';
        if (document.getElementById('labDateReceivedInput')) document.getElementById('labDateReceivedInput').value = lab.lab_date_received || lab.date_received || '';
        if (document.getElementById('labDateStartedInput')) document.getElementById('labDateStartedInput').value = lab.lab_date_started || lab.date_started || '';
        if (document.getElementById('labDateCompletedInput')) document.getElementById('labDateCompletedInput').value = lab.lab_date_completed || lab.date_completed || '';
        if (document.getElementById('labPurposeOfExaminationInput')) document.getElementById('labPurposeOfExaminationInput').value = lab.purpose_of_examination || '';
        if (document.getElementById('labPreliminaryExamProcedureInput')) document.getElementById('labPreliminaryExamProcedureInput').value = lab.preliminary_exam_procedure || '';

        const smContainer = document.getElementById('editScreeningMethodsContainer');
        if (smContainer) {
            let smList = lab.screening_method || [];
            if (typeof smList === 'string') {
                try {
                    const parsedSm = JSON.parse(smList);
                    smList = Array.isArray(parsedSm) ? parsedSm : smList.split(',').map(s => s.trim()).filter(Boolean);
                } catch (e) {
                    smList = smList.split(',').map(s => s.trim()).filter(Boolean);
                }
            }
            if (!Array.isArray(smList) || smList.length === 0) {
                smList = [''];
            }
            smContainer.innerHTML = '';
            smList.forEach(val => addEditScreeningMethodRow(val));
        }

        // Detected substances
        renderDetectedSubstances(lab.detected_substances || []);
        
        // Real-time sync for exhibit to lab and selector badge
        syncExhibitToLabAndSelector();
    }

    function renderDetectedSubstances(list) {
        const container = document.getElementById('detectedSubstancesListContainer');
        if (!container) return;
        container.innerHTML = '';
        
        if (typeof list === 'string') {
            try {
                list = JSON.parse(list);
            } catch (e) {
                list = [];
            }
        }

        if (!Array.isArray(list) || list.length === 0) {
            const defaultDrug = document.getElementById('input_seizure_name_drug')?.value || 'Cocaine Hydrochloride';
            list = [{ name: defaultDrug, substance: defaultDrug, percentage: '' }];
        }

        list.forEach(item => {
            if (!item) return;
            const subName = item.name || item.substance || item.compound || item.drug_name || '';
            let subPct = item.percentage || item.purity || item.pct || '';
            if (typeof subPct === 'string') {
                subPct = subPct.replace('%', '').trim();
            }
            addDetectedSubstanceRow(subName, subPct);
        });
    }

    const canEditCrimeSceneJs = @json($canEditCrimeScene);

    function getActiveExhibitIndex() {
        if (activeSuspectIndex >= 0 && suspectsData[activeSuspectIndex]) {
            return typeof suspectsData[activeSuspectIndex].exhibit_index !== 'undefined' ? suspectsData[activeSuspectIndex].exhibit_index : 0;
        }
        return 0;
    }

    function syncEvidencePhotosHiddenInput() {
        const hiddenEl = document.getElementById('input_evidence_photos_json');
        if (!hiddenEl) return;
        const exIdx = getActiveExhibitIndex();
        const photos = (exhibitsData[exIdx] && exhibitsData[exIdx].evidence_photos) ? exhibitsData[exIdx].evidence_photos : [];
        hiddenEl.value = JSON.stringify(photos);
    }

    function renderExhibitPhotosGrid(photos) {
        const container = document.getElementById('exhibitPhotosGridContainer');
        const badge = document.getElementById('tab2_exhibit_photo_count_badge');
        if (!container) return;

        if (typeof photos === 'string') {
            try { photos = JSON.parse(photos); } catch (e) { photos = []; }
        }
        if (!Array.isArray(photos)) photos = [];

        if (badge) {
            badge.innerText = `${photos.length} Photo${photos.length === 1 ? '' : 's'}`;
        }

        if (photos.length === 0) {
            container.innerHTML = `
                <div class="col-span-full p-8 border-2 border-dashed border-slate-200 rounded-2xl flex flex-col items-center justify-center text-center bg-slate-50/50 space-y-3">
                    <div class="w-12 h-12 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    </div>
                    <div>
                        <h4 class="text-xs font-black uppercase font-mono-code text-slate-800">No Seized Drug / Exhibit Photos Uploaded</h4>
                        <p class="text-[11px] text-slate-500 max-w-sm mt-0.5">Upload photos of the intercepted contraband packaging, drug slabs, field test reaction, or evidence seals.</p>
                    </div>
                </div>
            `;
            syncEvidencePhotosHiddenInput();
            return;
        }

        let html = '';
        photos.forEach((src, pIdx) => {
            if (!src) return;
            let resolvedSrc = src;
            if (typeof resolvedSrc === 'string' && !resolvedSrc.startsWith('http://') && !resolvedSrc.startsWith('https://') && !resolvedSrc.startsWith('data:') && !resolvedSrc.startsWith('/')) {
                resolvedSrc = '/storage/' + resolvedSrc.replace(/^\/?storage\//, '');
            }
            const safeSrc = resolvedSrc.replace(/"/g, '&quot;');
            html += `
                <div class="group relative bg-slate-900 rounded-xl overflow-hidden border border-slate-700/80 shadow-md aspect-square flex items-center justify-center hover:border-amber-500 transition-all">
                    <img src="${safeSrc}" alt="Seized Contraband Drug Photo #${pIdx + 1}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                    <div class="absolute inset-0 bg-slate-950/60 opacity-0 group-hover:opacity-100 transition-opacity flex flex-col items-center justify-center gap-2 p-2">
                        <button type="button" onclick="openArrestMugshotModal('${safeSrc}', 'Seized Exhibit Contraband Visual #${pIdx + 1}')" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-500 text-white text-[10px] font-black rounded-lg transition-all shadow-md cursor-pointer flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            <span>View</span>
                        </button>
                        ${canEditCrimeSceneJs ? `
                            <button type="button" onclick="removeExhibitPhoto(${pIdx})" class="px-2 py-1 bg-red-600/90 hover:bg-red-500 text-white text-[10px] font-extrabold rounded-lg transition-all shadow-md cursor-pointer flex items-center gap-1">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                <span>Delete</span>
                            </button>
                        ` : ''}
                    </div>
                    <div class="absolute bottom-1 left-1 bg-slate-950/80 text-amber-400 font-mono-code text-[9px] font-bold px-1.5 py-0.5 rounded border border-amber-500/30">
                        #${pIdx + 1}
                    </div>
                </div>
            `;
        });
        container.innerHTML = html;
        syncEvidencePhotosHiddenInput();
    }

    function handleExhibitPhotoUpload(event) {
        const files = event.target.files;
        if (!files || files.length === 0) return;

        const exIdx = getActiveExhibitIndex();
        if (!exhibitsData[exIdx]) exhibitsData[exIdx] = {};
        if (!exhibitsData[exIdx].evidence_photos) exhibitsData[exIdx].evidence_photos = [];

        let loadedCount = 0;
        let lastUploadedUrl = null;
        Array.from(files).forEach(file => {
            const reader = new FileReader();
            reader.onload = function(e) {
                lastUploadedUrl = e.target.result;
                exhibitsData[exIdx].evidence_photos.push(lastUploadedUrl);
                loadedCount++;
                if (loadedCount === files.length) {
                    if (typeof activeSuspectIndex !== 'undefined' && activeSuspectIndex >= 0 && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
                        if (!suspectsData[activeSuspectIndex].exhibit) suspectsData[activeSuspectIndex].exhibit = {};
                        suspectsData[activeSuspectIndex].exhibit.evidence_photos = exhibitsData[exIdx].evidence_photos;
                    }
                    if (typeof suspectsData !== 'undefined' && Array.isArray(suspectsData)) {
                        suspectsData.forEach(sp => {
                            if ((sp.exhibit_index ?? 0) === exIdx) {
                                if (!sp.exhibit) sp.exhibit = {};
                                sp.exhibit.evidence_photos = exhibitsData[exIdx].evidence_photos;
                            }
                        });
                    }
                    renderExhibitPhotosGrid(exhibitsData[exIdx].evidence_photos);
                    syncEvidencePhotosHiddenInput();
                    if (lastUploadedUrl) {
                        openArrestMugshotModal(lastUploadedUrl, 'Uploaded Drug Exhibit Visual Evidence Preview');
                    }
                }
            };
            reader.readAsDataURL(file);
        });
        event.target.value = '';
    }

    function addExhibitPhotoFromUrl() {
        const input = document.getElementById('inputExhibitPhotoUrl');
        if (!input) return;
        const url = input.value.trim();
        if (!url) return;

        const exIdx = getActiveExhibitIndex();
        if (!exhibitsData[exIdx]) exhibitsData[exIdx] = {};
        if (!exhibitsData[exIdx].evidence_photos) exhibitsData[exIdx].evidence_photos = [];

        exhibitsData[exIdx].evidence_photos.push(url);
        if (typeof activeSuspectIndex !== 'undefined' && activeSuspectIndex >= 0 && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
            if (!suspectsData[activeSuspectIndex].exhibit) suspectsData[activeSuspectIndex].exhibit = {};
            suspectsData[activeSuspectIndex].exhibit.evidence_photos = exhibitsData[exIdx].evidence_photos;
        }
        if (typeof suspectsData !== 'undefined' && Array.isArray(suspectsData)) {
            suspectsData.forEach(sp => {
                if ((sp.exhibit_index ?? 0) === exIdx) {
                    if (!sp.exhibit) sp.exhibit = {};
                    sp.exhibit.evidence_photos = exhibitsData[exIdx].evidence_photos;
                }
            });
        }
        input.value = '';
        renderExhibitPhotosGrid(exhibitsData[exIdx].evidence_photos);
        syncEvidencePhotosHiddenInput();
        openArrestMugshotModal(url, 'Attached Drug Exhibit Visual Evidence Preview');
    }

    function removeExhibitPhoto(pIdx) {
        const exIdx = getActiveExhibitIndex();
        if (!exhibitsData[exIdx] || !exhibitsData[exIdx].evidence_photos) return;

        exhibitsData[exIdx].evidence_photos.splice(pIdx, 1);
        renderExhibitPhotosGrid(exhibitsData[exIdx].evidence_photos);
        syncEvidencePhotosHiddenInput();

        if (typeof activeSuspectIndex !== 'undefined' && activeSuspectIndex >= 0 && typeof suspectsData !== 'undefined' && suspectsData[activeSuspectIndex]) {
            if (!suspectsData[activeSuspectIndex].exhibit) suspectsData[activeSuspectIndex].exhibit = {};
            suspectsData[activeSuspectIndex].exhibit.evidence_photos = exhibitsData[exIdx].evidence_photos;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        suspectsData.forEach(s => {
            s.last_known_name = s.suspect_name || '';
        });

        switchSuspect(0);

        const nameInput = document.getElementById('input_suspect_name');
        if (nameInput) {
            nameInput.addEventListener('input', function() {
                if (activeSuspectIndex < 0 || !suspectsData[activeSuspectIndex]) return;
                const s = suspectsData[activeSuspectIndex];
                const newName = this.value || '';
                const titleInput = document.querySelector('input[name="title"]');

                if (titleInput && s.last_known_name && s.last_known_name !== newName) {
                    const oldName = s.last_known_name;
                    let curTitle = titleInput.value;
                    if (curTitle && oldName) {
                        const escapeRegex = (str) => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        const re = new RegExp('\\b' + escapeRegex(oldName) + '\\b', 'g');
                        if (re.test(curTitle)) {
                            curTitle = curTitle.replace(re, newName);
                        } else if (curTitle.includes(oldName)) {
                            curTitle = curTitle.replaceAll(oldName, newName);
                        }
                        titleInput.value = curTitle;
                    }
                }
                s.suspect_name = newName;
                s.last_known_name = newName;

                // Sync live labels
                const liveSuspectName = document.getElementById('tab2_live_suspect_name');
                if (liveSuspectName) liveSuspectName.innerText = newName || `Suspect #${activeSuspectIndex + 1}`;

                const activeBtn = document.getElementById(`suspectSelectBtn_${activeSuspectIndex}`);
                if (activeBtn) {
                    const nameSpan = activeBtn.querySelector('.truncate');
                    if (nameSpan) nameSpan.innerText = newName || `Suspect #${activeSuspectIndex + 1}`;
                }
            });
        }

        const urlParams = new URLSearchParams(window.location.search);
        const targetTab = parseInt(urlParams.get('tab') || '1', 10);
        if (targetTab > 1 && document.getElementById('editTabBtn' + targetTab)) {
            switchEditTab(targetTab);
        }

        const form = document.getElementById('editCaseForm');
        if (form) {
            form.addEventListener('submit', function() {
                saveCurrentSuspectState();
                const jsonInput = document.getElementById('suspectsDataJson');
                if (jsonInput) {
                    jsonInput.value = JSON.stringify({
                        suspects: suspectsData,
                        exhibits: exhibitsData,
                        labs: labsData
                    });
                }
            });
        }
    });
</script>

</body>
</html>
