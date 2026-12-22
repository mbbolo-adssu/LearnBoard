<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Support\Csv;
use App\Support\Grades;
use Illuminate\Http\Request;

/** #50 gradebook, #51 weights and scale, #53 export, #54 lock. */
class GradebookController extends Controller
{
    public function show(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $user = $request->user();
        $manage = $user->can('manage-course', $course);
        $students = match (true) {
            $manage => null,
            $user->isParent() => $user->children()->whereIn('users.id', $course->enrollments()->pluck('user_id'))->get(),
            default => collect([$user]),
        };
        $book = Grades::forCourse($course, $students);

        return view('gradebook.show', $book + ['course' => $course, 'manage' => $manage]);
    }

    public function export(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $book = Grades::forCourse($course);
        $header = array_merge(['Student', 'Email', 'Student no.'], $book['columns']->map(fn ($c) => $c['title'].' (/'.$c['points'].')')->all(), $course->usesTerms() ? ['Midterm %', 'Final term %', 'Semestral %', 'Grade', 'Remarks'] : ['Final %', 'Grade', 'Remarks']);
        $rows = $book['rows']->map(fn ($r) => array_merge(
            [$r['student']->name, $r['student']->email, $r['student']->student_number],
            $book['columns']->map(fn ($c) => $r['scores'][$c['key']] ?? '')->all(),
            $r['terms'] !== null ? [$r['terms']['midterm'] ?? '', $r['terms']['final'] ?? ''] : [],
            [$r['percent'] ?? '', $r['grade'], $r['remarks']]
        ));
        AuditLog::record('grades.exported', $course);

        return Csv::download($course->code.'-grades-'.now()->format('Ymd').'.csv', $header, $rows);
    }

    public function weights(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades are locked.');
        $data = $request->validate([
            'weights' => ['nullable', 'array'], 'weights.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grading_profile' => ['nullable', 'in:non_lab,lab,custom'],
            'grading_mode' => ['nullable', 'in:simple,term'],
            'term_weights' => ['nullable', 'array'], 'term_weights.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'midterm_ends_on' => ['nullable', 'date'],
        ]);
        $profile = $data['grading_profile'] ?? 'custom';
        $weights = $profile === 'custom'
            ? collect($data['weights'] ?? [])->only(array_keys(Course::GRADE_CATEGORIES))->map(fn ($w) => (float) $w)->all()
            : Course::GRADE_PROFILES[$profile]['weights'];
        $settings = ['weights' => $weights, 'grading_profile' => $profile, 'grading_mode' => $data['grading_mode'] ?? 'simple'];
        if ($settings['grading_mode'] === 'term') {
            $settings['term_weights'] = collect($data['term_weights'] ?? [])->only(array_keys(Course::TERMS))->map(fn ($w) => (float) $w)->all() + ['midterm' => 40, 'final' => 60];
            $settings['midterm_ends_on'] = $data['midterm_ends_on'] ?? null;
        }
        $course->update(['settings' => array_merge($course->settings ?? [], $settings)]);
        AuditLog::record('grades.weights', $course, $settings);

        return back()->with('status', 'Weights saved.');
    }

    /** INC / IP instead of a grade (Dropped comes from the enrollment). */
    public function mark(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades are locked.');
        $data = $request->validate(['user_id' => ['required', 'integer'], 'mark' => ['nullable', 'in:INC,IP']]);
        $enrollment = $course->enrollments()->where('user_id', $data['user_id'])->firstOrFail();
        $enrollment->update(['grade_mark' => $data['mark'] ?: null]);
        AuditLog::record('grades.mark', $course, ['user_id' => $enrollment->user_id, 'mark' => $data['mark'] ?: null]);

        if ($request->expectsJson()) {
            return response()->json(\App\Support\ClassRecord::payload($course, $enrollment->user_id));
        }

        return back()->with('status', $data['mark'] ? 'Marked '.$data['mark'].' ('.Grades::MARKS[$data['mark']].').' : 'Mark removed.');
    }

    public function lock(Request $request, Course $course)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $course->forceFill(['grades_locked_at' => $course->grades_locked_at ? null : now()])->save();
        AuditLog::record($course->grades_locked_at ? 'grades.locked' : 'grades.unlocked', $course);

        return back()->with('status', $course->grades_locked_at ? 'Grades are final and locked.' : 'Grades unlocked.');
    }
}
