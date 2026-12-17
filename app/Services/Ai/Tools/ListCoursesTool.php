<?php

namespace App\Services\Ai\Tools;

use App\Models\Course;

class ListCoursesTool extends BaseTool
{
    public function name(): string
    {
        return 'list_courses';
    }

    public function description(): string
    {
        return 'List or search the course catalogue. Use this to resolve a course code before enrolling a student, '
            .'or to answer questions about what is on offer.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Free-text search across course code, title and instructor.',
                ],
                'active_only' => [
                    'type' => 'boolean',
                    'description' => 'Only courses currently open for enrollment.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Maximum rows to return (1-50, default 20).',
                ],
            ],
            'required' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function normalise(array $arguments): array
    {
        $this->rejectUnknownKeys($arguments, [
            'query' => null,
            'active_only' => null,
            'limit' => null,
        ]);

        $limit = $this->optionalInt($arguments, 'limit') ?? 20;

        return [
            'query' => $this->optionalString($arguments, 'query'),
            'active_only' => (bool) ($arguments['active_only'] ?? true),
            'limit' => max(1, min(50, $limit)),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $query = Course::query()->withCount('enrollments');

        $term = $arguments['query'] ?? null;

        if (is_string($term) && $term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('code', 'like', "%{$term}%")
                    ->orWhere('title', 'like', "%{$term}%")
                    ->orWhere('instructor', 'like', "%{$term}%");
            });
        }

        if ($arguments['active_only'] ?? true) {
            $query->where('is_active', true);
        }

        $courses = $query->orderBy('code')->limit((int) $arguments['limit'])->get();

        return [
            'total_returned' => $courses->count(),
            'courses' => $courses
                ->map(fn (Course $course): array => [
                    'code' => $course->code,
                    'title' => $course->title,
                    'credits' => $course->credits,
                    'instructor' => $course->instructor,
                    'fee' => (float) $course->fee,
                    'is_active' => $course->is_active,
                    'enrolled_count' => $course->enrollments_count,
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string
    {
        return 'Listing courses'.($arguments['query'] ?? null ? ' matching "'.$arguments['query'].'"' : '');
    }
}
