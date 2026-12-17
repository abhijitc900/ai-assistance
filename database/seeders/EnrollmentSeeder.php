<?php

namespace Database\Seeders;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EnrollmentSeeder extends Seeder
{
    public function run(): void
    {
        if (Enrollment::query()->exists()) {
            return;
        }

        $students = Student::query()->pluck('id');
        $courses = Course::query()->pluck('id');

        $rows = [];
        $seen = [];

        foreach ($students as $studentId) {
            foreach ($courses->random(min(5, $courses->count())) as $courseId) {
                $year = fake()->numberBetween(2023, 2026);
                $semester = fake()->randomElement(['Spring', 'Autumn']);
                $key = "{$studentId}:{$courseId}:{$semester}:{$year}";

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $completed = $year < 2026;

                $rows[] = [
                    'student_id' => $studentId,
                    'course_id' => $courseId,
                    'semester' => $semester,
                    'academic_year' => $year,
                    'enrolled_at' => "{$year}-01-10",
                    'status' => $completed ? EnrollmentStatus::Completed->value : EnrollmentStatus::Enrolled->value,
                    'grade' => $completed ? fake()->randomElement(['O', 'A+', 'A', 'B+', 'B', 'C']) : null,
                    'marks_obtained' => $completed ? fake()->randomFloat(2, 40, 100) : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('enrollments')->insert($chunk);
        }
    }
}
