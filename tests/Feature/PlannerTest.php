<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Board;
use App\Models\Course;
use App\Models\Submission;
use App\Models\User;
use App\Support\CoursePlanner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The course planner (the Board tab): the semester week by week, built from the course itself, plus the teacher's to-dos. */
class PlannerTest extends TestCase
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

    private function activity(int $week, string $title = 'Planner check activity'): Assignment
    {
        return Assignment::create(['course_id' => $this->course->id, 'title' => $title, 'category' => 'assignment', 'points' => 20, 'published' => true,
            'due_at' => $this->course->weekStart($week)->copy()->addDays(2)->setTime(23, 59)]);
    }

    private function card(array $plan, string $id): ?array
    {
        foreach ($plan['weeks'] as $n => $w) {
            foreach ($w['cards'] as $c) {
                if ($c['id'] === $id) {
                    return $c + ['_week' => $n];
                }
            }
        }

        return null;
    }

    public function test_cards_come_from_the_course_and_follow_due_dates(): void
    {
        $a = $this->activity(2);
        $plan = (new CoursePlanner($this->course, $this->teacher))->build();
        $this->assertSame(2, $this->card($plan, 'a'.$a->id)['_week']);
        $this->assertCount(18, array_filter(array_keys($plan['weeks']), fn ($n) => $n >= 1 && $n <= 18));

        $a->update(['due_at' => $this->course->weekStart(7)->copy()->addDay()]); // nothing to update on the board by hand
        $plan = (new CoursePlanner($this->course, $this->teacher))->build();
        $this->assertSame(7, $this->card($plan, 'a'.$a->id)['_week']);
    }

    public function test_teacher_sees_class_numbers_and_student_sees_own_status(): void
    {
        $a = $this->activity(1, 'Missing work check');
        $class = $this->course->students()->count();
        Submission::create(['assignment_id' => $a->id, 'user_id' => $this->course->students()->where('users.id', '!=', $this->student->id)->first()->id, 'body' => 'Mine', 'submitted_at' => now()]);

        $this->actingAs($this->teacher)->get(route('courses.board', $this->course))->assertOk()
            ->assertSee('Course planner')->assertSee('Missing work check')->assertSee('1/'.$class.' submitted')->assertSee('1 to grade')->assertSee('Add a to-do');

        $this->actingAs($this->student)->get(route('courses.board', $this->course))->assertOk()
            ->assertSee('Missing work check')->assertSee('Missing')->assertDontSee('Add a to-do');
        Submission::create(['assignment_id' => $a->id, 'user_id' => $this->student->id, 'body' => 'Mine too', 'submitted_at' => now(), 'is_late' => true]);
        $card = $this->card((new CoursePlanner($this->course, $this->student, $this->student))->build(), 'a'.$a->id);
        $this->assertSame('Submitted late', $card['state']);
        $this->assertTrue($card['done']);
    }

    public function test_teacher_to_dos_live_on_the_planner_board_and_stay_private(): void
    {
        $this->actingAs($this->teacher)->post(route('planner.todos.store', $this->course), ['title' => 'Print the quiz papers', 'week' => 3])
            ->assertRedirect(route('courses.board', $this->course).'#week-3');
        $board = (new CoursePlanner($this->course, $this->teacher))->planBoard();
        $item = $board->items()->where('title', 'Print the quiz papers')->firstOrFail();
        $this->assertSame('Week 3', $item->group->title);
        $this->assertSame($this->course->weekStart(3)->copy()->addDays(4)->toDateString(), (string) $item->value($board->dateColumn()));
        $this->get(route('courses.board', $this->course))->assertSee('Print the quiz papers');

        $this->patchJson(route('planner.todos.toggle', [$this->course, $item]))->assertOk()->assertJson(['done' => true]);
        $this->assertSame('Done', $item->fresh()->value($board->statusColumn()));

        // Students never see the teacher's to-dos and cannot add or change them
        $this->actingAs($this->student)->get(route('courses.board', $this->course))->assertOk()->assertDontSee('Print the quiz papers');
        $this->post(route('planner.todos.store', $this->course), ['title' => 'Nope', 'week' => 2])->assertForbidden();
        $this->patchJson(route('planner.todos.toggle', [$this->course, $item]))->assertForbidden();
        $this->delete(route('planner.todos.destroy', [$this->course, $item]))->assertForbidden();

        // A team board item is not a planner to-do
        $team = Board::where('kind', 'team')->where('course_id', $this->course->id)->firstOrFail();
        $other = $team->items()->create(['board_group_id' => $team->groups()->value('id'), 'title' => 'Team task', 'position' => 1]);
        $this->actingAs($this->teacher)->delete(route('planner.todos.destroy', [$this->course, $other]))->assertNotFound();

        $this->delete(route('planner.todos.destroy', [$this->course, $item]))->assertRedirect();
        $this->assertSoftDeleted($item);
    }

    public function test_parent_sees_their_childs_roadmap(): void
    {
        $parent = User::where('role', 'parent')->whereHas('children', fn ($q) => $q->whereKey($this->student->id))->first();
        if (! $parent) {
            $this->markTestSkipped('The seeder links no parent to the demo student.');
        }
        $this->activity(1, 'Child roadmap check');
        $this->actingAs($parent)->get(route('courses.board', $this->course))->assertOk()
            ->assertSee('Child roadmap check')->assertSee('Missing')->assertDontSee('Add a to-do');
    }

    public function test_outsiders_cannot_open_the_planner(): void
    {
        $outsider = User::create(['name' => 'Outside Student', 'email' => 'outside'.uniqid().'@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();
        $this->actingAs($outsider)->get(route('courses.board', $this->course))->assertForbidden();
    }
}
