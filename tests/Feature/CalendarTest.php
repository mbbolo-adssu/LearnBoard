<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\Submission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Calendar page: month and agenda views, each person's own status, the private feed link. */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_view_shows_statuses_for_students_and_grading_for_teachers(): void
    {
        $this->seed(DatabaseSeeder::class);
        $course = Course::where('code', 'CS101')->firstOrFail();
        $teacher = User::findOrFail($course->instructor_id);
        $ana = User::where('email', 'student@learnboard.test')->firstOrFail();
        $day = now()->startOfMonth()->addDays(2)->setTime(17, 0);
        $missing = Assignment::create(['course_id' => $course->id, 'title' => 'Calendar missing check', 'category' => 'assignment', 'points' => 10, 'published' => true, 'due_at' => now()->subMinute()->isSameMonth(now()) ? now()->subMinute() : $day]);
        $done = Assignment::create(['course_id' => $course->id, 'title' => 'Calendar done check', 'category' => 'assignment', 'points' => 10, 'published' => true, 'due_at' => $day]);
        Submission::create(['assignment_id' => $done->id, 'user_id' => $ana->id, 'body' => 'x', 'submitted_at' => now()]);
        Quiz::create(['course_id' => $course->id, 'title' => 'Calendar term exam', 'category' => 'exam', 'published' => true, 'due_at' => $day]);

        $this->actingAs($ana)->get(route('calendar'))->assertOk()
            ->assertSee('Calendar missing check')->assertSee('Calendar done check')->assertSee('Calendar term exam')
            ->assertSee('t-exam', false)->assertSee('s-missing', false)->assertSee('s-done', false)->assertSee('missing</span>', false);
        $this->actingAs($teacher)->get(route('calendar'))->assertOk()->assertSee('1 to grade');

        // Agenda view, a chosen day, and odd query values fall back safely
        $this->get(route('calendar', ['view' => 'agenda']))->assertOk()->assertSee('Calendar term exam')->assertSee('aria-current="page"', false);
        $this->get(route('calendar', ['month' => $day->format('Y-m'), 'day' => $day->toDateString()]))->assertOk()->assertSee('data-day="'.$day->toDateString().'"', false);
        $this->get(route('calendar', ['month' => '2026-13', 'day' => 'nope']))->assertOk()->assertSee(now()->format('F'));
        $this->get(route('calendar', ['month' => '<script>']))->assertOk();
    }

    public function test_feed_link_can_be_reset(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ana = User::where('email', 'student@learnboard.test')->firstOrFail();
        $this->actingAs($ana)->get(route('calendar'))->assertOk();
        $old = $ana->fresh()->calendar_token;
        $this->get(route('calendar.ics', $old))->assertOk()->assertSee('BEGIN:VCALENDAR');

        $this->post(route('calendar.feed.reset'))->assertRedirect()->assertSessionHas('status');
        $new = $ana->fresh()->calendar_token;
        $this->assertNotSame($old, $new);
        $this->get(route('calendar.ics', $old))->assertNotFound();
        $this->get(route('calendar.ics', $new))->assertOk();
    }
}
