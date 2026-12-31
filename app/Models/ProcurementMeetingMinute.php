<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementMeetingMinute extends Model
{
    protected $fillable = [
        'school_id',
        'procurement_requisition_id',
        'minute_number',
        'meeting_date',
        'meeting_title',
        'chairperson',
        'attendees',
        'deliberations',
        'resolution',
        'assigned_officer',
        'attachment_path',
        'attachment_name',
        'recorded_by',
    ];

    protected $casts = [
        'meeting_date' => 'date',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(ProcurementRequisition::class, 'procurement_requisition_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Generate a clean sequential Minute Number per school and year: MIN-2026-0001.
     */
    public static function nextMinuteNumber(int $schoolId, ?string $year = null): string
    {
        $yr = $year ?: date('Y');
        $prefix = "MIN-{$yr}-";

        $latest = self::where('school_id', $schoolId)
            ->where('minute_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('minute_number');

        $seq = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (self::where('school_id', $schoolId)->where('minute_number', $candidate)->exists());

        return $candidate;
    }
}
