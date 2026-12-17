<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\Schemas\StudentInfolist;
use App\Filament\Resources\Students\StudentResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewStudent extends ViewRecord
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return StudentInfolist::configure($schema);
    }
}
