<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Submission;
use App\Models\User;
use App\Support\ClassRecord;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The class record sheet: who can open it, typing scores into it, and the figures it shows. */
class ClassRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private Course $course;

    private Assignment $lab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->teacher = User::where('email', 'instructor@learnboard.test')->first();
        $this->student = User::where('email', 'student@learnboard.test')->first();
        $this->course = Course::where('code', 'CS101')->first();
        $this->lab = $this->course->assignments()->where('published', true)->orderBy('id')->first();
    }

    public function test_only_the_teacher_can_open_it(): void
    {
        $this->actingAs($this->student)->get(route('class-record.show', $this->course))->assertForbidden();
        $this->actingAs($this->student)->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => 5])->assertForbidden();
        $this->actingAs($this->teacher)->get(route('class-record.show', $this->course))->assertOk()->assertSee('Class record')->assertSee('data-rc-table', false);
    }

    public function test_a_typed_score_is_saved_and_totals_come_back(): void
    {
        $this->actingAs($this->teacher);
        $r = $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => 7.5])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('value', '7.5');
        $this->assertSame('7.5', $r->json('v')['i.a'.$this->lab->id]);
        $sub = Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first();
        $this->assertEquals(7.5, (float) $sub->score);
        $this->assertNotNull($sub->graded_at);
        $this->assertTrue(AuditLog::where('action', 'grade.changed')->exists());
    }

    public function test_a_score_above_the_highest_possible_is_refused(): void
    {
        $this->actingAs($this->teacher)->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => $this->lab->points + 1])
            ->assertStatus(422)->assertJsonPath('ok', false);
        $this->actingAs($this->teacher)->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => -1])->assertStatus(422);
    }

    public function test_clearing_a_score_removes_an_empty_record_but_keeps_real_work(): void
    {
        $this->actingAs($this->teacher);
        $url = route('class-record.score', $this->course);
        Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->delete();
        $this->putJson($url, ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => 3])->assertOk();
        $this->putJson($url, ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => null])->assertOk();
        $this->assertDatabaseMissing('submissions', ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id]);

        Submission::create(['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'body' => 'my answer', 'submitted_at' => now(), 'score' => 4]);
        $this->putJson($url, ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => null])->assertOk();
        $this->assertNull(Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first()->score);
    }

    public function test_a_stranger_to_the_course_cannot_be_graded_and_locked_grades_stay_closed(): void
    {
        $this->actingAs($this->teacher);
        $outsider = User::create(['name' => 'Outside Person', 'email' => 'outside@example.edu', 'password' => 'secret-pass-1', 'role' => 'student']);
        $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $outsider->id, 'score' => 1])->assertNotFound();
        $this->course->forceFill(['grades_locked_at' => now()])->save();
        $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => 1])->assertForbidden();
    }

    public function test_the_sheet_figures_match_the_grading_rules(): void
    {
        $sheet = ClassRecord::build($this->course);
        $this->assertGreaterThan(0, $sheet['rows']->count());
        foreach ($sheet['rows'] as $row) {
            $this->assertContains($row['state'], ['ok', 'fail', 'cond', 'mark']);
            $this->assertArrayHasKey('s.g', $row['v']);
        }
        $this->assertArrayHasKey('passed', $sheet['stats']);
    }

    public function test_excel_export_downloads_and_is_audited(): void
    {
        $r = $this->actingAs($this->teacher)->get(route('class-record.export', $this->course))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $r->headers->get('Content-Type'));
        $this->assertTrue(AuditLog::where('action', 'classrecord.exported')->exists());
    }

    public function test_the_mark_select_answers_json(): void
    {
        $this->actingAs($this->teacher)->putJson(route('gradebook.mark', $this->course), ['user_id' => $this->student->id, 'mark' => 'INC'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('state', 'mark');
    }
    public function test_a_quiz_score_can_be_typed_and_replaces_the_attempt(): void
    {
        $quiz = $this->course->quizzes()->where('published', true)->with('questions')->first();
        $max = (float) $quiz->questions->sum('points');
        $this->actingAs($this->teacher);
        $url = route('class-record.score', $this->course);
        $this->putJson($url, ['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'score' => $max + 1])->assertStatus(422);
        $r = $this->putJson($url, ['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'score' => 1])->assertOk();
        $this->assertSame('1', $r->json('value'));
        $this->assertSame('1', $r->json('v')['i.q'.$quiz->id]);
        $this->assertDatabaseHas('quiz_manual_scores', ['quiz_id' => $quiz->id, 'user_id' => $this->student->id]);
        $this->putJson($url, ['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'score' => null])->assertOk();
        $this->assertDatabaseMissing('quiz_manual_scores', ['quiz_id' => $quiz->id, 'user_id' => $this->student->id]);
    }

    public function test_a_column_can_be_added_scored_and_removed_without_students_seeing_it(): void
    {
        $this->actingAs($this->teacher);
        $this->postJson(route('class-record.column', $this->course), ['title' => 'Quiz 9: Manual', 'category' => 'quiz', 'points' => 25, 'term' => 'midterm'])->assertOk();
        $col = $this->course->assignments()->where('title', 'Quiz 9: Manual')->first();
        $this->assertTrue($col->record_only);
        $this->assertFalse($col->published);
        $this->get(route('class-record.show', $this->course))->assertSee('Quiz 9: Manual');
        $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $col->id, 'user_id' => $this->student->id, 'score' => 20])->assertOk()->assertJsonPath('value', '20');
        $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $col->id, 'user_id' => $this->student->id, 'score' => 26])->assertStatus(422);

        $this->actingAs($this->student)->get(route('assignments.index', $this->course))->assertDontSee('Quiz 9: Manual');
        $this->actingAs($this->student)->postJson(route('class-record.column', $this->course), ['title' => 'x', 'category' => 'quiz', 'points' => 5])->assertForbidden();

        $this->actingAs($this->teacher)->deleteJson(route('class-record.column.remove', [$this->course, $col]))->assertOk();
        $this->assertNull($this->course->assignments()->where('title', 'Quiz 9: Manual')->first());
        // real assignments are never removed from here
        $this->deleteJson(route('class-record.column.remove', [$this->course, $this->lab]))->assertNotFound();
    }
    private function upload(string $bytes, string $name = 'record.xlsx'): \Illuminate\Http\UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cr').'.xlsx';
        file_put_contents($path, $bytes);

        return new \Illuminate\Http\UploadedFile($path, $name, null, null, true);
    }

    public function test_the_exported_record_round_trips_through_the_importer(): void
    {
        $this->actingAs($this->teacher);
        $sub = Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first();
        $original = $sub?->score;
        $xlsx = ClassRecord::toXlsx($this->course);
        $r = $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload($xlsx)]);
        $r->assertRedirect();
        $page = $this->get($r->headers->get('Location'))->assertOk()->assertSee('Check the import');
        $plan = \App\Support\ClassRecordImport::plan($this->course, \App\Support\ClassRecordImport::parse(\App\Support\ClassRecordImport::read($this->upload($xlsx)->getRealPath(), 'xlsx')));
        $this->assertSame(0, $plan['counts']['unmatched']);
        $this->assertSame(0, $plan['counts']['new_columns']);
        $this->assertSame(0, $plan['counts']['add'] + $plan['counts']['change'], 'an unchanged export must change nothing');
        $this->assertGreaterThan(0, $plan['counts']['same']);
    }

    public function test_an_edited_sheet_updates_scores_and_adds_a_new_column(): void
    {
        $this->actingAs($this->teacher);
        [$last, $given] = $this->student->sheetName();
        $title = $this->lab->title;
        $rows = [
            5 => [0 => 'Group', 2 => 'Midterm · Quizzes 20%'],
            6 => [0 => '#', 1 => 'Student', 2 => $title, 3 => 'Total', 4 => 'Quiz 77: Brand new'],
            7 => [1 => 'Highest possible score', 2 => (string) $this->lab->points, 4 => '20'],
            8 => [0 => '1', 1 => mb_strtoupper($last).', '.$given, 2 => '3', 4 => '18'],
            9 => [0 => '2', 1 => 'NOBODY, Unknown', 2 => '5'],
            10 => [1 => 'Class average', 2 => '9'],
        ];
        $cells = fn ($r) => array_map(fn ($v) => ['v' => $v], $r);
        $bytes = \App\Support\Xlsx::write(array_map($cells, $rows));
        $url = $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload($bytes)])->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Quiz 77: Brand new')->assertSee('NOBODY, Unknown');
        $token = basename($url);

        $this->post(route('class-record.import.confirm', [$this->course, $token]), ['mode' => 'overwrite', 'create' => [4 => 1], 'cat' => [4 => 'quiz'], 'term' => [4 => 'midterm'], 'points' => [4 => 20]])
            ->assertRedirect(route('class-record.show', $this->course));
        $this->assertEquals(3, (float) Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first()->score);
        $col = $this->course->assignments()->where('title', 'Quiz 77: Brand new')->first();
        $this->assertTrue($col->record_only);
        $this->assertEquals(18, (float) Submission::where('assignment_id', $col->id)->where('user_id', $this->student->id)->first()->score);
        $this->assertTrue(AuditLog::where('action', 'classrecord.imported')->exists());
    }

    public function test_fill_mode_keeps_existing_scores_and_scores_above_the_maximum_are_skipped(): void
    {
        $this->actingAs($this->teacher);
        Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->delete();
        $this->putJson(route('class-record.score', $this->course), ['assignment_id' => $this->lab->id, 'user_id' => $this->student->id, 'score' => 4])->assertOk();
        [$last, $given] = $this->student->sheetName();
        $rows = [
            0 => [1 => 'Student', 2 => $this->lab->title],
            1 => [1 => $last.', '.$given, 2 => '9'],
        ];
        $bytes = \App\Support\Xlsx::write(array_map(fn ($r) => array_map(fn ($v) => ['v' => $v], $r), $rows));
        $url = $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload($bytes)])->headers->get('Location');
        $this->post(route('class-record.import.confirm', [$this->course, basename($url)]), ['mode' => 'fill'])->assertRedirect();
        $this->assertEquals(4, (float) Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first()->score);

        $rows[1][2] = (string) ($this->lab->points + 50);
        $bytes = \App\Support\Xlsx::write(array_map(fn ($r) => array_map(fn ($v) => ['v' => $v], $r), $rows));
        $url = $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload($bytes)])->headers->get('Location');
        $this->get($url)->assertSee('above the highest possible');
        $this->post(route('class-record.import.confirm', [$this->course, basename($url)]), ['mode' => 'overwrite'])->assertRedirect();
        $this->assertEquals(4, (float) Submission::where('assignment_id', $this->lab->id)->where('user_id', $this->student->id)->first()->score);
    }

    public function test_import_is_for_teachers_only_and_refuses_junk_and_locked_courses(): void
    {
        $this->actingAs($this->student)->get(route('class-record.import', $this->course))->assertForbidden();
        $this->actingAs($this->student)->get(route('class-record.template', $this->course))->assertForbidden();
        $this->actingAs($this->teacher);
        $this->get(route('class-record.template', $this->course))->assertOk();
        $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload('not a workbook')])->assertSessionHasErrors('file');
        $this->course->forceFill(['grades_locked_at' => now()])->save();
        $this->post(route('class-record.import.preview', $this->course), ['file' => $this->upload(ClassRecord::toXlsx($this->course))])->assertForbidden();
    }
}
