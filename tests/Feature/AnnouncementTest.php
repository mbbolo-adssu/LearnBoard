<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Course;
use App\Models\User;
use App\Notifications\Notice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Announcements: post now or later, who sees them, read status, editing rights, filters and files. */
class AnnouncementTest extends TestCase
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

    private function outsider(string $role = 'student'): User
    {
        $u = User::create(['name' => 'Outside Person', 'email' => 'outside'.uniqid().'@example.test', 'password' => 'x-Long-pass-123', 'role' => $role, 'status' => 'active']);
        $u->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();

        return $u;
    }

    public function test_posting_now_notifies_the_class_and_opens_the_announcement(): void
    {
        Notification::fake();
        $res = $this->actingAs($this->teacher)->post(route('announcements.store'), [
            'course_id' => $this->course->id, 'title' => 'Quiz 3 moved', 'body' => 'Now on Friday. See https://example.edu', 'priority' => 'important', 'when' => 'now', 'pinned' => '1',
        ]);
        $a = Announcement::where('title', 'Quiz 3 moved')->firstOrFail();
        $res->assertRedirect(route('announcements.show', $a))->assertSessionHas('status');
        $this->assertNotNull($a->notified_at);
        $this->assertNotNull($a->pinned_at);
        Notification::assertSentTo($this->student, Notice::class);
        Notification::assertNotSentTo($this->teacher, Notice::class);

        $this->actingAs($this->student)->get(route('announcements.show', $a))->assertOk()
            ->assertSee('Quiz 3 moved')->assertSee('href="https://example.edu"', false);
        $this->assertDatabaseHas('announcement_reads', ['announcement_id' => $a->id, 'user_id' => $this->student->id]);
    }

    public function test_scheduled_announcements_stay_hidden_until_due(): void
    {
        Notification::fake();
        $this->actingAs($this->teacher)->post(route('announcements.store'), [
            'course_id' => $this->course->id, 'title' => 'Later news', 'body' => 'Soon.', 'when' => 'later', 'publish_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $a = Announcement::where('title', 'Later news')->firstOrFail();
        $this->assertTrue($a->isScheduled());
        $this->assertNull($a->notified_at);
        Notification::assertNothingSent();

        $this->actingAs($this->teacher)->get(route('announcements.index', ['filter' => 'scheduled']))->assertOk()->assertSee('Later news');
        $this->actingAs($this->student)->get(route('announcements.index'))->assertOk()->assertDontSee('Later news');
        $this->get(route('announcements.show', $a))->assertNotFound();

        $this->travel(3)->hours();
        $this->assertSame(1, Announcement::publishDue());
        Notification::assertSentTo($this->student, Notice::class);
        $this->actingAs($this->student)->get(route('announcements.index'))->assertOk()->assertSee('Later news');
        $this->assertSame(0, Announcement::publishDue());
    }

    public function test_schedule_time_must_be_in_the_future(): void
    {
        $this->actingAs($this->teacher)->post(route('announcements.store'), [
            'course_id' => $this->course->id, 'title' => 'X', 'body' => 'Y', 'when' => 'later', 'publish_at' => now()->subHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('publish_at');
        $this->post(route('announcements.store'), ['course_id' => $this->course->id, 'title' => 'X', 'body' => 'Y', 'when' => 'later'])
            ->assertSessionHasErrors('publish_at');
        $this->assertSame(0, Announcement::where('title', 'X')->count());
    }

    public function test_new_badges_and_mark_all_as_read(): void
    {
        $a = Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->teacher->id, 'title' => 'Fresh news', 'body' => 'Hi', 'publish_at' => now(), 'notified_at' => now()]);
        $before = Announcement::unreadCount($this->student);
        $this->assertGreaterThan(0, $before);

        $this->actingAs($this->student)->get(route('announcements.index', ['filter' => 'unread']))->assertOk()->assertSee('Fresh news')->assertSee('f-new', false);
        $this->assertDatabaseHas('announcement_reads', ['announcement_id' => $a->id, 'user_id' => $this->student->id]);

        Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->teacher->id, 'title' => 'Another one', 'body' => 'Hi', 'publish_at' => now(), 'notified_at' => now()]);
        $this->post(route('announcements.read-all'))->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, Announcement::visibleTo($this->student)->unreadBy($this->student)->count());
    }

    public function test_only_the_author_or_managers_can_edit_pin_and_delete(): void
    {
        $a = Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->teacher->id, 'title' => 'Original', 'body' => 'Body', 'publish_at' => now()->subDay(), 'notified_at' => now()->subDay()]);

        $this->actingAs($this->student)->get(route('announcements.edit', $a))->assertForbidden();
        $this->put(route('announcements.update', $a), ['title' => 'Hacked', 'body' => 'x'])->assertForbidden();
        $this->patch(route('announcements.pin', $a))->assertForbidden();
        $this->delete(route('announcements.destroy', $a))->assertForbidden();

        $this->actingAs($this->teacher)->get(route('announcements.edit', $a))->assertOk()->assertSee('Original');
        $this->put(route('announcements.update', $a), ['title' => 'Fixed title', 'body' => 'Body'])->assertRedirect(route('announcements.show', $a));
        $a->refresh();
        $this->assertSame('Fixed title', $a->title);
        $this->assertNotNull($a->edited_at);
        $this->put(route('announcements.update', $a), ['title' => 'Fixed title', 'body' => 'Body', 'course_id' => 999])->assertSessionHasErrors('course_id');

        $this->patch(route('announcements.pin', $a))->assertRedirect();
        $this->assertNotNull($a->fresh()->pinned_at);
        $this->patch(route('announcements.pin', $a));
        $this->assertNull($a->fresh()->pinned_at);

        $admin = User::where('email', 'registrar@learnboard.test')->firstOrFail();
        $this->actingAs($admin)->delete(route('announcements.destroy', $a))->assertRedirect(route('announcements.index'));
        $this->assertModelMissing($a);
    }

    public function test_only_admins_post_school_wide(): void
    {
        $this->actingAs($this->teacher)->post(route('announcements.store'), ['title' => 'Everyone', 'body' => 'Hello'])->assertForbidden();
        $this->actingAs($this->outsider('instructor'))->post(route('announcements.store'), ['course_id' => $this->course->id, 'title' => 'Not my class', 'body' => 'x'])->assertForbidden();

        $admin = User::where('email', 'registrar@learnboard.test')->firstOrFail();
        $this->actingAs($admin)->post(route('announcements.store'), ['title' => 'Everyone', 'body' => 'Hello'])->assertRedirect();
        $this->actingAs($this->outsider())->get(route('announcements.index'))->assertOk()->assertSee('Everyone')->assertDontSee('Lab 2 is due Friday');
    }

    public function test_filters_and_search(): void
    {
        Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->teacher->id, 'title' => 'Bring calculators', 'body' => 'For the lab.', 'priority' => 'important', 'publish_at' => now(), 'notified_at' => now()]);
        Announcement::create(['course_id' => $this->course->id, 'user_id' => $this->teacher->id, 'title' => 'Room change', 'body' => 'Room 204.', 'pinned_at' => now(), 'publish_at' => now(), 'notified_at' => now()]);

        $this->actingAs($this->student)->get(route('announcements.index', ['filter' => 'important']))->assertOk()->assertSee('Bring calculators')->assertDontSee('Room change');
        $this->get(route('announcements.index', ['filter' => 'pinned']))->assertSee('Room change')->assertDontSee('Bring calculators');
        $this->get(route('announcements.index', ['q' => 'calculator']))->assertSee('Bring calculators')->assertDontSee('Room change');
        $this->get(route('announcements.index', ['course' => 'school']))->assertSee('Enrollment for summer classes')->assertDontSee('Room change');
        $this->get(route('announcements.index', ['filter' => 'nonsense', 'course' => '<x>']))->assertOk();
        $this->actingAs($this->teacher)->get(route('announcements.index', ['filter' => 'mine']))->assertSee('Room change')->assertDontSee('Enrollment for summer classes');
    }

    public function test_attachments_follow_who_can_see_the_announcement(): void
    {
        Storage::fake('local');
        $this->actingAs($this->teacher)->post(route('announcements.store'), [
            'course_id' => $this->course->id, 'title' => 'With handout', 'body' => 'See file.', 'attachments' => [UploadedFile::fake()->create('handout.pdf', 50, 'application/pdf')],
        ])->assertRedirect();
        $file = Announcement::where('title', 'With handout')->firstOrFail()->attachments()->firstOrFail();

        $this->actingAs($this->student)->get($file->url())->assertOk()->assertDownload('handout.pdf');
        $this->actingAs($this->outsider())->get($file->url())->assertForbidden();

        $this->actingAs($this->teacher)->post(route('announcements.store'), [
            'course_id' => $this->course->id, 'title' => 'Hidden handout', 'body' => 'Later.', 'when' => 'later', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'attachments' => [UploadedFile::fake()->create('later.pdf', 50, 'application/pdf')],
        ])->assertRedirect();
        $later = Announcement::where('title', 'Hidden handout')->firstOrFail()->attachments()->firstOrFail();
        $this->actingAs($this->student)->get($later->url())->assertForbidden();
        $this->actingAs($this->teacher)->get($later->url())->assertOk();
    }
}
