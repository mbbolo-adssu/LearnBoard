<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Several files (PDF, slides, documents, media…) on each lesson, assignment and quiz. Existing single files move in. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->morphs('attachable');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('path');
            $t->string('mime', 150)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        $now = now();
        foreach (DB::table('lessons')->whereNotNull('file_path')->get() as $l) {
            DB::table('attachments')->insert(['attachable_type' => 'lesson', 'attachable_id' => $l->id, 'name' => $l->file_name ?: basename($l->file_path), 'path' => $l->file_path, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (DB::table('assignments')->whereNotNull('attachment_path')->get() as $a) {
            DB::table('attachments')->insert(['attachable_type' => 'assignment', 'attachable_id' => $a->id, 'name' => $a->attachment_name ?: basename($a->attachment_path), 'path' => $a->attachment_path, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('lessons')->update(['file_path' => null, 'file_name' => null]);
        DB::table('assignments')->update(['attachment_path' => null, 'attachment_name' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
