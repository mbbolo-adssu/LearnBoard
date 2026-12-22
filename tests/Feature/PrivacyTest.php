<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\AuditLog;
use App\Models\BreachIncident;
use App\Models\Enrollment;
use App\Models\PrivacyRequest;
use App\Models\Setting;
use App\Models\User;
use App\Support\Privacy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Data Privacy Act of 2012 (RA 10173) features. */
class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_public_notice_lists_rights_and_dpo(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Republic Act No. 10173')->assertSee('dpo@learnboard.test')->assertSee('privacy.gov.ph')->assertSee('To data portability');
    }

    public function test_new_notice_version_requires_acknowledgement(): void
    {
        $student = $this->user('ben.garcia@learnboard.test');
        Setting::put('privacy.notice_version', '2026-12-01');
        $this->actingAs($student)->get('/dashboard')->assertRedirect('/privacy/acknowledge');
        $this->get('/privacy/acknowledge')->assertOk()->assertSee('Our privacy notice has changed');
        $this->post('/privacy/acknowledge', [])->assertSessionHasErrors('acknowledge');
        $this->post('/privacy/acknowledge', ['acknowledge' => '1', 'ai_consent' => '1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->assertSame('2026-12-01', $student->fresh()->privacy_ack_version);
        $this->assertTrue(Privacy::hasConsent($student, 'ai'));
    }

    public function test_adult_can_give_and_withdraw_ai_consent_but_not_for_others(): void
    {
        $ben = $this->user('ben.garcia@learnboard.test');
        $this->actingAs($ben)->post('/privacy/consent', ['user_id' => $ben->id, 'purpose' => 'ai', 'granted' => 1]);
        $this->assertTrue(Privacy::hasConsent($ben, 'ai'));
        $this->post('/privacy/consent', ['user_id' => $ben->id, 'purpose' => 'ai', 'granted' => 0]);
        $this->assertFalse(Privacy::hasConsent($ben, 'ai'));
        $this->assertSame(3, \App\Models\ConsentRecord::where('user_id', $ben->id)->count()); // history is kept
        $carla = $this->user('carla.mendoza@learnboard.test');
        $this->post('/privacy/consent', ['user_id' => $carla->id, 'purpose' => 'ai', 'granted' => 1])->assertForbidden();
        // A minor's own "yes" does not count: only a linked guardian's
        $ana = $this->user('student@learnboard.test');
        Privacy::record($ana, 'ai', true, $ana);
        $this->assertFalse(Privacy::hasConsent($ana, 'ai'));
    }

    public function test_parent_sees_child_consent_in_privacy_center(): void
    {
        $this->actingAs($this->user('parent@learnboard.test'))->get('/privacy/center')->assertOk()->assertSee('Ana Cruz (under 18)')->assertSee('Give consent');
        $this->actingAs($this->user('student@learnboard.test'))->get('/privacy/center')->assertOk()->assertSee('Your guardian decides');
    }

    public function test_data_subject_request_flow_and_export(): void
    {
        $ben = $this->user('ben.garcia@learnboard.test');
        $this->actingAs($ben)->post('/privacy/requests', ['type' => 'access', 'details' => 'Please send me everything.'])->assertSessionHas('status');
        $pr = PrivacyRequest::where('user_id', $ben->id)->where('type', 'access')->firstOrFail();
        $this->assertStringStartsWith('DPR-', $pr->reference);
        $this->assertTrue($pr->due_at->isFuture());

        $export = $this->get('/privacy/export')->assertOk()->json();
        $this->assertArrayHasKey('consents', $export);
        $this->assertArrayHasKey('privacy_requests', $export);
        $this->assertSame('ben.garcia@learnboard.test', $export['profile']['email']);

        $this->actingAs($ben)->get('/admin/privacy')->assertForbidden();
        $admin = $this->user('registrar@learnboard.test');
        $this->actingAs($admin)->get('/admin/privacy')->assertOk()->assertSee($pr->reference);
        $this->get("/admin/privacy/requests/{$pr->id}")->assertOk();
        $this->put("/admin/privacy/requests/{$pr->id}", ['status' => 'completed', 'response' => 'Download it from your Privacy center.'])->assertSessionHasNoErrors();
        $this->assertNotNull($pr->fresh()->resolved_at);
        $this->assertSame(1, $ben->notifications()->count());
    }

    public function test_erasure_anonymizes_but_keeps_academic_records(): void
    {
        $ben = $this->user('ben.garcia@learnboard.test');
        $enrollments = Enrollment::where('user_id', $ben->id)->count();
        $this->assertGreaterThan(0, $enrollments);
        AiRequest::create(['user_id' => $ben->id, 'feature' => 'tutor', 'prompt' => 'secret question', 'status' => 'ok']);
        $pr = PrivacyRequest::create(['user_id' => $ben->id, 'type' => 'erasure', 'details' => 'Delete me', 'due_at' => now()->addDays(10)]);

        $this->actingAs($this->user('registrar@learnboard.test'))->put("/admin/privacy/requests/{$pr->id}", ['status' => 'completed', 'response' => 'Done', 'action' => 'anonymize'])->assertSessionHasNoErrors();

        $gone = User::withTrashed()->find($ben->id);
        $this->assertNotNull($gone->anonymized_at);
        $this->assertTrue($gone->trashed());
        $this->assertSame('Former user #'.$ben->id, $gone->name);
        $this->assertNull($gone->student_number);
        $this->assertDatabaseMissing('users', ['email' => 'ben.garcia@learnboard.test']);
        $this->assertSame('[erased]', AiRequest::where('user_id', $ben->id)->value('prompt'));
        $this->assertSame($enrollments, Enrollment::where('user_id', $ben->id)->count());
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/login', ['email' => 'ben.garcia@learnboard.test', 'password' => DatabaseSeeder::PASSWORD])->assertSessionHasErrors();
    }

    public function test_breach_register_tracks_72_hour_deadline_and_notifies(): void
    {
        $admin = $this->user('registrar@learnboard.test');
        $this->actingAs($admin)->post('/admin/privacy/incidents', [
            'title' => 'Lost laptop', 'description' => 'Unencrypted export on a lost laptop', 'discovered_at' => now()->subHours(80)->format('Y-m-d\TH:i'),
            'affected_count' => 2, 'involves_sensitive' => '1',
        ])->assertRedirect();
        $incident = BreachIncident::firstOrFail();
        $this->assertTrue($incident->notificationOverdue());
        $this->get("/admin/privacy/incidents/{$incident->id}")->assertOk()->assertSee('Overdue');
        $this->post("/admin/privacy/incidents/{$incident->id}/notify", ['emails' => "carla.mendoza@learnboard.test\ndiego.ramos@learnboard.test", 'message' => 'We are sorry.'])->assertSessionHas('status', 'Notified 2 person(s).');
        $this->put("/admin/privacy/incidents/{$incident->id}", ['title' => 'Lost laptop', 'description' => 'x', 'discovered_at' => $incident->discovered_at->format('Y-m-d\TH:i'), 'status' => 'contained', 'npc_notified_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertFalse($incident->fresh()->notificationOverdue());
        $this->get('/admin/privacy/ropa.csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_retention_prune_redacts_old_ai_logs(): void
    {
        $old = AiRequest::create(['user_id' => null, 'feature' => 'tutor', 'prompt' => 'old', 'response' => 'x', 'status' => 'ok']);
        $old->forceFill(['created_at' => now()->subDays(400)])->save();
        $new = AiRequest::create(['user_id' => null, 'feature' => 'tutor', 'prompt' => 'new', 'status' => 'ok']);
        $this->artisan('privacy:prune')->assertSuccessful();
        $this->assertSame('[redacted]', $old->fresh()->prompt);
        $this->assertSame('new', $new->fresh()->prompt);
    }

    public function test_staff_viewing_student_report_is_audited(): void
    {
        $ana = $this->user('student@learnboard.test');
        $this->actingAs($this->user('instructor@learnboard.test'))->get("/reports/student/{$ana->id}")->assertOk();
        $this->assertTrue(AuditLog::where('action', 'privacy.viewed_student_report')->where('subject_id', $ana->id)->exists());
    }
}
