<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Student')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('student_code')
                            ->label('Code')
                            ->badge()
                            ->color('gray'),

                        TextEntry::make('full_name')
                            ->label('Name')
                            ->weight('bold'),

                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (StudentStatus $state): string => $state->label())
                            ->color(fn (StudentStatus $state): string => match ($state) {
                                StudentStatus::Active => 'success',
                                StudentStatus::Inactive => 'gray',
                                StudentStatus::Graduated => 'info',
                                StudentStatus::Suspended => 'danger',
                            }),

                        TextEntry::make('email')
                            ->label('Email')
                            ->icon('heroicon-m-envelope')
                            ->copyable(),

                        TextEntry::make('phone')
                            ->label('Phone')
                            ->icon('heroicon-m-phone')
                            ->placeholder('Not provided')
                            ->copyable(),

                        TextEntry::make('date_of_birth')
                            ->label('Date of birth')
                            ->date('d M Y')
                            ->placeholder('Not provided'),

                        TextEntry::make('gender')
                            ->badge()
                            ->formatStateUsing(fn (StudentGender $state): string => $state->label())
                            ->placeholder('Not provided'),

                        TextEntry::make('admission_date')
                            ->label('Admission date')
                            ->date('d M Y'),

                        TextEntry::make('enrollments_count')
                            ->label('Enrollments')
                            ->counts('enrollments'),

                        TextEntry::make('address')
                            ->label('Address')
                            ->placeholder('Not provided')
                            ->columnSpanFull(),

                        TextEntry::make('guardian')
                            ->label('Guardian')
                            ->state(fn (Student $record): string => $record->guardian_name
                                ? $record->guardian_name.($record->guardian_phone ? ' · '.$record->guardian_phone : '')
                                : 'Not recorded')
                            ->icon('heroicon-m-user')
                            ->columnSpanFull(),

                        TextEntry::make('notes')
                            ->label('Notes')
                            ->placeholder('No notes')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
