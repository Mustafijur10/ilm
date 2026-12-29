<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Amounts are whole numbers in the smallest unit. Nothing here is ever deleted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20)->index();
            // The thing that was bought, for example a matching order.
            $table->unsignedBigInteger('item_id');
            $table->string('title_en', 160);
            $table->string('title_bn', 160);
            $table->string('details_en', 200)->nullable();
            $table->string('details_bn', 200)->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('price_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 12)->index();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'item_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // The name of this payment at the gateway.
            $table->uuid('key')->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('method', 10)->index();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->char('currency', 3);
            $table->string('status', 10)->index();
            $table->string('gateway_session', 120)->nullable()->index();
            $table->string('gateway_transaction', 120)->nullable();
            $table->string('failure', 30)->nullable();
            // Bank transfers: what the payer typed and uploaded.
            $table->string('bank_reference', 60)->nullable();
            $table->string('slip_path')->nullable();
            $table->string('slip_mime', 60)->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();
            // One gateway transaction can never pay for two orders.
            $table->unique(['method', 'gateway_transaction']);
        });

        // Append-only: everything a gateway told us.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason', 30);
            $table->string('note', 500)->nullable();
            // What staff write to the payer when they decline.
            $table->string('answer', 500)->nullable();
            $table->string('status', 10)->index();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('gateway_reference', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        // One journal is one event; its entries always add up to zero.
        Schema::create('ledger_journals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index();
            // Makes booking the same event twice impossible.
            $table->string('source', 60)->unique();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('ledger_journals')->restrictOnDelete();
            $table->string('account', 40);
            // Whose money it is, for example the teacher's share.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->char('currency', 3);
            // Debits are positive, credits are negative.
            $table->bigInteger('amount_minor');
            $table->index(['account', 'currency']);
            $table->index(['user_id', 'account']);
        });

        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->string('reason', 20);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->string('method', 10);
            $table->date('day');
            $table->unsignedInteger('payments');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedInteger('mismatches');
            $table->json('to_check')->nullable();
            $table->timestamps();
            $table->unique(['method', 'day']);
        });

        Schema::create('matching_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'matching_orders', 'settlements', 'credits', 'ledger_entries', 'ledger_journals', 'refunds', 'payment_events',
            'payments', 'orders', 'coupons',
        ] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
