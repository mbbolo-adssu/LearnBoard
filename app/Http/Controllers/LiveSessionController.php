<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LiveSession;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #56 schedule online classes, #57 one-click join, #59 recordings. */
class LiveSessionController extends Controller
{
    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $live = $course->liveSessions()->create($this->validated($request));
        Notify::send($course->students()->get(), 'Online class: '.$live->title, $live->starts_at->format('D, M j · g:i A').' on '.LiveSession::PROVIDERS[$live->provider], route('courses.show', $course), 'announcement');

        return back()->with('status', 'Online class scheduled.');
    }

    public function update(Request $request, Course $course, LiveSession $live)
    {
        $this->authorize('manage-course', $course);
        abort_unless($live->course_id === $course->id, 404);
        $live->update($request->validate(['recording_url' => ['nullable', 'url:https', 'max:2000']]));

        return back()->with('status', 'Recording link saved.');
    }

    public function destroy(Course $course, LiveSession $live)
    {
        $this->authorize('manage-course', $course);
        abort_unless($live->course_id === $course->id, 404);
        $live->delete();

        return back()->with('status', 'Online class removed.');
    }

    public function join(Course $course, LiveSession $live)
    {
        $this->authorize('view-course', $course);
        abort_unless($live->course_id === $course->id, 404);

        return redirect()->away($live->join_url);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'provider' => ['required', Rule::in(array_keys(LiveSession::PROVIDERS))],
            'join_url' => ['required', 'url:https', 'max:2000'],
            'starts_at' => ['required', 'date', \App\Support\Deadline::rule()],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
        ]);
    }
}
