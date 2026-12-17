<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\Tool;
use App\Services\Ai\Exceptions\ToolException;
use App\Services\Ai\Tools\CreateCourseTool;
use App\Services\Ai\Tools\CreateStudentTool;
use App\Services\Ai\Tools\DashboardStatsTool;
use App\Services\Ai\Tools\DeleteEnrollmentTool;
use App\Services\Ai\Tools\DeleteStudentTool;
use App\Services\Ai\Tools\EnrollStudentTool;
use App\Services\Ai\Tools\ListCoursesTool;
use App\Services\Ai\Tools\SearchStudentsTool;
use App\Services\Ai\Tools\UpdateEnrollmentTool;
use App\Services\Ai\Tools\UpdateStudentTool;
use App\Services\Ai\ValueObjects\ToolDeclaration;

class ToolRegistry
{
    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    /**
     * @return array<string, Tool>
     */
    public function all(): array
    {
        return $this->tools ??= [
            'search_students' => new SearchStudentsTool,
            'create_student' => new CreateStudentTool,
            'update_student' => new UpdateStudentTool,
            'delete_student' => new DeleteStudentTool,
            'list_courses' => new ListCoursesTool,
            'create_course' => new CreateCourseTool,
            'enroll_student' => new EnrollStudentTool,
            'update_enrollment' => new UpdateEnrollmentTool,
            'delete_enrollment' => new DeleteEnrollmentTool,
            'dashboard_stats' => new DashboardStatsTool,
        ];
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    /**
     * @throws ToolException
     */
    public function get(string $name): Tool
    {
        $tool = $this->all()[$name] ?? null;

        if ($tool === null) {
            throw new ToolException("Unknown tool '{$name}'.", $name);
        }

        return $tool;
    }

    /**
     * @return list<ToolDeclaration>
     */
    public function declarations(): array
    {
        return array_values(array_map(
            fn (Tool $tool) => $tool->declaration(),
            $this->all(),
        ));
    }
}
