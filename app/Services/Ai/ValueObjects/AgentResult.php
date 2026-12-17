<?php

namespace App\Services\Ai\ValueObjects;

use App\Enums\PendingActionStatus;
use App\Models\PendingAction;

/**
 * The outcome of one assistant turn, including any writes awaiting approval.
 */
final class AgentResult
{
    /**
     * @param  list<PendingAction>  $pendingActions
     */
    public function __construct(
        public readonly string $reply,
        public readonly array $pendingActions = [],
        public readonly ?string $error = null,
    ) {}

    public static function text(string $reply): self
    {
        return new self($reply);
    }

    public static function failure(string $error): self
    {
        return new self('', [], $error);
    }

    /**
     * @param  list<PendingAction>  $actions
     */
    public static function awaitingApproval(string $reply, array $actions): self
    {
        return new self($reply, $actions);
    }

    public function hasPendingActions(): bool
    {
        return $this->pendingActions !== [];
    }

    public function pendingCount(): int
    {
        return count($this->pendingActions);
    }

    public function allPending(): bool
    {
        foreach ($this->pendingActions as $action) {
            if ($action->status !== PendingActionStatus::Pending) {
                return false;
            }
        }

        return $this->pendingActions !== [];
    }
}
