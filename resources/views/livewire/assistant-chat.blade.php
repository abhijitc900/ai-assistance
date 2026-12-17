@php
    $examples = [
        [
            'label' => 'Create a record',
            'prompt' => 'Add a student named Ada Lovelace, ada@uni.edu, phone 9876543210',
        ],
        [
            'label' => 'Enroll a student',
            'prompt' => 'Enroll STU-0001 in CS101 for Autumn 2026',
        ],
        [
            'label' => 'Record a grade',
            'prompt' => 'Give John Doe an A in MA101',
        ],
        [
            'label' => 'Query the system',
            'prompt' => 'How many active students do we have?',
        ],
    ];
@endphp

<div class="flex min-h-[calc(100vh-9rem)] flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
    {{-- Header --}}
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-3.5 dark:border-white/10">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-900 text-white dark:bg-white dark:text-gray-900">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" />
            </span>

            <div class="min-w-0">
                <h2 class="truncate text-sm font-semibold tracking-tight text-gray-950 dark:text-white">
                    Data Operations Assistant
                </h2>
                <p class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    <span class="truncate font-medium text-gray-700 dark:text-gray-200">{{ $this->provider['model'] }}</span>
                    <span aria-hidden="true" class="text-gray-300 dark:text-gray-600">&middot;</span>
                    <span>{{ $this->provider['driver'] }}</span>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <x-filament::badge size="sm" color="gray" icon="heroicon-m-shield-check">
                Approval required
            </x-filament::badge>

            <x-filament::button
                size="sm"
                color="gray"
                icon="heroicon-m-plus"
                wire:click="newConversation"
                wire:loading.attr="disabled"
            >
                New session
            </x-filament::button>
        </div>
    </header>

    {{-- Operating policy --}}
    <div class="flex items-start gap-2.5 border-b border-gray-200 bg-gray-50 px-5 py-2.5 text-xs text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
        <x-filament::icon icon="heroicon-o-information-circle" class="mt-px h-4 w-4 shrink-0 text-gray-400" />
        <p class="leading-relaxed">
            <span class="font-semibold text-gray-800 dark:text-gray-100">Read operations</span> execute immediately.
            <span class="font-semibold text-gray-800 dark:text-gray-100">Write operations</span> are staged and held for
            explicit approval — nothing is committed until you confirm.
        </p>
    </div>

    {{-- Transcript --}}
    <div
        id="assistant-transcript"
        class="flex flex-1 flex-col gap-5 overflow-y-auto bg-gray-50/60 px-5 py-5 dark:bg-gray-950/40"
        x-data="{ scrollToEnd() { this.$el.scrollTop = this.$el.scrollHeight } }"
        x-init="scrollToEnd()"
    >
        @php($hasMessages = $this->threads->isNotEmpty())

        @unless ($hasMessages)
            <div class="flex flex-1 flex-col items-center justify-center px-2 py-10 text-center">
                <span class="flex h-11 w-11 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-400 dark:border-white/10 dark:bg-white/5">
                    <x-filament::icon icon="heroicon-o-command-line" class="h-6 w-6" />
                </span>

                <h3 class="mt-4 text-sm font-semibold tracking-tight text-gray-950 dark:text-white">
                    Start a session
                </h3>
                <p class="mt-1 max-w-md text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                    Describe an outcome in plain language. The assistant selects the appropriate tool,
                    and any change to student, course, or enrollment records is presented for approval
                    before it is written.
                </p>

                <div class="mt-6 grid w-full max-w-2xl grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($examples as $example)
                        <button
                            type="button"
                            wire:click="$set('message', @js($example['prompt']))"
                            class="group flex flex-col gap-1 rounded-lg border border-gray-200 bg-white px-3.5 py-3 text-left transition hover:border-gray-300 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:hover:border-white/20"
                        >
                            <span class="text-xs font-semibold text-gray-800 dark:text-gray-100">
                                {{ $example['label'] }}
                            </span>
                            <span class="font-mono text-xs leading-relaxed text-gray-500 group-hover:text-gray-700 dark:text-gray-400 dark:group-hover:text-gray-300">
                                {{ $example['prompt'] }}
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endunless

        @foreach ($this->threads as $thread)
            @php($message = $thread['message'])

            @if ($message->role === \App\Enums\ChatRole::User)
                <div class="flex justify-end">
                    <div class="max-w-[80%]">
                        <div class="rounded-lg rounded-tr-sm bg-gray-900 px-4 py-2.5 text-sm leading-relaxed text-white dark:bg-white dark:text-gray-900">
                            {{ $message->content }}
                        </div>
                        <p class="mt-1 text-right font-mono text-[11px] text-gray-400 dark:text-gray-500">
                            {{ $message->created_at?->format('H:i') }}
                        </p>
                    </div>
                </div>
            @elseif ($message->role === \App\Enums\ChatRole::Model && filled($message->content))
                <div class="flex justify-start">
                    <div class="max-w-[85%]">
                        <div class="mb-1.5 flex items-center gap-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                Assistant
                            </span>
                            <span class="font-mono text-[11px] text-gray-400 dark:text-gray-500">
                                {{ $message->created_at?->format('H:i') }}
                            </span>
                        </div>
                        <div class="rounded-lg rounded-tl-sm border border-gray-200 bg-white px-4 py-2.5 text-sm leading-relaxed text-gray-800 dark:border-white/10 dark:bg-white/5 dark:text-gray-100">
                            {{ $message->content }}
                        </div>
                    </div>
                </div>
            @endif

            @foreach ($thread['actions'] as $action)
                @include('livewire.partials.approval-card', ['action' => $action])
            @endforeach
        @endforeach

        @if ($isThinking)
            <div class="flex justify-start">
                <div class="flex items-center gap-2.5 rounded-lg rounded-tl-sm border border-gray-200 bg-white px-4 py-2.5 dark:border-white/10 dark:bg-white/5">
                    <svg class="h-4 w-4 animate-spin text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                    </svg>
                    <span class="text-sm text-gray-500 dark:text-gray-400">Processing request&hellip;</span>
                </div>
            </div>
        @endif
    </div>

    {{-- Error --}}
    @if ($error)
        <div class="flex items-start gap-2.5 border-t border-danger-200 bg-danger-50 px-5 py-3 text-sm text-danger-800 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-px h-4 w-4 shrink-0" />
            <p class="leading-relaxed">{{ $error }}</p>
        </div>
    @endif

    {{-- Composer --}}
    <form wire:submit="send" class="border-t border-gray-200 bg-white px-5 py-3.5 dark:border-white/10 dark:bg-gray-900">
        <div class="flex items-end gap-3">
            <textarea
                wire:model="message"
                rows="2"
                placeholder="Describe the change or question, e.g. add a student named …"
                class="flex-1 resize-none rounded-lg border-gray-300 text-sm leading-relaxed shadow-none focus:border-gray-400 focus:ring-gray-400 dark:border-white/10 dark:bg-white/5"
                x-on:keydown.enter.prevent="if (! event.shiftKey) { $event.target.form.requestSubmit() }"
            ></textarea>

            <x-filament::button
                type="submit"
                icon="heroicon-m-arrow-up"
                wire:loading.attr="disabled"
                wire:target="send,approve,reject"
            >
                Send
            </x-filament::button>
        </div>

        <p class="mt-2 flex items-center gap-1 text-[11px] text-gray-400 dark:text-gray-500">
            <kbd class="rounded border border-gray-300 px-1 font-sans dark:border-white/10">Enter</kbd>
            to send
            <span aria-hidden="true">&middot;</span>
            <kbd class="rounded border border-gray-300 px-1 font-sans dark:border-white/10">Shift</kbd>
            + <kbd class="rounded border border-gray-300 px-1 font-sans dark:border-white/10">Enter</kbd>
            for a new line
        </p>
    </form>
</div>

@push('scripts')
    <script>
        document.addEventListener('livewire:init', () => {
            Livewire.hook('morph', ({ el }) => {
                if (el.id !== 'assistant-transcript' && ! el.querySelector?.('#assistant-transcript')) {
                    return
                }

                const transcript = document.getElementById('assistant-transcript')

                if (transcript) {
                    transcript.scrollTop = transcript.scrollHeight
                }
            })
        })
    </script>
@endpush
