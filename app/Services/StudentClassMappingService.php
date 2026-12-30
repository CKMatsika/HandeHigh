<?php

namespace App\Services;

use App\Models\SchoolClass;

/**
 * Resolves a student's grade from the school's class register when possible.
 * Class names identify streams; classes.grade is the canonical grade/form.
 */
class StudentClassMappingService
{
    private array $resolvedClassCache = [];
    private array $schoolClassesCache = [];

    public function resolveClass(
        int $schoolId,
        ?string $className,
        ?string $grade = null,
        ?string $academicYear = null,
    ): ?SchoolClass {
        if (blank($className)) {
            return null;
        }

        $normalizedName = mb_strtolower(trim($className));
        $cacheKey = implode('|', [$schoolId, $normalizedName, trim((string) $grade), trim((string) $academicYear)]);
        if (array_key_exists($cacheKey, $this->resolvedClassCache)) {
            return $this->resolvedClassCache[$cacheKey];
        }

        if (! array_key_exists($schoolId, $this->schoolClassesCache)) {
            $this->schoolClassesCache[$schoolId] = SchoolClass::where('school_id', $schoolId)
                ->orderByDesc('academic_year')
                ->get();
        }

        $classes = $this->schoolClassesCache[$schoolId]->filter(function (SchoolClass $class) use ($normalizedName, $academicYear) {
            if (mb_strtolower(trim((string) $class->name)) !== $normalizedName) {
                return false;
            }
            if ($academicYear !== null && $academicYear !== '') {
                return (string) $class->academic_year === (string) $academicYear || $class->academic_year === null;
            }
            return true;
        })->values();

        // If bare stream name like "West" was passed with grade "Form 1", also try canonical full name "Form 1 West"
        if ($classes->isEmpty() && filled($grade)) {
            $canonicalFull = $this->canonicalFullClassName($grade, $className);
            if ($canonicalFull && mb_strtolower($canonicalFull) !== $normalizedName) {
                $fullLower = mb_strtolower($canonicalFull);
                $classes = $this->schoolClassesCache[$schoolId]->filter(function (SchoolClass $class) use ($fullLower, $academicYear) {
                    if (mb_strtolower(trim((string) $class->name)) !== $fullLower) {
                        return false;
                    }
                    if ($academicYear !== null && $academicYear !== '') {
                        return (string) $class->academic_year === (string) $academicYear || $class->academic_year === null;
                    }
                    return true;
                })->values();
            }
        }

        if ($classes->isEmpty()) {
            return $this->resolvedClassCache[$cacheKey] = null;
        }

        $gradeMatches = $classes->filter(fn (SchoolClass $class) => $this->gradesMatch($class->grade, $grade));

        if ($gradeMatches->count() === 1) {
            return $this->resolvedClassCache[$cacheKey] = $gradeMatches->first();
        }

        // A unique class name is sufficient to resolve a stream even when an
        // imported grade is stale; the class register then supplies the grade.
        return $this->resolvedClassCache[$cacheKey] = ($classes->count() === 1 ? $classes->first() : null);
    }

    public function gradeAliases(?string $grade): array
    {
        if (blank($grade)) {
            return [];
        }

        $cleaned = trim($grade);
        $aliases = [$cleaned, mb_strtolower($cleaned), mb_convert_case($cleaned, MB_CASE_TITLE, 'UTF-8')];

        if (preg_match('/^(?:form|grade)\s*(\d+)$/i', $cleaned, $matches)) {
            $number = $matches[1];
            $aliases = array_merge($aliases, [$number, "Form {$number}", "Form{$number}", "Grade {$number}", "Grade{$number}"]);
        } elseif (is_numeric($cleaned)) {
            $number = (string) (int) $cleaned;
            $aliases = array_merge($aliases, [$number, "Form {$number}", "Form{$number}", "Grade {$number}", "Grade{$number}"]);
        } elseif (preg_match('/^(?:lower\s*6|l6)$/i', $cleaned)) {
            $number = '5';
            $aliases = array_merge($aliases, ['5', 'Form 5', 'Form5', 'Grade 5', 'Grade5', 'Lower 6', 'lower 6', 'L6', 'l6']);
        } elseif (preg_match('/^(?:upper\s*6|u6)$/i', $cleaned)) {
            $number = '6';
            $aliases = array_merge($aliases, ['6', 'Form 6', 'Form6', 'Grade 6', 'Grade6', 'Upper 6', 'upper 6', 'U6', 'u6']);
        }

        if (isset($number) && $number === '5') {
            $aliases = array_merge($aliases, ['Lower 6', 'lower 6', 'L6', 'l6']);
        } elseif (isset($number) && $number === '6') {
            $aliases = array_merge($aliases, ['Upper 6', 'upper 6', 'U6', 'u6']);
        }

        return array_values(array_unique(array_map(fn ($value) => trim((string) $value), $aliases)));
    }

    public function gradesMatch(?string $left, ?string $right): bool
    {
        if (blank($left) || blank($right)) {
            return blank($left) && blank($right);
        }

        return count(array_intersect($this->gradeAliases($left), $this->gradeAliases($right))) > 0;
    }

    public function canonicalGrade(int $schoolId, ?string $grade, ?string $className, ?string $academicYear = null): ?string
    {
        return $this->resolveClass($schoolId, $className, $grade, $academicYear)?->grade
            ?: (filled($grade) ? trim($grade) : null);
    }

    public function canonicalDisplayGrade(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $cleaned = trim((string) $raw);

        if (preg_match('/^(?:lowers?\s*6|l6|5\s*lowers?\s*6)/i', $cleaned)) {
            return 'Lower 6';
        }
        if (preg_match('/^(?:uppers?\s*6|u6|6\s*uppers?\s*6)/i', $cleaned)) {
            return 'Upper 6';
        }
        if (preg_match('/^(?:form|grade)\s*(\d+)\b/i', $cleaned, $m)) {
            return match ($m[1]) {
                '5' => 'Lower 6',
                '6' => 'Upper 6',
                default => 'Form ' . $m[1],
            };
        }
        if (is_numeric($cleaned)) {
            return match ((string) (int) $cleaned) {
                '5' => 'Lower 6',
                '6' => 'Upper 6',
                default => 'Form ' . (int) $cleaned,
            };
        }

        return $cleaned;
    }

    /**
     * Extract the canonical stream/major from any class name or stream string.
     * Examples:
     *  - "Form 1 West" / "1 West" / "West" -> "West"
     *  - "Lowers 6 Sciences" / "Lower 6 Science" / "Sciences" -> "Sciences"
     *  - "Upper 6 Commercial" / "Commercials" -> "Commercials"
     *  - "Lower 6 Arts" / "Arts" -> "Arts"
     */
    public function canonicalStreamName(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $cleaned = preg_replace('/\s+/', ' ', trim((string) $raw));
        // Strip leading form/grade/level prefixes like "Form 1 ", "Grade 2 ", "5 Lower 6 ", "Lowers 6 ", "Upper 6 ", "1 "
        $stripped = preg_replace('/^(?:(?:5\s+)?lowers?\s*6|(?:6\s+)?uppers?\s*6|(?:form|grade)\s*\d+|\d+)\s*[-:\/]?\s*/i', '', $cleaned);
        $stripped = trim((string) $stripped);

        if ($stripped === '') {
            return null;
        }

        $lower = mb_strtolower($stripped, 'UTF-8');

        return match (true) {
            in_array($lower, ['north', 'n'], true) => 'North',
            in_array($lower, ['east', 'e'], true) => 'East',
            in_array($lower, ['south', 's'], true) => 'South',
            in_array($lower, ['west', 'w'], true) => 'West',
            in_array($lower, ['arts', 'art'], true) => 'Arts',
            in_array($lower, ['commercials', 'commercial', 'comm', 'commerce'], true) => 'Commercials',
            in_array($lower, ['sciences', 'science', 'sci'], true) => 'Sciences',
            default => $stripped,
        };
    }

    /**
     * Build SQL exact and suffix LIKE patterns for matching a canonical stream across both
     * bare ("West", "Sciences") and full ("Form 1 West", "Lowers 6 Sciences") stored values.
     */
    public function streamMatchVariants(string $stream): array
    {
        $canonical = $this->canonicalStreamName($stream) ?? trim($stream);
        $lower = mb_strtolower($canonical, 'UTF-8');

        $exact = match ($lower) {
            'north' => ['North', 'north'],
            'east' => ['East', 'east'],
            'south' => ['South', 'south'],
            'west' => ['West', 'west'],
            'arts' => ['Arts', 'Art', 'arts', 'art'],
            'commercials' => ['Commercials', 'Commercial', 'Commerce', 'commercials', 'commercial'],
            'sciences' => ['Sciences', 'Science', 'sciences', 'science'],
            default => [$canonical, trim($stream)],
        };

        $exact = array_values(array_unique(array_filter($exact, fn ($v) => $v !== '')));
        $likes = array_values(array_unique(array_map(fn ($v) => '% ' . $v, $exact)));

        return [
            'canonical' => $canonical,
            'exact' => $exact,
            'likes' => $likes,
        ];
    }

    /**
     * Build the standardized full class name ("Form 1 West", "Lower 6 Sciences") from a grade + stream/class.
     */
    public function canonicalFullClassName(?string $grade, ?string $streamOrClass): ?string
    {
        $displayGrade = $this->canonicalDisplayGrade($grade);
        $stream = $this->canonicalStreamName($streamOrClass);

        if ($displayGrade && $stream) {
            return $displayGrade . ' ' . $stream;
        }

        return $streamOrClass ? trim($streamOrClass) : null;
    }

    public function gradeAliasesForSchool(int $schoolId, ?string $grade): array
    {
        $aliases = $this->gradeAliases($grade);
        if (blank($grade)) {
            return $aliases;
        }

        $classes = SchoolClass::where('school_id', $schoolId)->get(['name', 'grade']);
        foreach ($classes as $class) {
            if (mb_strtolower(trim((string) $class->name), 'UTF-8') === mb_strtolower(trim($grade), 'UTF-8')) {
                $aliases = array_merge($aliases, $this->gradeAliases($class->grade));
            }

            if ($this->gradesMatch($class->grade, $grade)) {
                $aliases[] = trim((string) $class->name);
                $aliases[] = mb_strtolower(trim((string) $class->name), 'UTF-8');
            }
        }

        return array_values(array_unique(array_filter($aliases, fn ($v) => $v !== '')));
    }
}
