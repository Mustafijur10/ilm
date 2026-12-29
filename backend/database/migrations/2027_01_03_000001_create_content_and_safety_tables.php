<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('kind', 10);
            // Titles, texts and sections in both languages. Visitors only ever see "live".
            $table->json('live')->nullable();
            $table->json('draft')->nullable();
            $table->boolean('in_footer')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Questions, team members and milestones, which several pages may show.
        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('group', 20)->nullable();
            $table->json('content');
            $table->string('image', 60)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->index(['kind', 'sort']);
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('placement', 10)->index();
            $table->string('audience', 10)->default('everyone');
            $table->boolean('is_live')->default(false);
            $table->json('content');
            $table->string('primary_link', 200)->nullable();
            $table->string('secondary_link', 200)->nullable();
            $table->string('primary_style', 10)->default('accent');
            $table->string('form', 10)->nullable();
            $table->string('overlay', 7)->default('#061816');
            $table->string('image', 60)->nullable();
            $table->string('image_mobile', 60)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->string('role', 12);
            $table->string('topic', 12);
            $table->text('message');
            $table->string('locale', 2);
            $table->string('note', 1000)->nullable();
            $table->timestamp('answered_at')->nullable()->index();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name', 120);
            $table->string('reporter_phone', 20);
            $table->foreignId('about_user_id')->nullable()->constrained('users')->nullOnDelete();
            // What a visitor wrote, when we cannot point to an account.
            $table->string('about_text', 160)->nullable();
            $table->foreignId('placement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('severity', 6)->index();
            $table->text('details');
            // The contact of the other person was stopped until we decide.
            $table->boolean('paused_contact')->default(false);
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 12)->nullable();
            $table->string('answer', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('report_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('report_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->string('path', 100);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 1000);
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable()->index();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // A serious safety report is open: nobody gets this person's number meanwhile.
            $table->timestamp('contact_paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('contact_paused_at'));

        foreach (['suspensions', 'report_files', 'report_events', 'reports', 'contact_messages', 'banners', 'content_items', 'pages'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
