<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Boards get a kind:
 *  - course: the course planner. The semester week by week, built from the course's own lessons, activities,
 *    quizzes, online classes and attendance, plus the instructor's to-dos (stored as this board's items).
 *  - team:   a group project board, optionally linked to an activity, with named members.
 *  - general: any other board (personal, cohort, templates).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $t) {
            $t->string('kind', 10)->default('general')->after('id')->index();
            $t->foreignId('assignment_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
        });
        Schema::create('board_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('board_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10)->default('member'); // leader | member
            $t->timestamps();
            $t->unique(['board_id', 'user_id']);
        });

        // Existing data: each course's first board is its planner; its other boards are team boards
        $firsts = DB::table('boards')->whereNotNull('course_id')->where('is_template', false)->whereNull('deleted_at')
            ->groupBy('course_id')->selectRaw('min(id) as id')->pluck('id');
        DB::table('boards')->whereIn('id', $firsts)->update(['kind' => 'course']);
        DB::table('boards')->whereNotNull('course_id')->where('is_template', false)->whereNotIn('id', $firsts)->update(['kind' => 'team']);
        // Team owners become team leaders
        $now = now();
        foreach (DB::table('boards')->where('kind', 'team')->get(['id', 'owner_id']) as $b) {
            DB::table('board_members')->insertOrIgnore(['board_id' => $b->id, 'user_id' => $b->owner_id, 'role' => 'leader', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('board_members');
        Schema::table('boards', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignment_id');
            $t->dropColumn('kind');
        });
    }
};
