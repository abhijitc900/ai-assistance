<?php

namespace App\Enums;

/**
 * The academic semesters, stored in the same casing the database uses so that
 * assistant-written rows match seeded rows and group correctly in reports.
 */
enum Semester: string
{
    case Spring = 'Spring';
    case Autumn = 'Autumn';

    public function label(): string
    {
        return $this->value;
    }

    /**
     * Lowercase values, for comparison against free-text model output.
     *
     * @return list<string>
     */
    public static function lowercaseValues(): array
    {
        return array_map(strtolower(...), array_column(self::cases(), 'value'));
    }

    /**
     * Map a lowercase or capitalised model response onto the stored casing.
     */
    public static function normalise(string $value): ?self
    {
        return self::tryFrom(ucfirst(strtolower(trim($value))));
    }
}
