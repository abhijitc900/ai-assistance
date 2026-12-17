<?php

namespace App\Services\Ai\Tools\Concerns;

use App\Models\Course;
use App\Models\Student;
use App\Services\Ai\Exceptions\ToolException;

trait ResolvesRecords
{
    /**
     * Resolve a student from an explicit ID, an email, a student code, or a
     * free-text name. Exact matches win; the name search only falls back to a
     * partial match, and an ambiguous result is rejected rather than guessed.
     */
    protected function resolveStudent(array $arguments, string $toolName): Student
    {
        $id = $this->optionalInt($arguments, 'student_id');
        $email = $this->optionalString($arguments, 'email');
        $code = $this->optionalString($arguments, 'student_code');

        if ($id !== null) {
            $student = Student::query()->withTrashed()->find($id);

            if ($student === null) {
                throw ToolException::notFound($toolName, 'student with id '.$id);
            }

            return $student;
        }

        if ($email !== null) {
            $student = Student::query()->withTrashed()->where('email', $email)->first();

            if ($student === null) {
                throw ToolException::notFound($toolName, 'student with email '.$email);
            }

            return $student;
        }

        if ($code !== null) {
            $student = Student::query()->withTrashed()->where('student_code', $code)->first();

            if ($student === null) {
                throw ToolException::notFound($toolName, 'student with code '.$code);
            }

            return $student;
        }

        $name = $this->optionalString($arguments, 'name') ?? $this->optionalString($arguments, 'full_name');

        if ($name === null) {
            throw ToolException::missingField($toolName, 'student_id');
        }

        $student = Student::query()
            ->withTrashed()
            ->whereRaw("CONCAT(first_name, ' ', last_name) = ?", [$name])
            ->first();

        if ($student !== null) {
            return $student;
        }

        $candidates = Student::query()
            ->withTrashed()
            ->where(fn ($query) => $query
                ->where('first_name', 'like', "%{$name}%")
                ->orWhere('last_name', 'like', "%{$name}%")
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$name}%"]))
            ->limit(10)
            ->get();

        if ($candidates->isEmpty()) {
            throw ToolException::notFound($toolName, 'student named '.$name);
        }

        if ($candidates->count() > 1) {
            $list = $candidates
                ->map(fn (Student $candidate): string => "{$candidate->student_code} {$candidate->full_name}")
                ->implode(', ');

            throw new ToolException(
                "Several students match '{$name}' ({$list}). Re-run with an explicit student_id or student_code.",
                $toolName,
            );
        }

        return $candidates->first();
    }

    /**
     * Resolve a course by explicit ID, then exact code, then unique title match.
     */
    protected function resolveCourse(array $arguments, string $toolName): Course
    {
        $id = $this->optionalInt($arguments, 'course_id');
        $code = $this->optionalString($arguments, 'course_code');

        if ($id !== null) {
            $course = Course::query()->withTrashed()->find($id);

            if ($course === null) {
                throw ToolException::notFound($toolName, 'course with id '.$id);
            }

            return $course;
        }

        if ($code === null) {
            $code = $this->optionalString($arguments, 'course');
        }

        if ($code === null) {
            throw ToolException::missingField($toolName, 'course_code');
        }

        $course = Course::query()
            ->withTrashed()
            ->whereRaw('UPPER(code) = ?', [mb_strtoupper($code)])
            ->orWhereRaw('UPPER(title) = ?', [mb_strtoupper($code)])
            ->first();

        if ($course !== null) {
            return $course;
        }

        $candidates = Course::query()
            ->withTrashed()
            ->where(fn ($query) => $query
                ->where('title', 'like', "%{$code}%")
                ->orWhere('code', 'like', "%{$code}%"))
            ->limit(10)
            ->get();

        if ($candidates->isEmpty()) {
            throw ToolException::notFound($toolName, 'course matching '.$code);
        }

        if ($candidates->count() > 1) {
            $list = $candidates->map(fn (Course $candidate): string => "{$candidate->code} {$candidate->title}")->implode(', ');

            throw new ToolException(
                "Several courses match '{$code}' ({$list}). Re-run with an exact course_code.",
                $toolName,
            );
        }

        return $candidates->first();
    }
}
