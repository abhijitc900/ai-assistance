<?php

namespace App\Enums;

enum ChatRole: string
{
    case User = 'user';
    case Model = 'model';
    case Tool = 'tool';

    /**
     * Map an Eloquent chat message role onto the provider's wire role.
     */
    public function toWireRole(): string
    {
        return match ($this) {
            self::User => 'user',
            self::Model => 'model',
            self::Tool => 'user',
        };
    }
}
