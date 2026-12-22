<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OBE syllabus (per course), program outcomes (PEO/PO), and midterm/final grading periods. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', fn (Blueprint $t) => $t->json('syllabus')->nullable()->after('settings'));
        Schema::table('programs', fn (Blueprint $t) => $t->json('outcomes')->nullable()->after('name'));
        Schema::table('assignments', fn (Blueprint $t) => $t->string('term', 10)->nullable()->after('category')); // midterm, final
        Schema::table('quizzes', function (Blueprint $t) {
            $t->string('category', 20)->default('quiz')->after('description'); // quiz, exam
            $t->string('term', 10)->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn('syllabus'));
        Schema::table('programs', fn (Blueprint $t) => $t->dropColumn('outcomes'));
        Schema::table('assignments', fn (Blueprint $t) => $t->dropColumn('term'));
        Schema::table('quizzes', fn (Blueprint $t) => $t->dropColumn(['category', 'term']));
    }
};
