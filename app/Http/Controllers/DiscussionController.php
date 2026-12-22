<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\DiscussionThread;
use App\Support\Notify;
use Illuminate\Http\Request;

/** #64 threaded course discussions with @mentions (#63). */
class DiscussionController extends Controller
{
    public function index(Course $course)
    {
        $this->authorize('view-course', $course);
        $threads = $course->threads()->with('author:id,name')->withCount('posts')->orderByDesc('pinned')->latest('updated_at')->paginate(20);

        return view('discussions.index', compact('course', 'threads'));
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        abort_if($request->user()->isParent(), 403);
        $thread = $course->threads()->create($request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000']]) + ['user_id' => $request->user()->id]);
        $this->mentions($course, $thread->body, $thread);

        return redirect()->route('discussions.show', [$course, $thread]);
    }

    public function show(Course $course, DiscussionThread $thread)
    {
        $this->authorize('view-course', $course);
        abort_unless($thread->course_id === $course->id, 404);
        $posts = $thread->posts()->with('author:id,name,role')->get();

        return view('discussions.show', ['course' => $course, 'thread' => $thread->load('author'), 'posts' => $posts->whereNull('parent_id'), 'replies' => $posts->whereNotNull('parent_id')->groupBy('parent_id')]);
    }

    public function reply(Request $request, Course $course, DiscussionThread $thread)
    {
        $this->authorize('view-course', $course);
        abort_unless($thread->course_id === $course->id, 404);
        abort_if($request->user()->isParent(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:20000'], 'parent_id' => ['nullable', 'integer']]);
        if (! empty($data['parent_id'])) {
            abort_unless($thread->posts()->whereKey($data['parent_id'])->exists(), 422);
        }
        $thread->posts()->create($data + ['user_id' => $request->user()->id]);
        $thread->touch();
        Notify::send($thread->author, $request->user()->name.' replied: '.$thread->title, mb_substr($data['body'], 0, 200), route('discussions.show', [$course, $thread]), 'message');
        $this->mentions($course, $data['body'], $thread);

        return back()->with('status', 'Reply posted.');
    }

    public function pin(Course $course, DiscussionThread $thread)
    {
        $this->authorize('manage-course', $course);
        abort_unless($thread->course_id === $course->id, 404);
        $thread->update(['pinned' => ! $thread->pinned]);

        return back();
    }

    public function destroy(Request $request, Course $course, DiscussionThread $thread)
    {
        abort_unless($thread->course_id === $course->id, 404);
        abort_unless($request->user()->can('manage-course', $course) || $thread->user_id === $request->user()->id, 403);
        $thread->delete();

        return redirect()->route('discussions.index', $course)->with('status', 'Thread removed.');
    }

    private function mentions(Course $course, string $text, DiscussionThread $thread): void
    {
        if (str_contains($text, '@')) {
            $people = $course->students()->get()->push($course->instructor)->filter();
            Notify::mentions($text, $people, request()->user()->name.' mentioned you in '.$course->code, route('discussions.show', [$course, $thread]));
        }
    }
}
