<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\Ai\LlmFactory;
use App\Services\Ai\ToolRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Renders every admin screen against a real database, so a broken Blade
 * expression or widget query fails here rather than in the browser.
 */
class AdminPanelRenderTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        // Keep the status widget offline and instant.
        $this->app->instance(LlmFactory::class, new class extends LlmFactory
        {
            public function status(): array
            {
                return [
                    'driver' => 'test',
                    'model' => 'test-model',
                    'configured' => true,
                    'detail' => 'Stubbed for tests.',
                ];
            }
        });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pageProvider(): array
    {
        return [
            'dashboard' => ['/admin'],
            'assistant' => ['/admin/assistant'],
            'students' => ['/admin/students'],
            'student create' => ['/admin/students/create'],
            'courses' => ['/admin/courses'],
            'course create' => ['/admin/courses/create'],
            'enrollments' => ['/admin/enrollments'],
            'enrollment create' => ['/admin/enrollments/create'],
        ];
    }

    #[DataProvider('pageProvider')]
    public function test_the_admin_page_renders(string $path): void
    {
        $this->actingAs($this->user)
            ->get($path)
            ->assertSuccessful();
    }

    public function test_a_student_detail_page_renders(): void
    {
        $student = Student::query()->firstOrFail();

        $this->actingAs($this->user)
            ->get("/admin/students/{$student->id}")
            ->assertSuccessful()
            ->assertSee($student->full_name, escape: false);
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/admin/students')->assertRedirect();
    }

    public function test_the_assistant_lists_tools_that_match_the_registry(): void
    {
        $tools = app(ToolRegistry::class);

        $this->assertCount(10, $tools->all());

        foreach ($tools->all() as $key => $tool) {
            $this->assertSame($key, $tool->name());
        }
    }
}
