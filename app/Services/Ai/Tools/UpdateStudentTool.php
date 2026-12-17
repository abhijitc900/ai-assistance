<?php

namespace App\Services\Ai\Tools;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;
use BackedEnum;
use DateTimeInterface;

class UpdateStudentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    public function name(): string
    {
        return 'update_student';
    }

    public function description(): string
    {
        return 'Update fields on an existing student. Identify the student with student_id, student_code, email or '
            .'their full name, then supply only the fields that should change. Omitted fields are left untouched. '
            .'Search first if you are not certain which student is meant.';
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
                'email' => ['type' => 'string', 'description' => 'Existing email, used to locate the student.'],
                'name' => ['type' => 'string', 'description' => 'Full name, used to locate the student when unambiguous.'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'new_email' => ['type' => 'string', 'description' => 'Replacement email address.'],
                'phone' => ['type' => 'string'],
                'date_of_birth' => ['type' => 'string', 'description' => 'YYYY-MM-DD.'],
                'gender' => ['type' => 'string', 'enum' => array_column(StudentGender::cases(), 'value')],
                'address' => ['type' => 'string'],
                'admission_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD.'],
                'status' => ['type' => 'string', 'enum' => array_column(StudentStatus::cases(), 'value')],
                'guardian_name' => ['type' => 'string'],
                'guardian_phone' => ['type' => 'string'],
                'notes' => ['type' => 'string'],
            ],
            'required' => [],
        ];
    }

    /**
     * Normalise to pure scalars so the arguments can be persisted to the
     * pending_actions ledger and replayed verbatim on confirmation.
     *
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
            'first_name' => null,
            'last_name' => null,
            'new_email' => null,
            'phone' => null,
            'date_of_birth' => null,
            'gender' => null,
            'address' => null,
            'admission_date' => null,
            'status' => null,
            'guardian_name' => null,
            'guardian_phone' => null,
            'notes' => null,
        ]);

        $hasLocator = collect(['student_id', 'student_code', 'email', 'name'])
            ->contains(fn (string $key): bool => isset($arguments[$key]) && $arguments[$key] !== '');

        if (! $hasLocator) {
            throw new ToolException(
                'Supply one of student_id, student_code, email or name so the correct student can be located.',
                $this->name(),
            );
        }

        $normalised = [];

        foreach (['student_id', 'student_code', 'email', 'name'] as $locator) {
            if (isset($arguments[$locator]) && $arguments[$locator] !== '') {
                $normalised[$locator] = $locator === 'student_id'
                    ? $this->optionalInt($arguments, $locator)
                    : $this->optionalString($arguments, $locator);
            }
        }

        foreach (['first_name', 'last_name', 'phone', 'address', 'guardian_name', 'guardian_phone', 'notes'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $normalised[$field] = $this->optionalString($arguments, $field);
            }
        }

        if (array_key_exists('new_email', $arguments)) {
            $newEmail = mb_strtolower($this->requiredString($arguments, 'new_email'));

            if (filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw ToolException::invalidField($this->name(), 'new_email', "'{$newEmail}' is not a valid address");
            }

            $normalised['new_email'] = $newEmail;
        }

        foreach (['date_of_birth', 'admission_date'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $normalised[$field] = $this->optionalDate($arguments, $field);
            }
        }

        if (array_key_exists('gender', $arguments)) {
            $normalised['gender'] = $this->optionalEnum($arguments, 'gender', array_column(StudentGender::cases(), 'value'))
                ?? StudentGender::Unspecified->value;
        }

        if (array_key_exists('status', $arguments)) {
            $normalised['status'] = $this->optionalEnum($arguments, 'status', array_column(StudentStatus::cases(), 'value'))
                ?? StudentStatus::Active->value;
        }

        $mutations = array_diff_key($normalised, array_flip(['student_id', 'student_code', 'email', 'name']));

        if ($mutations === [] || array_filter($mutations, fn ($value): bool => $value !== null) === []) {
            throw new ToolException(
                'No fields to update. Include at least one field such as phone, status or address alongside the student identifier.',
                $this->name(),
            );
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

        $changes = $this->extractChanges($arguments, $student);

        $before = array_map(
            fn (string $field): string => $this->stringify($student->getAttribute($field)),
            array_keys($changes),
        );

        $student->fill($changes)->save();

        $applied = [];
        $after = $before;

        foreach (array_keys($changes) as $index => $field) {
            $after[$index] = $this->stringify($student->getAttribute($field));
            $applied[] = ['field' => $field, 'from' => $before[$index], 'to' => $after[$index]];
        }

        $summary = implode(', ', array_map(
            fn (array $change): string => "{$change['field']}: {$change['from']} → {$change['to']}",
            $applied,
        ));

        return [
            'success' => true,
            'student_id' => $student->id,
            'student_code' => $student->student_code,
            'full_name' => $student->full_name,
            'changes' => $applied,
            'message' => "Updated {$student->full_name} ({$student->student_code}). {$summary}",
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function extractChanges(array $arguments, Student $student): array
    {
        $changes = [];

        foreach (['first_name', 'last_name', 'phone', 'address', 'guardian_name', 'guardian_phone', 'notes', 'date_of_birth', 'admission_date', 'gender', 'status'] as $field) {
            if (array_key_exists($field, $arguments) && $arguments[$field] !== null) {
                $changes[$field] = $arguments[$field];
            }
        }

        if (array_key_exists('new_email', $arguments) && $arguments['new_email'] !== null) {
            $clash = Student::query()
                ->withTrashed()
                ->where('email', $arguments['new_email'])
                ->whereKeyNot($student->id)
                ->exists();

            if ($clash) {
                throw ToolException::invalidField(
                    $this->name(),
                    'new_email',
                    "already used by another student ({$arguments['new_email']})",
                );
            }

            $changes['email'] = $arguments['new_email'];
        }

        return $changes;
    }

    private function stringify(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '(blank)';
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        $target = $arguments['name']
            ?? $arguments['student_code']
            ?? ($arguments['student_id'] ?? null ? "id {$arguments['student_id']}" : null)
            ?? $arguments['email']
            ?? 'student';

        $fields = array_values(array_diff(array_keys($arguments), ['student_id', 'student_code', 'email', 'name']));

        return $fields === []
            ? "Update {$target}"
            : "Update {$target}: ".implode(', ', $fields);
    }
}
