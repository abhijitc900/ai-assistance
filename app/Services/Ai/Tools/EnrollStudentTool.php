<?php

namespace App\Services\Ai\Tools;

use App\Enums\EnrollmentStatus;
use App\Enums\Semester;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;

class EnrollStudentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    public function name(): string
    {
        return 'enroll_student';
    }

    public function description(): string
    {
        return 'Enroll a student into a course for a semester. Identify the student by student_id, student_code, '
            .'email or full name, and the course by course_code. If the user does not state a semester, ask which one '
            .'they mean rather than inventing it. A student cannot be enrolled in the same course twice in one semester.';
    }

    public function mutates(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'student_id' => ['type' => 'integer'],
                'student_code' => ['type' => 'string', 'description' => 'Student code such as STU-0001.'],
                'email' => ['type' => 'string', 'description' => 'Email of the student to enroll.'],
                'name' => ['type' => 'string', 'description' => 'Full name, when unambiguous.'],
                'course_code' => ['type' => 'string', 'description' => 'Course code such as CS101. Required.'],
                'semester' => ['type' => 'string', 'enum' => array_column(Semester::cases(), 'value'), 'description' => 'Required. Either Spring or Autumn.'],
                'academic_year' => ['type' => 'integer', 'description' => 'Four-digit year, e.g. 2026. Required.'],
                'enrolled_at' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Defaults to today.'],
            ],
            'required' => ['course_code', 'semester', 'academic_year'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        $this->rejectUnknownKeys($arguments, [
            'student_id' => null,
            'student_code' => null,
            'email' => null,
            'name' => null,
            'course_code' => null,
            'semester' => null,
            'academic_year' => null,
            'enrolled_at' => null,
        ]);

        $normalised = [];

        foreach (['student_code', 'email', 'name', 'course_code'] as $field) {
            if (isset($arguments[$field]) && $arguments[$field] !== '') {
                $normalised[$field] = $this->optionalString($arguments, $field);
            }
        }

        if (isset($arguments['student_id']) && $arguments['student_id'] !== '') {
            $normalised['student_id'] = $this->optionalInt($arguments, 'student_id');
        }

        if (! isset($normalised['course_code'])) {
            throw ToolException::missingField($this->name(), 'course_code');
        }

        $semester = $this->optionalSemester($arguments, 'semester');

        if ($semester === null) {
            throw ToolException::missingField($this->name(), 'semester');
        }

        $academicYear = $this->optionalInt($arguments, 'academic_year');

        if ($academicYear === null) {
            throw ToolException::missingField($this->name(), 'academic_year');
        }

        if ($academicYear < 2000 || $academicYear > (int) date('Y') + 5) {
            throw ToolException::invalidField($this->name(), 'academic_year', 'must be a plausible four-digit year');
        }

        $normalised['semester'] = $semester;
        $normalised['academic_year'] = $academicYear;
        $normalised['enrolled_at'] = $this->optionalDate($arguments, 'enrolled_at') ?? now()->toDateString();

        return $normalised;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        /** @var Student $student */
        $student = $this->resolveStudent($arguments, $this->name());
        /** @var Course $course */
        $course = $this->resolveCourse($arguments, $this->name());

        $existing = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_id', $course->id)
            ->where('semester', $arguments['semester'])
            ->where('academic_year', $arguments['academic_year'])
            ->exists();

        if ($existing) {
            throw new ToolException(
                "{$student->full_name} is already enrolled in {$course->code} for {$arguments['semester']} {$arguments['academic_year']}.",
                $this->name(),
            );
        }

        $enrollment = Enrollment::query()->create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'semester' => $arguments['semester'],
            'academic_year' => $arguments['academic_year'],
            'enrolled_at' => $arguments['enrolled_at'],
            'status' => EnrollmentStatus::Enrolled->value,
        ]);

        return [
            'success' => true,
            'enrollment_id' => $enrollment->id,
            'student' => $student->full_name,
            'student_code' => $student->student_code,
            'course_code' => $course->code,
            'course_title' => $course->title,
            'semester' => $enrollment->semester,
            'academic_year' => $enrollment->academic_year,
            'message' => sprintf(
                'Enrolled %s (%s) in %s — %s for %s %d.',
                $student->full_name,
                $student->student_code,
                $course->code,
                $course->title,
                $enrollment->semester,
                $enrollment->academic_year,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        $target = $arguments['name']
            ?? $arguments['student_code']
            ?? $arguments['email']
            ?? ($arguments['student_id'] ?? null ? "id {$arguments['student_id']}" : 'student');

        $course = $arguments['course_code'] ?? 'a course';

        if (isset($arguments['semester'], $arguments['academic_year'])) {
            return sprintf(
                'Enroll %s in %s for %s %d',
                $target,
                $course,
                $arguments['semester'],
                $arguments['academic_year'],
            );
        }

        return "Enroll {$target} in {$course}";
    }
}
