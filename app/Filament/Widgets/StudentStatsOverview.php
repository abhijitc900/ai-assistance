<?php

namespace App\Filament\Widgets;

use App\Enums\EnrollmentStatus;
use App\Enums\PendingActionStatus;
use App\Enums\StudentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PendingAction;
use App\Models\Student;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StudentStatsOverview extends BaseWidget
{
    protected ?string $heading = 'Overview';

    protected ?string $description = 'Live counts across the student record system.';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $totalStudents = Student::query()->count();
        $activeStudents = Student::query()->active()->count();
        $graduated = Student::query()->where('status', StudentStatus::Graduated)->count();
        $suspended = Student::query()->where('status', StudentStatus::Suspended)->count();

        $totalCourses = Course::query()->count();
        $activeCourses = Course::query()->active()->count();

        $enrollments = Enrollment::query()->count();
        $inProgress = Enrollment::query()->where('status', EnrollmentStatus::Enrolled)->count();
        $completed = Enrollment::query()->where('status', EnrollmentStatus::Completed)->count();

        $pendingApprovals = PendingAction::query()
            ->where('status', PendingActionStatus::Pending)
            ->count();

        $averageCredits = Enrollment::query()
            ->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->avg('courses.credits');

        return [
            Stat::make('Total students', number_format($totalStudents))
                ->description("{$activeStudents} currently active")
                ->descriptionIcon('heroicon-m-academic-cap')
                ->color('primary'),

            Stat::make('Graduated', number_format($graduated))
                ->description($suspended === 0 ? 'None suspended' : "{$suspended} suspended")
                ->descriptionIcon('heroicon-m-trophy')
                ->color('info'),

            Stat::make('Courses', number_format($totalCourses))
                ->description("{$activeCourses} open for enrollment")
                ->descriptionIcon('heroicon-m-book-open')
                ->color('warning'),

            Stat::make('Enrollments', number_format($enrollments))
                ->description("{$inProgress} in progress · {$completed} completed")
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color('success'),

            Stat::make(
                'Average credits',
                $averageCredits === null ? '—' : number_format((float) $averageCredits, 1),
            )
                ->description('Per enrollment')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('gray'),

            Stat::make('Awaiting approval', number_format($pendingApprovals))
                ->description($pendingApprovals === 0
                    ? 'No chatbot changes pending'
                    : 'Review in the AI Assistant')
                ->descriptionIcon('heroicon-m-sparkles')
                ->color($pendingApprovals > 0 ? 'danger' : 'gray'),
        ];
    }
}
