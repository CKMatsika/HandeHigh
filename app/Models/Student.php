<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'user_id',
        'first_name',
        'last_name',
        'other_names',
        'email',
        'gender',
        'date_of_birth',
        'birth_entry_number',
        'admission_number',
        'registration_number',
        'grade',
        'class_name',
        'house_id',
        'is_boarding',
        'funding_status',
        'has_transport',
        'status',
        'status_before_archive',
        'archived_at',
        'archived_by',
        'archive_reason',
        'exit_type',
        'exit_date',
        'exit_remarks',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'exit_date' => 'date',
        'archived_at' => 'datetime',
        'is_boarding' => 'boolean',
        'has_transport' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updated(function (Student $student) {
            if ($student->wasChanged('funding_status')) {
                AuditLog::create(['school_id' => $student->school_id, 'user_id' => auth()->id(), 'action' => 'funding_status_changed',
                    'model_type' => self::class, 'model_id' => $student->id, 'module' => 'scholarships',
                    'old_values' => ['funding_status' => $student->getRawOriginal('funding_status')],
                    'new_values' => ['funding_status' => $student->funding_status], 'description' => 'Student funding classification changed']);
            }
        });
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Single source of truth for active operational student counts across
     * Student Management, Leadership Dashboards, and Year-End Rollover.
     * Excludes archived/inactive students and students parked in the Unreconciled Holding Area.
     */
    public function scopeOperationalActive($query, ?int $schoolId = null)
    {
        if ($schoolId !== null) {
            $query->where('students.school_id', $schoolId);
        }

        return $query
            ->where('students.status', 'active')
            ->where(function ($q) {
                $q->whereNull('students.grade')
                    ->orWhere('students.grade', '!=', 'Holding');
            })
            ->where(function ($q) {
                $q->whereNull('students.class_name')
                    ->orWhere('students.class_name', '!=', 'Unreconciled Holding');
            });
    }

    public function scopeInHolding($query, ?int $schoolId = null)
    {
        if ($schoolId !== null) {
            $query->where('students.school_id', $schoolId);
        }

        return $query
            ->where('students.status', '!=', 'archived')
            ->where(function ($q) {
                $q->where('students.grade', 'Holding')
                    ->orWhere('students.class_name', 'Unreconciled Holding');
            });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function guardians()
    {
        return $this->belongsToMany(Guardian::class)
            ->withPivot(['relationship', 'is_primary'])
            ->withTimestamps();
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }


    public function currentEnrollment()
    {
        return $this->hasOne(Enrollment::class)
            ->where('status', 'active')
            ->latestOfMany('id');
    }

    public function getGradeAttribute($value)
    {
        if (! empty($value)) {
            return $value;
        }

        return $this->currentEnrollment?->grade ?? $this->latestEnrollment?->grade;
    }

    public function getClassNameAttribute($value)
    {
        if (! empty($value)) {
            return $value;
        }

        $enrollment = $this->currentEnrollment ?? $this->latestEnrollment;
        return $enrollment?->class?->name ?? $enrollment?->class_name;
    }

    public function attendances()
    {
        return $this->morphMany(Attendance::class, 'attendable');
    }

    public function getFullNameAttribute()
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function scholarships()
    {
        return $this->hasMany(StudentScholarship::class);
    }
    public function sponsorClaims() { return $this->hasMany(SponsorClaim::class); }

    public function getCategoryLabelAttribute(): string
    {
        $residency = $this->isBoardingOn() ? 'Boarding' : 'Day';
        return $this->funding_status === 'scholarship' ? 'Scholarship — ' . $residency : $residency;
    }

    public function scopeFundingStatus($query, string $status)
    {
        return $query->where('funding_status', $status);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function results()
    {
        return $this->hasMany(Result::class);
    }

    /**
     * Get student positions (note: student_id column stores user_id due to legacy FK).
     */
    public function studentPositions()
    {
        return $this->hasMany(StudentPosition::class, 'student_id');
    }

    public function currentPositions()
    {
        return $this->studentPositions()->current();
    }

    /**
     * Get student clubs (note: student_id column stores user_id due to legacy FK).
     */
    public function studentClubs()
    {
        return $this->hasMany(StudentClub::class, 'student_id');
    }

    public function currentClubs()
    {
        return $this->studentClubs()->current();
    }

    /**
     * Get student sports (note: student_id column stores user_id due to legacy FK).
     */
    public function studentSports()
    {
        return $this->hasMany(StudentSport::class, 'student_id');
    }

    public function currentSports()
    {
        return $this->studentSports()->current();
    }

    public function getSdaPositionAttribute()
    {
        if (!$this->user) {
            return null;
        }
        $membership = $this->user->sdaCommitteeMembers()->with('role')->first();
        return $membership ? $membership->role->name : null;
    }

    public function hasLeadershipRoles()
    {
        return $this->currentPositions()->exists();
    }

    // --- NEW RELATIONSHIPS: Student Lifecycle Management ---

    public function house()
    {
        return $this->belongsTo(SchoolHouse::class, 'house_id');
    }

    public function subjects()
    {
        return $this->belongsToMany(Subject::class, 'student_subjects')
            ->withPivot(['academic_year', 'term', 'is_active'])
            ->withTimestamps();
    }

    public function currentSubjects()
    {
        $year = request()->get('academic_year', date('Y'));
        $term = request()->get('term', '1');
        return $this->subjects()
            ->wherePivot('academic_year', $year)
            ->wherePivot('term', $term)
            ->wherePivot('is_active', true);
    }

    public function assets()
    {
        return $this->hasMany(StudentAsset::class);
    }

    public function allocatedAssets()
    {
        return $this->assets()->where('status', 'allocated');
    }

    public function transfers()
    {
        return $this->hasMany(StudentTransfer::class);
    }

    public function latestTransfer()
    {
        return $this->hasOne(StudentTransfer::class)->latest();
    }

    public function libraryAccess()
    {
        return $this->hasOne(StudentLibraryAccess::class);
    }

    public function bedAssignments()
    {
        return $this->hasMany(BedAssignment::class);
    }

    public function currentBedAssignment()
    {
        return $this->hasOne(BedAssignment::class)->where('is_current', true);
    }

    public function currentBed()
    {
        return $this->hasOneThrough(Bed::class, BedAssignment::class, 'student_id', 'id', null, 'bed_id')
            ->where('bed_assignments.is_current', true);
    }

    public function dormitory()
    {
        return $this->hasOneThrough(Dormitory::class, BedAssignment::class, 'student_id', 'id', null, 'dormitory_id')
            ->where('bed_assignments.is_current', true);
    }

    public function latestEnrollment()
    {
        return $this->hasOne(Enrollment::class)->latestOfMany();
    }

    public function getEffectiveResidency(?string $academicYear = null, ?string $term = null): string
    {
        $query = $this->enrollments();
        if ($academicYear) {
            $query->where('academic_year', $academicYear);
        }
        if ($term) {
            $query->where('term', $term);
        }
        $enrollment = $query->latest('enrollment_date')->first() ?? $this->latestEnrollment;

        if ($enrollment) {
            return $enrollment->isBoarder() ? 'boarding' : 'day';
        }

        return $this->is_boarding ? 'boarding' : 'day';
    }

    public function isBoardingOn(?string $academicYear = null, ?string $term = null): bool
    {
        return $this->getEffectiveResidency($academicYear, $term) === 'boarding';
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeBoarding($query)
    {
        return $query->where('is_boarding', true);
    }

    public function scopeDayScholar($query)
    {
        return $query->where('is_boarding', false);
    }

    public function isGraduating()
    {
        $graduatingGrades = ['Grade 7', 'Form 4', 'Form 6'];
        return in_array($this->grade, $graduatingGrades);
    }

    public function getGradeLevelAttribute()
    {
        if (str_starts_with($this->grade ?? '', 'Grade')) {
            return 'primary';
        }
        return 'secondary';
    }

    public function careerAssessment()
    {
        return $this->hasOne(\App\Models\CareerGuidanceAssessment::class, 'student_id')
            ->latest('assessment_date');
    }

    public function careerInterest()
    {
        return $this->hasOne(\App\Models\StudentCareerInterest::class, 'student_id');
    }

    public function clearances()
    {
        return $this->hasMany(\App\Models\StudentClearance::class, 'student_id');
    }

    public function latestClearance()
    {
        return $this->hasOne(\App\Models\StudentClearance::class, 'student_id')->latestOfMany();
    }

    public function activeClearance()
    {
        return $this->hasOne(\App\Models\StudentClearance::class, 'student_id')
            ->whereIn('status', ['pending_clearance', 'fully_cleared']);
    }

    public function borrowRecords()
    {
        return $this->hasMany(\App\Models\BorrowRecord::class, 'student_id');
    }

    public function studentAssets()
    {
        return $this->hasMany(\App\Models\StudentAsset::class, 'student_id');
    }
}
