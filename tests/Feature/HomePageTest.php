<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Public landing page and the signed-in Home: greeting banner, week strip, "right now" callouts. */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_landing_page_shows_only_aggregate_counts(): void
    {
        $res = $this->get('/')->assertOk()->assertSee('Plan. Track.', false)->assertSee('data-count', false);
        foreach (User::where('role', 'student')->get() as $s) {
            $res->assertDontSee($s->email)->assertDontSee($s->name);
        }
    }

    public function test_signed_in_visitors_go_straight_to_home(): void
    {
        $this->actingAs(User::where('role', 'student')->firstOrFail())->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_open_check_in_shows_on_home_for_student_and_teacher(): void
    {
        $course = Course::whereNotNull('instructor_id')->whereHas('enrollments', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $teacher = User::findOrFail($course->instructor_id);
        $student = $course->students()->firstOrFail();

        $this->actingAs($student)->get(route('dashboard'))->assertOk()->assertSee('home-hero', false)->assertSee('home-week', false)->assertDontSee('Attendance check-in is open');

        $this->actingAs($teacher)->post(route('attendance.store', $course), ['held_on' => today()->toDateString(), 'mode' => 'qr', 'minutes' => 15, 'late_after' => 10, 'title' => 'Lecture 9'])->assertRedirect();

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk()->assertSee('Show QR code')->assertSee('Lecture 9');
        $this->actingAs($student)->get(route('dashboard'))->assertOk()->assertSee('Attendance check-in is open')->assertSee('Lecture 9');

        // Once checked in, the callout goes away.
        $this->actingAs($student)->post(route('attendance.code', $course), ['code' => \App\Models\AttendanceSession::latest('id')->first()->credentials()[1]]);
        $this->actingAs($student)->get(route('dashboard'))->assertDontSee('Attendance check-in is open');
    }

    public function test_every_role_gets_the_new_home(): void
    {
        foreach (['super_admin', 'admin', 'instructor', 'student', 'parent'] as $role) {
            $u = User::where('role', $role)->first();
            if ($u) {
                $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee('home-hero', false);
            }
        }
    }

    public function test_home_page_presents_the_offline_mobile_app(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="app"', false)->assertSee('href="#app"', false)
            ->assertSee('Keeps working when the signal')->assertSee('Works offline')
            ->assertSee('data-lp-install', false)->assertSee('Add to Home Screen', false)
            ->assertSee('rel="manifest"', false);
    }
}
