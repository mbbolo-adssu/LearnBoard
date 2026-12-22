<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Board;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Team boards: one per group, linked to an activity, with members and their share of the work. */
class TeamBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_makes_a_team_board_from_an_activity(): void
    {
        $this->seed(DatabaseSeeder::class);
        $course = Course::where('code', 'CS101')->firstOrFail();
        $teacher = User::findOrFail($course->instructor_id);
        $a = Assignment::create(['course_id' => $course->id, 'title' => 'Group capstone', 'category' => 'project', 'points' => 100, 'published' => true, 'due_at' => now()->addWeeks(3)]);
        $students = $course->students()->orderBy('users.id')->get();
        [$lead, $mate, $outsider] = [$students[0], $students[1], $students[2]];

        $this->actingAs($teacher)->get(route('assignments.show', [$course, $a]))->assertOk()->assertSee('Team boards')->assertSee('Create team board');
        $this->actingAs($lead)->post(route('teams.store', [$course, $a]), ['name' => 'Nope', 'members' => [$lead->id]])->assertForbidden();
        $this->actingAs($teacher)->post(route('teams.store', [$course, $a]), ['name' => 'Team Kape', 'members' => [$lead->id, $mate->id, 999999]])->assertRedirect();

        $board = Board::where('name', 'Team Kape')->firstOrFail();
        $this->assertSame('team', $board->kind);
        $this->assertSame($a->id, $board->assignment_id);
        $this->assertSame(['Plan', 'Build', 'Test and present'], $board->groups()->orderBy('position')->pluck('title')->all());
        $this->assertSame('leader', $board->members()->whereKey($lead->id)->first()->pivot->role);
        $this->assertSame(2, $board->members()->count()); // only students of the course

        // Members can work on the board; other students can look but not edit
        $this->assertTrue($board->canEdit($mate));
        $this->assertFalse($board->canEdit($outsider));
        $person = $board->columns()->where('type', 'person')->first();
        $item = $board->items()->create(['board_group_id' => $board->groups()->first()->id, 'title' => 'Write the brief', 'position' => 1]);
        $item->setValue($person, $mate->id);
        $item->setValue($board->statusColumn(), 'Done');
        $this->actingAs($mate)->get(route('boards.show', $board))->assertOk()
            ->assertSee('Team and contribution')->assertSee('Group capstone')->assertSee('1/1 tasks');
        $this->actingAs($lead)->get(route('assignments.show', [$course, $a]))->assertSee('Your team')->assertSee('Team Kape');

        // Teacher manages membership
        $this->actingAs($outsider)->post(route('teams.members.store', $board), ['user_id' => $outsider->id])->assertForbidden();
        $this->actingAs($teacher)->post(route('teams.members.store', $board), ['user_id' => $outsider->id])->assertRedirect();
        $this->assertTrue($board->fresh()->canEdit($outsider));
        $this->delete(route('teams.members.destroy', [$board, $outsider]))->assertRedirect();
        $this->assertFalse($board->fresh()->canEdit($outsider));
        $this->post(route('teams.members.store', $board), ['user_id' => User::create(['name' => 'Outside Student', 'email' => 'outside'.uniqid().'@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active'])->id])->assertNotFound();
    }

    public function test_boards_page_groups_boards_by_kind(): void
    {
        $this->seed(DatabaseSeeder::class);
        $teacher = User::findOrFail(Course::where('code', 'CS101')->value('instructor_id'));
        $this->actingAs($teacher)->get(route('boards.index'))->assertOk()
            ->assertSeeInOrder(['Course planners', 'Team projects'])->assertSee(route('courses.board', Course::where('code', 'CS101')->first()));

        // A board made for a course from the Boards page is a team board led by its maker
        $course = Course::where('code', 'CS101')->first();
        $this->post(route('boards.store'), ['name' => 'Study group', 'course_id' => $course->id, 'visibility' => 'course'])->assertRedirect();
        $b = Board::where('name', 'Study group')->firstOrFail();
        $this->assertSame('team', $b->kind);
        $this->assertTrue($b->hasMember($teacher));
        $this->post(route('boards.store'), ['name' => 'Personal', 'visibility' => 'private'])->assertRedirect();
        $this->assertSame('general', Board::where('name', 'Personal')->value('kind'));
    }
}
