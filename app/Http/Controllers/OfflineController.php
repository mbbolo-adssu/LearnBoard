<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Course;
use Illuminate\Http\Request;

/** Offline mode: the "Offline and downloads" page, the list of what to save for a course, and a check before sending saved work. */
class OfflineController extends Controller
{
    public function index(Request $request)
    {
        $courses = $request->user()->visibleCourses()->where('status', 'active')->orderBy('code')->get(['id', 'code', 'title']);

        return view('offline.index', ['courses' => $courses]);
    }

    /** Pages and files of one course that can be kept on the device: only what this person may open right now. */
    public function course(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $manage = $request->user()->can('manage-course', $course);
        $items = collect([['url' => route('courses.show', $course), 'title' => 'Overview', 'kind' => 'page', 'size' => 0]]);
        $file = function (Attachment $a) {
            $out = [['url' => $a->url(), 'title' => $a->name, 'kind' => 'file', 'size' => (int) $a->size]];
            if ($a->canPreview()) {
                $out[] = ['url' => $a->previewUrl(), 'title' => $a->name.' (preview)', 'kind' => 'preview', 'size' => 0];
                if (preg_match('/\.(pdf|png|jpe?g|gif|webp|mp3|wav|m4a|ogg|oga)$/i', $a->name)) {
                    $out[] = ['url' => $a->url(true), 'title' => $a->name.' (view)', 'kind' => 'preview', 'size' => (int) $a->size];
                }
            }

            return $out;
        };

        foreach ($course->modules()->with('lessons.attachments')->orderBy('position')->get() as $module) {
            if (! $manage && ! $module->isAvailable()) {
                continue;
            }
            foreach ($module->lessons as $lesson) {
                $items->push(['url' => route('lessons.show', [$course, $lesson]), 'title' => $lesson->title, 'kind' => 'page', 'size' => 0]);
                $lesson->attachments->each(fn ($a) => $items->push(...$file($a)));
            }
        }

        $items->push(['url' => route('assignments.index', $course), 'title' => 'Assignments', 'kind' => 'page', 'size' => 0]);
        $course->assignments()->when(! $manage, fn ($q) => $q->where('published', true))->with('attachments')->orderBy('due_at')->get()
            ->each(function ($as) use ($items, $course, $file) {
                $items->push(['url' => route('assignments.show', [$course, $as]), 'title' => $as->title, 'kind' => 'page', 'size' => 0]);
                $as->attachments->each(fn ($a) => $items->push(...$file($a)));
            });

        return response()->json([
            'course' => ['id' => $course->id, 'code' => $course->code, 'title' => $course->title, 'url' => route('courses.show', $course)],
            'items' => $items->values(),
            'total_bytes' => $items->sum('size'),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Before sending saved work: who is signed in, and a fresh security token for the form. */
    public function ping(Request $request)
    {
        return response()->json(['user' => (string) $request->user()->id, 'token' => csrf_token()])->header('Cache-Control', 'private, no-store');
    }
}
