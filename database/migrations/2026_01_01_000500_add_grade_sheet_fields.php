<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fields from the registrar's grade sheet (class list import and grade sheet export). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('last_name', 80)->nullable()->after('name');
            $table->string('first_name', 120)->nullable()->after('last_name');
            $table->string('middle_initial', 10)->nullable()->after('first_name');
            $table->string('sex', 10)->nullable()->after('middle_initial'); // male, female
            $table->string('year_section', 40)->nullable()->after('student_number'); // e.g. "BSIT - 1A"
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['last_name', 'first_name', 'middle_initial', 'sex', 'year_section']));
    }
};
