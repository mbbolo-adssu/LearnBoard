<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #12 sections, #13 enrollment (manual, bulk, by code). */
class EnrollmentController extends Controller
{
    public function index(Course $course)
    {
        $this->authorize('view-course', $course);
        $enrollments = $course->enrollments()->with('user:id,name,email,student_number,status', 'section:id,name')
            ->get()->sortBy('user.name');

        return view('courses.people', [
            'course' => $course->load('instructor', 'sections'),
            'enrollments' => $enrollments,
            'manage' => auth()->user()->can('manage-course', $course),
        ]);
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate([
            'emails' => ['required', 'string', 'max:20000'],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('course_id', $course->id)],
        ]);
        $emails = collect(preg_split('/[\s,;]+/', strtolower($data['emails'])))->filter()->unique();
        $students = User::whereIn('email', $emails)->where('role', 'student')->get();
        $added = 0;
        foreach ($students as $student) {
            $enrollment = Enrollment::firstOrNew(['course_id' => $course->id, 'user_id' => $student->id]);
            if (! $enrollment->exists || $enrollment->status !== 'active') {
                $added++;
            }
            $enrollment->fill(['status' => 'active', 'section_id' => $data['section_id'] ?? $enrollment->section_id])->save();
        }
        Notify::send($students, 'You were enrolled in '.$course->code, $course->title, route('courses.show', $course), 'announcement');
        AuditLog::record('enrollment.bulk', $course, ['added' => $added]);
        $missing = $emails->diff($students->pluck('email')->map(fn ($e) => strtolower($e)));

        return back()->with('status', "Enrolled {$added} student(s).".($missing->isNotEmpty() ? ' Not found or not students: '.$missing->take(10)->implode(', ') : ''));
    }

    public function join(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();
        abort_unless($user->isStudent(), 403, 'Only students can join with a code.');
        $course = Course::where('enrollment_code', strtoupper(trim($data['code'])))->where('status', 'active')->first();
        if (! $course || ! $course->setting('self_enroll', true)) {
            return back()->withErrors(['code' => 'That code does not match an open course.']);
        }
        Enrollment::updateOrCreate(['course_id' => $course->id, 'user_id' => $user->id], ['status' => 'active']);
        AuditLog::record('enrollment.joined', $course);

        return redirect()->route('courses.show', $course)->with('status', 'You joined '.$course->title.'.');
    }

    public function update(Request $request, Course $course, Enrollment $enrollment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($enrollment->course_id === $course->id, 404);
        $data = $request->validate([
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('course_id', $course->id)],
            'status' => ['required', Rule::in(['active', 'dropped'])],
        ]);
        $enrollment->update($data);

        return back()->with('status', 'Enrollment updated.');
    }

    public function destroy(Course $course, Enrollment $enrollment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($enrollment->course_id === $course->id, 404);
        // Keep the history: drop instead of delete.
        $enrollment->update(['status' => 'dropped']);
        AuditLog::record('enrollment.dropped', $course, ['user_id' => $enrollment->user_id]);

        return back()->with('status', 'Student dropped from the course.');
    }

    public function storeSection(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $course->sections()->create($request->validate(['name' => ['required', 'string', 'max:60']]));

        return back()->with('status', 'Section added.');
    }

    public function destroySection(Course $course, Section $section)
    {
        $this->authorize('manage-course', $course);
        abort_unless($section->course_id === $course->id, 404);
        $section->delete();

        return back()->with('status', 'Section removed.');
    }
}
