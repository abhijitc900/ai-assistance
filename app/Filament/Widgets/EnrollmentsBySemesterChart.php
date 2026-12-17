<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use Filament\Widgets\ChartWidget;

class EnrollmentsBySemesterChart extends ChartWidget
{
    protected ?string $heading = 'Enrollments by semester';

    protected ?string $description = 'Volume recorded for each term.';

    protected int|string|array $columnSpan = 2;

    protected static ?int $sort = 2;

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $rows = Enrollment::query()
            ->selectRaw('academic_year, semester, COUNT(*) as total')
            ->groupBy('academic_year', 'semester')
            ->orderBy('academic_year')
            ->orderBy('semester')
            ->get();

        return [
            'datasets' => [[
                'label' => 'Enrollments',
                'data' => $rows->map(fn (Enrollment $row): int => (int) $row->getAttribute('total'))->all(),
                'backgroundColor' => '#f59e0b',
                'borderRadius' => 4,
            ]],
            'labels' => $rows
                ->map(fn (Enrollment $row): string => $row->getAttribute('semester').' '.$row->getAttribute('academic_year'))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
            ],
        ];
    }
}
