<?php

namespace App\Services\Ai\Tools;

use App\Enums\Semester;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;

class DeleteEnrollmentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    public function name(): string
    {
        return 'delete_enrollment';
    }

    public function description(): string
    {
        return 'Delete a single enrollment record, for example when a student drops a course. Identify it with '
            .'enrollment_id, or by combining a student identifier with course_code, semester and academic_year. '
            .'To record a drop without deleting history, prefer update_enrollment with status dropped.';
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
                'enrollment_id' => ['type' => 'integer', 'description' => 'Primary key of the enrollment.'],
                'student_id' => ['type' => 'integer'],
                'student_code' => ['type' => 'string', 'description' => 'Student code such as STU-0001.'],
                'email' => ['type' => 'string', 'description' => 'Email of the enrolled student.'],
                'name' => ['type' => 'string', 'description' => 'Full name, when unambiguous.'],
                'course_code' => ['type' => 'string', 'description' => 'Course code such as CS101.'],
                'semester' => ['type' => 'string', 'enum' => array_column(Semester::cases(), 'value'), 'description' => 'Required unless enrollment_id is given.'],
                'academic_year' => ['type' => 'integer', 'description' => 'Required unless enrollment_id is given.'],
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
            'enrollment_id' => null,
            'student_id' => null,
            'student_code' => null,
            'email' => null,
            'name' => null,
            'course_code' => null,
            'semester' => null,
            'academic_year' => null,
        ]);

        $normalised = [];

        foreach (['student_code', 'email', 'name', 'course_code'] as $field) {
            if (isset($arguments[$field]) && $arguments[$field] !== '') {
                $normalised[$field] = $this->optionalString($arguments, $field);
            }
        }

        foreach (['enrollment_id', 'student_id', 'academic_year'] as $field) {
            if (isset($arguments[$field]) && $arguments[$field] !== '') {
                $normalised[$field] = $this->optionalInt($arguments, $field);
            }
        }

        if (isset($normalised['enrollment_id'])) {
            return $normalised;
        }

        if (! isset($normalised['course_code'])) {
            throw ToolException::missingField($this->name(), 'course_code');
        }

        $semester = $this->optionalSemester($arguments, 'semester');

        if ($semester === null) {
            throw ToolException::missingField($this->name(), 'semester');
        }

        if (! isset($normalised['academic_year'])) {
            throw ToolException::missingField($this->name(), 'academic_year');
        }

        $normalised['semester'] = ucfirst($semester);

        return $normalised;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $enrollment = $this->resolveEnrollment($arguments);
        $enrollment->load(['student:id,student_code,first_name,last_name', 'course:id,code,title']);

        $studentName = $enrollment->student?->full_name ?? 'Unknown student';
        $studentCode = $enrollment->student?->student_code;
        $courseCode = $enrollment->course?->code ?? 'course';

        $enrollment->delete();

        return [
            'success' => true,
            'enrollment_id' => $arguments['enrollment_id'] ?? null,
            'deleted' => "{$studentName} — {$courseCode} ({$enrollment->semester} {$enrollment->academic_year})",
            'message' => sprintf(
                'Deleted the enrollment of %s in %s for %s %d.',
                $studentName,
                $courseCode,
                $enrollment->semester,
                $enrollment->academic_year,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function resolveEnrollment(array $arguments): Enrollment
    {
        if (isset($arguments['enrollment_id'])) {
            $enrollment = Enrollment::query()->find($arguments['enrollment_id']);

            if ($enrollment === null) {
                throw ToolException::notFound($this->name(), 'enrollment with id '.$arguments['enrollment_id']);
            }

            return $enrollment;
        }

        /** @var Student $student */
        $student = $this->resolveStudent($arguments, $this->name());
        /** @var Course $course */
        $course = $this->resolveCourse($arguments, $this->name());

        $enrollment = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_id', $course->id)
            ->where('semester', $arguments['semester'])
            ->where('academic_year', $arguments['academic_year'])
            ->first();

        if ($enrollment === null) {
            throw ToolException::notFound(
                $this->name(),
                "enrollment of {$student->full_name} in {$course->code} for {$arguments['semester']} {$arguments['academic_year']}",
            );
        }

        return $enrollment;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        if (isset($arguments['enrollment_id'])) {
            return "DELETE enrollment #{$arguments['enrollment_id']}";
        }

        return sprintf(
            'DELETE the enrollment of %s in %s (%s %s)',
            $arguments['name'] ?? $arguments['student_code'] ?? $arguments['email'] ?? 'student',
            $arguments['course_code'] ?? 'course',
            $arguments['semester'] ?? '',
            $arguments['academic_year'] ?? '',
        );
    }
}
