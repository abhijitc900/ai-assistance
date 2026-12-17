<?php

namespace App\Filament\Pages;

use App\Enums\PanelGroup;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Assistant extends Page
{
    protected static string|UnitEnum|null $navigationGroup = PanelGroup::Assistant;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'AI Assistant';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'assistant';

    protected static ?string $title = 'AI Assistant';

    protected string $view = 'filament.pages.assistant';
}
