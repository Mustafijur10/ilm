<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The online academy had a price in dollars, pounds and dirhams. Now everybody pays in taka. */
return new class extends Migration
{
    private const int TAKA_FOR_A_DOLLAR = 120;

    public function up(): void
    {
        Schema::table('academy_plans', function (Blueprint $table) {
            $table->unsignedBigInteger('price_minor')->default(0)->after('minutes');
        });

        foreach (DB::table('academy_plans')->get(['id', 'prices']) as $plan) {
            DB::table('academy_plans')->where('id', $plan->id)
                ->update(['price_minor' => json_decode($plan->prices, true)['USD'] * self::TAKA_FOR_A_DOLLAR]);
        }

        DB::table('packages')->where('currency', 'USD')
            ->update(['price_minor' => DB::raw('price_minor * '.self::TAKA_FOR_A_DOLLAR), 'currency' => 'BDT']);
        Schema::table('academy_plans', fn (Blueprint $table) => $table->dropColumn('prices'));
        Schema::table('academy_periods', fn (Blueprint $table) => $table->dropColumn('rate'));
    }

    public function down(): void
    {
        Schema::table('academy_periods', fn (Blueprint $table) => $table->unsignedInteger('rate')->default(100));
        Schema::table('academy_plans', fn (Blueprint $table) => $table->json('prices')->nullable()->after('minutes'));

        foreach (DB::table('academy_plans')->get(['id', 'price_minor']) as $plan) {
            DB::table('academy_plans')->where('id', $plan->id)
                ->update(['prices' => json_encode(['USD' => intdiv($plan->price_minor, self::TAKA_FOR_A_DOLLAR)])]);
        }

        DB::table('packages')->where('group', 'academy')
            ->update(['price_minor' => DB::raw('price_minor div '.self::TAKA_FOR_A_DOLLAR), 'currency' => 'USD']);
        Schema::table('academy_plans', fn (Blueprint $table) => $table->dropColumn('price_minor'));
    }
};
