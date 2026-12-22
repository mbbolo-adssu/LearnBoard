<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Attachment;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Instructors attach several files (PDF, slides, documents…) to lessons, assignments and quizzes. */
class AttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->course = Course::whereNotNull('instructor_id')->whereHas('modules')->firstOrFail();
        $this->teacher = User::findOrFail($this->course->instructor_id);
        $this->student = User::where('role', 'student')->firstOrFail();
        $this->course->enrollments()->firstOrCreate(['user_id' => $this->student->id], ['status' => 'active']);
    }

    private function pdf(string $name = 'handout.pdf'): UploadedFile { return UploadedFile::fake()->create($name, 120, 'application/pdf'); }
    private function pptx(string $name = 'slides.pptx'): UploadedFile { return UploadedFile::fake()->create($name, 300, 'application/vnd.openxmlformats-officedocument.presentationml.presentation'); }

    public function test_lesson_with_several_files_that_students_can_open(): void
    {
        $module = $this->course->modules()->first();
        $module->update(['available_from' => null]);
        $this->actingAs($this->teacher)->post(route('lessons.store', $this->course), [
            'module_id' => $module->id, 'title' => 'Week 1 notes', 'type' => 'file',
            'attachments' => [$this->pdf(), $this->pptx()],
        ])->assertRedirect();
        $lesson = Lesson::where('title', 'Week 1 notes')->firstOrFail();
        $this->assertSame(['handout.pdf', 'slides.pptx'], $lesson->attachments->pluck('name')->all());
        $this->assertSame(['pdf', 'slides'], $lesson->attachments->map->kind()->all());
        Storage::disk('local')->assertExists($lesson->attachments[0]->path);

        $this->actingAs($this->student)->get(route('lessons.show', [$this->course, $lesson]))->assertOk()
            ->assertSee('handout.pdf')->assertSee('slides.pptx')->assertSee('Preview handout.pdf');
        $this->get($lesson->attachments[0]->url())->assertOk()->assertDownload('handout.pdf');
        $this->get($lesson->attachments[0]->url(true))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->teacher)->get(route('courses.show', $this->course))->assertSee('📎 2');

        // Someone outside the course cannot download, and a closed module hides its files from students
        $outsider = User::create(['name' => 'Outside Student', 'email' => 'outside@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();
        $this->actingAs($outsider)->get($lesson->attachments[0]->url())->assertForbidden();
        $module->update(['available_from' => now()->addWeek()]);
        $this->actingAs($this->student)->get($lesson->attachments[0]->url())->assertForbidden();
        $this->actingAs($this->teacher)->get($lesson->attachments[0]->url())->assertOk();
    }

    public function test_remove_add_and_reuse_from_library(): void
    {
        $module = $this->course->modules()->first();
        $this->actingAs($this->teacher)->post(route('lessons.store', $this->course), ['module_id' => $module->id, 'title' => 'A', 'type' => 'text', 'attachments' => [$this->pdf(), $this->pptx()]]);
        $lesson = Lesson::where('title', 'A')->firstOrFail();
        $pdf = $lesson->attachments->firstWhere('name', 'handout.pdf');

        $this->put(route('lessons.update', [$this->course, $lesson]), ['module_id' => $module->id, 'title' => 'A', 'type' => 'text',
            'remove_attachments' => [$pdf->id], 'attachments' => [UploadedFile::fake()->create('data.xlsx', 50, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]])->assertRedirect();
        $this->assertSame(['slides.pptx', 'data.xlsx'], $lesson->fresh()->attachments->pluck('name')->all());

        // The PDF stays in the course library and can be put on an assignment without uploading it again
        $libraryPdf = \App\Models\MediaFile::where('name', 'handout.pdf')->firstOrFail();
        $this->post(route('assignments.store', $this->course), ['title' => 'Lab 1', 'category' => 'assignment', 'points' => 100, 'published' => 1, 'library_files' => [$libraryPdf->id]])->assertRedirect();
        $assignment = Assignment::where('title', 'Lab 1')->firstOrFail();
        $this->assertSame(['handout.pdf'], $assignment->attachments->pluck('name')->all());
        $this->actingAs($this->student)->get(route('assignments.show', [$this->course, $assignment]))->assertOk()->assertSee('handout.pdf');
        $this->get($assignment->attachments[0]->url())->assertOk();
    }

    public function test_draft_assignment_files_are_hidden_and_programs_are_refused(): void
    {
        $this->actingAs($this->teacher)->post(route('assignments.store', $this->course), ['title' => 'Draft', 'category' => 'assignment', 'points' => 10, 'attachments' => [$this->pdf()]]);
        $a = Assignment::where('title', 'Draft')->firstOrFail();
        $this->actingAs($this->student)->get($a->attachments[0]->url())->assertForbidden();

        $this->actingAs($this->teacher)->post(route('assignments.store', $this->course), ['title' => 'Bad', 'category' => 'assignment', 'points' => 10,
            'attachments' => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]])->assertSessionHasErrors('attachments.0');
        $this->assertNull(Assignment::where('title', 'Bad')->first());
    }

    public function test_quiz_files_and_course_copy(): void
    {
        $quiz = $this->course->quizzes()->firstOrFail();
        $this->actingAs($this->teacher)->put(route('quizzes.update', [$this->course, $quiz]), [
            'title' => $quiz->title, 'max_attempts' => 1, 'attachments' => [$this->pdf('reviewer.pdf')],
        ])->assertRedirect();
        $this->assertSame(['reviewer.pdf'], $quiz->fresh()->attachments->pluck('name')->all());

        $this->post(route('courses.clone', $this->course))->assertRedirect();
        $copy = Course::where('id', '!=', $this->course->id)->latest('id')->firstOrFail();
        $this->assertSame(['reviewer.pdf'], $copy->quizzes()->where('title', $quiz->title)->firstOrFail()->attachments->pluck('name')->all());
        $this->assertSame(2, Attachment::where('name', 'reviewer.pdf')->count());
    }
    public function test_videos_are_links_not_uploads(): void
    {
        $module = $this->course->modules()->first();
        $this->actingAs($this->teacher)->post(route('lessons.store', $this->course), ['module_id' => $module->id, 'title' => 'Clip', 'type' => 'text',
            'attachments' => [UploadedFile::fake()->create('lecture.mp4', 500, 'video/mp4')]])->assertSessionHasErrors('attachments.0');
        $this->post(route('lessons.store', $this->course), ['module_id' => $module->id, 'title' => 'Clip', 'type' => 'video'])->assertSessionHasErrors('url');
        $this->assertNull(Lesson::where('title', 'Clip')->first());

        $embed = fn (string $url) => (new Lesson(['type' => 'video', 'url' => $url]))->videoEmbedUrl();
        $this->assertSame('https://www.youtube-nocookie.com/embed/YYXdXT2l-Gg', $embed('https://www.youtube.com/watch?v=YYXdXT2l-Gg'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk', $embed('https://youtube.com/shorts/abcdefghijk?si=x'));
        $this->assertSame('https://player.vimeo.com/video/76979871', $embed('https://vimeo.com/76979871'));
        $this->assertSame('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWx/preview', $embed('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWx/view?usp=sharing'));
        $this->assertNull($embed('https://www.facebook.com/watch/?v=123'));

        $this->post(route('lessons.store', $this->course), ['module_id' => $module->id, 'title' => 'FB clip', 'type' => 'video', 'url' => 'https://www.facebook.com/watch/?v=123'])->assertRedirect();
        $this->get(route('lessons.show', [$this->course, Lesson::where('title', 'FB clip')->first()]))->assertOk()->assertSee('Open video')->assertDontSee('<iframe', false);
    }
}
