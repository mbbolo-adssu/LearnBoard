<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardItem;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\Submission;
use App\Models\User;
use App\Services\AutomationEngine;
use App\Support\Grades;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;
    private User $student;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->instructor = User::where('email', 'instructor@learnboard.test')->first();
        $this->student = User::where('email', 'student@learnboard.test')->first();
        $this->course = Course::where('code', 'CS101')->first();
    }

    public function test_login_and_lockout(): void
    {
        $this->post('/login', ['email' => 'student@learnboard.test', 'password' => DatabaseSeeder::PASSWORD])->assertRedirect('/dashboard');
        $this->post('/logout');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'student@learnboard.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'student@learnboard.test', 'password' => DatabaseSeeder::PASSWORD])->assertStatus(429);
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $this->student->update(['status' => 'inactive']);
        $this->post('/login', ['email' => 'student@learnboard.test', 'password' => DatabaseSeeder::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_creates_student_with_strong_password(): void
    {
        $this->post('/register', ['name' => 'New Person', 'email' => 'new@learnboard.test', 'password' => 'weak', 'password_confirmation' => 'weak'])->assertSessionHasErrors('password');
        $this->post('/register', ['name' => 'New Person', 'email' => 'new@learnboard.test', 'password' => 'GoodPassword9', 'password_confirmation' => 'GoodPassword9'])->assertSessionHasErrors('privacy');
        $this->post('/register', ['name' => 'New Person', 'email' => 'new@learnboard.test', 'password' => 'GoodPassword9', 'password_confirmation' => 'GoodPassword9', 'privacy' => '1'])->assertRedirect('/email/verify');
        $this->assertDatabaseHas('consent_records', ['user_id' => User::where('email', 'new@learnboard.test')->value('id'), 'purpose' => 'privacy_notice', 'granted' => true]);
        $this->assertSame('student', User::where('email', 'new@learnboard.test')->value('role'));
    }

    public function test_two_factor_required_for_staff_when_policy_on(): void
    {
        config(['learnboard.require_staff_2fa' => true]);
        $this->actingAs($this->instructor)->get('/dashboard')->assertRedirect('/two-factor/setup');
        $this->actingAs($this->student)->get('/dashboard')->assertOk();

        $this->actingAs($this->instructor)->get('/two-factor/setup');
        $secret = session('2fa_pending');
        $this->post('/two-factor/setup', ['code' => Totp::code($secret)])->assertRedirect('/profile');
        $this->assertTrue($this->instructor->fresh()->hasTwoFactor());
        $this->get('/dashboard')->assertOk();
    }

    public function test_students_cannot_manage_or_see_other_courses(): void
    {
        $web = Course::where('code', 'IT201')->first();
        $this->actingAs($this->student)->get("/courses/{$this->course->id}/edit")->assertForbidden();
        $this->actingAs($this->student)->get("/courses/{$web->id}")->assertForbidden();
        $this->actingAs($this->student)->get('/admin/users')->assertForbidden();
        $this->actingAs($this->student)->get('/reports/student/'.User::where('email', 'ben.garcia@learnboard.test')->value('id'))->assertForbidden();
        $this->actingAs($this->instructor)->get('/admin/settings')->assertForbidden();
        $this->actingAs(User::where('email', 'registrar@learnboard.test')->first())->get('/admin/settings')->assertForbidden();
    }

    public function test_student_gradebook_only_shows_their_own_row(): void
    {
        $html = $this->actingAs($this->student)->get("/courses/{$this->course->id}/gradebook")->assertOk()->getContent();
        $this->assertStringContainsString('Ana Cruz', $html);
        $this->assertStringNotContainsString('Ben Garcia', $html);
    }

    public function test_submit_grade_and_lock(): void
    {
        Notification::fake();
        $a = Assignment::where('title', 'Lab 2: Grade calculator')->first();
        $student = User::where('email', 'gina.flores@learnboard.test')->first();
        $this->actingAs($student)->post("/courses/{$this->course->id}/assignments/{$a->id}/submit", ['body' => 'print("A")'])->assertSessionHasNoErrors();
        $sub = Submission::where('assignment_id', $a->id)->where('user_id', $student->id)->first();
        $this->assertNotNull($sub->submitted_at);

        $this->actingAs($this->instructor)->put("/courses/{$this->course->id}/assignments/{$a->id}/submissions/{$sub->id}", ['score' => 99])->assertSessionHasErrors('score');
        $this->actingAs($this->instructor)->put("/courses/{$this->course->id}/assignments/{$a->id}/submissions/{$sub->id}", ['score' => 27, 'feedback' => 'Good'])->assertSessionHasNoErrors();
        $this->assertEquals(27, $sub->fresh()->score);
        $this->assertTrue(AuditLog::where('action', 'grade.changed')->where('subject_id', $sub->id)->exists());
        Notification::assertSentTo($student, \App\Notifications\Notice::class);

        // Graded work cannot be resubmitted
        $this->actingAs($student)->post("/courses/{$this->course->id}/assignments/{$a->id}/submit", ['body' => 'again'])->assertSessionHasErrors('body');

        // Locking grades blocks changes
        $this->actingAs(User::where('email', 'registrar@learnboard.test')->first())->post("/courses/{$this->course->id}/gradebook/lock");
        $this->actingAs($this->instructor)->put("/courses/{$this->course->id}/assignments/{$a->id}/submissions/{$sub->id}", ['score' => 10])->assertSessionHasErrors('score');
        $this->assertEquals(27, $sub->fresh()->score);
    }

    public function test_quiz_attempt_is_auto_graded_and_limited(): void
    {
        $quiz = Quiz::first();
        $student = User::where('email', 'kara.dizon@learnboard.test')->first();
        $this->actingAs($student)->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/start")->assertRedirect();
        $attempt = $quiz->attempts()->where('user_id', $student->id)->first();
        $answers = $quiz->questions->mapWithKeys(fn ($q) => [$q->id => $q->type === 'short_answer' ? '  Return ' : $q->answer])->all();
        $this->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/attempts/{$attempt->id}", ['answers' => $answers]);
        $this->assertEquals(4, $attempt->fresh()->score);

        // Second try, then the limit (2) is reached; an open attempt resumes instead of starting a new one.
        $this->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/start");
        $second = $quiz->attempts()->where('user_id', $student->id)->latest('id')->first();
        $this->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/start")->assertRedirect("/courses/{$this->course->id}/quizzes/{$quiz->id}/attempts/{$second->id}");
        $this->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/attempts/{$second->id}", ['answers' => []]);
        $this->assertEquals(0, $second->fresh()->score);
        $this->post("/courses/{$this->course->id}/quizzes/{$quiz->id}/start")->assertSessionHasErrors('quiz');
        $this->assertSame(2, $quiz->attempts()->where('user_id', $student->id)->count());
    }

    public function test_board_inline_edit_logs_activity_and_fires_automation(): void
    {
        Notification::fake();
        $board = Board::where('name', 'CS101 course plan')->first();
        $item = $board->items()->where('title', 'Functions slides')->first();
        $status = $board->statusColumn();

        $this->actingAs($this->instructor)->patchJson("/boards/{$board->id}/items/{$item->id}/value", ['column_id' => $status->id, 'value' => 'Stuck'])
            ->assertOk()->assertJson(['value' => 'Stuck', 'color' => '#E5484D']);
        $this->assertTrue($board->activities()->where('board_item_id', $item->id)->where('description', 'like', 'Status:%Stuck')->exists());
        $this->assertDatabaseHas('automation_logs', ['board_item_id' => $item->id, 'status' => 'success']);

        // Invalid status label is rejected (stored as empty)
        $this->patchJson("/boards/{$board->id}/items/{$item->id}/value", ['column_id' => $status->id, 'value' => 'Bogus'])->assertJson(['value' => null]);

        // Students can view the course board but not edit it
        $this->actingAs($this->student)->get("/boards/{$board->id}")->assertOk();
        $this->actingAs($this->student)->patchJson("/boards/{$board->id}/items/{$item->id}/value", ['column_id' => $status->id, 'value' => 'Done'])->assertForbidden();
    }

    public function test_kanban_move_and_bulk_and_restore(): void
    {
        $board = Board::where('name', 'CS101 course plan')->first();
        $item = $board->items()->first();
        $this->actingAs($this->instructor)->patchJson("/boards/{$board->id}/items/{$item->id}/move", ['status' => 'Done'])->assertOk();
        $this->assertSame('Done', $item->fresh()->load('values')->value($board->statusColumn()));

        $ids = $board->items()->limit(2)->pluck('id')->all();
        $this->post("/boards/{$board->id}/items/bulk", ['ids' => $ids, 'action' => 'delete'])->assertRedirect();
        $this->assertSame(0, BoardItem::whereIn('id', $ids)->count());
        $this->post("/boards/{$board->id}/items/{$ids[0]}/restore");
        $this->assertSame(1, BoardItem::whereIn('id', $ids)->count());
    }

    public function test_scheduled_date_automation_runs_once_per_day(): void
    {
        Notification::fake();
        $board = Board::where('name', 'CS101 course plan')->first();
        $due = $board->dateColumn();
        $item = $board->items()->first();
        $item->setValue($due, now()->addDays(2)->toDateString());

        $engine = app(AutomationEngine::class);
        $this->assertGreaterThanOrEqual(1, $engine->runScheduled());
        $count = \App\Models\AutomationLog::count();
        $engine->runScheduled();
        $this->assertSame($count, \App\Models\AutomationLog::count());
    }

    public function test_new_board_from_template_and_course_board_creation(): void
    {
        $tpl = Board::where('is_template', true)->first();
        $this->actingAs($this->instructor)->post('/boards', ['name' => 'From template', 'visibility' => 'private', 'template_id' => $tpl->id])->assertRedirect();
        $board = Board::where('name', 'From template')->first();
        $this->assertSame(3, $board->groups()->count());
        $this->assertSame(9, $board->items()->count());

        $this->post('/courses', ['code' => 'CS102', 'title' => 'Data Structures', 'ai_enabled' => 1, 'self_enroll' => 1])->assertRedirect();
        $course = Course::where('code', 'CS102')->first();
        $this->assertSame($this->instructor->id, $course->instructor_id);
        $this->assertSame(1, $course->boards()->count());
    }

    public function test_join_by_code_and_clone(): void
    {
        $web = Course::where('code', 'IT201')->first();
        $this->actingAs($this->student)->post('/courses/join', ['code' => strtolower($web->enrollment_code)])->assertRedirect("/courses/{$web->id}");
        $this->assertTrue($web->hasStudent($this->student));

        $this->actingAs($this->instructor)->post("/courses/{$this->course->id}/clone")->assertRedirect();
        $copy = Course::where('code', 'CS101')->latest('id')->first();
        $this->assertNotSame($this->course->id, $copy->id);
        $this->assertSame($this->course->lessons()->count(), $copy->lessons()->count());
        $this->assertSame(0, $copy->enrollments()->count());
        $this->assertFalse((bool) $copy->assignments()->first()->published);
    }

    public function test_weighted_grade_calculation(): void
    {
        $cols = collect([['key' => 'a1', 'category' => 'assignment', 'points' => 20], ['key' => 'q1', 'category' => 'quiz', 'points' => 4]]);
        // assignment 100% weight 40, quiz 50% weight 20 → (100*40 + 50*20) / 60 = 83.3
        $this->assertSame(83.3, Grades::weighted($cols, ['a1' => 20, 'q1' => 2], ['assignment' => 40, 'quiz' => 20]));
        $this->assertNull(Grades::weighted($cols, [], ['assignment' => 40]));
        $this->assertSame('2.25', Grades::letter(83.3)); // 83–85 on the college scale
    }

    public function test_bulk_user_import(): void
    {
        $admin = User::where('email', 'registrar@learnboard.test')->first();
        $csv = "name,email,role,student_number\nZed One,zed@learnboard.test,student,2026-9001\nBad,,student,\nSneaky,sneak@learnboard.test,super_admin,\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('users.csv', $csv);
        $this->actingAs($admin)->post('/admin/users/import', ['file' => $file])->assertSessionHas('status', 'Imported 1 account(s).');
        $this->assertDatabaseHas('users', ['email' => 'zed@learnboard.test', 'role' => 'student']);
        $this->assertDatabaseMissing('users', ['email' => 'sneak@learnboard.test']);
    }

    public function test_ai_is_off_by_default_and_masks_personal_data(): void
    {
        $this->actingAs($this->student)->post("/courses/{$this->course->id}/tutor", ['question' => 'What is a loop?'])->assertSessionHasErrors('question');
        $this->assertSame('Email me at [email] or call [number].', \App\Services\Ai\AiService::mask('Email me at ana@x.edu or call +63 917 555 1234.'));
    }

    public function test_ai_tutor_with_fake_api(): void
    {
        \App\Models\Setting::put('ai.enabled', '1');
        \App\Models\Setting::put('ai.api_key', 'test-key');
        \Illuminate\Support\Facades\Http::fake(['api.anthropic.com/*' => \Illuminate\Support\Facades\Http::response([
            'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => 'A loop repeats code. See “Loops: for and while”.']],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 100],
        ])]);
        // Ana is under 18: the tutor waits for her guardian's consent (RA 10173), which she cannot give herself.
        $this->actingAs($this->student)->get("/courses/{$this->course->id}/tutor")->assertSee('needs your consent');
        $this->post('/privacy/consent', ['user_id' => $this->student->id, 'purpose' => 'ai', 'granted' => 1])->assertForbidden();
        $parent = User::where('email', 'parent@learnboard.test')->first();
        $this->actingAs($parent)->post('/privacy/consent', ['user_id' => $this->student->id, 'purpose' => 'ai', 'granted' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->post("/courses/{$this->course->id}/tutor", ['question' => 'What is a loop? my email is ana@x.edu'])->assertSessionHasNoErrors();
        $this->get("/courses/{$this->course->id}/tutor")->assertSee('A loop repeats code');

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->header('x-api-key')[0] === 'test-key'
                && $body['model'] === 'claude-opus-5-5'
                && str_contains($body['system'], 'Loops: for and while')
                && ! str_contains(json_encode($body['messages']), 'ana@x.edu');
        });
        $log = \App\Models\AiRequest::first();
        $this->assertSame('ok', $log->status);
        $this->assertEqualsWithDelta(0.006, (float) $log->cost_usd, 0.00001);
    }
}
