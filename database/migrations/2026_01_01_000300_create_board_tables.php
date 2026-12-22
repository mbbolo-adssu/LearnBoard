<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('visibility', 20)->default('course'); // course, private, everyone
            $table->boolean('members_can_edit')->default(false);
            $table->boolean('is_template')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('board_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('type', 20); // status, person, date, number, text, link, rating, progress
            $table->json('settings')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('board_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('color', 7)->default('#4F46E5');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('board_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_group_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('board_item_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_column_id')->constrained()->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['board_item_id', 'board_column_id']);
        });

        Schema::create('board_item_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamps();
        });

        Schema::create('board_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('query');
            $table->timestamps();
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('trigger_type', 30); // item_created, status_changed, date_arrived, schedule
            $table->json('trigger_config')->nullable();
            $table->string('action_type', 30); // notify, set_status, move_to_group, assign_person, create_item
            $table->json('action_config')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10); // success, skipped, failed
            $table->string('message');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 40)->index();
            $table->string('model', 60)->nullable();
            $table->longText('prompt');
            $table->longText('response')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 5)->default(0);
            $table->string('status', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ai_requests', 'automation_logs', 'automations', 'saved_views', 'board_activities', 'board_item_updates', 'board_item_values', 'board_items', 'board_groups', 'board_columns', 'boards'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
