<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consult_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->string('body_en', 300)->nullable();
            $table->string('body_bn', 300)->nullable();
            // The proof an expert needs: none, licence, degree or reference.
            $table->string('proof', 12)->default('none');
            $table->unsignedTinyInteger('commission_percent');
            // Staff see clients of these categories without a name.
            $table->boolean('is_private')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('consultants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('slug', 100)->unique();
            $table->foreignId('consult_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title', 100)->nullable();
            $table->string('focus', 160)->nullable();
            $table->string('about', 1500)->nullable();
            $table->json('languages')->nullable();
            $table->json('modes')->nullable();
            $table->unsignedInteger('fee_minor')->nullable();
            $table->unsignedTinyInteger('minutes')->default(45);
            // draft, review, verified, returned or paused
            $table->string('status', 12)->default('draft');
            $table->string('staff_note', 500)->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('review_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'consult_category_id']);
        });

        Schema::create('consultant_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('title', 120);
            $table->string('number', 60)->nullable();
            $table->string('path');
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('consultant_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
        });

        Schema::create('consultant_days_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultant_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unique(['consultant_id', 'day']);
        });

        Schema::create('consult_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('consult_category_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('mode', 8);
            $table->dateTime('starts_at');
            $table->unsignedTinyInteger('minutes');
            $table->unsignedInteger('price_minor');
            $table->unsignedTinyInteger('commission_percent');
            // held, confirmed, completed, no_show, expert_missed or cancelled
            $table->string('status', 14);
            $table->dateTime('held_until')->nullable();
            // Encrypted: only the client and the consultant can read these.
            $table->text('topic')->nullable();
            $table->text('plan')->nullable();
            // Encrypted: only the consultant can read this.
            $table->text('note')->nullable();
            $table->dateTime('moved_from')->nullable();
            $table->unsignedTinyInteger('moves')->default(0);
            $table->string('cancelled_by', 12)->nullable();
            $table->dateTime('client_joined_at')->nullable();
            $table->dateTime('client_seen_at')->nullable();
            $table->dateTime('expert_joined_at')->nullable();
            $table->dateTime('expert_seen_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->index(['consultant_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });

        Schema::create('consult_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consult_booking_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_expert');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('consult_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consult_booking_id')->constrained()->restrictOnDelete();
            $table->boolean('from_expert');
            $table->string('reason', 20);
            $table->string('detail', 1000)->nullable();
            // open, refunded or declined
            $table->string('status', 10)->default('open');
            $table->boolean('warned')->default(false);
            $table->string('answer', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        foreach (['consult_disputes', 'consult_messages', 'consult_bookings', 'consultant_days_off', 'consultant_times', 'consultant_credentials', 'consultants', 'consult_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
