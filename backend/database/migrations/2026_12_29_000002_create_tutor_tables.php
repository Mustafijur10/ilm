<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('photo', 80)->nullable();
            $table->string('headline', 120)->nullable();
            $table->text('about')->nullable();
            $table->string('institution', 120)->nullable();
            $table->string('qualification', 120)->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->string('teach_mode', 10)->nullable();
            $table->boolean('is_school_teacher')->default(false);
            $table->timestamp('declaration_signed_at')->nullable();
            // Kept up to date by TutorVerification, for fast searching.
            $table->unsignedTinyInteger('level')->default(1)->index();
            $table->timestamps();
        });

        Schema::create('tutor_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('salary_minor')->nullable();
            $table->unique(['tutor_profile_id', 'category_id']);
        });

        Schema::create('class_level_tutor_subject', function (Blueprint $table) {
            $table->foreignId('tutor_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_level_id')->constrained()->restrictOnDelete();
            $table->primary(['tutor_subject_id', 'class_level_id']);
        });

        Schema::create('curriculum_tutor_subject', function (Blueprint $table) {
            $table->foreignId('tutor_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('curriculum_id')->constrained('curricula')->restrictOnDelete();
            $table->primary(['tutor_subject_id', 'curriculum_id']);
        });

        Schema::create('area_tutor_profile', function (Blueprint $table) {
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_id')->constrained()->restrictOnDelete();
            $table->primary(['tutor_profile_id', 'area_id']);
        });

        Schema::create('tutor_availability', function (Blueprint $table) {
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            // 0 is Sunday, as in PHP and JavaScript.
            $table->unsignedTinyInteger('weekday');
            $table->string('slot', 10);
            $table->primary(['tutor_profile_id', 'weekday', 'slot']);
        });

        Schema::create('tutor_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->string('relation', 80);
            $table->timestamp('called_at')->nullable();
            $table->foreignId('called_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per tutor and level. Its history is in audit_logs.
        Schema::create('verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('status', 12)->index();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reason', 40)->nullable();
            $table->text('note')->nullable();
            $table->json('checks')->nullable();
            $table->timestamps();
            $table->unique(['tutor_profile_id', 'level']);
        });

        Schema::create('verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path', 160);
            $table->string('original_name', 160);
            $table->string('mime', 60);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        // Append-only, and kept after a document is replaced.
        Schema::create('document_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id')->index();
            $table->unsignedBigInteger('tutor_user_id')->index();
            $table->string('kind', 20);
            $table->unsignedBigInteger('viewer_id')->index();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        foreach ([
            'document_views', 'verification_documents', 'verifications', 'tutor_references', 'tutor_availability',
            'area_tutor_profile', 'curriculum_tutor_subject', 'class_level_tutor_subject', 'tutor_subjects',
            'tutor_profiles',
        ] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
