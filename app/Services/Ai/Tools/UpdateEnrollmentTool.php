<?php

namespace App\Services\Ai\Tools;

use App\Enums\EnrollmentStatus;
use App\Enums\Semester;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;

class UpdateEnrollmentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    /**
     * Grade vocabulary accepted by the system.
     */
    private const GRADES = ['O', 'A+', 'A', 'B+', 'B', 'C', 'P', 'F'];

    public function name(): string
    {
        return 'update_enrollment';
    }

    public function description(): string
    {
        return 'Update an enrollment record: record a grade and marks, or change the status to completed, dropped or '
            .'failed. Identify the enrollment with enrollment_id, or by combining a student identifier with a '
            .'course_code and semester. Valid grades are O, A+, A, B+, B, C, P, F.';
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
                'grade' => ['type' => 'string', 'enum' => self::GRADES],
                'marks_obtained' => ['type' => 'number', 'description' => 'Marks out of 100.'],
                'status' => ['type' => 'string', 'enum' => array_column(EnrollmentStatus::cases(), 'value')],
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
            'grade' => null,
            'marks_obtained' => null,
            'status' => null,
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
            // The primary key alone identifies the row.
            $normalised += $this->optionalMutations($arguments);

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
        $normalised += $this->optionalMutations($arguments);

        return $normalised;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function optionalMutations(array $arguments): array
    {
        $mutations = [];

        if (array_key_exists('grade', $arguments)) {
            $grade = $this->optionalString($arguments, 'grade');

            if ($grade !== null) {
                $grade = mb_strtoupper($grade);

                if (! in_array($grade, self::GRADES, true)) {
                    throw ToolException::invalidField(
                        $this->name(),
                        'grade',
                        'must be one of: '.implode(', ', self::GRADES),
                    );
                }

                $mutations['grade'] = $grade;
            } else {
                $mutations['grade'] = null;
            }
        }

        if (array_key_exists('marks_obtained', $arguments)) {
            $marks = $this->optionalFloat($arguments, 'marks_obtained');

            if ($marks !== null && ($marks < 0 || $marks > 100)) {
                throw ToolException::invalidField($this->name(), 'marks_obtained', 'must be between 0 and 100');
            }

            $mutations['marks_obtained'] = $marks;
        }

        if (array_key_exists('status', $arguments)) {
            $status = $this->optionalEnum($arguments, 'status', array_column(EnrollmentStatus::cases(), 'value'));

            if ($status === null) {
                throw ToolException::invalidField(
                    $this->name(),
                    'status',
                    'must be one of: '.implode(', ', array_column(EnrollmentStatus::cases(), 'value')),
                );
            }

            $mutations['status'] = $status;
        }

        if ($mutations === []) {
            throw new ToolException(
                'Nothing to change. Supply grade, marks_obtained or status alongside the enrollment identifier.',
                $this->name(),
            );
        }

        return $mutations;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $enrollment = $this->resolveEnrollment($arguments);

        $changes = array_intersect_key(
            $arguments,
            array_flip(['grade', 'marks_obtained', 'status']),
        );

        $before = [];

        foreach (array_keys($changes) as $field) {
            $before[$field] = $this->stringify($enrollment->getAttribute($field));
        }

        $enrollment->fill($changes)->save();

        $applied = [];

        foreach (array_keys($changes) as $field) {
            $applied[] = [
                'field' => $field,
                'from' => $before[$field],
                'to' => $this->stringify($enrollment->getAttribute($field)),
            ];
        }

        $enrollment->load(['student:id,student_code,first_name,last_name', 'course:id,code,title']);

        return [
            'success' => true,
            'enrollment_id' => $enrollment->id,
            'student' => $enrollment->student?->full_name,
            'student_code' => $enrollment->student?->student_code,
            'course_code' => $enrollment->course?->code,
            'semester' => $enrollment->semester,
            'academic_year' => $enrollment->academic_year,
            'changes' => $applied,
            'message' => sprintf(
                'Updated %s in %s (%s %d): %s',
                $enrollment->student?->full_name ?? 'student',
                $enrollment->course?->code ?? 'course',
                $enrollment->semester,
                $enrollment->academic_year,
                implode(', ', array_map(
                    fn (array $change): string => "{$change['field']}: {$change['from']} → {$change['to']}",
                    $applied,
                )),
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

    private function stringify(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '(blank)';
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        $fields = array_values(array_intersect(['grade', 'marks_obtained', 'status'], array_keys($arguments)));

        $target = isset($arguments['enrollment_id'])
            ? "enrollment #{$arguments['enrollment_id']}"
            : sprintf(
                '%s in %s (%s %s)',
                $arguments['name'] ?? $arguments['student_code'] ?? $arguments['email'] ?? 'student',
                $arguments['course_code'] ?? 'course',
                $arguments['semester'] ?? '',
                $arguments['academic_year'] ?? '',
            );

        return trim("Update {$target}: ".implode(', ', $fields));
    }
}
