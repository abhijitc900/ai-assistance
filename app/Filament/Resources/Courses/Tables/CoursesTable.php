<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Models\Course;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label('Code')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->width(100),

                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Course $record): ?string => $record->instructor),

                TextColumn::make('credits')
                    ->label('Credits')
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('fee')
                    ->money('USD')
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('enrollments_count')
                    ->label('Students')
                    ->counts('enrollments')
                    ->sortable()
                    ->alignCenter(),

                IconColumn::make('is_active')
                    ->label('Open')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('deleted_at')
                    ->label('Deleted')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('credits')
                    ->options([
                        '2' => '2 credits',
                        '3' => '3 credits',
                        '4' => '4 credits',
                        '5' => '5 credits',
                    ])
                    ->placeholder('Any credits'),

                Filter::make('is_active')
                    ->label('Open for enrollment')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', true))
                    ->default(),

                Filter::make('no_students')
                    ->label('No students')
                    ->query(fn (Builder $query): Builder => $query->whereDoesntHave('enrollments'))
                    ->indicateUsing(fn (): array => ['No students']),

                TernaryFilter::make('trashed')
                    ->label('Deleted only'),
            ])
            ->actions([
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
