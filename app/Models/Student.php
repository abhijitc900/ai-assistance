<?php

namespace App\Models;

use App\Enums\StudentGender;
use App\Enums\StudentStatus;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'date_of_birth',
        'gender',
        'address',
        'admission_date',
        'status',
        'guardian_name',
        'guardian_phone',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'gender' => StudentGender::class,
            'status' => StudentStatus::class,
        ];
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return BelongsToMany<Course, $this>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'enrollments')
            ->withPivot(['semester', 'academic_year', 'status', 'grade', 'marks_obtained'])
            ->withTimestamps();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * @param  Builder<Student>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', StudentStatus::Active);
    }

    /**
     * Produce the next sequential student code in the STU-0001 format.
     */
    public static function nextStudentCode(): string
    {
        $latest = static::withTrashed()
            ->where('student_code', 'like', 'STU-%')
            ->orderByDesc('student_code')
            ->value('student_code');

        $next = $latest === null ? 1 : ((int) substr($latest, 4)) + 1;

        return 'STU-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
