<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/** Continue with Google: Google is faked; no request leaves the machine. */
class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret', 'services.google.allowed_domain' => 'adssu.edu.ph']);
    }

    private function google(string $sub, string $email, bool $verified = true, string $name = 'Lea Santos'): void
    {
        $user = (new GoogleUser)->setRaw(['sub' => $sub, 'email' => $email, 'email_verified' => $verified, 'given_name' => 'Lea', 'family_name' => 'Santos'])
            ->map(['id' => $sub, 'name' => $name, 'email' => $email]);
        $provider = Mockery::mock();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($user);
        $factory = Mockery::mock(\Laravel\Socialite\Contracts\Factory::class);
        $factory->shouldReceive('driver')->with('google')->andReturn($provider);
        Socialite::swap($factory);
    }

    public function test_button_shows_only_when_configured(): void
    {
        $this->get(route('login'))->assertSee('Continue with Google');
        $this->get(route('register'))->assertSee('Sign up with Google');
        config(['services.google.client_id' => null]);
        $this->get(route('login'))->assertDontSee('Continue with Google');
        $this->get(route('auth.google'))->assertNotFound();
    }

    public function test_existing_account_signs_in_and_gets_linked(): void
    {
        $ana = User::where('email', 'student@learnboard.test')->firstOrFail();
        $this->google('g-111', 'Student@learnboard.test');
        $this->get(route('auth.google.callback', ['code' => 'x', 'state' => 'y']))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($ana);
        $this->assertSame('g-111', $ana->fresh()->google_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $ana->id]);
    }

    public function test_new_school_account_becomes_a_student_and_others_are_refused(): void
    {
        $this->google('g-222', 'lsantos@adssu.edu.ph');
        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));
        $lea = User::where('email', 'lsantos@adssu.edu.ph')->firstOrFail();
        $this->assertSame(['student', 'active', 'Lea', 'Santos'], [$lea->role, $lea->status, $lea->first_name, $lea->last_name]);
        $this->assertNotNull($lea->email_verified_at);
        $this->assertNull($lea->privacy_ack_at); // they still read and accept the privacy notice
        $this->get(route('dashboard'))->assertRedirect(route('privacy.acknowledge'));
        auth()->logout();

        // Outside the school domain: no new account
        $this->google('g-333', 'someone@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'someone@gmail.com']);

        // Sign-up turned off: no new account even on the school domain
        Setting::put('auth.allow_registration', '0');
        $this->google('g-444', 'other@adssu.edu.ph');
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('users', ['email' => 'other@adssu.edu.ph']);
    }

    public function test_refusals(): void
    {
        // Unverified Google email
        $this->google('g-555', 'student@learnboard.test', false);
        $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // Account already linked to another Google account
        $ana = User::where('email', 'student@learnboard.test')->firstOrFail();
        $ana->forceFill(['google_id' => 'g-original'])->save();
        $this->google('g-intruder', 'student@learnboard.test');
        $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // Inactive account
        $ana->forceFill(['status' => 'suspended'])->save();
        $this->google('g-original', 'student@learnboard.test');
        $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // Cancelled on Google's page
        $this->get(route('auth.google.callback', ['error' => 'access_denied']))->assertRedirect(route('login'))->assertSessionHasErrors('email');
    }

    public function test_two_factor_users_still_enter_their_code(): void
    {
        $ana = User::where('email', 'student@learnboard.test')->firstOrFail();
        $ana->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $this->google('g-777', 'student@learnboard.test');
        $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.challenge'));
    }
}
