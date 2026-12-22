<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A mark entered instead of a grade: INC (incomplete) or IP (in progress). Dropped comes from the enrollment status. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $t) {
            $t->string('grade_mark', 4)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropColumn('grade_mark'));
    }
};
