<?php

namespace Tests\Unit;

use App\Services\Ai\Contracts\Tool;
use App\Services\Ai\Exceptions\ToolException;
use App\Services\Ai\ToolRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ToolRegistryTest extends TestCase
{
    private ToolRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registry = new ToolRegistry;
    }

    public function test_it_exposes_every_advertised_tool(): void
    {
        $this->assertSame([
            'search_students',
            'create_student',
            'update_student',
            'delete_student',
            'list_courses',
            'create_course',
            'enroll_student',
            'update_enrollment',
            'delete_enrollment',
            'dashboard_stats',
        ], array_keys($this->registry->all()));
    }

    public function test_it_reports_whether_a_tool_exists(): void
    {
        $this->assertTrue($this->registry->has('create_student'));
        $this->assertFalse($this->registry->has('drop_database'));
    }

    public function test_it_throws_for_an_unknown_tool(): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage("Unknown tool 'drop_database'");

        $this->registry->get('drop_database');
    }

    public function test_tool_names_match_their_registry_keys(): void
    {
        foreach ($this->registry->all() as $key => $tool) {
            $this->assertSame($key, $tool->name(), "Registry key '{$key}' must match the tool's own name().");
        }
    }

    public function test_every_tool_has_a_non_empty_description(): void
    {
        foreach ($this->registry->all() as $tool) {
            $this->assertNotSame('', trim($tool->description()), "{$tool->name()} needs a description for the model.");
        }
    }

    public function test_every_parameter_schema_declares_an_object_type(): void
    {
        foreach ($this->registry->all() as $tool) {
            $schema = $tool->parameters();

            $this->assertArrayHasKey('type', $schema, "{$tool->name()} parameters must declare a type.");
            $this->assertSame('object', $schema['type'], "{$tool->name()} parameters must be an object.");
            $this->assertArrayHasKey('required', $schema, "{$tool->name()} parameters must declare required fields.");
            $this->assertIsArray($schema['required']);
        }
    }

    public function test_required_fields_must_exist_in_properties(): void
    {
        foreach ($this->registry->all() as $tool) {
            $schema = $tool->parameters();
            $properties = array_keys((array) ($schema['properties'] ?? []));

            foreach ($schema['required'] as $required) {
                $this->assertContains(
                    $required,
                    $properties,
                    "{$tool->name()} requires '{$required}' but never declares it in properties.",
                );
            }
        }
    }

    public function test_delete_tools_are_marked_as_mutating(): void
    {
        $this->assertTrue($this->registry->get('delete_student')->mutates());
        $this->assertTrue($this->registry->get('delete_enrollment')->mutates());
        $this->assertTrue($this->registry->get('update_enrollment')->mutates());
    }

    public function test_read_tools_are_not_marked_as_mutating(): void
    {
        foreach (['search_students', 'list_courses', 'dashboard_stats'] as $name) {
            $this->assertFalse($this->registry->get($name)->mutates(), "{$name} must be safe to run without approval.");
        }
    }

    public function test_only_three_tools_execute_without_approval(): void
    {
        $all = $this->registry->all();

        $mutating = array_keys(array_filter($all, fn (Tool $tool): bool => $tool->mutates()));
        $readOnly = array_keys(array_filter($all, fn (Tool $tool): bool => ! $tool->mutates()));

        $this->assertCount(7, $mutating, 'Exactly seven tools should require human approval.');
        $this->assertCount(3, $readOnly, 'Exactly three tools should be read-only.');
        $this->assertCount(10, $all);
    }

    public function test_declarations_render_in_the_gemini_dialect(): void
    {
        $declarations = $this->registry->declarations();

        $this->assertCount(10, $declarations);

        foreach ($declarations as $declaration) {
            $gemini = $declaration->toGemini();

            $this->assertArrayHasKey('name', $gemini);
            $this->assertArrayHasKey('description', $gemini);
            $this->assertArrayHasKey('parameters', $gemini);
            $this->assertSame('object', $gemini['parameters']['type']);
        }
    }

    public function test_declarations_render_in_the_ollama_dialect_without_a_top_level_type(): void
    {
        foreach ($this->registry->declarations() as $declaration) {
            $ollama = $declaration->toOllama();

            $this->assertSame('function', $ollama['type']);
            $this->assertArrayNotHasKey('type', $ollama['function']['parameters']);
            $this->assertArrayHasKey('name', $ollama['function']);
        }
    }

    public function test_destructive_previews_are_imperative_and_visible(): void
    {
        $this->assertStringContainsStringIgnoringCase(
            'delete',
            $this->registry->get('delete_student')->preview(['name' => 'Ada Lovelace']),
        );

        $this->assertStringContainsStringIgnoringCase(
            'delete',
            $this->registry->get('delete_enrollment')->preview(['enrollment_id' => 12]),
        );
    }

    public function test_unknown_fields_are_rejected_for_write_tools(): void
    {
        // normalise() rejects unknown keys before anything is persisted, so a
        // hallucinated field can never reach the confirmation ledger.
        $this->expectException(ToolException::class);

        $this->registry->get('create_student')->normalise([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.com',
            'salary' => 1000,
        ]);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function writeToolSamples(): array
    {
        return [
            'create_student' => ['create_student', [
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'email' => 'ada@uni.edu',
                'phone' => '9876543210',
                'gender' => 'female',
                'date_of_birth' => '1990-12-10',
                'address' => '12 Analytical Way',
                'status' => 'active',
            ]],
            'update_student' => ['update_student', [
                'student_id' => 7,
                'phone' => '9000000000',
                'status' => 'inactive',
            ]],
            'delete_student' => ['delete_student', ['student_id' => 7]],
            'create_course' => ['create_course', [
                'code' => 'CS402',
                'title' => 'Algorithms',
                'credits' => 4,
                'instructor' => 'Dr Hopper',
                'fee' => 1200.5,
                'is_active' => true,
            ]],
            'enroll_student' => ['enroll_student', [
                'student_code' => 'STU-0001',
                'course_code' => 'CS101',
                'semester' => 'autumn',
                'academic_year' => 2026,
            ]],
            'update_enrollment' => ['update_enrollment', [
                'enrollment_id' => 12,
                'grade' => 'B+',
                'status' => 'completed',
            ]],
            'delete_enrollment' => ['delete_enrollment', ['enrollment_id' => 12]],
        ];
    }

    /**
     * The approval flow persists normalised arguments and replays them later, so
     * they must survive a JSON round trip completely unchanged.
     */
    #[DataProvider('writeToolSamples')]
    public function test_write_tool_arguments_survive_a_json_round_trip(string $tool, array $args): void
    {
        $normalised = $this->registry->get($tool)->normalise($args);

        $this->assertSame($normalised, json_decode(json_encode($normalised), true));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function destructiveToolSamples(): array
    {
        return array_filter(
            self::writeToolSamples(),
            fn (string $toolName): bool => str_starts_with($toolName, 'delete_'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    #[DataProvider('destructiveToolSamples')]
    public function test_destructive_previews_name_their_target(string $tool, array $args): void
    {
        $preview = $this->registry->get($tool)->preview($this->registry->get($tool)->normalise($args));

        $this->assertNotSame('', trim($preview), 'A destructive preview must never be blank.');
        $this->assertStringContainsStringIgnoringCase('delete', $preview);
    }
}
