<?php

namespace App\Services\Ai\Tools;

use App\Enums\Semester;
use App\Services\Ai\Contracts\Tool;
use App\Services\Ai\Exceptions\ToolException;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use Illuminate\Database\QueryException;

abstract class BaseTool implements Tool
{
    public function mutates(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preflight(array $arguments): void
    {
        //
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    abstract public function handle(array $arguments): array;

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return $this->name();
    }

    public function declaration(): ToolDeclaration
    {
        return ToolDeclaration::make(
            name: $this->name(),
            description: $this->description(),
            parameters: $this->parameters(),
            mutates: $this->mutates(),
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    /**
     * Detect a database unique-constraint violation so a race between approval
     * and execution can be reported as a friendly tool error.
     */
    protected function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true)
            || str_contains($exception->getMessage(), '1062 Duplicate entry')
            || str_contains($exception->getMessage(), 'UNIQUE constraint failed');
    }

    protected function requiredString(array $arguments, string $key): string
    {
        $value = $arguments[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw ToolException::missingField($this->name(), $key);
        }

        return trim($value);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function optionalString(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function optionalInt(array $arguments, string $key): ?int
    {
        $value = $arguments[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        throw ToolException::invalidField($this->name(), $key, 'expected a whole number');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function optionalFloat(array $arguments, string $key): ?float
    {
        $value = $arguments[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        throw ToolException::invalidField($this->name(), $key, 'expected a number');
    }

    /**
     * Resolve an academic semester to its stored casing, accepting whatever
     * capitalisation the model produced.
     */
    protected function optionalSemester(array $arguments, string $key): ?string
    {
        $value = $this->optionalString($arguments, $key);

        if ($value === null) {
            return null;
        }

        $semester = Semester::normalise($value);

        if ($semester === null) {
            throw ToolException::invalidField(
                $this->name(),
                $key,
                'must be one of: '.implode(', ', Semester::lowercaseValues()),
            );
        }

        return $semester->value;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $allowed
     */
    protected function optionalEnum(array $arguments, string $key, array $allowed): ?string
    {
        $value = $this->optionalString($arguments, $key);

        if ($value === null) {
            return null;
        }

        $normalised = strtolower($value);

        if (! in_array($normalised, $allowed, true)) {
            throw ToolException::invalidField(
                $this->name(),
                $key,
                'must be one of: '.implode(', ', $allowed),
            );
        }

        return $normalised;
    }

    /**
     * Normalise a free-text or structured date into a Y-m-d string.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function optionalDate(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            $year = $value['year'] ?? null;
            $month = $value['month'] ?? null;
            $day = $value['day'] ?? null;

            if ($year !== null && $month !== null) {
                $day ??= 1;

                if (checkdate((int) $month, (int) $day, (int) $year)) {
                    return sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day);
                }
            }

            throw ToolException::invalidField($this->name(), $key, 'unrecognised date structure');
        }

        if (! is_string($value)) {
            throw ToolException::invalidField($this->name(), $key, 'expected a date string');
        }

        $value = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $parts = explode('-', $value);

            if (checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                return $value;
            }

            throw ToolException::invalidField($this->name(), $key, 'not a real calendar date');
        }

        $timestamp = strtotime($value);

        if ($timestamp === false) {
            throw ToolException::invalidField(
                $this->name(),
                $key,
                "could not read '{$value}' as a date; use YYYY-MM-DD",
            );
        }

        return date('Y-m-d', $timestamp);
    }

    /**
     * Accept an ID, an email or a student code and resolve to the row.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $validators
     */
    protected function rejectUnknownKeys(array $arguments, array $validators): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! array_key_exists($key, $validators)) {
                throw ToolException::invalidField(
                    $this->name(),
                    (string) $key,
                    'unrecognised field; allowed fields are: '.implode(', ', array_keys($validators)),
                );
            }
        }
    }
}
