<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Team (group project) boards: created for an activity by the instructor, with named members who can all edit.
 * The board page shows each member's contribution and the progress of each stage.
 */
class TeamBoardController extends Controller
{
    /** Stages and columns every new team board starts with. */
    public const STAGES = [['Plan', '#C8961A'], ['Build', '#0B5D1E'], ['Test and present', '#7C5CFF']];

    public function store(Request $request, Course $course, Assignment $assignment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($assignment->course_id === $course->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'members' => ['required', 'array', 'min:1', 'max:15'],
            'members.*' => ['integer'],
        ]);
        $members = $course->students()->whereIn('users.id', $data['members'])->get();
        abort_if($members->isEmpty(), 422);
        $board = self::make($course, $assignment, $data['name'], $members->all(), $request->user());
        AuditLog::record('board.team_created', $board, ['members' => $members->count()]);

        return redirect()->route('boards.show', $board)->with('status', 'Team board ready. The team can now add their tasks.');
    }

    /** @param User[] $members the first one leads */
    public static function make(Course $course, ?Assignment $assignment, string $name, array $members, User $by): Board
    {
        $board = Board::create(['kind' => 'team', 'name' => $name, 'course_id' => $course->id, 'assignment_id' => $assignment?->id, 'owner_id' => $by->id,
            'visibility' => 'course', 'members_can_edit' => false,
            'description' => $assignment ? 'Team board for '.$assignment->title.'.' : null]);
        foreach (array_values($members) as $i => $m) {
            $board->members()->attach($m->id, ['role' => $i === 0 ? 'leader' : 'member']);
        }
        $board->columns()->createMany([
            ['title' => 'Status', 'type' => 'status', 'position' => 1],
            ['title' => 'Owner', 'type' => 'person', 'position' => 2],
            ['title' => 'Due date', 'type' => 'date', 'position' => 3],
            ['title' => 'Progress', 'type' => 'progress', 'position' => 4],
        ]);
        foreach (self::STAGES as $p => [$title, $color]) {
            $board->groups()->create(['title' => $title, 'color' => $color, 'position' => $p]);
        }
        $board->log('Team board created');

        return $board;
    }

    public function addMember(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        abort_unless($board->isTeam() && $board->course, 404);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $user = $board->course->students()->whereKey($data['user_id'])->firstOrFail();
        $board->members()->syncWithoutDetaching([$user->id => ['role' => $board->members()->exists() ? 'member' : 'leader']]);
        $board->log('Added '.$user->name.' to the team');

        return back()->with('status', $user->name.' added to the team.');
    }

    public function removeMember(Board $board, User $user)
    {
        $this->authorize('manage-board', $board);
        abort_unless($board->isTeam(), 404);
        $board->members()->detach($user->id);
        $board->log('Removed '.$user->name.' from the team');

        return back()->with('status', $user->name.' removed from the team.');
    }
}
