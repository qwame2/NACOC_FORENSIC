<?php

namespace App\Models;

use App\Models\Concerns\EnforcesMutuallyExclusiveCases;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuspectPreliminaryReport extends Model
{
    use EnforcesMutuallyExclusiveCases;

    protected $table = 'suspect_preliminary_reports';

    protected $fillable = [
        'case_suspect_id',
        'multiple_suspect_case_id',
        'single_suspect_case_id',
        'uploaded_by',
        'original_filename',
        'stored_filename',
        'file_path',
        'file_type',
        'file_extension',
        'file_size',
        'lab_number',
        'case_number',
        'notes',
        'status',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    // ── Relationships ──────────────────────────────────────────────────────

    /** The suspect this preliminary report belongs to */
    public function suspect(): BelongsTo
    {
        return $this->belongsTo(CaseSuspect::class, 'case_suspect_id');
    }

    /** The parent multiple suspect case dossier */
    public function multipleCase(): BelongsTo
    {
        return $this->belongsTo(MultipleSuspectCase::class, 'multiple_suspect_case_id');
    }

    /** The parent single suspect case dossier */
    public function singleCase(): BelongsTo
    {
        return $this->belongsTo(SingleSuspectCase::class, 'single_suspect_case_id');
    }

    /** The parent case dossier */
    public function case()
    {
        if ($this->single_suspect_case_id) {
            return $this->singleCase();
        }
        return $this->multipleCase();
    }

    /** The lab officer who generated/uploaded the file */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /** Human-readable file size */
    public function getFileSizeLabelAttribute(): string
    {
        $bytes = $this->file_size ?? 0;
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)    return number_format($bytes / 1024, 1)    . ' KB';
        if ($bytes > 0)        return $bytes . ' B';
        return 'System Generated';
    }

    /** Public URL to the stored file */
    public function getUrlAttribute(): string
    {
        if (empty($this->file_path)) {
            return '#';
        }
        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }
        if (str_starts_with($this->file_path, '/') || str_starts_with($this->file_path, 'Lab_Analysis/') || str_starts_with($this->file_path, 'lab-')) {
            return url($this->file_path);
        }
        return asset('storage/' . $this->file_path);
    }

    /** Returns true if the file is an image */
    public function getIsImageAttribute(): bool
    {
        return in_array($this->file_extension, ['jpg', 'jpeg', 'png', 'webp']);
    }

    // ── Scopes ────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->where('status', 'active')
              ->orWhereNull('status')
              ->orWhere('status', '!=', 'deleted');
        });
    }

    // ── Lookup helpers (used by docket & analytical report views) ─────────

    public static function forCase($caseNumber = null, $caseId = null, $extraId = null)
    {
        if (empty($caseNumber) && empty($caseId) && empty($extraId)) {
            return collect();
        }

        $cStr = (string) $caseNumber;
        $ids = array_values(array_filter([(int) $caseId, (int) $extraId]));

        return static::with('suspect:id,suspect_name')
            ->where(function ($q) use ($cStr, $ids) {
                if (!empty($cStr)) {
                    $q->where('case_number', $cStr);
                    if (!empty($ids)) {
                        $q->orWhere(function ($sub) use ($ids) {
                            $sub->where(function ($nc) {
                                $nc->whereNull('case_number')->orWhere('case_number', '');
                            })->where(function ($idSub) use ($ids) {
                                $idSub->whereIn('multiple_suspect_case_id', $ids)
                                      ->orWhereIn('single_suspect_case_id', $ids);
                            });
                        });
                    }
                } elseif (!empty($ids)) {
                    $q->where(function ($sub) use ($ids) {
                        $sub->whereIn('multiple_suspect_case_id', $ids)
                            ->orWhereIn('single_suspect_case_id', $ids);
                    });
                }
            })
            ->active()
            ->orderByDesc('created_at')
            ->get();
    }

    /** Filter a collection of preliminary files down to one suspect, by DB id first, then by name. */
    public static function filterForSuspect($files, $suspectId = null, $suspectName = null)
    {
        $norm = fn($v) => strtolower(preg_replace('/\s+/', ' ', trim((string) $v)));
        $wantedName = $norm($suspectName);

        return collect($files)->filter(function ($f) use ($suspectId, $wantedName, $norm) {
            if (!empty($suspectId) && !empty($f->case_suspect_id)) {
                if ((int) $f->case_suspect_id === (int) $suspectId) {
                    return true;
                }
            }
            $fName = !empty($f->suspect) ? ($f->suspect->suspect_name ?? null) : null;
            if ($wantedName !== '' && !empty($fName) && $norm($fName) === $wantedName) {
                return true;
            }
            if ($wantedName !== '' && !empty($fName)) {
                if (str_contains($wantedName, $norm($fName)) || str_contains($norm($fName), $wantedName)) {
                    return true;
                }
            }
            if (!empty($f->single_suspect_case_id)) {
                return true;
            }
            if (!empty($f->multiple_suspect_case_id)) {
                return false;
            }
            if (empty($f->case_suspect_id)) {
                return true;
            }
            return false;
        })->values();
    }

    /**
     * Format a raw exam/report reference into canonical NACOC/FSD/LAU/{seq}/{year} format.
     */
    public static function formatReportReference($rawRef, $case = null, $fallbackDate = null): string
    {
        $year = date('Y');
        if (!empty($case?->created_at)) {
            try {
                $year = \Carbon\Carbon::parse($case->created_at)->format('Y');
            } catch (\Exception $e) {}
        } elseif (!empty($case?->case_number) && preg_match('/(?:19|20)\d{2}/', (string) $case->case_number, $ym)) {
            $year = $ym[0];
        } elseif (!empty($fallbackDate)) {
            try {
                $year = \Carbon\Carbon::parse($fallbackDate)->format('Y');
            } catch (\Exception $e) {}
        }

        $raw = trim((string) $rawRef);

        // 1. If rawRef matches NACOC/FSD/LAU/{num}/{year}
        if (preg_match('#^NACOC/FSD/LAU/([0-9A-Za-z\-]+)/([0-9]{4})$#i', $raw, $m)) {
            $numPart = $m[1];
            $yrPart = $m[2];
            if (is_numeric($numPart) && (int) $numPart < 1000) {
                $numPart = sprintf('%03d', (int) $numPart);
            }
            return "NACOC/FSD/LAU/{$numPart}/{$yrPart}";
        }

        // 2. If rawRef matches NACOC/FSD/LAU/{num}
        if (preg_match('#^NACOC/FSD/LAU/([0-9A-Za-z\-]+)#i', $raw, $m)) {
            $numPart = $m[1];
            if (is_numeric($numPart) && (int) $numPart < 1000) {
                $numPart = sprintf('%03d', (int) $numPart);
            }
            return "NACOC/FSD/LAU/{$numPart}/{$year}";
        }

        // 3. Check for 4-digit year in rawRef
        if (preg_match('#(19\d{2}|20\d{2})#', $raw, $fullYear)) {
            $year = $fullYear[1];
        }

        // 4. Extract sequence number from rawRef
        $num = null;
        if (!empty($raw) && $raw !== 'N/A') {
            if (preg_match_all('/\d+/', $raw, $numMatches)) {
                foreach (array_reverse($numMatches[0]) as $n) {
                    if ($n !== $year && strlen($n) <= 6) {
                        $num = $n;
                        break;
                    }
                }
            }
        }

        // 5. Fallback: extract sequence from case_number (e.g. NCC-2026-0099 -> 99)
        if (empty($num) && !empty($case?->case_number)) {
            if (preg_match_all('/\d+/', (string) $case->case_number, $cMatches)) {
                foreach (array_reverse($cMatches[0]) as $cn) {
                    if ($cn !== $year) {
                        $num = $cn;
                        break;
                    }
                }
            }
        }

        // 6. Fallback: case id
        if (empty($num) && !empty($case?->id)) {
            $num = (string) $case->id;
        }

        if (empty($num)) {
            $num = '001';
        }

        if (is_numeric($num) && (int) $num < 1000) {
            $num = sprintf('%03d', (int) $num);
        }

        return "NACOC/FSD/LAU/{$num}/{$year}";
    }
}

