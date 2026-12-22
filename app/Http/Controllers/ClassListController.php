<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Csv;
use App\Support\GradeSheet;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Class lists in the registrar's grade sheet format:
 * import students (and optionally the course) from it, and export a course's final grades back into it.
 */
class ClassListController extends Controller
{
    /** Blank template, as .xlsx (the grade sheet layout) or .csv (one header row). */
    public function template(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);
        if ($request->query('format') === 'csv') {
            return Csv::download('class-list-template.csv', ['No.', 'Student ID', 'Last name', 'First name', 'MI', 'Sex', 'Course & Year', 'Email'], []);
        }

        return response(GradeSheet::toXlsx(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="grade-sheet-template.xlsx"',
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStaff(), 403);

        return view('class-lists.import', [
            'courses' => $this->manageableCourses($user),
            'selected' => (int) $request->query('course'),
        ]);
    }

    public function preview(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStaff(), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'course_id' => ['nullable', 'regex:/^(new|[0-9]+)$/'],
        ], ['file.extensions' => 'Upload the grade sheet as .xlsx or .csv.']);
        $courseId = (string) ($data['course_id'] ?? '');
        if ($courseId === '' && ! $user->isAdmin()) {
            return back()->withErrors(['course_id' => 'Choose the course these students are in.'])->withInput();
        }
        if ($courseId !== '' && $courseId !== 'new') {
            $course = Course::findOrFail((int) $courseId);
            $this->authorize('manage-course', $course);
        }

        try {
            $parsed = GradeSheet::read($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }
        if ($courseId === 'new' && (empty($parsed['meta']['code']) || empty($parsed['meta']['title']))) {
            return back()->withErrors(['course_id' => 'The sheet has no Course No. and Descriptive Title, so a course cannot be made from it. Pick an existing course instead.'])->withInput();
        }

        $token = Str::random(20);
        // Kept in the session only (never written to disk) until the import is confirmed or the session ends.
        $request->session()->put('classlist.'.$token, [
            'course_id' => $courseId,
            'file' => Str::limit($request->file('file')->getClientOriginalName(), 120),
            'parsed' => $parsed,
        ]);

        return redirect()->route('class-lists.review', $token);
    }

    public function review(Request $request, string $token)
    {
        [$upload, $course] = $this->upload($request, $token);

        return view('class-lists.review', [
            'token' => $token,
            'upload' => $upload,
            'course' => $course,
            'meta' => $upload['parsed']['meta'],
            'rows' => $this->plan($upload['parsed']['rows'], $course),
            'errors_list' => $upload['parsed']['errors'],
        ]);
    }

    public function confirm(Request $request, string $token)
    {
        $actor = $request->user();
        [$upload, $course] = $this->upload($request, $token);
        $meta = $upload['parsed']['meta'];
        $rows = $this->plan($upload['parsed']['rows'], $course);
        $invite = $request->boolean('invite');
        $applyMeta = $request->boolean('apply_meta');

        $result = DB::transaction(function () use ($rows, $course, $meta, $actor, $applyMeta, $upload) {
            if ($upload['course_id'] === 'new') {
                abort_unless($actor->isStaff(), 403);
                $course = Course::create([
                    'code' => Str::limit($meta['code'], 30, ''),
                    'title' => Str::limit($meta['title'], 200, ''),
                    'instructor_id' => $actor->isInstructor() ? $actor->id : null,
                    'settings' => ['self_enroll' => false, 'ai_enabled' => true],
                ]);
                app(CourseController::class)->createCourseBoard($course, $actor);
                AuditLog::record('course.created', $course, ['source' => 'grade sheet']);
                $applyMeta = true;
            }
            if ($course && $applyMeta) {
                $settings = $course->settings ?? [];
                foreach (['class_block', 'semester', 'academic_year', 'schedule', 'gradesheet_id'] as $key) {
                    if (! empty($meta[$key])) {
                        $settings[$key] = Str::limit($meta[$key], 300, '');
                    }
                }
                $course->forceFill(['settings' => $settings])->save();
            }

            $created = collect();
            $enrolled = collect();
            $updated = 0;
            foreach ($rows as $row) {
                if ($row['status'] === 'error') {
                    continue;
                }
                $fields = array_filter([
                    'last_name' => $row['last_name'], 'first_name' => $row['first_name'], 'middle_initial' => $row['middle_initial'],
                    'sex' => $row['sex'], 'year_section' => $row['year_section'], 'student_number' => $row['student_number'],
                ], fn ($v) => $v !== null && $v !== '');
                if ($row['user']) {
                    $user = $row['user'];
                    $missing = array_filter($fields, fn ($v, $k) => blank($user->{$k}), ARRAY_FILTER_USE_BOTH);
                    if ($missing) {
                        $user->fill($missing)->save(); // only fill blanks; never overwrite what the student or registrar already set
                        $updated++;
                    }
                } else {
                    $user = User::create($fields + [
                        'name' => $row['name'], 'email' => $row['email'], 'role' => 'student', 'status' => 'active', 'password' => Str::password(32),
                    ]);
                    $user->forceFill(['email_verified_at' => now()])->save(); // the registrar's list vouches for school emails
                    $created->push($user);
                }
                if ($course) {
                    $enrollment = Enrollment::firstOrNew(['course_id' => $course->id, 'user_id' => $user->id]);
                    if (! $enrollment->exists || $enrollment->status !== 'active') {
                        $enrollment->fill(['status' => 'active'])->save();
                        $enrolled->push($user);
                    }
                }
            }

            return compact('course', 'created', 'enrolled', 'updated');
        });

        $course = $result['course'];
        if ($invite) {
            foreach ($result['created'] as $user) {
                Password::sendResetLink(['email' => $user->email]);
            }
        }
        if ($course && $result['enrolled']->isNotEmpty()) {
            Notify::send($result['enrolled'], 'You were enrolled in '.$course->code, $course->title, route('courses.show', $course), 'announcement');
        }
        AuditLog::record('classlist.import', $course, [
            'file' => $upload['file'], 'created' => $result['created']->count(), 'enrolled' => $result['enrolled']->count(),
            'updated' => $result['updated'], 'skipped' => collect($rows)->where('status', 'error')->count(), 'invited' => $invite,
        ]);
        $request->session()->forget('classlist.'.$token);

        $message = collect([
            $result['created']->count().' new account(s)',
            $course ? $result['enrolled']->count().' enrolled in '.$course->code : null,
            $result['updated'] ? $result['updated'].' existing account(s) completed' : null,
        ])->filter()->implode(', ').'.';
        $skipped = collect($rows)->where('status', 'error')->count();
        if ($skipped) {
            $message .= " {$skipped} row(s) skipped.";
        }

        return $course
            ? redirect()->route('enrollments.index', $course)->with('status', $message)
            : redirect()->route('admin.users.index')->with('status', $message);
    }

    public function discard(Request $request, string $token)
    {
        $request->session()->forget('classlist.'.$token);

        return redirect()->route('class-lists.create')->with('status', 'Upload discarded.');
    }

    /** Printable grade sheet (A4 landscape, browser print → PDF). */
    public function show(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        AuditLog::record('gradesheet.viewed', $course);

        return view('class-lists.grade-sheet', ['course' => $course, 'sheet' => GradeSheet::build($course)]);
    }

    public function export(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $sheet = GradeSheet::build($course);
        AuditLog::record('gradesheet.exported', $course, ['students' => $sheet['counts']['students']]);
        $name = Str::slug($course->code.' '.$sheet['class_block'].' grade sheet').'.xlsx';

        return response(GradeSheet::toXlsx($sheet), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Save the grade sheet header (semester, schedule, …) for a course. */
    public function details(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate([
            'gradesheet_id' => ['nullable', 'string', 'max:40'],
            'class_block' => ['nullable', 'string', 'max:60'],
            'semester' => ['nullable', 'string', 'max:60'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'schedule' => ['nullable', 'string', 'max:300'],
        ]);
        $course->forceFill(['settings' => array_merge($course->settings ?? [], array_map(fn ($v) => (string) $v, $data))])->save();

        return back()->with('status', 'Grade sheet details saved.');
    }

    private function upload(Request $request, string $token): array
    {
        abort_unless($request->user()->isStaff(), 403);
        $upload = $request->session()->get('classlist.'.$token);
        if (! $upload) {
            abort(redirect()->route('class-lists.create')->withErrors(['file' => 'That upload has expired. Upload the file again.']));
        }
        $course = null;
        if ($upload['course_id'] !== '' && $upload['course_id'] !== 'new') {
            $course = Course::findOrFail((int) $upload['course_id']);
            $this->authorize('manage-course', $course);
        }

        return [$upload, $course];
    }

    /** What will happen to each row: new account, existing account, already enrolled, or skipped (with the reason). */
    private function plan(array $rows, ?Course $course): array
    {
        $emails = collect($rows)->pluck('email')->filter();
        $numbers = collect($rows)->pluck('student_number')->filter();
        $byEmail = User::whereIn('email', $emails)->get()->keyBy(fn ($u) => mb_strtolower($u->email));
        $byNumber = User::whereIn('student_number', $numbers)->get()->groupBy('student_number');
        $enrolled = $course ? Enrollment::where('course_id', $course->id)->where('status', 'active')->pluck('user_id')->flip() : collect();

        return array_map(function ($row) use ($byEmail, $byNumber, $enrolled) {
            $row['user'] = null;
            $row['status'] = 'new';
            if ($row['error']) {
                $row['status'] = 'error';

                return $row;
            }
            $user = $byEmail[$row['email']] ?? null;
            $other = $row['student_number'] !== '' ? ($byNumber[$row['student_number']] ?? collect())->first(fn ($u) => ! $user || $u->id !== $user->id) : null;
            if ($other) {
                $row['status'] = 'error';
                $row['error'] = 'Student ID '.$row['student_number'].' already belongs to '.$other->email;
            } elseif ($user && $user->role !== 'student') {
                $row['status'] = 'error';
                $row['error'] = 'This email belongs to '.(preg_match('/^[aeiou]/i', $user->roleLabel()) ? 'an ' : 'a ').mb_strtolower($user->roleLabel()).' account';
            } elseif ($user && $user->student_number && $row['student_number'] !== '' && $user->student_number !== $row['student_number']) {
                $row['status'] = 'error';
                $row['error'] = 'Account has a different Student ID ('.$user->student_number.')';
            } elseif ($user) {
                $row['user'] = $user;
                $row['status'] = isset($enrolled[$user->id]) ? 'enrolled' : 'existing';
            }

            return $row;
        }, $rows);
    }

    private function manageableCourses(User $user)
    {
        return Course::query()->where('status', 'active')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('instructor_id', $user->id))
            ->orderBy('code')->get(['id', 'code', 'title', 'settings']);
    }
}
