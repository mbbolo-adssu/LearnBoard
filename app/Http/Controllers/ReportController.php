<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonCompletion;
use App\Models\Program;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\Term;
use App\Models\User;
use App\Support\Csv;
use App\Support\Grades;
use Illuminate\Http\Request;

/** #74–#78 reports with CSV export, #80 at-risk flags. Use the browser's Print → Save as PDF for PDFs. */
class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_if($user->isStudent(), 403);
        $courses = $user->isAdmin() ? Course::where('status', 'active')->orderBy('code')->get() : $user->teachingCourses()->orderBy('code')->get();
        $students = $user->isParent() ? $user->children()->get() : collect();

        return view('reports.index', compact('courses', 'students'));
    }

    public function student(Request $request, User $student)
    {
        $user = $request->user();
        $sharedCourse = $user->isInstructor() && $student->enrolledCourses()->where('instructor_id', $user->id)->exists();
        abort_unless($user->id === $student->id || $user->isAdmin() || $sharedCourse || $user->children()->whereKey($student->id)->exists(), 403);
        if ($user->id !== $student->id) {
            // Accountability for access to education records (RA 10173 Sec. 20-21)
            AuditLog::record('privacy.viewed_student_report', $student);
        }

        $courses = $student->enrolledCourses()->wherePivot('status', 'active')
            ->when($user->isInstructor() && ! $user->isAdmin() && $user->id !== $student->id, fn ($q) => $q->where('instructor_id', $user->id))
            ->with('term:id,name')->get();
        $rows = $courses->map(function (Course $c) use ($student) {
            $sessionIds = AttendanceSession::where('course_id', $c->id)->pluck('id');
            $att = AttendanceRecord::whereIn('attendance_session_id', $sessionIds)->where('user_id', $student->id)->get();
            $result = Grades::forCourse($c, collect([$student]))['rows']->first();
            $percent = $result['percent'] ?? null;

            return [
                'course' => $c,
                'progress' => $c->progressFor($student),
                'percent' => $percent,
                'letter' => $result['grade'] ?? '–',
                'attendance' => AttendanceRecord::rate($att),
                'submitted' => Submission::where('user_id', $student->id)->whereNotNull('submitted_at')->whereHas('assignment', fn ($q) => $q->where('course_id', $c->id))->count(),
                'assignments' => $c->assignments()->where('published', true)->count(),
            ];
        });

        if ($request->query('format') === 'csv') {
            return Csv::download('progress-'.str($student->name)->slug().'.csv', ['Course', 'Term', 'Progress %', 'Grade %', 'Letter', 'Attendance %', 'Submitted', 'Assignments'],
                $rows->map(fn ($r) => [$r['course']->code.' '.$r['course']->title, $r['course']->term?->name, $r['progress'], $r['percent'], $r['letter'], $r['attendance'], $r['submitted'], $r['assignments']]));
        }

        return view('reports.student', compact('student', 'rows'));
    }

    public function course(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $book = Grades::forCourse($course);
        $rows = \App\Support\Insights::courseStudents($course);
        $students = $course->students()->get();
        $lessonIds = $course->lessons()->pluck('id');

        if ($request->query('format') === 'csv') {
            return Csv::download($course->code.'-analytics.csv', ['Student', 'Email', 'Progress %', 'Grade %', 'Grade', 'Absences', 'At risk'],
                $rows->map(fn ($r) => [$r['student']->name, $r['student']->email, $r['progress'], $r['percent'], $r['grade'], $r['absences'], implode('; ', $r['risk'])]));
        }

        $distribution = $rows->countBy(fn ($r) => $r['grade']);
        $engagement = [
            'Lesson completions' => LessonCompletion::whereIn('lesson_id', $lessonIds)->count(),
            'Submissions' => Submission::whereNotNull('submitted_at')->whereHas('assignment', fn ($q) => $q->where('course_id', $course->id))->count(),
            'Quiz attempts' => QuizAttempt::whereNotNull('submitted_at')->whereHas('quiz', fn ($q) => $q->where('course_id', $course->id))->count(),
            'Discussion posts' => $course->threads()->withCount('posts')->get()->sum('posts_count') + $course->threads()->count(),
        ];
        $evaluations = \App\Models\CourseEvaluation::where('course_id', $course->id)->get();

        return view('reports.course', compact('course', 'rows', 'distribution', 'engagement', 'students', 'evaluations') + ['columns' => $book['columns']]);
    }

    public function attendance(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStaff(), 403);
        $courses = $user->isAdmin() ? Course::orderBy('code')->get() : $user->teachingCourses()->orderBy('code')->get();
        $course = $courses->firstWhere('id', (int) $request->query('course')) ?? $courses->first();
        $from = $request->date('from') ?? now()->subMonths(3);
        $to = $request->date('to') ?? now();
        $rows = collect();
        if ($course) {
            $sessions = AttendanceSession::where('course_id', $course->id)->whereBetween('held_on', [$from->toDateString(), $to->toDateString()])
                ->when($request->query('section'), fn ($q, $s) => $q->where('section_id', $s))->pluck('id');
            $records = AttendanceRecord::whereIn('attendance_session_id', $sessions)->get()->groupBy('user_id');
            $rows = $course->students()->get()->map(fn ($s) => ['student' => $s, 'counts' => ($records[$s->id] ?? collect())->countBy('status'), 'total' => $sessions->count()]);
        }
        if ($request->query('format') === 'csv' && $course) {
            return Csv::download($course->code.'-attendance.csv', ['Student', 'Present', 'Late', 'Absent', 'Excused', 'Sessions'],
                $rows->map(fn ($r) => [$r['student']->name, $r['counts']['present'] ?? 0, $r['counts']['late'] ?? 0, $r['counts']['absent'] ?? 0, $r['counts']['excused'] ?? 0, $r['total']]));
        }

        return view('reports.attendance', compact('courses', 'course', 'rows', 'from', 'to'));
    }

    public function enrollment(Request $request)
    {
        $term = $request->query('term') ? Term::find($request->query('term')) : Term::current();
        $base = Enrollment::where('enrollments.status', 'active')->join('courses', 'courses.id', '=', 'enrollments.course_id')->whereNull('courses.deleted_at')
            ->when($term, fn ($q) => $q->where('courses.term_id', $term->id));
        $byProgram = (clone $base)->leftJoin('programs', 'programs.id', '=', 'courses.program_id')
            ->selectRaw("coalesce(programs.code, 'No program') as label, count(distinct enrollments.user_id) as students, count(*) as enrollments")->groupBy('label')->orderBy('label')->get();
        $byCourse = (clone $base)->leftJoin('sections', 'sections.id', '=', 'enrollments.section_id')
            ->selectRaw("courses.code, courses.title, coalesce(sections.name, '–') as section, count(*) as n")->groupBy('courses.code', 'courses.title', 'section')->orderBy('courses.code')->get();

        if ($request->query('format') === 'csv') {
            return Csv::download('enrollment-'.($term?->name ?? 'all').'.csv', ['Course', 'Title', 'Section', 'Students'], $byCourse->map(fn ($r) => [$r->code, $r->title, $r->section, $r->n]));
        }

        return view('reports.enrollment', ['terms' => Term::orderByDesc('starts_on')->get(), 'term' => $term, 'byProgram' => $byProgram, 'byCourse' => $byCourse, 'programs' => Program::count()]);
    }
}
