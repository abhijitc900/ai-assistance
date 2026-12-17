<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identity')
                    ->description('The name and code used to find this student everywhere in the panel.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('student_code')
                            ->label('Student code')
                            ->default(fn () => Student::nextStudentCode())
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->maxLength(20)
                            ->unique(ignoreRecord: true)
                            ->helperText('Sequential codes are generated as STU-0001.'),

                        TextInput::make('first_name')
                            ->required()
                            ->maxLength(100),

                        TextInput::make('last_name')
                            ->required()
                            ->maxLength(100),
                    ]),

                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')
                            ->label('Email address')
                            ->email()
                            ->required()
                            ->maxLength(191)
                            ->unique(ignoreRecord: true),

                        TextInput::make('phone')
                            ->tel()
                            ->maxLength(32),

                        TextInput::make('guardian_name')
                            ->label('Guardian name')
                            ->maxLength(150),

                        TextInput::make('guardian_phone')
                            ->label('Guardian phone')
                            ->tel()
                            ->maxLength(32),
                    ]),

                Section::make('Personal')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('date_of_birth')
                            ->label('Date of birth')
                            ->native(false)
                            ->maxDate(now()),

                        Select::make('gender')
                            ->options(StudentGender::options())
                            ->default(StudentGender::Unspecified->value)
                            ->selectablePlaceholder(false),

                        Textarea::make('address')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Enrolment')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('admission_date')
                            ->label('Admission date')
                            ->native(false)
                            ->default(now())
                            ->required(),

                        Select::make('status')
                            ->options(StudentStatus::options())
                            ->default(StudentStatus::Active->value)
                            ->required()
                            ->selectablePlaceholder(false),
                    ]),

                Section::make('Notes')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        Textarea::make('notes')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
