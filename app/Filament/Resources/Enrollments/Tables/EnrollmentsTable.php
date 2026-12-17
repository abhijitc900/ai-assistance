<?php

namespace App\Filament\Resources\Enrollments\Tables;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('student.student_code')
                    ->label('Code')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->width(110),

                TextColumn::make('student.full_name')
                    ->label('Student')
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(['first_name' => 'first_name', 'last_name' => 'last_name']),

                TextColumn::make('course.code')
                    ->label('Course')
                    ->searchable()
                    ->sortable()
                    ->badge(),

                TextColumn::make('course.title')
                    ->label('Title')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('semester')
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                TextColumn::make('academic_year')
                    ->label('Year')
                    ->sortable(),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (EnrollmentStatus $state): string => $state->label())
                    ->color(fn (EnrollmentStatus $state): string => match ($state) {
                        EnrollmentStatus::Completed => 'success',
                        EnrollmentStatus::Enrolled => 'info',
                        EnrollmentStatus::Dropped => 'warning',
                        EnrollmentStatus::Failed => 'danger',
                    })
                    ->sortable(),

                TextColumn::make('grade')
                    ->label('Grade')
                    ->badge()
                    ->color('success')
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('marks_obtained')
                    ->label('Marks')
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('enrolled_at')
                    ->label('Enrolled')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(EnrollmentStatus::options())
                    ->placeholder('Any status'),

                SelectFilter::make('semester')
                    ->options(['Spring' => 'Spring', 'Autumn' => 'Autumn'])
                    ->placeholder('Any semester'),

                Filter::make('academic_year')
                    ->form([
                        Select::make('year')
                            ->label('Academic year')
                            ->options(fn (): array => Enrollment::query()
                                ->distinct()
                                ->orderByDesc('academic_year')
                                ->pluck('academic_year', 'academic_year')
                                ->mapWithKeys(fn (int $year): array => [$year => (string) $year])
                                ->all()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['year'] ?? null),
                        fn (Builder $q): Builder => $q->where('academic_year', $data['year']),
                    ))
                    ->indicateUsing(fn (array $data): array => filled($data['year'] ?? null) ? [(string) $data['year']] : []),

                Filter::make('course')
                    ->form([
                        Select::make('course_id')
                            ->label('Course')
                            ->options(fn (): array => Course::query()->orderBy('code')->pluck('code', 'id')->all())
                            ->searchable(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['course_id'] ?? null),
                        fn (Builder $q): Builder => $q->whereHas(
                            'course',
                            fn (Builder $c): Builder => $c->where('courses.id', $data['course_id']),
                        ),
                    ))
                    ->indicateUsing(fn (array $data): array => filled($data['course_id'] ?? null) ? ['Course'] : []),

                Filter::make('ungraded')
                    ->label('Missing grade')
                    ->query(fn (Builder $query): Builder => $query->whereNull('grade'))
                    ->indicateUsing(fn (): array => ['Missing grade']),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
