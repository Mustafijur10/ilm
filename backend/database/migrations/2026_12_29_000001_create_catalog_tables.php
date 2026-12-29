<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // City > area > sub-area, in one table.
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('slug', 80)->unique();
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->boolean('is_live')->default(false);
            $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('area_id')->references('id')->on('areas')->restrictOnDelete();
        });

        // Category > subcategory > skill, in one table.
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('slug', 80)->unique();
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->string('credentials_en', 160)->nullable();
            $table->string('credentials_bn', 160)->nullable();
            $table->string('mode', 10)->default('both');
            $table->string('status', 10)->default('off')->index();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        foreach (['class_levels', 'curricula'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name_en', 80);
                $table->string('name_bn', 80);
                $table->unsignedInteger('sort')->default(0);
            });
        }

        Schema::create('settings', function (Blueprint $table) {
            $table->string('group', 30)->primary();
            $table->json('values');
            $table->timestamps();
        });

        // A slab starts where the one before it ends, so gaps are impossible.
        Schema::create('fee_slabs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('up_to_minor')->nullable();
            $table->unsignedTinyInteger('rate_percent');
            $table->unsignedBigInteger('cap_minor')->nullable();
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('group', 20)->index();
            $table->string('name_en', 80);
            $table->string('name_bn', 80);
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('classes_per_month')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['area_id']));

        foreach (['packages', 'fee_slabs', 'settings', 'curricula', 'class_levels', 'categories', 'areas'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
