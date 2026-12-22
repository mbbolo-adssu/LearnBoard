<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A super admin chooses, per role, who must use two-step verification. */
class TwoStepPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['learnboard.require_staff_2fa' => false]);
        $this->super = User::where('role', 'super_admin')->firstOrFail();
        $this->super->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
    }

    private function save(array $roles)
    {
        return $this->actingAs($this->super)->put(route('admin.settings.update'), [
            'school_name' => 'Agusan del Sur State University', 'passing_percent' => 75, 'base_percent' => 50,
            'scale' => "1.00:97\n5.00:0", 'ai_model' => 'claude-opus-5-5', 'ai_daily' => 50, 'ai_budget' => 0,
            'dpo_name' => 'Data Protection Officer', 'ret_ai' => 180, 'ret_notifications' => 180, 'ret_audit' => 5, 'ret_inactive' => 0, 'response_days' => 15,
            'tfa_roles' => $roles,
        ]);
    }

    public function test_the_super_admin_turns_the_requirement_on_and_off_per_role(): void
    {
        $instructor = User::where('role', 'instructor')->where('status', 'active')->firstOrFail();

        $this->actingAs($this->super)->get(route('admin.settings'))->assertOk()
            ->assertSee('Two-step verification')->assertSee('Require it for')->assertSee('have it on');

        // On for instructors: an instructor without it must set it up first
        $this->save(['instructor'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['instructor'], User::twoFactorRoles());
        $this->actingAs($instructor)->get('/dashboard')->assertRedirect('/two-factor/setup');
        $this->assertDatabaseHas('audit_logs', ['action' => 'security.2fa_policy_changed']);

        // Off again: the instructor goes straight in
        $this->save([])->assertSessionHasNoErrors();
        $this->assertSame([], User::twoFactorRoles());
        $this->actingAs($instructor)->get('/dashboard')->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'security.2fa_policy_changed')->count());

        // Saving without a change adds no audit entry
        $this->save([]);
        $this->assertSame(2, AuditLog::where('action', 'security.2fa_policy_changed')->count());
    }

    public function test_it_can_be_required_for_students_too(): void
    {
        $student = User::where('role', 'student')->where('status', 'active')->firstOrFail();
        $this->save(['super_admin', 'admin', 'instructor', 'student']);

        $this->actingAs($student)->get('/dashboard')->assertRedirect('/two-factor/setup');
        $this->assertTrue($student->requiresTwoFactor());
    }

    public function test_only_a_super_admin_can_change_it(): void
    {
        $registrar = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($registrar)->put(route('admin.settings.update'), ['tfa_roles' => []])->assertForbidden();
    }

    public function test_without_a_saved_choice_the_server_default_applies(): void
    {
        config(['learnboard.require_staff_2fa' => true]);
        $this->assertSame(['super_admin', 'admin', 'instructor'], User::twoFactorRoles());
    }
}
