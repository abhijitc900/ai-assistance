@php
    use App\Enums\PendingActionStatus;

    $isPending = $action->status === PendingActionStatus::Pending;
    $isDestructive = in_array($action->tool_name, ['delete_student', 'delete_enrollment'], true);

    $statusColor = match ($action->status) {
        PendingActionStatus::Pending => $isDestructive ? 'danger' : 'warning',
        PendingActionStatus::Confirmed => 'success',
        PendingActionStatus::Rejected => 'gray',
        PendingActionStatus::Failed => 'danger',
    };

    $statusIcon = match ($action->status) {
        PendingActionStatus::Pending => $isDestructive ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-clock',
        PendingActionStatus::Confirmed => 'heroicon-o-check-circle',
        PendingActionStatus::Rejected => 'heroicon-o-x-circle',
        PendingActionStatus::Failed => 'heroicon-o-x-circle',
    };

    $border = match ($action->status) {
        PendingActionStatus::Pending => $isDestructive
            ? 'border-l-danger-500'
            : 'border-l-warning-500',
        PendingActionStatus::Confirmed => 'border-l-success-500',
        PendingActionStatus::Rejected => 'border-l-gray-300 dark:border-l-gray-600',
        PendingActionStatus::Failed => 'border-l-danger-500',
    };

    $locatorLabels = [
        'student_id' => 'Student ID',
        'student_code' => 'Student code',
        'course_code' => 'Course',
        'course_id' => 'Course ID',
        'enrollment_id' => 'Enrollment ID',
        'semester' => 'Semester',
        'academic_year' => 'Year',
        'email' => 'Email',
        'name' => 'Name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'phone' => 'Phone',
        'gender' => 'Gender',
        'status' => 'Status',
        'address' => 'Address',
        'notes' => 'Notes',
        'code' => 'Course code',
        'title' => 'Title',
        'credits' => 'Credits',
        'department' => 'Department',
        'grade' => 'Grade',
        'date_of_birth' => 'Date of birth',
        'admission_date' => 'Admission date',
        'guardian_name' => 'Guardian',
        'guardian_phone' => 'Guardian phone',
    ];

    $arguments = $action->arguments ?? [];
@endphp

<div class="flex justify-start">
    <div class="w-full max-w-[92%] overflow-hidden rounded-lg border border-gray-200 border-l-4 bg-white shadow-sm dark:border-white/10 dark:bg-white/5 {{ $border }}">
        {{-- Document header --}}
        <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 px-4 py-3 dark:border-white/10">
            <div class="flex min-w-0 items-start gap-2.5">
                <x-filament::icon
                    icon="{{ $statusIcon }}"
                    @class([
                        'mt-0.5 h-4 w-4 shrink-0',
                        'text-danger-500' => $action->status === PendingActionStatus::Failed || $isDestructive,
                        'text-warning-500' => $isPending && ! $isDestructive,
                        'text-success-500' => $action->status === PendingActionStatus::Confirmed,
                        'text-gray-400' => $action->status === PendingActionStatus::Rejected,
                    ])
                />
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        {{ $isDestructive ? 'Destructive change request' : 'Change request' }}
                    </p>
                    <p class="mt-0.5 text-sm font-medium leading-snug text-gray-950 dark:text-white">
                        {{ $action->summary }}
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <span class="font-mono text-[11px] text-gray-400 dark:text-gray-500">
                    {{ $action->tool_name }}
                </span>
                <x-filament::badge size="sm" :color="$statusColor">
                    {{ $action->status->label() }}
                </x-filament::badge>
            </div>
        </div>

        {{-- Exact values to be written --}}
        @if ($arguments !== [])
            <div class="px-4 py-3">
                <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Values to be written
                </p>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-0 rounded-lg border border-gray-200 bg-gray-50/70 sm:grid-cols-2 dark:border-white/10 dark:bg-black/20">
                    @foreach ($arguments as $key => $value)
                        <div class="flex items-baseline justify-between gap-3 border-b border-gray-100 px-3 py-1.5 last:border-b-0 dark:border-white/5 odd:sm:border-r">
                            <dt class="truncate text-xs font-medium text-gray-500 dark:text-gray-400">
                                {{ $locatorLabels[$key] ?? str_replace('_', ' ', $key) }}
                            </dt>
                            <dd class="shrink-0 text-right font-mono text-xs font-medium text-gray-900 dark:text-gray-100">
                                @if (is_bool($value))
                                    {{ $value ? 'yes' : 'no' }}
                                @elseif ($value === null)
                                    <span class="font-sans italic text-gray-400">not set</span>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif

        {{-- Resolution note --}}
        @if (! $isPending && filled($action->summary))
            <div class="border-t border-gray-100 px-4 py-2.5 dark:border-white/10">
                <p @class([
                    'text-xs leading-relaxed',
                    'text-success-700 dark:text-success-400' => $action->status === PendingActionStatus::Confirmed,
                    'text-danger-700 dark:text-danger-400' => $action->status === PendingActionStatus::Failed,
                    'text-gray-500 dark:text-gray-400' => $action->status === PendingActionStatus::Rejected,
                ])>
                    {{ $action->summary }}
                </p>
            </div>
        @endif

        {{-- Actions --}}
        @if ($isPending)
            <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 bg-gray-50/70 px-4 py-3 dark:border-white/10 dark:bg-black/20">
                <x-filament::button
                    size="sm"
                    :color="$isDestructive ? 'danger' : 'gray'"
                    icon="heroicon-m-check"
                    wire:click="approve({{ $action->id }})"
                    wire:loading.attr="disabled"
                    wire:target="approve({{ $action->id }})"
                >
                    Approve and apply
                </x-filament::button>

                <x-filament::button
                    size="sm"
                    color="gray"
                    outlined
                    icon="heroicon-m-x-mark"
                    wire:click="reject({{ $action->id }})"
                    wire:loading.attr="disabled"
                    wire:target="reject({{ $action->id }})"
                >
                    Reject
                </x-filament::button>

                <span class="ml-auto text-[11px] text-gray-500 dark:text-gray-400">
                    No data is written until approval is granted.
                </span>
            </div>
        @endif
    </div>
</div>
