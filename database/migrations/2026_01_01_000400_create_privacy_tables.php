<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data Privacy Act of 2012 (RA 10173): consent, data subject requests, breach register. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_minor')->default(false)->after('status');
            $table->string('privacy_ack_version', 20)->nullable()->after('notification_prefs');
            $table->timestamp('privacy_ack_at')->nullable()->after('privacy_ack_version');
            $table->timestamp('anonymized_at')->nullable()->after('privacy_ack_at');
        });

        // Append-only history: a newer row replaces an older one, nothing is overwritten.
        Schema::create('consent_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 40)->index(); // privacy_notice, ai
            $table->string('version', 20)->nullable();
            $table->boolean('granted');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 20)->unique();
            $table->string('type', 20); // access, correction, erasure, blocking, objection, portability, complaint
            $table->text('details');
            $table->string('status', 20)->default('open'); // open, in_progress, completed, denied
            $table->text('response')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('breach_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->timestamp('discovered_at');
            $table->timestamp('occurred_at')->nullable();
            $table->text('data_involved')->nullable();
            $table->boolean('involves_sensitive')->default(false);
            $table->unsignedInteger('affected_count')->default(0);
            $table->text('cause')->nullable();
            $table->text('measures')->nullable();
            $table->timestamp('npc_notified_at')->nullable();
            $table->timestamp('subjects_notified_at')->nullable();
            $table->string('status', 20)->default('open'); // open, contained, closed
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('breach_incidents');
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('consent_records');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_minor', 'privacy_ack_version', 'privacy_ack_at', 'anonymized_at']));
    }
};
