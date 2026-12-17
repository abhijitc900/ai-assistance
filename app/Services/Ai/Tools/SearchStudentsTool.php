<?php

namespace App\Services\Ai\Tools;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;

class SearchStudentsTool extends BaseTool
{
    public function name(): string
    {
        return 'search_students';
    }

    public function description(): string
    {
        return 'Search and list students. Use this to look someone up before updating, enrolling or deleting them. '
            .'Matches name, email, phone or student code. Leave the query blank to list all students.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Free-text search across name, email, phone and student code.',
                ],
                'status' => [
                    'type' => 'string',
                    'enum' => array_column(StudentStatus::cases(), 'value'),
                    'description' => 'Restrict to a single student status.',
                ],
                'gender' => [
                    'type' => 'string',
                    'enum' => array_column(StudentGender::cases(), 'value'),
                ],
                'course_code' => [
                    'type' => 'string',
                    'description' => 'Only students enrolled in this course code, e.g. CS101.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Maximum rows to return (1-50, default 15).',
                ],
            ],
            'required' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        $this->rejectUnknownKeys($arguments, [
            'query' => null,
            'status' => null,
            'gender' => null,
            'course_code' => null,
            'limit' => null,
        ]);

        $limit = $this->optionalInt($arguments, 'limit') ?? 15;

        return [
            'query' => $this->optionalString($arguments, 'query'),
            'status' => $this->optionalEnum($arguments, 'status', array_column(StudentStatus::cases(), 'value')),
            'gender' => $this->optionalEnum($arguments, 'gender', array_column(StudentGender::cases(), 'value')),
            'course_code' => $this->optionalString($arguments, 'course_code'),
            'limit' => max(1, min(50, $limit)),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $query = Student::query()->with('enrollments.course:id,code,title');

        $term = $arguments['query'] ?? null;

        if (is_string($term) && $term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$term}%"])
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('student_code', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            });
        }

        if (isset($arguments['status']) && $arguments['status'] !== null) {
            $query->where('status', $arguments['status']);
        }

        if (isset($arguments['gender']) && $arguments['gender'] !== null) {
            $query->where('gender', $arguments['gender']);
        }

        if (isset($arguments['course_code']) && $arguments['course_code'] !== null) {
            $query->whereHas('enrollments.course', fn ($course) => $course->where('code', $arguments['course_code']));
        }

        $limit = (int) ($arguments['limit'] ?? 15);

        $students = $query
            ->orderBy('student_code')
            ->limit($limit)
            ->get();

        return [
            'total_returned' => $students->count(),
            'students' => $students
                ->map(fn (Student $student): array => $this->present($student))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Student $student): array
    {
        return [
            'student_code' => $student->student_code,
            'full_name' => $student->full_name,
            'email' => $student->email,
            'phone' => $student->phone,
            'status' => $student->status->value,
            'admission_date' => $student->admission_date->toDateString(),
            'courses' => $student->enrollments
                ->pluck('course.code')
                ->filter()
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return 'Searching students'.($arguments['query'] ?? null ? ' matching "'.$arguments['query'].'"' : '');
    }
}
