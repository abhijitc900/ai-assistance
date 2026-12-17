<?php

namespace Tests\Feature;

use App\Enums\ChatRole;
use App\Enums\PendingActionStatus;
use App\Livewire\AssistantChat;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\PendingAction;
use App\Models\Student;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmFactory;
use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\Part;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Guards the approval card presentation. Every status must render its own
 * heading, call to action, and outcome note, so a restyle cannot silently strip
 * the confirm/reject controls off a change awaiting a decision.
 */
class AssistantPresentationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * A provider that answers with the given tool call, then a plain reply for
     * any follow-up turn the agent loop makes.
     */
    private function fakeLlmReturningToolCall(string $tool, array $arguments): void
    {
        $factory = new class([$tool, $arguments]) extends LlmFactory
        {
            /**
             * @param  array{0: string, 1: array<string, mixed>}  $spec
             */
            public function __construct(private array $spec) {}

            public function make(): LlmClient
            {
                return new class($this->spec) implements LlmClient
                {
                    private bool $called = false;

                    /**
                     * @param  array{0: string, 1: array<string, mixed>}  $spec
                     */
                    public function __construct(private array $spec) {}

                    public function isAvailable(): bool
                    {
                        return true;
                    }

                    public function describe(): string
                    {
                        return 'fake/test-model';
                    }

                    public function chat(string $systemInstruction, array $turns, array $tools = []): LlmResponse
                    {
                        if ($this->called) {
                            return new LlmResponse([Part::text('Understood. Nothing was changed.')]);
                        }

                        $this->called = true;

                        return new LlmResponse([
                            Part::functionCall($this->spec[0], $this->spec[1], 'call-1'),
                        ]);
                    }
                };
            }
        };

        $this->app->instance(LlmFactory::class, $factory);
    }

    /**
     * Send a message that makes the assistant stage a tool call, then return the
     * conversation it opened and the action it staged.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: ChatConversation, 1: PendingAction}
     */
    private function stageChange(string $tool, array $arguments, User $user): array
    {
        $this->fakeLlmReturningToolCall($tool, $arguments);

        Livewire::actingAs($user)
            ->test(AssistantChat::class)
            ->set('message', 'carry out the requested change')
            ->call('send');

        $conversation = ChatConversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->firstOrFail();

        $action = PendingAction::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('status', PendingActionStatus::Pending)
            ->firstOrFail();

        return [$conversation, $action];
    }

    private function asUser(User $user): Testable
    {
        return Livewire::actingAs($user)->test(AssistantChat::class);
    }

    public function test_the_empty_state_lists_capabilities(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Start a session')
            ->assertSee('Create a record')
            ->assertSee('Enroll a student')
            ->assertSee('Query the system');
    }

    public function test_the_header_reports_the_active_model_and_the_policy(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Data Operations Assistant')
            ->assertSee('Approval required')
            ->assertSee('Read operations')
            ->assertSee('Write operations');
    }

    public function test_the_empty_state_offers_working_example_prompts(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get('/admin/assistant')->assertSuccessful()->getContent();

        $this->assertStringContainsString('Enroll STU-0001 in CS101 for Autumn 2026', $html);
        $this->assertStringContainsString('How many active students do we have?', $html);
    }

    public function test_a_pending_destructive_change_offers_both_decisions(): void
    {
        $user = User::factory()->create();
        $student = Student::factory()->active()->create();

        [, $action] = $this->stageChange('delete_student', [
            'student_code' => $student->student_code,
        ], $user);

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Destructive change request')
            ->assertSee('delete_student')
            ->assertSee($student->student_code)
            ->assertSee('Approve and apply')
            ->assertSee('Reject')
            ->assertSee('No data is written until approval is granted.');
    }

    public function test_a_pending_write_lists_the_exact_values_it_will_write(): void
    {
        $user = User::factory()->create();

        $this->stageChange('create_student', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@uni.edu',
            'notes' => null,
        ], $user);

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Change request')
            ->assertSee('Values to be written')
            ->assertSee('First name')
            ->assertSee('Lovelace')
            ->assertSee('ada@uni.edu')
            ->assertSee('not set');
    }

    public function test_a_rejected_change_withdraws_the_decision_buttons(): void
    {
        $user = User::factory()->create();

        [, $action] = $this->stageChange('create_student', [
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'email' => 'grace@uni.edu',
        ], $user);

        $this->asUser($user)->call('reject', $action->id);

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertDontSee('Approve and apply')
            ->assertSee('Rejected');
    }

    public function test_the_transcript_shows_both_sides_of_the_exchange(): void
    {
        $user = User::factory()->create();

        [$conversation] = $this->stageChange('create_student', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@uni.edu',
        ], $user);

        $this->assertSame(
            'carry out the requested change',
            ChatMessage::query()
                ->where('chat_conversation_id', $conversation->id)
                ->where('role', ChatRole::User)
                ->firstOrFail()
                ->content,
        );

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('carry out the requested change')
            ->assertSee('Assistant');
    }

    /**
     * A reload must not hide a change that is still waiting for a decision.
     */
    public function test_a_reload_resumes_the_session_with_its_pending_change(): void
    {
        $user = User::factory()->create();

        $this->stageChange('create_student', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@uni.edu',
        ], $user);

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Approve and apply')
            ->assertDontSee('Start a session');
    }

    public function test_another_admin_session_is_not_resumed(): void
    {
        $user = User::factory()->create();

        $this->stageChange('create_student', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@uni.edu',
        ], $user);

        $this->actingAs(User::factory()->create());

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Start a session')
            ->assertDontSee('Approve and apply');
    }

    public function test_a_new_session_survives_a_reload(): void
    {
        $user = User::factory()->create();
        $this->conversationWithMessages($user);

        $this->asUser($user)->call('newConversation');

        $this->assertSame(2, ChatConversation::query()->where('user_id', $user->id)->count());

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Start a session');
    }

    /**
     * The safety invariant behind the ordering above: a change still awaiting a
     * decision must never be stranded in a session the operator cannot reach.
     */
    public function test_a_new_session_returns_to_an_outstanding_approval_after_a_reload(): void
    {
        $user = User::factory()->create();

        $this->stageChange('create_student', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@uni.edu',
        ], $user);

        $this->asUser($user)->call('newConversation');

        $this->actingAs($user);

        $this->get('/admin/assistant')
            ->assertSuccessful()
            ->assertSee('Approve and apply')
            ->assertDontSee('Start a session');
    }

    /**
     * A finished session: messages exist, but nothing is awaiting a decision.
     */
    private function conversationWithMessages(User $user): ChatConversation
    {
        $conversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'How many active students do we have?',
        ]);

        ChatMessage::query()->create([
            'chat_conversation_id' => $conversation->id,
            'role' => ChatRole::User,
            'content' => 'How many active students do we have?',
        ]);

        return $conversation;
    }
}
