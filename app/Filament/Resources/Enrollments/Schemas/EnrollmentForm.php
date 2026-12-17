<?php

namespace App\Filament\Resources\Enrollments\Schemas;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Student;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EnrollmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Enrollment')
                    ->columns(2)
                    ->schema([
                        Select::make('student_id')
                            ->label('Student')
                            ->options(fn (): array => Student::query()
                                ->orderBy('student_code')
                                ->get()
                                ->mapWithKeys(fn (Student $student): array => [
                                    $student->id => "{$student->student_code} · {$student->full_name}",
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->live()
                            ->getSearchResultsUsing(
                                fn (string $search): array => Student::query()
                                    ->where(fn ($query) => $query
                                        ->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%")
                                        ->orWhere('student_code', 'like', "%{$search}%")
                                        ->orWhere('email', 'like', "%{$search}%"))
                                    ->limit(30)
                                    ->get()
                                    ->mapWithKeys(fn (Student $student): array => [
                                        $student->id => "{$student->student_code} · {$student->full_name}",
                                    ])
                                    ->all(),
                            ),

                        Select::make('course_id')
                            ->label('Course')
                            ->options(fn (): array => Course::query()
                                ->orderBy('code')
                                ->pluck('code', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                    ]),

                Section::make('Term and outcome')
                    ->columns(3)
                    ->schema([
                        Select::make('semester')
                            ->options(['Spring' => 'Spring', 'Autumn' => 'Autumn'])
                            ->required(),

                        TextInput::make('academic_year')
                            ->label('Academic year')
                            ->numeric()
                            ->minValue(2000)
                            ->maxValue((int) date('Y') + 5)
                            ->default((int) date('Y'))
                            ->required(),

                        DatePicker::make('enrolled_at')
                            ->label('Enrolled on')
                            ->native(false)
                            ->default(now()),

                        Select::make('status')
                            ->options(EnrollmentStatus::options())
                            ->default(EnrollmentStatus::Enrolled->value)
                            ->required(),

                        TextInput::make('grade')
                            ->maxLength(4)
                            ->placeholder('O, A+, A, B+, B, C, P, F'),

                        TextInput::make('marks_obtained')
                            ->label('Marks')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100),
                    ]),
            ]);
    }
}
