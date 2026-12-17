<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case Enrolled = 'enrolled';
    case Completed = 'completed';
    case Dropped = 'dropped';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Enrolled => 'Enrolled',
            self::Completed => 'Completed',
            self::Dropped => 'Dropped',
            self::Failed => 'Failed',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])
            ->all();
    }
}
