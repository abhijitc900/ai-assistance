<?php

namespace App\Services\Ai;

use App\Enums\ChatRole;
use App\Enums\PendingActionStatus;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\PendingAction;
use App\Services\Ai\Contracts\Tool;
use App\Services\Ai\Exceptions\LlmException;
use App\Services\Ai\Exceptions\ToolException;
use App\Services\Ai\ValueObjects\AgentResult;
use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\Part;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use App\Services\Ai\ValueObjects\Turn;
use Illuminate\Support\Facades\Log;

/**
 * Drives the tool-calling conversation.
 *
 * Read-only tools run immediately. Mutating tools are never executed here: they
 * are persisted to the pending_actions ledger and replayed only after an
 * explicit human confirmation, using the arguments exactly as stored.
 */
class AgentLoop
{
    public function __construct(
        private readonly LlmFactory $factory,
        private readonly ToolRegistry $tools,
        private readonly SystemPrompt $prompts,
    ) {}

    /**
     * Handle a new user message.
     */
    public function handleUserMessage(ChatConversation $conversation, string $text): AgentResult
    {
        $this->recordUserMessage($conversation, $text);

        try {
            $client = $this->factory->make();
        } catch (LlmException $exception) {
            return AgentResult::failure($exception->getMessage());
        }

        $maxIterations = (int) config('ai.max_tool_iterations', 8);
        $turns = $this->buildHistory($conversation);

        for ($iteration = 0; $iteration < $maxIterations; $iteration++) {
            try {
                $response = $client->chat($this->systemInstruction($client->describe()), $turns, $this->tools->declarations());
            } catch (LlmException $exception) {
                Log::warning('LLM call failed during agent loop.', ['error' => $exception->getMessage()]);

                return AgentResult::failure(
                    'The language model could not be reached: '.$exception->getMessage()
                );
            }

            $turn = Turn::modelParts($response->parts);
            $turns[] = $turn;
            $modelMessage = $this->recordModelMessage($conversation, $response);

            if (! $response->hasFunctionCalls()) {
                return AgentResult::text($response->text());
            }

            $toolResults = [];
            $pending = [];
            $invalid = 0;

            foreach ($response->functionCalls() as $call) {
                $name = $call->functionCallName();

                if ($name === null || ! $this->tools->has($name)) {
                    $toolResults[] = Part::functionResponse(
                        $name ?? 'unknown',
                        ['error' => "Unknown tool '{$name}'. Available tools: ".implode(', ', array_keys($this->tools->all())).'.'],
                        $call->functionCallId(),
                    );

                    continue;
                }

                $tool = $this->tools->get($name);

                if ($tool->mutates()) {
                    $staged = $this->stageForApproval($conversation, $tool, $call, $modelMessage);

                    if ($staged->isPending()) {
                        $pending[] = $staged;
                    } else {
                        $invalid++;
                    }

                    continue;
                }

                $toolResults[] = $this->executeRead($tool, $call);
            }

            if ($pending !== []) {
                $this->recordToolMessage($conversation, $this->pendingNotice($pending));
                $conversation->generateTitleFromFirstMessage();

                return AgentResult::awaitingApproval(
                    count($pending) === 1
                        ? 'I have prepared a change for you to review.'
                        : sprintf('I have prepared %d changes for you to review.', count($pending)),
                    $pending,
                );
            }

            if ($toolResults === [] && $invalid === 0) {
                return AgentResult::text(
                    $response->text() !== '' ? $response->text() : 'I could not act on that request.',
                );
            }

            // Nothing was staged: let the model see the errors and try again.
            if ($toolResults !== []) {
                $turns[] = Turn::of(ChatRole::User, $toolResults);
                $this->recordToolMessage($conversation, $toolResults);
            }

            if ($iteration === $maxIterations - 1) {
                return AgentResult::text(
                    $response->text() !== ''
                        ? $response->text()
                        : 'I could not complete that request — the details given were not usable.',
                );
            }
        }

        return AgentResult::text('I hit the tool-call limit for this turn. Try a narrower request.');
    }

    /**
     * Execute a confirmed action from the ledger, then let the model narrate it.
     */
    public function resolveAction(PendingAction $action, bool $approved): AgentResult
    {
        if (! $action->isPending()) {
            return AgentResult::failure('That action has already been resolved.');
        }

        /** @var array<string, mixed> $storedArguments */
        $storedArguments = $action->arguments ?? [];

        if (! $approved) {
            $action->forceFill([
                'status' => PendingActionStatus::Rejected,
                'result' => ['status' => 'rejected', 'message' => 'The user declined this change.'],
                'summary' => 'Rejected by user',
                'resolved_by' => auth()->id(),
                'resolved_at' => now(),
            ])->save();

            $outcome = [
                'status' => 'rejected',
                'tool' => $action->tool_name,
                'message' => 'The user rejected this change. Nothing was written to the database.',
            ];

            $this->recordToolMessage($action->conversation, [Part::functionResponse($action->tool_name, $outcome)]);

            return $this->narrate($action->conversation, $action, false, $outcome);
        }

        try {
            $tool = $this->tools->get($action->tool_name);
            $result = $tool->handle($storedArguments);
        } catch (ToolException $exception) {
            $action->forceFill([
                'status' => PendingActionStatus::Failed,
                'result' => ['error' => $exception->getMessage()],
                'summary' => 'Failed: '.$exception->getMessage(),
                'resolved_by' => auth()->id(),
                'resolved_at' => now(),
            ])->save();

            $this->recordToolMessage($action->conversation, [
                Part::functionResponse($action->tool_name, [
                    'status' => 'failed',
                    'error' => $exception->getMessage(),
                ]),
            ]);

            return AgentResult::failure('The approved action failed: '.$exception->getMessage());
        } catch (\Throwable $exception) {
            Log::error('Confirmed AI action failed unexpectedly.', [
                'tool' => $action->tool_name,
                'error' => $exception->getMessage(),
            ]);

            $action->forceFill([
                'status' => PendingActionStatus::Failed,
                'result' => ['error' => $exception->getMessage()],
                'summary' => 'Failed: '.$exception->getMessage(),
                'resolved_by' => auth()->id(),
                'resolved_at' => now(),
            ])->save();

            return AgentResult::failure('The approved action failed unexpectedly.');
        }

        $action->forceFill([
            'status' => PendingActionStatus::Confirmed,
            'result' => $result,
            'summary' => $result['message'] ?? 'Confirmed',
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ])->save();

        $this->recordToolMessage($action->conversation, [
            Part::functionResponse($action->tool_name, ['status' => 'confirmed', 'result' => $result]),
        ]);

        return $this->narrate($action->conversation, $action, true, $result);
    }

    /**
     * Ask the model for a short natural-language follow-up after an action
     * resolves. The outcome is injected as a user turn rather than a second
     * functionResponse, so the transcript keeps exactly one response per call.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function narrate(ChatConversation $conversation, PendingAction $action, bool $approved, array $outcome): AgentResult
    {
        $summary = $approved
            ? "The user confirmed the '{$action->tool_name}' action. Result: ".json_encode($outcome)
            : "The user rejected the '{$action->tool_name}' action. Nothing was written.";

        $this->recordUserMessage($conversation, '[system] '.$summary);

        try {
            $client = $this->factory->make();
            $response = $client->chat(
                $this->systemInstruction($client->describe()),
                $this->buildHistory($conversation),
                // Tools are withheld here: the write is already done, and
                // re-offering them invites a duplicate call.
                [],
            );
        } catch (LlmException $exception) {
            $fallback = $approved
                ? ($outcome['message'] ?? 'The change was applied.')
                : 'No changes were made.';

            $this->recordAssistantMessage($conversation, $fallback);

            return AgentResult::text($fallback);
        }

        $text = $response->text();

        if ($text === '') {
            $text = $approved
                ? ($outcome['message'] ?? 'The change was applied.')
                : 'No changes were made.';
        }

        $this->recordAssistantMessage($conversation, $text, $response);

        return AgentResult::text($text);
    }

    /**
     * Validate arguments and store a mutating call for human approval.
     * The tool is never invoked here.
     */
    private function stageForApproval(
        ChatConversation $conversation,
        Tool $tool,
        Part $call,
        ChatMessage $modelMessage,
    ): PendingAction {
        /** @var array<string, mixed> $rawArguments */
        $rawArguments = $call->functionCallArgs();

        try {
            $normalised = $tool->normalise($rawArguments);
            $tool->preflight($normalised);
            $summary = $tool->preview($normalised);
        } catch (ToolException $exception) {
            // Invalid arguments: tell the model immediately so it can retry.
            $this->recordToolMessage($conversation, [
                Part::functionResponse($tool->name(), [
                    'error' => $exception->getMessage(),
                ], $call->functionCallId()),
            ]);

            Log::info('AI tool arguments rejected before approval.', [
                'tool' => $tool->name(),
                'error' => $exception->getMessage(),
            ]);

            return PendingAction::query()->create([
                'chat_conversation_id' => $conversation->id,
                'chat_message_id' => $modelMessage->id,
                'tool_name' => $tool->name(),
                'arguments' => $rawArguments,
                'status' => PendingActionStatus::Failed,
                'result' => ['error' => $exception->getMessage()],
                'summary' => 'Rejected: '.$exception->getMessage(),
            ]);
        }

        return PendingAction::query()->create([
            'chat_conversation_id' => $conversation->id,
            'chat_message_id' => $modelMessage->id,
            'tool_name' => $tool->name(),
            'arguments' => $normalised,
            'status' => PendingActionStatus::Pending,
            'summary' => $summary,
        ]);
    }

    private function executeRead(Tool $tool, Part $call): Part
    {
        try {
            $result = $tool->handle($tool->normalise($call->functionCallArgs()));
        } catch (ToolException $exception) {
            return Part::functionResponse($tool->name(), ['error' => $exception->getMessage()], $call->functionCallId());
        } catch (\Throwable $exception) {
            Log::error('Read tool failed unexpectedly.', [
                'tool' => $tool->name(),
                'error' => $exception->getMessage(),
            ]);

            return Part::functionResponse(
                $tool->name(),
                ['error' => 'The tool failed unexpectedly.'],
                $call->functionCallId(),
            );
        }

        return Part::functionResponse($tool->name(), $result, $call->functionCallId());
    }

    /**
     * Build the functionResponse parts that acknowledge queued write calls,
     * keeping the provider transcript well-formed.
     *
     * @param  list<PendingAction>  $pending
     * @return list<Part>
     */
    private function pendingNotice(array $pending): array
    {
        $parts = [];

        foreach ($pending as $action) {
            $parts[] = Part::functionResponse($action->tool_name, [
                'status' => 'awaiting_approval',
                'requires_confirmation' => true,
                'message' => 'This change has been staged and is waiting for the user to approve it. '
                    .'Do not call this tool again; wait for the outcome.',
            ]);
        }

        return $parts;
    }

    private function systemInstruction(string $provider): string
    {
        /** @var list<ToolDeclaration> $declarations */
        $declarations = $this->tools->declarations();

        return $this->prompts->build($declarations, $provider);
    }

    /**
     * Reconstruct the provider conversation from persisted messages.
     *
     * @return list<Turn>
     */
    private function buildHistory(ChatConversation $conversation): array
    {
        $limit = (int) config('ai.max_history_messages', 40);

        $messages = ChatMessage::query()
            ->where('chat_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->sortBy('id')
            ->values();

        $turns = [];

        foreach ($messages as $message) {
            $parts = $this->partsFromMessage($message);

            if ($parts !== []) {
                $turns[] = Turn::of($message->role, $parts);
            }
        }

        return $turns;
    }

    /**
     * @return list<Part>
     */
    private function partsFromMessage(ChatMessage $message): array
    {
        if ($message->parts !== null) {
            return array_values(array_map(
                fn (array $data): Part => Part::fromArray($data),
                $message->parts,
            ));
        }

        return $message->content !== null && $message->content !== ''
            ? [Part::text($message->content)]
            : [];
    }

    private function recordUserMessage(ChatConversation $conversation, string $text): ChatMessage
    {
        return ChatMessage::query()->create([
            'chat_conversation_id' => $conversation->id,
            'role' => ChatRole::User,
            'content' => $text,
            'parts' => [['text' => $text]],
        ]);
    }

    private function recordAssistantMessage(ChatConversation $conversation, string $text, ?LlmResponse $response = null): ChatMessage
    {
        return ChatMessage::query()->create([
            'chat_conversation_id' => $conversation->id,
            'role' => ChatRole::Model,
            'content' => $text,
            'parts' => [['text' => $text]],
            'input_tokens' => $response?->inputTokens,
            'output_tokens' => $response?->outputTokens,
        ]);
    }

    private function recordModelMessage(ChatConversation $conversation, LlmResponse $response): ChatMessage
    {
        $rawParts = [];

        foreach ($response->parts as $part) {
            $rawParts[] = $part->toArray();
        }

        return ChatMessage::query()->create([
            'chat_conversation_id' => $conversation->id,
            'role' => ChatRole::Model,
            'content' => $response->text() ?: null,
            'parts' => $rawParts,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
        ]);
    }

    /**
     * @param  list<Part>  $parts
     */
    private function recordToolMessage(ChatConversation $conversation, array $parts): ChatMessage
    {
        $rawParts = [];
        $readable = [];

        foreach ($parts as $part) {
            $rawParts[] = $part->toArray();
            $readable[] = $part->functionResponseName();
        }

        return ChatMessage::query()->create([
            'chat_conversation_id' => $conversation->id,
            'role' => ChatRole::Tool,
            'content' => 'Tool results: '.implode(', ', $readable),
            'parts' => $rawParts,
            'tool_name' => count($readable) === 1 ? $readable[0] : null,
        ]);
    }
}
