<?php

namespace Database\Seeders;

use App\Models\Course;
use Illuminate\Database\Seeder;

class CourseSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: int, 3: string, 4: float}>
     */
    private const COURSES = [
        ['CS101', 'Introduction to Programming', 4, 'Dr. Anita Rao', 3500.00],
        ['CS102', 'Data Structures', 4, 'Dr. Anita Rao', 3500.00],
        ['CS201', 'Database Management Systems', 4, 'Prof. Vikram Shah', 4000.00],
        ['CS202', 'Operating Systems', 3, 'Prof. Vikram Shah', 3000.00],
        ['CS203', 'Computer Networks', 3, 'Dr. Meera Iyer', 3000.00],
        ['CS301', 'Machine Learning', 4, 'Dr. Rahul Menon', 5000.00],
        ['CS302', 'Software Engineering', 3, 'Dr. Rahul Menon', 3500.00],
        ['MA101', 'Discrete Mathematics', 3, 'Dr. Priya Nair', 2500.00],
        ['MA102', 'Statistics', 2, 'Dr. Priya Nair', 2000.00],
        ['CS401', 'Web Development', 3, 'Prof. Arjun Das', 4000.00],
        ['EC101', 'Digital Electronics', 3, 'Dr. Karthik Subra', 3000.00],
        ['CS402', 'Compiler Design', 4, 'Prof. Arjun Das', 4500.00],
    ];

    public function run(): void
    {
        foreach (self::COURSES as $index => [$code, $title, $credits, $instructor, $fee]) {
            Course::query()->updateOrCreate(
                ['code' => $code],
                [
                    'title' => $title,
                    'description' => "{$title} covers core theory, weekly practical exercises and a semester project.",
                    'credits' => $credits,
                    'instructor' => $instructor,
                    'fee' => $fee,
                    'is_active' => $index !== 11,
                ],
            );
        }
    }
}
