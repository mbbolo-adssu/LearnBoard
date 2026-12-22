<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\MediaFile;
use App\Models\Module;
use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** #34 modules and lessons, #35 content types, #37 progress, #39 release dates. */
class LessonController extends Controller
{
    public function storeModule(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:2000'], 'available_from' => ['nullable', 'date']]);
        $course->modules()->create($data + ['position' => (int) $course->modules()->max('position') + 1]);

        return back()->with('status', 'Module added.');
    }

    public function updateModule(Request $request, Course $course, Module $module)
    {
        $this->authorize('manage-course', $course);
        abort_unless($module->course_id === $course->id, 404);
        if ($request->has('direction')) {
            $this->swap($course->modules()->get(), $module, $request->input('direction'));

            return back();
        }
        $module->update($request->validate(['title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:2000'], 'available_from' => ['nullable', 'date']]));

        return back()->with('status', 'Module saved.');
    }

    public function destroyModule(Course $course, Module $module)
    {
        $this->authorize('manage-course', $course);
        abort_unless($module->course_id === $course->id, 404);
        $module->delete();

        return back()->with('status', 'Module deleted.');
    }

    public function create(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);

        return view('lessons.form', ['course' => $course, 'lesson' => new Lesson(['module_id' => $request->query('module'), 'type' => 'text']), 'library' => $this->library($course)]);
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $this->validated($request, $course);
        $data['position'] = (int) Lesson::where('module_id', $data['module_id'])->max('position') + 1;
        $lesson = Lesson::create($data);
        Attachments::sync($lesson, $request, $course, 'lessons/'.$course->id);

        return redirect()->route('lessons.show', [$course, $lesson])->with('status', 'Lesson saved.');
    }

    public function show(Request $request, Course $course, Lesson $lesson)
    {
        $this->authorize('view-course', $course);
        abort_unless($lesson->module->course_id === $course->id, 404);
        $manage = $request->user()->can('manage-course', $course);
        abort_if(! $manage && ! $lesson->module->isAvailable(), 403, 'This module opens on '.$lesson->module->available_from?->format('M j, Y').'.');
        $all = $course->modules()->with('lessons')->get()->flatMap->lessons->values();
        $index = $all->search(fn ($l) => $l->id === $lesson->id);

        return view('lessons.show', [
            'course' => $course, 'lesson' => $lesson, 'manage' => $manage,
            'done' => $lesson->isCompletedBy($request->user()),
            'prev' => $index > 0 ? $all[$index - 1] : null,
            'next' => $all[$index + 1] ?? null,
        ]);
    }

    public function edit(Course $course, Lesson $lesson)
    {
        $this->authorize('manage-course', $course);
        abort_unless($lesson->module->course_id === $course->id, 404);

        return view('lessons.form', ['course' => $course, 'lesson' => $lesson, 'library' => $this->library($course)]);
    }

    public function update(Request $request, Course $course, Lesson $lesson)
    {
        $this->authorize('manage-course', $course);
        abort_unless($lesson->module->course_id === $course->id, 404);
        if ($request->has('direction')) {
            $this->swap($lesson->module->lessons()->get(), $lesson, $request->input('direction'));

            return back();
        }
        $lesson->update($this->validated($request, $course, $lesson));
        Attachments::sync($lesson, $request, $course, 'lessons/'.$course->id);

        return redirect()->route('lessons.show', [$course, $lesson])->with('status', 'Lesson saved.');
    }

    public function destroy(Course $course, Lesson $lesson)
    {
        $this->authorize('manage-course', $course);
        abort_unless($lesson->module->course_id === $course->id, 404);
        $lesson->delete();

        return redirect()->route('courses.show', $course)->with('status', 'Lesson deleted.');
    }

    public function complete(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($course->hasStudent($request->user()) && $lesson->module->course_id === $course->id, 403);
        if ($request->boolean('undo')) {
            LessonCompletion::where('lesson_id', $lesson->id)->where('user_id', $request->user()->id)->delete();
        } else {
            LessonCompletion::firstOrCreate(['lesson_id' => $lesson->id, 'user_id' => $request->user()->id], ['completed_at' => now()]);
        }
        $progress = $course->progressFor($request->user());

        return back()->with('status', $progress === 100 ? 'Course complete. Nice work.' : 'Progress saved: '.$progress.'% done.');
    }

    private function validated(Request $request, Course $course, ?Lesson $lesson = null): array
    {
        $data = $request->validate([
            'module_id' => ['required', Rule::exists('modules', 'id')->where('course_id', $course->id)],
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(array_keys(Lesson::TYPES))],
            'body' => ['nullable', 'string', 'max:200000'],
            'url' => ['nullable', 'required_if:type,video', 'url:https,http', 'max:2000'],
        ] + Attachments::rules(), ['url.required_if' => 'A video lesson needs the video link (YouTube, Vimeo or Google Drive). Video files are not uploaded.']);
        // Rich text is stored as plain text with line breaks; Blade escapes it on output.
        $data = \Illuminate\Support\Arr::except($data, Attachments::FIELDS);

        return $data;
    }

    /** #36 media library: files the user uploaded or files already used in this course. */
    private function library(Course $course)
    {
        return Attachments::library($course);
    }

    private function swap($siblings, $model, string $direction): void
    {
        $siblings = $siblings->values();
        $i = $siblings->search(fn ($m) => $m->id === $model->id);
        $j = $direction === 'up' ? $i - 1 : $i + 1;
        if ($i === false || ! isset($siblings[$j])) {
            return;
        }
        foreach ($siblings as $k => $m) {
            $m->position = $k;
        }
        [$siblings[$i]->position, $siblings[$j]->position] = [$siblings[$j]->position, $siblings[$i]->position];
        $siblings[$i]->save();
        $siblings[$j]->save();
    }
}
