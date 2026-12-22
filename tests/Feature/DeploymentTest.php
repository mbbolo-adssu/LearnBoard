<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Setting;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A new live server: the production seeder adds settings and structure only, and the first super admin comes from the console. */
class DeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seeder_adds_no_accounts_and_can_run_twice(): void
    {
        $this->seed(ProductionSeeder::class);
        $this->seed(ProductionSeeder::class);
        $this->assertSame(0, User::count());
        $this->assertSame(2, Department::count());
        $this->assertSame(2, Term::count());
        $this->assertSame(1, Term::where('is_current', true)->count());
        $this->assertSame('50', Setting::get('grading.base_percent'));
        $this->assertSame('0', Setting::get('auth.allow_registration'));
    }

    public function test_seeder_keeps_settings_an_admin_already_changed(): void
    {
        Setting::put('school.name', 'Changed by the admin');
        $this->seed(ProductionSeeder::class);
        $this->assertSame('Changed by the admin', Setting::get('school.name'));
    }

    public function test_first_super_admin_is_created_from_the_console(): void
    {
        $this->artisan('learnboard:admin', ['email' => 'Head.IT@Example.edu', '--name' => 'Head of IT', '--generate' => true])
            ->expectsOutputToContain('Created super admin head.it@example.edu')->assertSuccessful();
        $user = User::where('email', 'head.it@example.edu')->first();
        $this->assertSame('super_admin', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->artisan('learnboard:admin', ['email' => 'not-an-email', '--generate' => true])->assertFailed();
    }

    public function test_the_password_can_be_reset_from_the_console(): void
    {
        $this->artisan('learnboard:admin', ['email' => 'it@example.edu', '--name' => 'IT', '--generate' => true])->assertSuccessful();
        $old = User::where('email', 'it@example.edu')->value('password');
        $this->artisan('learnboard:admin', ['email' => 'it@example.edu', '--generate' => true])->expectsOutputToContain('Updated super admin')->assertSuccessful();
        $this->assertNotSame($old, User::where('email', 'it@example.edu')->value('password'));
        $this->assertSame(1, User::count());
    }
    public function test_the_cron_url_needs_the_secret(): void
    {
        $this->get('/internal/cron')->assertNotFound(); // no secret configured: hidden
        config(['learnboard.cron_secret' => 'test-secret-123']);
        $this->get('/internal/cron')->assertNotFound();
        $this->get('/internal/cron', ['Authorization' => 'Bearer wrong'])->assertNotFound();
        $this->get('/internal/cron', ['Authorization' => 'Bearer test-secret-123'])->assertOk()->assertJsonPath('ok', true)
            ->assertJsonStructure(['ran' => ['announcements:publish', 'automations:run', 'reminders:send']]);
    }
}
