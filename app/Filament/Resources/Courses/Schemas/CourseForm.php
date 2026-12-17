<?php

namespace App\Filament\Resources\Courses\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Course')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label('Course code')
                            ->required()
                            ->maxLength(32)
                            ->unique(ignoreRecord: true)
                            ->rule('regex:/^[A-Za-z0-9]{2,32}$/')
                            ->helperText('Letters and digits only, e.g. CS101.')
                            ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                        TextInput::make('title')
                            ->required()
                            ->maxLength(191),

                        Textarea::make('description')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('Delivery')
                    ->columns(3)
                    ->schema([
                        TextInput::make('instructor')
                            ->required()
                            ->maxLength(150),

                        TextInput::make('credits')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(12)
                            ->default(3),

                        TextInput::make('fee')
                            ->label('Fee')
                            ->numeric()
                            ->prefix('$')
                            ->minValue(0)
                            ->default(0)
                            ->helperText('Leave at 0 for courses with no fee.'),

                        Toggle::make('is_active')
                            ->label('Open for enrollment')
                            ->default(true)
                            ->helperText('Turn off to hide this course from enrollment.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
