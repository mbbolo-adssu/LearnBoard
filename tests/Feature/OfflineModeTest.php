<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Submission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Offline mode: installable app, saving a course to the device, and work done offline sent later. */
class OfflineModeTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->course = Course::where('code', 'CS101')->firstOrFail();
        $this->teacher = User::findOrFail($this->course->instructor_id);
        $this->student = User::where('email', 'student@learnboard.test')->firstOrFail();
    }

    public function test_app_files_are_in_place_and_pages_load_them(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('LearnBoard', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path($icon['src']));
        }
        $this->assertFileExists(public_path('offline.html'));
        $this->assertStringContainsString("importScripts('js/offline-db.js", file_get_contents(public_path('sw.js')));
        $this->assertStringNotContainsString('{{', file_get_contents(public_path('offline.html')));

        $this->actingAs($this->student)->get(route('dashboard'))->assertOk()
            ->assertSee('rel="manifest"', false)->assertSee('name="lb-sw"', false)->assertSee('js/offline.js', false)
            ->assertSee('name="lb-user" content="'.$this->student->id.'"', false);
        $this->get(route('courses.show', $this->course))->assertSee('data-save-offline="'.route('offline.course', $this->course).'"', false);
        $this->get(route('offline.index'))->assertOk()->assertSee('Offline and downloads')->assertSee('CS101')->assertSee('Waiting to send');
    }

    public function test_course_list_has_only_what_the_person_may_open(): void
    {
        $closed = $this->course->modules()->create(['title' => 'Later unit', 'position' => 9, 'available_from' => now()->addWeek()]);
        $hidden = $closed->lessons()->create(['title' => 'Not open yet', 'type' => 'text', 'position' => 1, 'body' => 'x']);
        $draft = Assignment::create(['course_id' => $this->course->id, 'title' => 'Draft task', 'category' => 'assignment', 'points' => 10, 'published' => false]);
        $open = Lesson::whereHas('module', fn ($q) => $q->where('course_id', $this->course->id)->whereNull('available_from'))->firstOrFail();

        $json = $this->actingAs($this->student)->getJson(route('offline.course', $this->course))->assertOk()
            ->assertJsonPath('course.code', 'CS101')->json();
        $urls = collect($json['items'])->pluck('url');
        $this->assertContains(route('courses.show', $this->course), $urls);
        $this->assertContains(route('lessons.show', [$this->course, $open]), $urls);
        $this->assertNotContains(route('lessons.show', [$this->course, $hidden]), $urls);
        $this->assertNotContains(route('assignments.show', [$this->course, $draft]), $urls);

        $teacherUrls = collect($this->actingAs($this->teacher)->getJson(route('offline.course', $this->course))->json('items'))->pluck('url');
        $this->assertContains(route('lessons.show', [$this->course, $hidden]), $teacherUrls);
        $this->assertContains(route('assignments.show', [$this->course, $draft]), $teacherUrls);

        $outsider = User::create(['name' => 'Outside Student', 'email' => 'outside'.uniqid().'@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();
        $this->actingAs($outsider)->getJson(route('offline.course', $this->course))->assertForbidden();
    }

    public function test_ping_says_who_is_signed_in(): void
    {
        $this->getJson(route('offline.ping'))->assertUnauthorized();
        $this->actingAs($this->student)->getJson(route('offline.ping'))->assertOk()
            ->assertJsonPath('user', (string) $this->student->id)->assertJsonStructure(['token'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_work_saved_offline_is_accepted_later_with_its_time(): void
    {
        $task = Assignment::create(['course_id' => $this->course->id, 'title' => 'Offline essay', 'category' => 'assignment', 'points' => 10, 'published' => true, 'allow_late' => true, 'due_at' => now()->addDays(2)]);
        $written = now()->subHours(3)->startOfMinute();

        $this->actingAs($this->student)->withHeaders(['X-LB-Offline' => '1', 'Accept' => 'application/json'])
            ->post(route('assignments.submit', [$this->course, $task]), ['body' => 'Written on the bus.', 'offline_saved_at' => $written->toIso8601String()])
            ->assertOk()->assertJson(['ok' => true]);
        $sub = Submission::where('assignment_id', $task->id)->where('user_id', $this->student->id)->firstOrFail();
        $this->assertSame('Written on the bus.', $sub->body);
        $this->assertTrue($sub->offline_saved_at->equalTo($written));
        $this->assertFalse($sub->is_late);

        // The message is not shown again on the next page
        $this->get(route('assignments.show', [$this->course, $task]))->assertOk()->assertDontSee('Submitted.</span>', false)->assertSee('Written offline');
        $this->actingAs($this->teacher)->get(route('assignments.show', [$this->course, $task, 'submission' => $sub->id]))->assertOk();

        // A time in the future is refused, with a reason the page can show
        $this->actingAs($this->student)->withHeaders(['X-LB-Offline' => '1', 'Accept' => 'application/json'])
            ->post(route('assignments.submit', [$this->course, $task]), ['body' => 'x', 'offline_saved_at' => now()->addDay()->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('offline_saved_at')->assertJsonPath('message', fn ($m) => str_contains($m, 'date on your phone'));

        // Sending normally later clears the offline time
        $this->flushHeaders()->post(route('assignments.submit', [$this->course, $task]), ['body' => 'Online now.'])->assertRedirect();
        $this->assertNull($sub->fresh()->offline_saved_at);
    }

    public function test_refused_offline_work_gets_a_reason(): void
    {
        $task = Assignment::create(['course_id' => $this->course->id, 'title' => 'Graded task', 'category' => 'assignment', 'points' => 10, 'published' => true, 'allow_late' => true, 'due_at' => now()->addDay()]);
        Submission::create(['assignment_id' => $task->id, 'user_id' => $this->student->id, 'body' => 'old', 'submitted_at' => now(), 'score' => 9, 'graded_at' => now()]);

        $this->actingAs($this->student)->withHeaders(['X-LB-Offline' => '1', 'Accept' => 'application/json'])
            ->post(route('assignments.submit', [$this->course, $task]), ['body' => 'new'])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'This work is already graded. Ask your instructor to reopen it.']);
    }

    public function test_lesson_marked_complete_offline_is_saved(): void
    {
        $lesson = Lesson::whereHas('module', fn ($q) => $q->where('course_id', $this->course->id)->whereNull('available_from'))->firstOrFail();
        \App\Models\LessonCompletion::where('lesson_id', $lesson->id)->where('user_id', $this->student->id)->delete();

        $this->actingAs($this->student)->withHeaders(['X-LB-Offline' => '1', 'Accept' => 'application/json'])
            ->post(route('lessons.complete', [$this->course, $lesson]), ['_offline_label' => 'ignored'])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue($lesson->isCompletedBy($this->student));

        // Without the header the page works as before
        $this->flushHeaders()->post(route('lessons.complete', [$this->course, $lesson]), ['undo' => 1])->assertRedirect();
        $this->assertFalse($lesson->fresh()->isCompletedBy($this->student));
    }

    public function test_signing_out_clears_the_device(): void
    {
        $this->actingAs($this->student)->post(route('logout'))->assertRedirect(route('login'))
            ->assertHeader('Clear-Site-Data', '"cache", "storage"');
    }
}
