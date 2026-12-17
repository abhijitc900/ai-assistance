<?php

namespace Database\Factories;

use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(Str::random(3)).fake()->unique()->numberBetween(100, 999),
            'title' => fake()->randomElement([
                'Data Structures',
                'Database Management Systems',
                'Operating Systems',
                'Computer Networks',
                'Machine Learning',
                'Software Engineering',
                'Discrete Mathematics',
                'Web Development',
                'Compiler Design',
                'Digital Electronics',
                'Statistics',
                'Object Oriented Programming',
            ]).' '.fake()->unique()->numberBetween(1, 99),
            'description' => fake()->paragraph(),
            'credits' => fake()->randomElement([2, 3, 3, 4, 4, 5]),
            'instructor' => fake()->name(),
            'fee' => fake()->randomElement([0, 1500, 2500, 3500, 5000]),
            'is_active' => fake()->boolean(85),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => true,
        ]);
    }
}
