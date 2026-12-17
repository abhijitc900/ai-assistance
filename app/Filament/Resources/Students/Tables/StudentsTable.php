<?php

namespace App\Filament\Resources\Students\Tables;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('student_code')
            ->columns([
                TextColumn::make('student_code')
                    ->label('Code')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->width(110),

                TextColumn::make('full_name')
                    ->label('Name')
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(['first_name', 'last_name'])
                    ->description(fn (Student $record): string => $record->email),

                TextColumn::make('phone')
                    ->label('Phone')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('gender')
                    ->badge()
                    ->formatStateUsing(fn (StudentGender $state): string => $state->label())
                    ->toggleable(),

                TextColumn::make('course_codes')
                    ->label('Courses')
                    ->state(fn (Student $record): string => $record->enrollments
                        ->loadMissing('course')
                        ->pluck('course.code')
                        ->filter()
                        ->take(4)
                        ->join(', '))
                    ->badge()
                    ->color('gray')
                    ->toggleable(),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (StudentStatus $state): string => $state->label())
                    ->color(fn (StudentStatus $state): string => match ($state) {
                        StudentStatus::Active => 'success',
                        StudentStatus::Inactive => 'gray',
                        StudentStatus::Graduated => 'info',
                        StudentStatus::Suspended => 'danger',
                    })
                    ->sortable(),

                TextColumn::make('admission_date')
                    ->label('Admitted')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('deleted_at')
                    ->label('Deleted')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(StudentStatus::options())
                    ->placeholder('Any status'),

                SelectFilter::make('gender')
                    ->options(StudentGender::options())
                    ->placeholder('Any gender'),

                TernaryFilter::make('trashed')
                    ->label('Deleted only'),

                Filter::make('unassigned')
                    ->label('No courses')
                    ->query(fn (Builder $query): Builder => $query->whereDoesntHave('enrollments'))
                    ->indicateUsing(fn (): array => ['No courses']),

                Filter::make('advanced')
                    ->form([
                        TextInput::make('code')
                            ->label('Student code')
                            ->placeholder('STU-0001'),

                        TextInput::make('email')
                            ->label('Email contains')
                            ->email(),

                        Select::make('status')
                            ->options(StudentStatus::options())
                            ->placeholder('Any status'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['code'] ?? null),
                                fn (Builder $q): Builder => $q->where('student_code', 'like', '%'.$data['code'].'%'),
                            )
                            ->when(
                                filled($data['email'] ?? null),
                                fn (Builder $q): Builder => $q->where('email', 'like', '%'.$data['email'].'%'),
                            )
                            ->when(
                                filled($data['status'] ?? null),
                                fn (Builder $q): Builder => $q->where('status', $data['status']),
                            );
                    })
                    ->indicateUsing(fn (array $data): array => array_keys(array_filter($data))),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
