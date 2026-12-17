<x-filament-widgets::widget>
    <div class="flex flex-col gap-3">
        <h2 class="text-sm font-semibold text-gray-950 dark:text-white">
            AI assistant
        </h2>

        <div class="flex items-center gap-2">
            <x-filament::icon
                icon="heroicon-o-sparkles"
                class="h-5 w-5 text-primary-500"
            />

            <span class="text-sm font-medium text-gray-950 dark:text-white">
                {{ $model }}
            </span>

            <x-filament::badge color="success" size="sm">
                {{ $driver }}
            </x-filament::badge>
        </div>

        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ $detail }}
        </p>

        <x-filament::link
            href="{{ \Filament\Facades\Filament::getUrl('assistant') }}"
            icon="heroicon-m-arrow-right"
            icon-position="after"
            class="text-sm"
        >
            Open the assistant
        </x-filament::link>
    </div>
</x-filament-widgets::widget>