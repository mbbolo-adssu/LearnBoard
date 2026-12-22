<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The OBE syllabus feature was removed: drop the course syllabus, program outcomes (PEO/PO) and institution (VMGO) settings. Term grading stays. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('courses', 'syllabus')) {
            Schema::table('courses', fn (Blueprint $t) => $t->dropColumn('syllabus'));
        }
        if (Schema::hasColumn('programs', 'outcomes')) {
            Schema::table('programs', fn (Blueprint $t) => $t->dropColumn('outcomes'));
        }
        DB::table('settings')->where('key', 'like', 'institution.%')->delete();
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $t) => $t->json('syllabus')->nullable()->after('settings'));
        Schema::table('programs', fn (Blueprint $t) => $t->json('outcomes')->nullable()->after('name'));
    }
};
