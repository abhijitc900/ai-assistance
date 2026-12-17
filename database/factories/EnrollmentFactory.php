<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $completed = fake()->boolean(45);

        return [
            'student_id' => Student::factory(),
            'course_id' => Course::factory(),
            'semester' => fake()->randomElement(['Spring', 'Autumn']),
            'academic_year' => fake()->numberBetween(2023, 2026),
            'enrolled_at' => fake()->dateTimeBetween('-3 years', 'now'),
            'status' => $completed ? EnrollmentStatus::Completed : EnrollmentStatus::Enrolled,
            'grade' => $completed ? fake()->randomElement(['O', 'A+', 'A', 'B+', 'B', 'C']) : null,
            'marks_obtained' => $completed ? fake()->randomFloat(2, 40, 100) : null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EnrollmentStatus::Completed,
            'grade' => fake()->randomElement(['O', 'A+', 'A', 'B+', 'B', 'C']),
            'marks_obtained' => fake()->randomFloat(2, 40, 100),
        ]);
    }
}
