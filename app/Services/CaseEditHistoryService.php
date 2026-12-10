<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ForensicCase;
use App\Models\StaffCaseSubmission;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class CaseEditHistoryService
{
    /**
     * Record a case edit audit event in the system audit logs.
     */
    public static function recordEditAudit(mixed $case, array $options): ?AuditLog
    {
        $caseNumber = is_object($case)
            ? ($case->case_number ?? ($case->approved_case_number ?? null))
            : ($case['case_number'] ?? null);

        if (!$caseNumber) {
            return null;
        }

        $editMode = $options['edit_mode'] ?? 'head_direct';
        $user = $options['user'] ?? Auth::user();
        $editorName = $options['editor_name'] ?? ($user?->fullname ?? ($user?->name ?? 'User'));
        $headName = $options['head_name'] ?? null;
        $changes = $options['changes'] ?? [];

        if ($editMode === 'staff_approved') {
            $staffName = $options['staff_name'] ?? $editorName;
            $approverHead = $headName ?: ($user?->fullname ?? ($user?->name ?? 'Unit Head'));
            $desc = "This case was edited by {$staffName} and approved by {$approverHead}.";
            $oldValues = [
                'edit_mode'             => 'staff_approved',
                'staff_editor_name'     => $staffName,
                'approved_by_head_name' => $approverHead,
                'edited_at'             => now()->toDateTimeString(),
                'changes'               => $changes,
            ];
        } else {
            $desc = "This case has been edited by {$editorName}.";
            $oldValues = [
                'edit_mode'   => 'head_direct',
                'editor_name' => $editorName,
                'edited_at'   => now()->toDateTimeString(),
                'changes'     => $changes,
            ];
        }

        $auditableType = is_object($case) ? get_class($case->underlyingRecord ?? $case) : ForensicCase::class;
        $auditableId = is_object($case) ? ($case->id ?? null) : null;

        return AuditLog::create([
            'user_id'        => $user?->id ?? null,
            'user_name'      => $editorName,
            'user_unit'      => $user?->unit ?? (is_object($case) ? ($case->unit_name ?? 'Forensic') : 'Forensic'),
            'action'         => 'CASE_EDITED',
            'description'    => $desc,
            'auditable_type' => $auditableType,
            'auditable_id'   => $auditableId ? (string) $auditableId : null,
            'case_number'    => $caseNumber,
            'old_values'     => $oldValues,
            'new_values'     => ['status' => 'UPDATED'],
            'ip_address'     => Request::ip(),
            'user_agent'     => Request::userAgent(),
        ]);
    }

    /**
     * Resolve the latest edit metadata, wording sentence, and changes diff for a case.
     */
    public static function resolveLatestEdit(mixed $case): ?array
    {
        if (!$case) {
            return null;
        }

        $caseNumber = is_object($case)
            ? ($case->case_number ?? ($case->approved_case_number ?? null))
            : ($case['case_number'] ?? null);

        if (!$caseNumber) {
            return null;
        }

        // 1. Collect all CASE_EDITED audit logs and approved edit submissions for this case
        $auditLogs = AuditLog::where('case_number', $caseNumber)
            ->where('action', 'CASE_EDITED')
            ->latest('id')
            ->get();

        $editSubs = StaffCaseSubmission::where(function ($q) use ($caseNumber) {
                $q->where('approved_case_number', $caseNumber)
                  ->orWhere('case_number_preview', $caseNumber);
            })
            ->where('status', 'Approved')
            ->where(function ($q) {
                $q->where('payload->is_edit_submission', true)
                  ->orWhere('payload->submission_type', 'edit');
            })
            ->latest('id')
            ->get();

        $history = [];

        if ($auditLogs->isNotEmpty()) {
            $subIndex = 0;
            foreach ($auditLogs as $auditLog) {
                if (empty($auditLog->old_values)) {
                    continue;
                }

                $data = is_array($auditLog->old_values)
                    ? $auditLog->old_values
                    : (json_decode($auditLog->old_values, true) ?: []);

                $mode = $data['edit_mode'] ?? 'head_direct';
                $changes = $data['changes'] ?? [];
                $subPayload = [];

                if ($mode === 'staff_approved') {
                    $matchedSub = $editSubs->get($subIndex);
                    if ($matchedSub) {
                        $subIndex++;
                        $subPayload = is_array($matchedSub->payload) ? $matchedSub->payload : [];
                        if (empty($changes)) {
                            $changes = $subPayload['changes'] ?? [];
                            if (empty($changes) && !empty($subPayload['edited_field_labels'])) {
                                $changes = self::buildChangesFromFieldLabels($subPayload, $case);
                            }
                        }
                    }
                }

                $changes = self::hydrateMissingChangeValues($changes, $case, $subPayload);
                $editedAt = self::formatEditTimestamp($data['edited_at'] ?? null, $auditLog->created_at);

                if ($mode === 'staff_approved') {
                    $staffName = $data['staff_editor_name'] ?? 'Staff Member';
                    $headName = $data['approved_by_head_name'] ?? ($auditLog->user_name ?? 'Unit Head');
                    $history[] = [
                        'mode'        => 'staff_approved',
                        'sentence'    => "This case was edited by {$staffName} and approved by {$headName}.",
                        'staff_name'  => $staffName,
                        'head_name'   => $headName,
                        'editor_name' => $staffName,
                        'edited_at'   => $editedAt,
                        'changes'     => $changes,
                    ];
                } else {
                    $editorName = $data['editor_name'] ?? ($auditLog->user_name ?? 'User');
                    $history[] = [
                        'mode'        => 'head_direct',
                        'sentence'    => "This case has been edited by {$editorName}.",
                        'staff_name'  => null,
                        'head_name'   => null,
                        'editor_name' => $editorName,
                        'edited_at'   => $editedAt,
                        'changes'     => $changes,
                    ];
                }
            }
        }

        // 2. Fallback: if no audit log history was built, build from approved edit submissions
        if (empty($history) && $editSubs->isNotEmpty()) {
            foreach ($editSubs as $editSub) {
                $payload = is_array($editSub->payload) ? $editSub->payload : [];
                $staffName = $editSub->submitted_by_name ?? ($payload['staff_editor_name'] ?? 'Staff Member');
                $headName = $editSub->reviewed_by_name ?? 'Unit Head';
                $changes = $payload['changes'] ?? [];

                if (empty($changes) && !empty($payload['edited_field_labels'])) {
                    $changes = self::buildChangesFromFieldLabels($payload, $case);
                }

                $changes = self::hydrateMissingChangeValues($changes, $case, $payload);
                $editedAt = self::formatEditTimestamp(null, $editSub->reviewed_at ?? $editSub->updated_at);

                $history[] = [
                    'mode'        => 'staff_approved',
                    'sentence'    => "This case was edited by {$staffName} and approved by {$headName}.",
                    'staff_name'  => $staffName,
                    'head_name'   => $headName,
                    'editor_name' => $staffName,
                    'edited_at'   => $editedAt,
                    'changes'     => $changes,
                ];
            }
        }

        if (empty($history)) {
            return null;
        }

        $latest = $history[0];

        return [
            'has_edit'    => true,
            'mode'        => $latest['mode'],
            'sentence'    => $latest['sentence'],
            'staff_name'  => $latest['staff_name'],
            'head_name'   => $latest['head_name'],
            'editor_name' => $latest['editor_name'],
            'edited_at'   => $latest['edited_at'],
            'changes'     => $latest['changes'],
            'history'     => $history,
        ];
    }

    /**
     * Format an edit timestamp consistently as 'd M Y, g:i A'.
     */
    protected static function formatEditTimestamp(?string $raw, mixed $fallbackDate = null): ?string
    {
        if (!empty($raw)) {
            try {
                return Carbon::parse($raw)->format('d M Y, g:i A');
            } catch (\Throwable $e) {
                return $raw;
            }
        }

        return $fallbackDate?->format('d M Y, g:i A');
    }

    /**
     * Build a structured changes list from legacy edited_field_labels/edited_fields arrays.
     */
    protected static function buildChangesFromFieldLabels(array $subPayload, mixed $case): array
    {
        $changes = [];
        foreach ($subPayload['edited_field_labels'] ?? [] as $idx => $label) {
            $fKey = $subPayload['edited_fields'][$idx] ?? 'field';
            $currVal = self::resolveCurrentFieldValue($fKey, $case, $subPayload);
            $changes[] = [
                'field'    => $fKey,
                'label'    => $label,
                'previous' => $subPayload['previous_' . $fKey] ?? 'Not recorded',
                'current'  => $currVal ?? 'Updated',
            ];
        }

        return $changes;
    }

    /**
     * Replace placeholder change values ('Original Record', 'Updated by ...') with actual recorded values.
     */
    protected static function hydrateMissingChangeValues(array $changes, mixed $case, array $subPayload = []): array
    {
        foreach ($changes as $idx => $change) {
            if (!is_array($change)) {
                continue;
            }
            $fKey = $change['field'] ?? 'field';
            $prev = (string) ($change['previous'] ?? '');
            $curr = (string) ($change['current'] ?? '');

            if ($prev === 'Original Record' || $prev === '') {
                $changes[$idx]['previous'] = $subPayload['previous_' . $fKey] ?? 'Not recorded';
            }

            if ($curr === '' || str_starts_with($curr, 'Updated by ')) {
                $resolvedCurr = self::resolveCurrentFieldValue($fKey, $case, $subPayload);
                $changes[$idx]['current'] = $resolvedCurr ?? 'Updated';
            }
        }

        return $changes;
    }

    /**
     * Resolve the current display value for a case field from the submission payload or case record.
     */
    protected static function resolveCurrentFieldValue(string $fKey, mixed $case, array $subPayload = []): ?string
    {
        $docketData = is_object($case)
            ? (is_array($case->docket_data) ? $case->docket_data : (json_decode($case->docket_data ?? '[]', true) ?: []))
            : [];

        $currVal = $subPayload[$fKey] ?? (is_object($case) ? ($case->{$fKey} ?? null) : null);

        if ($currVal === null && $fKey === 'offense_description') {
            $currVal = is_object($case) ? ($case->description ?? null) : null;
        }
        if (empty($currVal) && !empty($docketData['suspects'][0][$fKey])) {
            $currVal = $docketData['suspects'][0][$fKey];
        }
        if (empty($currVal) && !empty($docketData['seizures'][0][$fKey])) {
            $currVal = $docketData['seizures'][0][$fKey];
        }
        if (empty($currVal) && !empty($docketData['lab_examination'][$fKey])) {
            $currVal = $docketData['lab_examination'][$fKey];
        }

        if (is_array($currVal)) {
            $currVal = implode(', ', array_filter(array_map('strval', $currVal)));
        }

        return is_scalar($currVal) && trim((string) $currVal) !== '' ? trim((string) $currVal) : null;
    }
}

