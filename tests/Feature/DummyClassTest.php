<?php

namespace Tests\Feature;

use App\Console\Commands\DummyClass;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\User;
use App\Support\Grades;
use App\Support\GradeSheet;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Itcc100Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DummyClassTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_a_full_semester_and_removes_it_again(): void
    {
        Storage::fake('local'); // never touch the real dummy files
        $this->seed(DatabaseSeeder::class);
        $this->seed(Itcc100Seeder::class);
        $course = Course::where('code', 'ITCC 100')->firstOrFail();

        $this->artisan('dummy:class', ['--students' => 12])->assertSuccessful();
        $this->artisan('dummy:class', ['--students' => 12])->assertSuccessful(); // running again replaces, not duplicates

        $this->assertSame(12, User::where('email', 'like', '%@'.DummyClass::DOMAIN)->count());
        $this->assertSame(11, $course->students()->count()); // one dropped
        $this->assertSame(36, AttendanceSession::where('course_id', $course->id)->count()); // 18 weeks × LAB + LEC
        $exams = Quiz::where('course_id', $course->id)->where('category', 'exam')->orderBy('due_at')->get();
        $this->assertSame([['Midterm Examination', 'midterm'], ['Final Examination', 'final']], $exams->map(fn ($q) => [$q->title, $q->term])->all());
        $this->assertSame(9, (int) $course->weekStart(1)->diffInWeeks($exams[0]->due_at) + 1); // midterm in week 9
        $this->assertSame(18, (int) $course->weekStart(1)->diffInWeeks($exams[1]->due_at) + 1); // final in week 18

        $rows = Grades::forCourse($course)['rows'];
        $this->assertTrue($rows->every(fn ($r) => $r['terms']['midterm'] !== null && $r['terms']['final'] !== null));
        $sheet = GradeSheet::build($course);
        $this->assertSame(12, $sheet['counts']['students']);
        $this->assertSame(1, $sheet['counts']['dropped']);
        // Everyone who is still enrolled has a result: a grade, or INC for the student with a missing requirement
        $this->assertSame(11, $sheet['counts']['passed'] + $sheet['counts']['conditional'] + $sheet['counts']['failed'] + $sheet['counts']['incomplete']);
        $this->assertSame(1, $sheet['counts']['incomplete']);
        $this->assertContains($sheet['groups']->flatMap(fn ($g) => $g['rows'])->firstWhere('remarks', 'Incomplete')['grade'], ['INC']);

        // Made-up files: slides, handouts and guides on lessons, instructions and rubrics on activities, a file on each submission
        $made = $course->fresh()->setting('dummy_data');
        $files = \App\Models\Attachment::whereIn('id', $made['attachments'])->get();
        $this->assertSame(['docx', 'pdf', 'pptx', 'xlsx'], $files->map->ext()->unique()->sort()->values()->all());
        $this->assertTrue($files->every(fn ($a) => Storage::disk('local')->exists($a->path) && $a->canPreview()));
        $this->assertTrue($files->every(fn ($a) => ! preg_match('#[:/]#', $a->name)));
        $subs = \App\Models\Submission::whereIn('assignment_id', $made['assignments'])->get();
        $this->assertTrue($subs->isNotEmpty() && $subs->every(fn ($s) => $s->file_path && Storage::disk('local')->exists($s->file_path)));
        $this->assertCount(6, \App\Models\LiveSession::where('course_id', $course->id)->get());

        $teacher = User::findOrFail($course->instructor_id);
        $deck = $files->first(fn ($a) => $a->ext() === 'pptx');
        $this->actingAs($teacher)->get($deck->previewUrl())->assertOk()->assertSee('Learning outcomes');
        $sheet = $files->first(fn ($a) => str_starts_with($a->name, 'Number systems'));
        $this->get($sheet->previewUrl())->assertOk()->assertSeeInOrder(['Hexadecimal', '255', '11111111', 'FF']);
        $essay = $subs->first(fn ($s) => str_ends_with($s->file_name, '.docx'));
        $this->get(route('files.preview', ['submission', $essay->id]))->assertOk()->assertSee('Conclusion');

        // Boards: the planner gets the teacher's own to-dos (its own groups stay); each project team gets a board linked to the project
        $plan = $course->boards()->where('kind', 'course')->orderBy('id')->firstOrFail();
        $ownGroups = $plan->groups()->whereNotIn('id', $made['board_groups'])->pluck('id')->all();
        $this->assertSame(17, $plan->items()->count()); // 10 during the term, 2 grade encodings, 5 after it
        $this->assertSame(0, $plan->items()->where('title', 'like', 'Grade:%')->count()); // course content is not copied onto the board
        $this->assertSame('After the semester', \App\Models\BoardGroup::find(end($made['board_groups']))->title);
        $teams = \App\Models\Board::whereIn('id', $made['boards'])->get();
        $this->assertCount(6, $teams); // 11 active students in teams of 2 (40 students make 8 teams of 4–5)
        $this->assertTrue($teams->every(fn ($b) => str_starts_with($b->name, 'Team ')));
        $project = \App\Models\Assignment::where('course_id', $course->id)->where('title', 'like', '%Technology-Based Project')->firstOrFail();
        $this->assertTrue($teams->every(fn ($b) => $b->kind === 'team' && $b->assignment_id === $project->id && $b->items()->count() === 11 && $b->members()->count() >= 1 && $b->members()->wherePivot('role', 'leader')->count() === 1));
        $this->actingAs($teacher)->get(route('courses.board', $course))->assertOk()->assertSee('Item analysis of the midterm exam')->assertSee('After the semester');
        $this->get(route('boards.show', $teams[0]))->assertOk()->assertSee('Team and contribution');
        $member = $teams[0]->members()->wherePivot('role', 'leader')->firstOrFail();
        $this->actingAs($member)->get(route('boards.show', $teams[0]))->assertOk()->assertSee('Interview five residents');
        $upd = \App\Models\BoardItemUpdate::whereNotNull('file_path')->whereIn('board_item_id', $teams[0]->items()->pluck('id'))->firstOrFail();
        $this->get(route('files.preview', ['update', $upd->id]))->assertOk();
        $this->app['auth']->forgetGuards(); // the command runs signed out, as from the terminal

        $this->artisan('dummy:class', ['--remove' => true])->assertSuccessful();
        $this->assertSame(0, \App\Models\Board::withTrashed()->whereIn('id', $made['boards'])->count());
        $this->assertSame(0, $plan->items()->withTrashed()->count());
        $this->assertSame($ownGroups, $plan->groups()->pluck('id')->all()); // the board's own groups stay
        $this->assertSame([], Storage::disk('local')->allFiles('dummy'));
        $this->assertSame(0, \App\Models\Attachment::whereIn('id', $made['attachments'])->count());
        $this->assertSame(0, \App\Models\LiveSession::where('course_id', $course->id)->count());
        $this->assertSame(0, User::where('email', 'like', '%@'.DummyClass::DOMAIN)->count());
        $this->assertSame(0, Quiz::where('course_id', $course->id)->count());
        $this->assertSame(0, AttendanceSession::where('course_id', $course->id)->count());
        $this->assertNull($course->fresh()->setting('dummy_data'));
        $this->assertSame(12, $course->modules()->count()); // the course modules stay
    }
    public function test_several_courses_share_students_and_get_their_own_content(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->seed(Itcc100Seeder::class);
        $teacher = User::where('role', 'instructor')->first();
        $ethics = Course::create(['code' => 'GE 5', 'title' => 'Ethics', 'term_id' => Course::where('code', 'ITCC 100')->value('term_id'), 'instructor_id' => $teacher->id,
            'enrollment_code' => 'ETHICS01', 'status' => 'active', 'settings' => ['grading_mode' => 'term', 'grading_profile' => 'non_lab']]);
        $this->artisan('dummy:class', ['--students' => 10])->assertSuccessful();
        $this->artisan('dummy:class', ['course' => 'GE 5', '--students' => 10])->assertSuccessful();
        $this->artisan('dummy:class', ['course' => 'ITPC 113'])->assertFailed(); // no such course

        $this->assertSame(10, User::where('email', 'like', '%@'.DummyClass::DOMAIN)->count()); // the same ten students in both
        $this->assertTrue(Quiz::where('course_id', $ethics->id)->where('title', 'like', '%Moral and Non-moral%')->exists());
        $this->assertFalse(Quiz::where('course_id', $ethics->id)->where('title', 'like', '%Hardware%')->exists());
        $this->assertSame(36, AttendanceSession::where('course_id', $ethics->id)->where('title', 'like', 'LEC%')->count());

        // Removing one course keeps the students the other course still has
        $this->artisan('dummy:class', ['course' => 'GE 5', '--remove' => true])->assertSuccessful();
        $this->assertSame(10, User::where('email', 'like', '%@'.DummyClass::DOMAIN)->count());
        $this->assertSame(0, $ethics->enrollments()->count());
        $this->artisan('dummy:class', ['--remove' => true])->assertSuccessful();
        $this->assertSame(0, User::where('email', 'like', '%@'.DummyClass::DOMAIN)->count());
    }
}
