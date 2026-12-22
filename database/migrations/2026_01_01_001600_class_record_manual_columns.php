<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Columns a teacher adds straight in the class record: scores only, never shown to students
        Schema::table('assignments', function (Blueprint $table) {
            $table->boolean('record_only')->default(false)->after('published');
        });
        // A score typed by hand for an online quiz; it replaces the best attempt for that student
        Schema::create('quiz_manual_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 8, 2);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['quiz_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_manual_scores');
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn('record_only'));
    }
};
