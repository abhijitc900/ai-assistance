<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Enrollments';

    /**
     * @return array<string, mixed>
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('course_id')
                    ->label('Course')
                    ->options(fn (): array => Course::query()->orderBy('code')->pluck('code', 'id')->all())
                    ->searchable()
                    ->required(),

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
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('course.code')
                    ->label('Course')
                    ->badge()
                    ->searchable(),

                TextColumn::make('course.title')
                    ->label('Title')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('semester')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('academic_year')
                    ->label('Year'),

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
                    ->badge()
                    ->color('success')
                    ->placeholder('—'),

                TextColumn::make('marks_obtained')
                    ->label('Marks')
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add enrollment')
                    ->mutateDataUsing(function (Model $record, array $data): array {
                        $data['student_id'] = $record->getKey();

                        return $data;
                    }),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteAction::make(),
                ]),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(EnrollmentStatus::options()),
            ]);
    }
}
