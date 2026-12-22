<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When work was written on a phone while offline, before it could be sent. Shown to the teacher; lateness still follows arrival time. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $t) {
            $t->timestamp('offline_saved_at')->nullable()->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('submissions', fn (Blueprint $t) => $t->dropColumn('offline_saved_at'));
    }
};
