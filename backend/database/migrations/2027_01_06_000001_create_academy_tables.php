<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_courses', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('topic', 10);
            $table->string('title_en', 100);
            $table->string('title_bn', 100);
            $table->string('body_en', 300);
            $table->string('body_bn', 300);
            $table->string('ages_en', 60);
            $table->string('ages_bn', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('academy_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 60);
            $table->string('name_bn', 60);
            $table->unsignedTinyInteger('days_per_week');
            $table->unsignedTinyInteger('classes');
            $table->unsignedSmallInteger('minutes');
            // Prices for one month in the smallest unit: {"USD": 3000, "GBP": 2400, "AED": 11000}.
            $table->json('prices');
            $table->json('features_en');
            $table->json('features_bn');
            $table->boolean('is_popular')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('academy_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academy_course_id')->constrained()->restrictOnDelete();
            $table->foreignId('tutor_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('phone', 20)->index();
            $table->string('email', 190)->nullable();
            $table->string('locale', 2);
            $table->char('country', 2);
            $table->string('timezone', 40);
            $table->unsignedTinyInteger('student_age');
            $table->string('teacher_gender', 6)->nullable();
            $table->string('message', 500)->nullable();
            $table->string('status', 10)->index();
            $table->dateTime('starts_at')->nullable();
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('meeting_link', 300)->nullable();
            $table->string('staff_note', 500)->nullable();
            $table->timestamps();
        });

        // One student in one course, with one teacher.
        Schema::create('academy_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('academy_trial_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academy_course_id')->constrained()->restrictOnDelete();
            $table->foreignId('academy_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->string('student_name', 100);
            $table->unsignedTinyInteger('student_age');
            $table->char('country', 2);
            // Lessons keep their time in the family's zone, also when clocks change.
            $table->string('timezone', 40);
            $table->string('meeting_link', 300)->nullable();
            // Agreed at the start; later changes of plans do not touch it.
            $table->char('currency', 3);
            $table->unsignedBigInteger('price_minor');
            $table->unsignedTinyInteger('classes');
            $table->unsignedSmallInteger('minutes');
            $table->unsignedTinyInteger('teacher_percent');
            $table->string('status', 10)->index();
            $table->string('end_reason', 20)->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('academy_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academy_subscription_id')->constrained()->cascadeOnDelete();
            // 0 is Sunday, in the family's zone.
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->unique(['academy_subscription_id', 'weekday', 'starts_at'], 'academy_times_unique');
        });

        // One paid month of classes. Classes that were not used stay for later.
        Schema::create('academy_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academy_subscription_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('classes');
            $table->unsignedTinyInteger('used')->default(0);
            $table->unsignedTinyInteger('returned')->default(0);
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->unsignedTinyInteger('teacher_percent');
            // Paisa for one unit of the currency, on the day of the order.
            $table->unsignedInteger('rate');
            $table->string('status', 10)->index();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('academy_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academy_subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('academy_period_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('starts_at')->index();
            $table->unsignedSmallInteger('minutes');
            $table->string('status', 20)->index();
            $table->string('note', 500)->nullable();
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('academy_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academy_subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->unsignedTinyInteger('rating');
            $table->text('progress');
            $table->text('next_goals')->nullable();
            $table->timestamps();
            $table->unique(['academy_subscription_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['reports', 'sessions', 'periods', 'times', 'subscriptions', 'trials', 'plans', 'courses'] as $name) {
            Schema::dropIfExists("academy_{$name}");
        }
    }
};
