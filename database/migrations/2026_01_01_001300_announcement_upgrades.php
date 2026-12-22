<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements: importance, pinning, scheduled posting (publish_at; notified_at once people were told), edits,
 * and who has read each one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $t) {
            $t->string('priority', 10)->default('normal')->after('body'); // normal | important
            $t->timestamp('pinned_at')->nullable()->after('priority');
            $t->timestamp('publish_at')->nullable()->after('pinned_at')->index();
            $t->timestamp('notified_at')->nullable()->after('publish_at');
            $t->timestamp('edited_at')->nullable()->after('notified_at');
        });
        DB::table('announcements')->update(['publish_at' => DB::raw('created_at'), 'notified_at' => DB::raw('created_at')]);

        Schema::create('announcement_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('read_at');
            $t->unique(['announcement_id', 'user_id']);
            $t->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::table('announcements', function (Blueprint $t) {
            $t->dropIndex(['publish_at']);
            $t->dropColumn(['priority', 'pinned_at', 'publish_at', 'notified_at', 'edited_at']);
        });
    }
};
