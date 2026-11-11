<?php

namespace App\Services\Admissions;

use App\Models\AdmissionApplication;
use App\Models\Enrollment;
use App\Models\SchoolClass;

class ClassCapacityService
{
    public function enrolledCount(SchoolClass $class): int
    {
        return Enrollment::query()
            ->where('school_id', $class->school_id)
            ->where('class_id', $class->id)
            ->where('academic_year', $class->academic_year)
            ->where('status', 'active')
            ->whereHas('student', fn ($students) => $students->where('school_id', $class->school_id)->where('status', 'active'))
            ->distinct('student_id')
            ->count('student_id');
    }

    public function reservedCount(SchoolClass $class, ?int $excludingApplicationId = null): int
    {
        return AdmissionApplication::query()
            ->where('school_id', $class->school_id)
            ->where('academic_year', $class->academic_year)
            ->where('requested_class_id', $class->id)
            ->where('status', 'accepted')
            ->when($excludingApplicationId, fn ($query) => $query->where('id', '!=', $excludingApplicationId))
            ->count();
    }

    public function snapshot(SchoolClass $class, ?int $excludingApplicationId = null): array
    {
        $enrolled = $this->enrolledCount($class);
        $reserved = $this->reservedCount($class, $excludingApplicationId);
        $allocated = $enrolled + $reserved;
        $capacity = $class->capacity === null ? null : (int) $class->capacity;

        return [
            'capacity' => $capacity,
            'enrolled' => $enrolled,
            'reserved' => $reserved,
            'allocated' => $allocated,
            'available' => $capacity === null ? null : max(0, $capacity - $allocated),
            'full' => $capacity !== null && $allocated >= $capacity,
            'nearly_full' => $capacity !== null && $allocated < $capacity && $allocated >= (int) ceil($capacity * 0.8),
            'over_capacity' => $capacity !== null && $allocated > $capacity,
        ];
    }
}
