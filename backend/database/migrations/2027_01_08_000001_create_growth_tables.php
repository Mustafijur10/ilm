<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 6);
            $table->string('name', 120);
            $table->string('channel', 12);
            $table->string('code', 40)->unique();
            $table->string('note', 200)->nullable();
            $table->string('path', 120)->default('/');
            $table->boolean('is_draft')->default(true);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // Only for campaigns by SMS.
            $table->string('role', 20)->nullable();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text_en', 300)->nullable();
            $table->string('text_bn', 300)->nullable();
            $table->dateTime('sends_at')->nullable()->index();
            $table->dateTime('sent_at')->nullable();
            $table->unsignedInteger('recipients')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Null means that nobody knows how this person found ILM.
            $table->string('channel', 12)->nullable()->index();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('referral_code', 12)->nullable()->unique();
            $table->boolean('offers_by_sms')->default(true);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('reward_minor')->nullable();
            // True for credit, false for money with the next payout.
            $table->boolean('as_credit')->default(false);
            $table->dateTime('rewarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('day')->index();
            $table->string('category', 20);
            $table->string('channel', 12)->nullable();
            $table->string('note', 200);
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::table('ledger_journals', function (Blueprint $table) {
            $table->index(['created_at', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_journals', fn (Blueprint $table) => $table->dropIndex(['created_at', 'kind']));
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('referrals');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropColumn(['channel', 'referral_code', 'offers_by_sms']);
        });
        Schema::dropIfExists('campaigns');
    }
};
