<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('semester', 32);
            $table->unsignedSmallInteger('academic_year');
            $table->date('enrolled_at');
            $table->enum('status', ['enrolled', 'completed', 'dropped', 'failed'])->default('enrolled')->index();
            $table->string('grade', 4)->nullable();
            $table->decimal('marks_obtained', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'course_id', 'semester']);
            $table->index(['academic_year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
