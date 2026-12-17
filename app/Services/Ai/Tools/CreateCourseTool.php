<?php

namespace App\Services\Ai\Tools;

use App\Models\Course;
use App\Services\Ai\Exceptions\ToolException;
use Illuminate\Database\QueryException;

class CreateCourseTool extends BaseTool
{
    public function name(): string
    {
        return 'create_course';
    }

    public function description(): string
    {
        return 'Add a new course to the catalogue. Requires a short uppercase code and a title. Set is_active to false '
            .'to create the course without opening it for enrollment.';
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
                'code' => ['type' => 'string', 'description' => 'Short course code, e.g. CS101. Required.'],
                'title' => ['type' => 'string', 'description' => 'Full course title. Required.'],
                'description' => ['type' => 'string'],
                'credits' => ['type' => 'integer', 'description' => 'Credit weight, typically 2-5. Defaults to 3.'],
                'instructor' => ['type' => 'string', 'description' => 'Who teaches the course.'],
                'fee' => ['type' => 'number', 'description' => 'Tuition fee for the course. Defaults to 0.'],
                'is_active' => ['type' => 'boolean', 'description' => 'Whether students may enroll. Defaults to true.'],
            ],
            'required' => ['code', 'title'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        $this->rejectUnknownKeys($arguments, [
            'code' => null,
            'title' => null,
            'description' => null,
            'credits' => null,
            'instructor' => null,
            'fee' => null,
            'is_active' => null,
        ]);

        $code = mb_strtoupper($this->requiredString($arguments, 'code'));

        if (preg_match('/^[A-Z0-9]{2,32}$/', $code) !== 1) {
            throw ToolException::invalidField(
                $this->name(),
                'code',
                "'{$code}' must be 2-32 characters using only letters and digits",
            );
        }

        $credits = $this->optionalInt($arguments, 'credits') ?? 3;

        if ($credits < 0 || $credits > 12) {
            throw ToolException::invalidField($this->name(), 'credits', 'must be between 0 and 12');
        }

        $fee = $this->optionalFloat($arguments, 'fee') ?? 0.0;

        if ($fee < 0) {
            throw ToolException::invalidField($this->name(), 'fee', 'cannot be negative');
        }

        return [
            'code' => $code,
            'title' => $this->requiredString($arguments, 'title'),
            'description' => $this->optionalString($arguments, 'description'),
            'credits' => $credits,
            'instructor' => $this->optionalString($arguments, 'instructor') ?? 'Unassigned',
            'fee' => $fee,
            'is_active' => (bool) ($arguments['is_active'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preflight(array $arguments): void
    {
        $code = (string) ($arguments['code'] ?? '');

        if (Course::query()->withTrashed()->where('code', $code)->exists()) {
            throw new ToolException(
                "Course {$code} already exists. Call list_courses to inspect it, and edit it from the admin panel if it needs changing.",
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
            $course = Course::query()->create($arguments);
        } catch (QueryException $exception) {
            // Re-check at write time: the code may have been taken between the
            // preflight and the confirmed approval.
            if ($this->isUniqueViolation($exception)) {
                throw new ToolException(
                    "Course {$arguments['code']} already exists.",
                    $this->name(),
                );
            }

            throw $exception;
        }

        return [
            'success' => true,
            'course_id' => $course->id,
            'code' => $course->code,
            'title' => $course->title,
            'message' => "Created course {$course->code} — {$course->title}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return sprintf(
            'Add course: %s — %s',
            $arguments['code'] ?? '?',
            $arguments['title'] ?? '?',
        );
    }
}
