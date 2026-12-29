<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The password to send once the first payment arrives. Encrypted, and removed when sent.
            $table->text('first_password')->nullable()->after('password');
            $table->timestamp('password_set_at')->nullable()->after('temporary_password_expires_at');
            $table->timestamp('login_sent_at')->nullable()->index()->after('password_set_at');
        });
        DB::table('users')->where('must_change_password', false)->update(['password_set_at' => DB::raw('created_at')]);

        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('school', 120)->nullable();
            $table->string('guardian_name', 100)->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->timestamps();
        });

        // One classroom is one group of students with its own seats and weekly times.
        // A new batch is a copy.
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_level_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('copied_from_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->string('title', 120);
            $table->text('about')->nullable();
            $table->string('audience', 10)->index();
            $table->boolean('is_recorded')->default(false);
            $table->unsignedSmallInteger('seats');
            $table->unsignedBigInteger('fee_minor');
            // Agreed when the classroom opens; later changes of the rules do not touch it.
            $table->unsignedTinyInteger('teacher_percent');
            $table->date('starts_on');
            $table->unsignedSmallInteger('chapters')->nullable();
            $table->unsignedSmallInteger('chapters_done')->default(0);
            $table->string('status', 10)->index();
            $table->string('answer', 500)->nullable();
            $table->timestamp('listing_paid_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->date('paused_on')->nullable();
            $table->timestamps();
        });

        Schema::create('classroom_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            // 0 is Sunday. Times are in Bangladesh.
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->unsignedSmallInteger('minutes');
            $table->unique(['classroom_id', 'weekday', 'starts_at']);
        });

        Schema::create('classroom_waitlist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('locale', 2);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['classroom_id', 'phone']);
        });

        Schema::create('enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // A guardian can enrol several children with one account.
            $table->string('student_name', 100);
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->date('paid_until')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestamps();
            $table->unique(['classroom_id', 'user_id', 'student_name']);
        });

        // One paid month.
        Schema::create('enrolment_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('fee_minor');
            $table->unsignedTinyInteger('teacher_percent');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 10)->index();
            $table->timestamps();
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at')->index();
            $table->unsignedSmallInteger('minutes');
            $table->string('topic', 160)->nullable();
            // False for lessons the teacher added or moved: the weekly plan leaves them alone.
            $table->boolean('is_planned')->default(true);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['classroom_id', 'starts_at']);
        });

        Schema::create('class_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_present');
            $table->unsignedInteger('seconds')->default(0);
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['class_session_id', 'enrolment_id']);
        });

        Schema::create('class_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('kind', 10);
            $table->string('path')->nullable();
            $table->string('mime', 80)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('link', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('class_material_views', function (Blueprint $table) {
            $table->foreignId('class_material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['class_material_id', 'enrolment_id']);
        });

        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('marks')->nullable();
            $table->dateTime('due_at');
            $table->string('path')->nullable();
            $table->string('mime', 80)->nullable();
            $table->timestamps();
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->text('text')->nullable();
            $table->string('path')->nullable();
            $table->string('mime', 80)->nullable();
            $table->dateTime('submitted_at');
            $table->unsignedSmallInteger('mark')->nullable();
            $table->string('feedback', 1000)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['assignment_id', 'enrolment_id']);
        });

        Schema::create('class_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->unsignedSmallInteger('minutes');
            // A list of {text, options, answer}; the answer never leaves the server before the end.
            $table->json('questions');
            $table->timestamps();
        });

        Schema::create('test_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            $table->timestamp('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->timestamps();
            $table->unique(['class_test_id', 'enrolment_id']);
        });

        // Kept for every classroom, so ILM can look into a report.
        Schema::create('class_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            // Empty means everybody in the classroom.
            $table->foreignId('enrolment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('body', 1000);
            $table->timestamps();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->text('body')->nullable();
            // Teachers can show a note to the classroom.
            $table->timestamp('shared_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'notes', 'class_posts', 'test_attempts', 'class_tests', 'submissions', 'assignments', 'class_material_views',
            'class_materials', 'class_attendance', 'class_sessions', 'enrolment_periods', 'enrolments', 'classroom_waitlist',
            'classroom_times', 'classrooms', 'student_profiles',
        ] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['first_password', 'password_set_at', 'login_sent_at']));
    }
};
