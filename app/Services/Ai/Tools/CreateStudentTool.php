<?php

namespace App\Services\Ai\Tools;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;
use Illuminate\Database\QueryException;

class CreateStudentTool extends BaseTool
{
    use Concerns\ResolvesRecords;

    public function name(): string
    {
        return 'create_student';
    }

    public function description(): string
    {
        return 'Register a new student. Requires a first name, last name and email; everything else is optional and '
            .'will be left blank if not supplied. The student code is generated automatically — never invent one. '
            .'If the user says "CS" for a course interest, do not guess: store it in the notes field.';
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
                'first_name' => ['type' => 'string', 'description' => 'Given name. Required.'],
                'last_name' => ['type' => 'string', 'description' => 'Family name. Required.'],
                'email' => ['type' => 'string', 'description' => 'Unique email address. Required.'],
                'phone' => ['type' => 'string', 'description' => 'Contact number.'],
                'date_of_birth' => ['type' => 'string', 'description' => 'Date of birth, YYYY-MM-DD.'],
                'gender' => [
                    'type' => 'string',
                    'enum' => array_column(StudentGender::cases(), 'value'),
                ],
                'address' => ['type' => 'string', 'description' => 'Home address.'],
                'admission_date' => [
                    'type' => 'string',
                    'description' => 'Date the student was admitted, YYYY-MM-DD. Defaults to today.',
                ],
                'status' => [
                    'type' => 'string',
                    'enum' => array_column(StudentStatus::cases(), 'value'),
                    'description' => 'Defaults to active.',
                ],
                'guardian_name' => ['type' => 'string'],
                'guardian_phone' => ['type' => 'string'],
                'notes' => ['type' => 'string', 'description' => 'Free text, e.g. the course or programme mentioned.'],
            ],
            'required' => ['first_name', 'last_name', 'email'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        $this->rejectUnknownKeys($arguments, [
            'first_name' => null,
            'last_name' => null,
            'email' => null,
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

        $firstName = $this->requiredString($arguments, 'first_name');
        $lastName = $this->requiredString($arguments, 'last_name');
        $email = mb_strtolower($this->requiredString($arguments, 'email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ToolException::invalidField($this->name(), 'email', "'{$email}' is not a valid address");
        }

        $gender = $this->optionalEnum($arguments, 'gender', array_column(StudentGender::cases(), 'value'))
            ?? StudentGender::Unspecified->value;

        $status = $this->optionalEnum($arguments, 'status', array_column(StudentStatus::cases(), 'value'))
            ?? StudentStatus::Active->value;

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $this->optionalString($arguments, 'phone'),
            'date_of_birth' => $this->optionalDate($arguments, 'date_of_birth'),
            'gender' => $gender,
            'address' => $this->optionalString($arguments, 'address'),
            'admission_date' => $this->optionalDate($arguments, 'admission_date') ?? now()->toDateString(),
            'status' => $status,
            'guardian_name' => $this->optionalString($arguments, 'guardian_name'),
            'guardian_phone' => $this->optionalString($arguments, 'guardian_phone'),
            'notes' => $this->optionalString($arguments, 'notes'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preflight(array $arguments): void
    {
        $email = (string) ($arguments['email'] ?? '');

        if (Student::query()->withTrashed()->where('email', $email)->exists()) {
            throw new ToolException(
                "A student with email {$email} already exists. Use update_student instead of create_student.",
                $this->name(),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        try {
            $student = Student::query()->create([
                ...$arguments,
                'student_code' => Student::nextStudentCode(),
            ]);
        } catch (QueryException $exception) {
            // Re-check at write time: the email may have been taken between the
            // preflight and the confirmed approval.
            if ($this->isUniqueViolation($exception)) {
                throw new ToolException(
                    "A student with email {$arguments['email']} already exists. Use update_student instead of create_student.",
                    $this->name(),
                );
            }

            throw $exception;
        }

        return [
            'success' => true,
            'student_id' => $student->id,
            'student_code' => $student->student_code,
            'full_name' => $student->full_name,
            'email' => $student->email,
            'message' => "Created student {$student->full_name} with code {$student->student_code}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return sprintf(
            'Add student: %s %s (%s)',
            $arguments['first_name'] ?? '?',
            $arguments['last_name'] ?? '?',
            $arguments['email'] ?? 'no email',
        );
    }
}
