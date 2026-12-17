<?php

namespace Tests\Feature;

use App\Enums\PendingActionStatus;
use App\Livewire\AssistantChat;
use App\Models\ChatConversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PendingAction;
use App\Models\Student;
use App\Models\User;
use App\Services\Ai\AgentLoop;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmFactory;
use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\Part;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Proves the approval guarantee end to end against a real database: a write
 * tool must never write until a human approves the exact staged arguments.
 */
class AssistantApprovalFlowTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * A provider that replays a scripted list of responses, one per chat() call.
     */
    private function fakeLlm(LlmResponse ...$responses): void
    {
        $factory = new class($responses) extends LlmFactory
        {
            /** @var list<LlmResponse> */
            private array $queue;

            public function __construct(array $responses)
            {
                $this->queue = array_values($responses);
            }

            public function make(): LlmClient
            {
                return new class($this->queue) implements LlmClient
                {
                    /** @var list<LlmResponse> */
                    private array $queue;

                    public int $calls = 0;

                    public function __construct(array $queue)
                    {
                        $this->queue = $queue;
                    }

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
                        $this->calls++;

                        if ($this->queue === []) {
                            throw new \RuntimeException('Fake LLM ran out of scripted responses.');
                        }

                        return array_shift($this->queue);
                    }
                };
            }
        };

        $this->app->instance(LlmFactory::class, $factory);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function functionCall(string $name, array $args): LlmResponse
    {
        return new LlmResponse([Part::functionCall($name, $args, 'call-'.$name)]);
    }

    private function reply(string $text): LlmResponse
    {
        return new LlmResponse([Part::text($text)]);
    }

    public function test_a_write_tool_is_staged_and_never_writes_before_confirmation(): void
    {
        $this->fakeLlm(
            $this->functionCall('create_student', [
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'email' => 'ada@uni.edu',
            ]),
            $this->reply('Created.'),
        );

        $studentsBefore = Student::withTrashed()->count();

        $result = app(AgentLoop::class)->handleUserMessage(
            $this->conversation(),
            'Add a student named Ada Lovelace, ada@uni.edu',
        );

        $this->assertSame($studentsBefore, Student::withTrashed()->count(), 'Nothing may be written before approval.');
        $this->assertTrue($result->hasPendingActions());
        $this->assertSame(1, $result->pendingCount());

        $action = $this->pendingActions()
            ->where('status', PendingActionStatus::Pending)
            ->firstOrFail();
        $this->assertSame('create_student', $action->tool_name);
        $this->assertSame('Ada', $action->arguments['first_name']);
        $this->assertSame('Lovelace', $action->arguments['last_name']);
        $this->assertSame('ada@uni.edu', $action->arguments['email']);
        $this->assertStringContainsString('Ada Lovelace', $action->summary);

        app(AgentLoop::class)->resolveAction($action, approved: true);

        $student = Student::query()->where('email', 'ada@uni.edu')->firstOrFail();
        $this->assertSame('Ada', $student->first_name);
        $this->assertSame('Lovelace', $student->last_name);

        $action->refresh();
        $this->assertSame(PendingActionStatus::Confirmed, $action->status);
        $this->assertNotNull($action->resolved_at);
    }

    public function test_rejecting_a_staged_write_leaves_the_database_untouched(): void
    {
        $student = Student::factory()->active()->create();

        $this->fakeLlm(
            $this->functionCall('delete_student', ['student_id' => $student->id]),
            $this->reply('Understood, cancelled.'),
        );

        $result = app(AgentLoop::class)->handleUserMessage(
            $this->conversation(),
            "Delete student {$student->student_code}",
        );

        $this->assertTrue($result->hasPendingActions());

        app(AgentLoop::class)->resolveAction($this->pendingActions()->firstOrFail(), approved: false);

        $this->assertNotNull(Student::withTrashed()->find($student->id));
        $this->assertSame(
            PendingActionStatus::Rejected,
            $this->pendingActions()->firstOrFail()->status,
        );
    }

    public function test_read_tools_execute_immediately_without_a_confirmation(): void
    {
        $this->fakeLlm(
            $this->functionCall('dashboard_stats', []),
            $this->reply('Here are your numbers.'),
        );

        $result = app(AgentLoop::class)->handleUserMessage($this->conversation(), 'How many students do we have?');

        $this->assertFalse($result->hasPendingActions());
        $this->assertSame('Here are your numbers.', $result->reply);
        $this->assertSame(0, $this->pendingActions()->count());
    }

    public function test_an_unknown_tool_is_reported_back_to_the_model_instead_of_failing(): void
    {
        $this->fakeLlm(
            $this->functionCall('drop_everything', []),
            $this->reply('I cannot do that.'),
        );

        $result = app(AgentLoop::class)->handleUserMessage($this->conversation(), 'drop everything');

        $this->assertSame('I cannot do that.', $result->reply);
        $this->assertSame(0, $this->pendingActions()->count());
    }

    public function test_a_duplicate_email_is_rejected_before_anything_is_staged(): void
    {
        $existing = Student::query()->firstOrFail();

        $this->fakeLlm(
            $this->functionCall('create_student', [
                'first_name' => 'Grace',
                'last_name' => 'Hopper',
                'email' => $existing->email,
            ]),
            $this->reply('That email is already registered.'),
        );

        $studentsBefore = Student::withTrashed()->count();

        $result = app(AgentLoop::class)->handleUserMessage(
            $this->conversation(),
            "Add Grace Hopper with {$existing->email}",
        );

        $this->assertFalse($result->hasPendingActions(), 'A doomed request must never ask for approval.');
        $this->assertSame($studentsBefore, Student::withTrashed()->count());
    }

    public function test_enrolling_a_student_writes_only_after_confirmation(): void
    {
        // A purpose-built student keeps the assertion independent of whatever
        // the seed data or real panel usage happens to contain.
        $course = Course::query()->firstOrFail();
        $student = Student::factory()->active()->create();

        $this->fakeLlm(
            $this->functionCall('enroll_student', [
                'student_id' => $student->id,
                'course_code' => $course->code,
                'semester' => 'autumn',
                'academic_year' => 2027,
            ]),
            $this->reply('Enrolled.'),
        );

        $enrollmentsBefore = Enrollment::query()->count();

        $result = app(AgentLoop::class)->handleUserMessage(
            $this->conversation(),
            "Enroll {$student->student_code} in {$course->code} for Autumn 2027",
        );

        $this->assertNull($result->error);
        $this->assertSame($enrollmentsBefore, Enrollment::query()->count());

        $action = $this->pendingActions()->firstOrFail();

        app(AgentLoop::class)->resolveAction($action, approved: true);

        $action->refresh();
        $this->assertSame(
            PendingActionStatus::Confirmed,
            $action->status,
            'Enrollment was not applied: '.json_encode($action->result).' / '.$action->summary,
        );

        $this->assertSame($enrollmentsBefore + 1, Enrollment::query()->count());
        $this->assertSame(1, Enrollment::query()
            ->where('student_id', $student->id)
            ->where('course_id', $course->id)
            ->where('academic_year', 2027)
            ->count());
    }

    public function test_the_chat_component_writes_nothing_until_approve_is_called(): void
    {
        $user = User::factory()->create();

        $this->fakeLlm(
            $this->functionCall('create_course', [
                'code' => 'CHT402',
                'title' => 'Algorithms',
            ]),
            $this->reply('Course added.'),
        );

        $coursesBefore = Course::withTrashed()->count();

        $component = Livewire::actingAs($user)
            ->test(AssistantChat::class)
            ->set('message', 'Add a course called CHT402 Algorithms')
            ->call('send');

        $component->assertSet('isThinking', false);

        $this->assertSame($coursesBefore, Course::withTrashed()->count());

        $action = $this->pendingActions($this->conversationFor($user))
            ->where('status', PendingActionStatus::Pending)
            ->firstOrFail();

        // The same component instance already holds the conversation, so the
        // client never needs to send conversationId back.
        $component->call('approve', $action->id);

        $this->assertSame(1, Course::withTrashed()->where('code', 'CHT402')->count());
    }

    public function test_the_chat_component_rejects_without_writing(): void
    {
        $user = User::factory()->create();

        $this->fakeLlm(
            $this->functionCall('create_course', [
                'code' => 'CHT403',
                'title' => 'Compilers',
            ]),
        );

        $coursesBefore = Course::withTrashed()->count();

        $component = $component = Livewire::actingAs($user)
            ->test(AssistantChat::class)
            ->set('message', 'Add a course called CHT403 Compilers')
            ->call('send');

        $action = $this->pendingActions($this->conversationFor($user))
            ->where('status', PendingActionStatus::Pending)
            ->firstOrFail();

        $component->call('reject', $action->id);

        $this->assertSame($coursesBefore, Course::withTrashed()->count());
        $this->assertSame(PendingActionStatus::Rejected, $action->fresh()->status);
    }

    private ?ChatConversation $conversation = null;

    private function conversation(): ChatConversation
    {
        return $this->conversation = ChatConversation::query()->create([
            'user_id' => User::query()->value('id'),
            'title' => 'Test conversation',
        ]);
    }

    /**
     * Pending actions scoped to this test's conversation.
     *
     * The suite runs against a database that also holds real panel usage, so an
     * unscoped query would happily assert against somebody else's staged write.
     */
    private function pendingActions(?ChatConversation $conversation = null): Builder
    {
        return PendingAction::query()
            ->where('chat_conversation_id', ($conversation ?? $this->conversation)->id);
    }

    /**
     * The conversation the chat component opened for the given user.
     */
    private function conversationFor(User $user): ChatConversation
    {
        return ChatConversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
    }
}
