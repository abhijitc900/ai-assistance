<?php

namespace App\Services\Ai\Tools;

use App\Enums\EnrollmentStatus;
use App\Enums\Semester;
use App\Enums\StudentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;

class DashboardStatsTool extends BaseTool
{
    public function name(): string
    {
        return 'dashboard_stats';
    }

    public function description(): string
    {
        return 'Return aggregate counts across students, courses and enrollments: totals, breakdowns by '
            .'status and gender, per-semester enrollment volume, and the most recently enrolled students. '
            .'Use this for questions like "how many students are there" or "show me this semester\'s numbers".';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'required' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        return [
            'totals' => [
                'students' => Student::query()->count(),
                'active_students' => Student::query()->active()->count(),
                'courses' => Course::query()->count(),
                'active_courses' => Course::query()->active()->count(),
                'enrollments' => Enrollment::query()->count(),
            ],
            'students_by_status' => $this->countBy(Student::query(), 'status'),
            'students_by_gender' => $this->countBy(Student::query(), 'gender'),
            'enrollments_by_status' => $this->countBy(Enrollment::query(), 'status'),
            'enrollments_by_semester' => Enrollment::query()
                ->selectRaw('academic_year, semester, COUNT(*) as total')
                ->groupBy('academic_year', 'semester')
                ->orderByDesc('academic_year')
                ->orderBy('semester')
                ->get()
                ->map(fn (Enrollment $row): array => [
                    'academic_year' => (int) $row->getAttribute('academic_year'),
                    'semester' => (string) $row->getAttribute('semester'),
                    'total' => (int) $row->getAttribute('total'),
                ])
                ->all(),
            'recent_enrollments' => Enrollment::query()
                ->with(['student:id,student_code,first_name,last_name', 'course:id,code,title'])
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (Enrollment $row): array => [
                    'student' => $row->student?->full_name ?? 'Unknown',
                    'student_code' => $row->student?->student_code,
                    'course_code' => $row->course?->code,
                    'semester' => $row->semester,
                    'academic_year' => $row->academic_year,
                    'status' => $row->status->value,
                    'grade' => $row->grade,
                ])
                ->all(),
            'current_semester' => $this->currentSemester(),
            'status_vocabulary' => [
                'student_status' => array_column(StudentStatus::cases(), 'value'),
                'enrollment_status' => array_column(EnrollmentStatus::cases(), 'value'),
            ],
        ];
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return array<string, int>
     */
    private function countBy($query, string $column): array
    {
        /** @var array<string, int> $counts */
        $counts = $query
            ->selectRaw("{$column} as bucket, COUNT(*) as total")
            ->groupBy($column)
            ->pluck('total', 'bucket')
            ->map(fn ($value): int => (int) $value)
            ->all();

        return $counts;
    }

    /**
     * @return array{semester: string, academic_year: int}
     */
    private function currentSemester(): array
    {
        $now = now();
        $year = $now->year;

        // Autumn runs August-December; Spring runs January-July.
        $semester = $now->month >= 8 ? Semester::Autumn->value : Semester::Spring->value;

        if ($now->month < 8 && $now->month >= 1) {
            $academicYear = $now->month <= 6 ? $year : $year - 1;
        } else {
            $academicYear = $year;
        }

        return ['semester' => $semester, 'academic_year' => $academicYear];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return 'Collecting dashboard statistics';
    }
}
