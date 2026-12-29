<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 12)->index();
            $table->foreignId('class_level_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula')->restrictOnDelete();
            $table->string('student_gender', 6);
            $table->string('mode', 6);
            $table->foreignId('area_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('landmark', 120)->nullable();
            $table->json('days');
            $table->string('slot', 10);
            $table->string('tutor_gender', 6)->nullable();
            $table->unsignedBigInteger('salary_minor');
            $table->date('start_date')->nullable();
            $table->string('relation', 10);
            $table->string('note', 500)->nullable();
            $table->string('source', 6)->default('web');
            // Tutors see it from this moment: not before the guardian is approved.
            $table->timestamp('published_at')->nullable()->index();
            $table->string('close_reason', 20)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('requirement_subjects', function (Blueprint $table) {
            $table->foreignId('requirement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->primary(['requirement_id', 'category_id']);
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->index();
            // Staff may suggest a tutor who did not apply.
            $table->string('source', 6)->default('tutor');
            $table->string('message', 500)->nullable();
            $table->unsignedTinyInteger('match_percent')->nullable();
            $table->timestamp('shortlisted_at')->nullable();
            $table->timestamps();
            $table->unique(['requirement_id', 'tutor_profile_id']);
        });

        // Append-only: who saw whose number, and when.
        Schema::create('contact_reveals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id')->index();
            $table->unsignedBigInteger('viewer_id')->index();
            $table->unsignedBigInteger('shown_user_id')->index();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('demo_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->string('status', 10);
            $table->foreignId('proposed_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('area_waitlist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('locale', 2)->default('bn');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['area_id', 'phone']);
        });
    }

    public function down(): void
    {
        foreach (['area_waitlist', 'demo_classes', 'contact_reveals', 'applications', 'requirement_subjects', 'requirements'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
