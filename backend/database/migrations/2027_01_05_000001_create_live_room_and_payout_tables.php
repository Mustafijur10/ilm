<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_attendance', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('hand_raised_at')->nullable();
        });

        // Kept like the other class messages, so ILM can look into a report.
        Schema::create('room_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            // Empty means the teacher.
            $table->foreignId('enrolment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('body', 500);
            $table->timestamps();
        });

        Schema::create('recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 80)->unique();
            $table->string('status', 10)->index();
            $table->string('path');
            $table->unsignedInteger('seconds')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('method', 10);
            $table->string('name', 100);
            $table->text('number');
            $table->string('bank_name', 100)->nullable();
            $table->string('branch', 100)->nullable();
            $table->string('routing', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('payout_batches', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 10)->index();
            $table->string('hold_reason', 300)->nullable();
            // Where the money goes, copied when staff approve it.
            $table->string('method', 10)->nullable();
            $table->string('name', 100)->nullable();
            $table->text('number')->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->string('branch', 100)->nullable();
            $table->string('routing', 20)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['payout_batch_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['payouts', 'payout_batches', 'payout_accounts', 'recordings', 'room_messages'] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('class_attendance', fn (Blueprint $table) => $table->dropColumn(['last_seen_at', 'hand_raised_at']));
    }
};
