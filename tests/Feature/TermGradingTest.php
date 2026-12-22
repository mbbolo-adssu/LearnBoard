<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Submission;
use App\Models\User;
use App\Support\Grades;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Itcc100Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ITCC 100 on the 18-week semester, and midterm/final term grading. */
class TermGradingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(Itcc100Seeder::class);
    }

    private function course(): Course
    {
        return Course::where('code', 'ITCC 100')->firstOrFail();
    }

    public function test_seeder_can_run_again_without_duplicates(): void
    {
        $this->seed(Itcc100Seeder::class);
        $this->assertSame(1, Course::where('code', 'ITCC 100')->count());
        $this->assertSame(12, $this->course()->modules()->count());
    }

    public function test_syllabus_feature_is_gone(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('syllabus.show'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('courses', 'syllabus'));
        $this->actingAs(User::where('role', 'super_admin')->first())->get(route('courses.show', $this->course()))->assertOk()->assertDontSee('Syllabus');
    }

    public function test_eighteen_week_semester_with_exams_in_weeks_9_and_18(): void
    {
        $c = $this->course();
        $this->assertSame(0, $c->semesterWeek(\Carbon\Carbon::parse('2026-08-09')));
        $this->assertSame(1, $c->semesterWeek(\Carbon\Carbon::parse('2026-08-16 22:00')));
        $this->assertSame(9, $c->semesterWeek(\Carbon\Carbon::parse('2026-10-07')));
        $this->assertSame(18, $c->semesterWeek(\Carbon\Carbon::parse('2026-12-13 20:00')));
        $this->assertSame(19, $c->semesterWeek(\Carbon\Carbon::parse('2026-12-20')));
        $course = $this->course(); // semester starts Monday 10 Aug 2026
        $this->assertSame('2026-10-05', $course->weekStart(9)->toDateString());
        $this->assertSame('2026-12-13', $course->weekEnd(18)->toDateString());
        $this->assertSame('midterm', $course->termOf(null, $course->weekEnd(9)));
        $this->assertSame('final', $course->termOf(null, $course->weekStart(10)));

        $modules = $course->modules()->orderBy('position')->get();
        $this->assertSame(['Midterm Examination', 'Final Examination'], [$modules[6]->title, $modules[11]->title]);
        $this->assertSame('2026-10-05', $modules[6]->available_from->toDateString());
        $this->assertStringStartsWith('Week 18 (Dec 7 – Dec 13)', $modules[11]->summary);
    }

    public function test_semestral_grade_combines_midterm_and_final_term(): void
    {
        $course = $this->course();
        $student = User::where('email', 'student@learnboard.test')->firstOrFail();
        $course->enrollments()->create(['user_id' => $student->id, 'status' => 'active']);
        $make = fn ($cat, $term, $score) => Submission::create([
            'assignment_id' => Assignment::create(['course_id' => $course->id, 'title' => "$cat $term", 'category' => $cat, 'term' => $term, 'points' => 100, 'published' => true])->id,
            'user_id' => $student->id, 'score' => $score, 'graded_at' => now(), 'submitted_at' => now(),
        ]);
        // Midterm: performance task 80, project 100, exam 60 → (80·20 + 100·20 + 60·40) / 80 = 75
        $make('performance_task', 'midterm', 80);
        $make('project', 'midterm', 100);
        $make('exam', 'midterm', 60);
        // Final term: exam 90 only → 90
        $make('exam', 'final', 90);

        $row = Grades::forCourse($course)['rows']->firstWhere('student.id', $student->id);
        // Raw shares of points are 75 and 90; the 50% base grade makes them 87.5 and 95
        $this->assertSame(['midterm' => 87.5, 'final' => 95.0], $row['terms']);
        $this->assertSame(84.0, $row['raw']); // 75·0.4 + 90·0.6
        $this->assertSame(92.0, $row['percent']); // 87.5·0.4 + 95·0.6
        // Term grades 2.00 and 1.25: 2.00·0.4 + 1.25·0.6 = 1.55, transmuted to 1.50
        $this->assertSame(['midterm' => '2.00', 'final' => '1.25'], $row['termGrades']);
        $this->assertSame(['1.50', 'Very Good', 'Passed'], [$row['grade'], $row['rating'], $row['remarks']]);

        // Items without a term go by due date against "midterm ends on"
        $this->assertSame('midterm', $course->termOf(null, now()->setDate(2026, 9, 1)));
        $this->assertSame('final', $course->termOf(null, now()->setDate(2026, 11, 20)));

        $this->actingAs(User::where('role', 'super_admin')->first())->get(route('gradebook.show', $course))->assertOk()
            ->assertSee('Semestral')->assertSee('92%')->assertSee('Very Good')->assertSee('Midterm 40% + Final term 60%');
    }

    public function test_switching_back_to_one_grade(): void
    {
        $course = $this->course();
        $this->actingAs(User::where('role', 'super_admin')->first())->put(route('gradebook.weights', $course), [
            'grading_mode' => 'simple', 'weights' => ['quiz' => 30, 'exam' => 70],
        ])->assertRedirect();
        $this->assertFalse($course->fresh()->usesTerms());
        $this->assertNull(Grades::forCourse($course->fresh())['termWeights']);
    }

    public function test_college_grading_system(): void
    {
        // Sec. 84 table, edge by edge
        $expect = [100 => '1.00', 98 => '1.00', 97 => '1.25', 95 => '1.25', 94 => '1.50', 91 => '1.75', 88 => '2.00', 85 => '2.25', 82 => '2.50', 79 => '2.75', 76 => '3.00', 75 => '3.00', 74 => '4.00', 73 => '4.00', 72 => '5.00', 0 => '5.00'];
        foreach ($expect as $percent => $grade) {
            $this->assertSame($grade, Grades::letter((float) $percent), "percent $percent");
        }
        // Transmutation table edges
        foreach (['1.12' => '1.00', '1.13' => '1.25', '1.62' => '1.50', '1.87' => '1.75', '3.12' => '3.00', '3.13' => '4.00', '4.50' => '4.00', '4.51' => '5.00'] as $n => $grade) {
            $this->assertSame($grade, Grades::transmute((float) $n), $n);
        }
        // 50% base grade: half the points is a passing 75, full marks 100, nothing 50
        $this->assertSame([50.0, 75.0, 100.0], [Grades::adjust(0.0), Grades::adjust(50.0), Grades::adjust(100.0)]);
        $this->assertSame(50.0, Grades::rawPassingPercent());
        $this->assertTrue(Grades::passesRaw(50.0));
        $this->assertFalse(Grades::passesRaw(49.0));
        $this->assertSame(['Excellent', 'Conditional', 'Incomplete', 'Dropped'], [Grades::rating('1.00'), Grades::rating('4.00'), Grades::rating('INC'), Grades::rating('DRP')]);
        $this->assertSame(['Passed', 'Conditional', 'Failed', 'In Progress'], [Grades::remarksOf('3.00'), Grades::remarksOf('4.00'), Grades::remarksOf('5.00'), Grades::remarksOf('IP')]);
        // A weak midterm and a strong final: 5.00 × 0.4 + 1.25 × 0.6 = 2.75
        $this->assertSame('2.75', Grades::termGrade(['midterm' => 60.0, 'final' => 96.0], ['midterm' => 40, 'final' => 60]));
    }

    public function test_criteria_pool_categories_and_marks_replace_grades(): void
    {
        $course = $this->course();
        $teacher = User::where('role', 'super_admin')->first();
        $student = User::where('email', 'student@learnboard.test')->firstOrFail();
        $course->enrollments()->create(['user_id' => $student->id, 'status' => 'active']);

        // Without a laboratory, quizzes and performance tasks share 40% (a performance task alone carries all of it)
        $this->actingAs($teacher)->put(route('gradebook.weights', $course), ['grading_profile' => 'non_lab', 'grading_mode' => 'simple'])->assertRedirect();
        $course = $course->fresh();
        $this->assertSame('non_lab', $course->gradeProfile());
        $this->assertSame('quiz', $course->gradeCategoryOf('performance_task'));
        // Assignments count together with quizzes, with or without a laboratory
        $this->assertSame('quiz', $course->gradeCategoryOf('assignment'));
        $lab = (clone $course)->forceFill(['settings' => array_merge($course->settings ?? [], ['grading_profile' => 'lab'])]);
        $this->assertSame('quiz', $lab->gradeCategoryOf('assignment'));
        $this->assertSame('performance_task', $lab->gradeCategoryOf('performance_task'));
        $this->assertSame(40, $course->gradeWeights()['quiz']);
        $a = Assignment::create(['course_id' => $course->id, 'title' => 'PT', 'category' => 'performance_task', 'points' => 100, 'published' => true]);
        Submission::create(['assignment_id' => $a->id, 'user_id' => $student->id, 'score' => 60, 'graded_at' => now(), 'submitted_at' => now()]);
        $row = Grades::forCourse($course)['rows']->firstWhere('student.id', $student->id);
        $this->assertSame([60.0, 80.0, '2.50'], [$row['raw'], $row['percent'], $row['grade']]);

        // INC replaces the grade; DRP follows dropping; a locked course cannot change marks
        $this->put(route('gradebook.mark', $course), ['user_id' => $student->id, 'mark' => 'INC'])->assertRedirect();
        $row = Grades::forCourse($course)['rows']->firstWhere('student.id', $student->id);
        $this->assertSame(['INC', 'Incomplete'], [$row['grade'], $row['remarks']]);
        $this->put(route('gradebook.mark', $course), ['user_id' => $student->id, 'mark' => 'DRP'])->assertSessionHasErrors('mark');
        $this->put(route('gradebook.mark', $course), ['user_id' => $student->id, 'mark' => ''])->assertRedirect();
        $course->enrollments()->where('user_id', $student->id)->update(['status' => 'dropped']);
        $this->assertSame('DRP', Grades::forCourse($course, collect([$student]))['rows']->firstWhere('student.id', $student->id)['grade']);
        $course->forceFill(['grades_locked_at' => now()])->save();
        $this->put(route('gradebook.mark', $course), ['user_id' => $student->id, 'mark' => 'IP'])->assertForbidden();

        // The student cannot set marks
        $this->actingAs($student)->put(route('gradebook.mark', $course), ['user_id' => $student->id, 'mark' => 'IP'])->assertForbidden();
    }
}
