<?php

namespace App\Filament\Widgets;

use App\Services\Ai\LlmFactory;
use Filament\Widgets\Widget;

class AiAssistantStatus extends Widget
{
    protected int|string|array $columnSpan = 1;

    protected static ?int $sort = 4;

    /**
     * @return view<\Illuminate\Contracts\View\View>
     */
    protected function view(): \Illuminate\Contracts\View\View
    {
        $status = app(LlmFactory::class)->status();

        return view('filament.widgets.ai-assistant-status', [
            'driver' => $status['driver'],
            'model' => $status['model'],
            'detail' => $status['detail'],
        ]);
    }
}
