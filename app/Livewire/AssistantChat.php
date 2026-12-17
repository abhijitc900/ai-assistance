<?php

namespace App\Livewire;

use App\Enums\PendingActionStatus;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\PendingAction;
use App\Services\Ai\AgentLoop;
use App\Services\Ai\LlmFactory;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AssistantChat extends Component
{
    #[Locked]
    public ?int $conversationId = null;

    public string $message = '';

    public bool $isThinking = false;

    public ?string $error = null;

    /**
     * Render every message in the conversation, newest last, each paired with
     * any approval cards produced by that turn.
     *
     * @return Collection<int, array{message: ChatMessage, actions: Collection<int, PendingAction>}>
     */
    #[Computed]
    public function threads()
    {
        $conversation = $this->currentConversation();

        if ($conversation === null) {
            return collect();
        }

        $messages = ChatMessage::query()
            ->where('chat_conversation_id', $conversation->id)
            ->orderBy('id')
            ->get();

        $actions = PendingAction::query()
            ->where('chat_conversation_id', $conversation->id)
            ->whereNotNull('chat_message_id')
            ->orderBy('id')
            ->get()
            ->groupBy('chat_message_id');

        return $messages->map(fn (ChatMessage $message): array => [
            'message' => $message,
            'actions' => $actions->get($message->id, collect()),
        ]);
    }

    public function send(): void
    {
        $text = trim($this->message);

        if ($text === '') {
            return;
        }

        $this->message = '';
        $this->error = null;
        $this->isThinking = true;

        try {
            $conversation = $this->conversation();
            $result = app(AgentLoop::class)->handleUserMessage($conversation, $text);

            if ($result->error !== null) {
                $this->error = $result->error;
            }

            if ($result->hasPendingActions()) {
                Notification::make()
                    ->title('Waiting for your approval')
                    ->body("{$result->pendingCount()} change(s) need review before anything is saved.")
                    ->warning()
                    ->persistent()
                    ->send();
            }
        } finally {
            $this->isThinking = false;
            $this->conversation()->touch();
            unset($this->threads);
        }
    }

    public function approve(int $actionId): void
    {
        $this->resolve($actionId, approved: true);
    }

    public function reject(int $actionId): void
    {
        $this->resolve($actionId, approved: false);
    }

    /**
     * Resume the operator's most recent session so a page reload does not hide
     * work in progress. A conversation still holding a pending change wins over
     * a newer, empty one: an approval must never be stranded in a session the
     * operator cannot reach.
     */
    public function mount(): void
    {
        $userId = auth()->id();

        if ($userId === null) {
            return;
        }

        $resume = ChatConversation::query()
            ->where('user_id', $userId)
            ->withExists([
                'pendingActions as pending_approvals' => fn (Builder $query): Builder => $query->where('status', PendingActionStatus::Pending),
            ])
            ->orderByDesc('pending_approvals')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        $this->conversationId = $resume?->id;
    }

    /**
     * Start a fresh session, leaving the previous transcript intact.
     *
     * The empty session is persisted straight away so it survives a reload. If
     * another session still holds an undecided change, resume ordering will
     * bring that change back on the next page load, so the operator is told.
     */
    public function newConversation(): void
    {
        $outstanding = $this->outstandingApprovalCount();

        $this->conversationId = $this->startConversation()->id;
        $this->message = '';
        $this->error = null;

        unset($this->threads);

        if ($outstanding > 0) {
            Notification::make()
                ->title('Outstanding change still awaiting review')
                ->body("{$outstanding} change(s) need a decision. Until they are approved or rejected, they will be shown again when this page loads.")
                ->warning()
                ->persistent()
                ->send();
        }
    }

    /**
     * Pending changes owned by this operator across every session.
     */
    private function outstandingApprovalCount(): int
    {
        return PendingAction::query()
            ->where('status', PendingActionStatus::Pending)
            ->whereHas('conversation', fn (Builder $query): Builder => $query->where('user_id', auth()->id()))
            ->count();
    }

    /**
     * @return array{driver: string, model: string, configured: bool, detail: string}
     */
    #[Computed]
    public function provider(): array
    {
        return app(LlmFactory::class)->status();
    }

    protected function resolve(int $actionId, bool $approved): void
    {
        $conversation = $this->conversation();

        // Scope the lookup to the active conversation so a crafted action id
        // from another admin's thread cannot be resolved here.
        $action = PendingAction::query()
            ->whereKey($actionId)
            ->where('chat_conversation_id', $conversation->id)
            ->first();

        if ($action === null) {
            return;
        }

        if (! $action->isPending()) {
            Notification::make()
                ->title('Already resolved')
                ->warning()
                ->send();

            return;
        }

        $this->isThinking = true;
        $this->error = null;

        try {
            $result = app(AgentLoop::class)->resolveAction($action, $approved);

            if ($result->error !== null) {
                $this->error = $result->error;
            }

            $notification = Notification::make()
                ->title($approved ? 'Change applied' : 'Change rejected')
                ->body($action->summary);

            $approved ? $notification->success() : $notification->info();

            $notification->send();
        } finally {
            $this->isThinking = false;
            $conversation->touch();
            unset($this->threads);
        }
    }

    /**
     * The persisted conversation, or null before the first message is sent.
     */
    private function currentConversation(): ?ChatConversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return ChatConversation::query()->find($this->conversationId);
    }

    private function conversation(): ChatConversation
    {
        $existing = $this->currentConversation();

        if ($existing !== null) {
            return $existing;
        }

        return $this->startConversation();
    }

    private function startConversation(): ChatConversation
    {
        $conversation = ChatConversation::query()->create([
            'user_id' => auth()->id(),
            'title' => 'New conversation',
        ]);

        $this->conversationId = $conversation->id;

        return $conversation;
    }

    public function render()
    {
        return view('livewire.assistant-chat');
    }
}
