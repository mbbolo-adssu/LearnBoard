<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When students see the correct answers, and shuffled choices per student. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $t) {
            $t->string('feedback', 20)->default('after_submit')->after('shuffle_questions'); // after_submit, instant, after_close
            $t->boolean('shuffle_options')->default(false)->after('feedback');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', fn (Blueprint $t) => $t->dropColumn(['feedback', 'shuffle_options']));
    }
};
