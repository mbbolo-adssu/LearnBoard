<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardItem;
use App\Models\Course;
use App\Models\User;
use App\Support\CoursePlanner;
use Illuminate\Http\Request;

/**
 * The course's Board tab: the course planner (see CoursePlanner) and the instructor's to-dos on it.
 * To-dos are items on the course's planner board, so the full board (table, kanban, automations) still works on them.
 */
class PlannerController extends Controller
{
    public function show(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $user = $request->user();
        $student = null;
        $children = collect();
        if ($course->hasStudent($user)) {
            $student = $user;
        } elseif ($user->isParent()) {
            $children = $course->students()->whereIn('users.id', $user->children()->pluck('users.id'))->get();
            $student = $children->firstWhere('id', (int) $request->query('child')) ?? $children->first();
        }
        $planner = new CoursePlanner($course, $user, $student);
        $plan = $planner->build();

        return view('courses.planner', [
            'course' => $course->load('term'), 'plan' => $plan, 'planner' => $planner, 'manage' => $planner->managing(),
            'student' => $student, 'children' => $children, 'planBoard' => $planner->planBoard(),
            'teams' => $course->boards()->where('kind', 'team')->where('is_template', false)->with('members:id,name', 'assignment:id,title')->orderBy('name')->get()
                ->filter(fn (Board $b) => $b->canView($user))->values(),
        ]);
    }

    public function storeTodo(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'week' => ['required', 'integer', 'min:0', 'max:'.(Course::SEMESTER_WEEKS + 1)],
            'due' => ['nullable', 'date'],
        ]);
        $board = (new CoursePlanner($course, $request->user()))->planBoard() ?? app(CourseController::class)->createCourseBoard($course, $request->user());
        $board->load('columns');
        $week = (int) $data['week'];
        $title = match (true) { $week === 0 => 'Before the semester', $week > Course::SEMESTER_WEEKS => 'After the semester', default => 'Week '.$week };
        $group = $board->groups()->firstOrCreate(['title' => $title], [
            'color' => in_array($week, [Course::MIDTERM_EXAM_WEEK, Course::FINAL_EXAM_WEEK], true) ? '#C0362C' : ['#0B5D1E', '#C8961A', '#3A8D4B'][$week % 3],
            'position' => (int) $board->groups()->max('position') + 1,
        ]);
        $item = $board->items()->create(['board_group_id' => $group->id, 'title' => $data['title'], 'position' => (int) $group->items()->max('position') + 1, 'created_by' => $request->user()->id]);
        // Due: the date given, or the Friday of that week
        $due = $data['due'] ?? ($week >= 1 && $week <= Course::SEMESTER_WEEKS ? $course->weekStart($week)?->addDays(4)->toDateString() : null);
        if ($c = $board->statusColumn()) {
            $item->setValue($c, 'Not started');
        }
        if ($c = $board->columns->firstWhere('type', 'person')) {
            $item->setValue($c, $request->user()->id);
        }
        if ($due && ($c = $board->dateColumn())) {
            $item->setValue($c, $due);
        }
        $board->log('Added to-do "'.$item->title.'"', $item);

        return redirect(route('courses.board', $course).'#week-'.$week)->with('status', 'To-do added.');
    }

    public function toggleTodo(Request $request, Course $course, BoardItem $item)
    {
        $this->authorize('manage-course', $course);
        $board = $this->ownBoard($course, $item);
        $status = $board->statusColumn();
        abort_unless($status, 404);
        $done = $item->value($status) !== 'Done';
        $item->setValue($status, $done ? 'Done' : 'Not started');
        $board->log('Status → '.($done ? 'Done' : 'Not started'), $item);

        return $request->expectsJson() ? response()->json(['done' => $done]) : back();
    }

    public function destroyTodo(Course $course, BoardItem $item)
    {
        $this->authorize('manage-course', $course);
        $board = $this->ownBoard($course, $item);
        $item->delete();
        $board->log('Deleted to-do "'.$item->title.'"');

        return back()->with('status', 'To-do deleted.');
    }

    private function ownBoard(Course $course, BoardItem $item): Board
    {
        $board = $item->board;
        abort_unless($board && $board->course_id === $course->id && $board->isPlanner(), 404);
        $board->load('columns');

        return $board;
    }
}
