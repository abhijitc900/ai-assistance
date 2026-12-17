<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\Exceptions\ToolException;

class DeleteStudentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    public function name(): string
    {
        return 'delete_student';
    }

    public function description(): string
    {
        return 'Remove a student permanently, together with all of their enrollments. This is destructive and cannot '
            .'be undone. Search for the student first and confirm the identity with the user before calling this. '
            .'Prefer changing the status to inactive if the student is merely leaving.';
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
                'student_id' => ['type' => 'integer', 'description' => 'Primary key of the student.'],
                'student_code' => ['type' => 'string', 'description' => 'Student code such as STU-0001.'],
                'email' => ['type' => 'string', 'description' => 'Email of the student to delete.'],
                'name' => ['type' => 'string', 'description' => 'Full name, when unambiguous.'],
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
            'student_id' => null,
            'student_code' => null,
            'email' => null,
            'name' => null,
        ]);

        $normalised = [];

        foreach (['student_code', 'email', 'name'] as $field) {
            if (isset($arguments[$field]) && $arguments[$field] !== '') {
                $normalised[$field] = $this->optionalString($arguments, $field);
            }
        }

        if (isset($arguments['student_id']) && $arguments['student_id'] !== '') {
            $normalised['student_id'] = $this->optionalInt($arguments, 'student_id');
        }

        if ($normalised === []) {
            throw ToolException::missingField($this->name(), 'student_id');
        }

        return $normalised;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $student = $this->resolveStudent($arguments, $this->name());

        $identity = "{$student->full_name} ({$student->student_code}, {$student->email})";
        $enrollmentCount = $student->enrollments()->count();

        $student->forceDelete();

        return [
            'success' => true,
            'deleted' => $identity,
            'enrollments_removed' => $enrollmentCount,
            'message' => "Deleted {$identity} and {$enrollmentCount} enrollment(s). This cannot be undone.",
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

        return "PERMANENTLY DELETE {$target} and all their enrollments";
    }
}
