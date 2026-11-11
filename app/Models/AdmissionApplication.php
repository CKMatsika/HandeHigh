<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionApplication extends Model
{
    public const STATUSES = ['submitted', 'incomplete', 'under_review', 'waitlisted', 'accepted', 'rejected', 'withdrawn', 'enrolled'];

    protected $fillable = [
        'school_id', 'application_number', 'idempotency_key', 'academic_year', 'entry_form', 'requested_class_id',
        'student_first_name', 'student_other_names', 'student_last_name', 'student_date_of_birth', 'student_gender',
        'birth_certificate_number', 'previous_school', 'subject_combination', 'residency',
        'guardian_first_name', 'guardian_last_name', 'guardian_relationship', 'guardian_email', 'guardian_phone',
        'guardian_alternate_phone', 'guardian_address', 'required_document_types', 'status', 'review_notes',
        'decision_reason', 'capacity_override_reason', 'reviewed_by', 'decision_by', 'student_id', 'enrollment_id',
        'invoice_id', 'submitted_at', 'decision_at', 'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'student_date_of_birth' => 'date',
            'required_document_types' => 'array',
            'submitted_at' => 'datetime',
            'decision_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function school() { return $this->belongsTo(School::class); }
    public function requestedClass() { return $this->belongsTo(SchoolClass::class, 'requested_class_id'); }
    public function documents() { return $this->hasMany(AdmissionApplicationDocument::class); }
    public function events() { return $this->hasMany(AdmissionApplicationEvent::class)->orderBy('created_at'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function decisionMaker() { return $this->belongsTo(User::class, 'decision_by'); }
    public function student() { return $this->belongsTo(Student::class); }
    public function enrollment() { return $this->belongsTo(Enrollment::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }

    public function getMissingRequiredDocumentsAttribute(): array
    {
        $required = collect($this->required_document_types ?? [])->filter()->unique();
        $present = $this->documents->pluck('category')->unique();

        return $required->diff($present)->values()->all();
    }

    public function getIsCompleteAttribute(): bool
    {
        return $this->missing_required_fields === [] && $this->missing_required_documents === [];
    }

    public function getMissingRequiredFieldsAttribute(): array
    {
        $required = [
            'student_first_name' => $this->student_first_name,
            'student_last_name' => $this->student_last_name,
            'student_date_of_birth' => $this->student_date_of_birth,
            'student_gender' => $this->student_gender,
            'previous_school' => $this->previous_school,
            'guardian_first_name' => $this->guardian_first_name,
            'guardian_last_name' => $this->guardian_last_name,
            'guardian_relationship' => $this->guardian_relationship,
            'guardian_phone' => $this->guardian_phone,
            'guardian_address' => $this->guardian_address,
        ];

        return collect($required)->filter(fn ($value) => blank($value))->keys()->all();
    }
}
