<?php

namespace App\Filament\Widgets;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentEnrollments extends BaseWidget
{
    protected static ?string $heading = 'Latest enrollments';

    protected int|string|array $columnSpan = 2;

    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Enrollment::query()
                    ->with(['student:id,student_code,first_name,last_name', 'course:id,code'])
                    ->latest('id')
                    ->limit(10),
            )
            ->columns([
                TextColumn::make('student.student_code')
                    ->label('Code')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('student.full_name')
                    ->label('Student')
                    ->searchable(),

                TextColumn::make('course.code')
                    ->label('Course')
                    ->badge(),

                TextColumn::make('semester')
                    ->label('Term')
                    ->formatStateUsing(fn (Enrollment $record): string => "{$record->semester} {$record->academic_year}")
                    ->badge()
                    ->color('gray'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (EnrollmentStatus $state): string => $state->label())
                    ->color(fn (EnrollmentStatus $state): string => match ($state) {
                        EnrollmentStatus::Completed => 'success',
                        EnrollmentStatus::Enrolled => 'info',
                        EnrollmentStatus::Dropped => 'warning',
                        EnrollmentStatus::Failed => 'danger',
                    }),

                TextColumn::make('grade')
                    ->label('Grade')
                    ->placeholder('—'),
            ])
            ->paginated(false);
    }
}
