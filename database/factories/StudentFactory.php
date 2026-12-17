<?php

namespace Database\Factories;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();

        return [
            'student_code' => 'STU-'.Str::padLeft((string) fake()->unique()->numberBetween(1, 99999), 4, '0'),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => Str::slug("{$firstName}.{$lastName}", '.').'@'.fake()->safeEmailDomain(),
            'phone' => fake()->numerify('+91##########'),
            'date_of_birth' => fake()->dateTimeBetween('-24 years', '-17 years'),
            'gender' => fake()->randomElement(StudentGender::cases()),
            'address' => fake()->streetAddress().', '.fake()->city(),
            'admission_date' => fake()->dateTimeBetween('-4 years', 'now'),
            'status' => fake()->randomElement([
                StudentStatus::Active,
                StudentStatus::Active,
                StudentStatus::Active,
                StudentStatus::Inactive,
                StudentStatus::Graduated,
            ]),
            'guardian_name' => fake()->name(),
            'guardian_phone' => fake()->numerify('+91##########'),
            'notes' => fake()->boolean(20) ? fake()->sentence() : null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => StudentStatus::Active,
        ]);
    }

    public function graduated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => StudentStatus::Graduated,
        ]);
    }
}
