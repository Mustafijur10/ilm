<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->index();
            $table->unsignedBigInteger('salary_minor');
            $table->date('starts_on')->index();
            // The agreement keeps the rules it started with, whatever admin changes later.
            $table->unsignedTinyInteger('rate_percent');
            $table->unsignedBigInteger('agreed_fee_minor');
            $table->json('rules');
            // What the tutor owes now: lower than agreed after a reduction.
            $table->unsignedBigInteger('fee_minor');
            $table->string('fee_status', 10)->index();
            $table->date('first_salary_on')->nullable();
            $table->date('due_on')->nullable()->index();
            $table->date('settled_on')->nullable();
            $table->boolean('paid_on_time')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 30)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replacement_requested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('placement_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('outcome', 20);
            $table->string('note', 500)->nullable();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('fee_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->constrained()->restrictOnDelete();
            // Null when staff sent it by hand.
            $table->unsignedSmallInteger('day')->nullable();
            $table->timestamps();
            $table->unique(['placement_id', 'day']);
        });

        Schema::create('fee_review_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->constrained()->restrictOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->index();
            $table->unsignedBigInteger('new_fee_minor')->nullable();
            $table->string('answer', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('tutor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
        });

        Schema::table('tutor_profiles', function (Blueprint $table) {
            // Hidden from search and jobs until a late fee is settled.
            $table->timestamp('fees_paused_at')->nullable();
            // A guardian did not pay this tutor, so the next job comes sooner.
            $table->timestamp('priority_until')->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('review_count')->default(0);
        });

        Schema::table('requirements', function (Blueprint $table) {
            // A free replacement is promised by this time.
            $table->timestamp('replacement_due_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('requirements', fn (Blueprint $table) => $table->dropColumn('replacement_due_at'));
        Schema::table('tutor_profiles', fn (Blueprint $table) => $table->dropColumn(['fees_paused_at', 'priority_until', 'rating', 'review_count']));

        foreach (['reviews', 'fee_review_requests', 'fee_reminders', 'placement_checkins', 'placements'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
