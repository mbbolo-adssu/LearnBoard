<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Attachment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardActivity;
use App\Models\BoardGroup;
use App\Models\BoardItem;
use App\Models\BoardItemUpdate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\LiveSession;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\User;
use App\Support\DummyClassFiles;
use App\Support\Privacy;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fills a course with made-up students and a full semester of work, for trying out the gradebook, grade sheet,
 * dashboards, reports and file previews. Every dummy student has an @dummy.learnboard.test email and a "DM-" Student ID;
 * everything the command creates is listed in the course settings so --remove can take it all out again.
 * Files (slides, handouts, rubrics, student work) are made-up and stored under storage/app/private/dummy/{course id}.
 */
class DummyClass extends Command
{
    protected $signature = 'dummy:class {course=ITCC 100 : Course code} {--students=40 : How many students} {--from=1 : Number of the first dummy student (students with the same number are shared between courses)} {--section=BSIT - 1A : Year and section of new students} {--remove : Delete the dummy data instead}';

    protected $description = 'Fill a course with dummy students, quizzes, exams, activities, grades, attendance and lessons (18-week semester)';

    public const DOMAIN = 'dummy.learnboard.test';

    private const MALE = ['Juan', 'Jose', 'Mark', 'John Paul', 'Christian', 'Carlo', 'Miguel', 'Rafael', 'Kenneth', 'Jerome', 'Bryan', 'Adrian', 'Nathaniel', 'Gabriel', 'Paolo', 'Vincent', 'Ramil', 'Joshua', 'Daniel', 'Emmanuel', 'Lorenzo', 'Angelo'];
    private const FEMALE = ['Maria', 'Ana', 'Kristine', 'Angelica', 'Jasmine', 'Princess', 'Nicole', 'Camille', 'Patricia', 'Andrea', 'Bea', 'Joy', 'Rose', 'Hannah', 'Liza', 'Mae', 'Trisha', 'Sofia', 'Clarisse', 'Erika', 'Janelle', 'Divine'];
    private const LAST = ['Dela Cruz', 'Santos', 'Reyes', 'Garcia', 'Mendoza', 'Torres', 'Villanueva', 'Ramos', 'Aquino', 'Bautista', 'Navarro', 'Salazar', 'Domingo', 'Gonzales', 'Lim', 'Panganiban', 'Manalo', 'Ocampo', 'Pascual', 'Rivera', 'Soriano', 'Tolentino', 'Velasco', 'Yap', 'Zamora', 'Cabrera', 'Dizon', 'Estrada', 'Fajardo', 'Ignacio', 'Lagman', 'Mercado', 'Nepomuceno', 'Quiñones', 'Sarmiento', 'Umali', 'Valdez', 'Agbayani', 'Bacani', 'Ebdane'];

    public function handle(): int
    {
        $course = Course::where('code', $this->argument('course'))->first();
        if (! $course) {
            $this->error('No course with code '.$this->argument('course').'.');

            return self::FAILURE;
        }
        $this->remove($course);
        if ($this->option('remove')) {
            AuditLog::record('dummy.removed', $course);
            $this->info("Dummy data removed from {$course->code}.");

            return self::SUCCESS;
        }
        if (! $course->term?->starts_on) {
            $this->error('The course needs a term with a start date (the 18-week calendar is counted from it).');

            return self::FAILURE;
        }

        mt_srand(2026); // same data every run
        $made = DB::transaction(fn () => $this->generate($course, max(5, min(200, (int) $this->option('students')))));
        $course->forceFill(['settings' => array_merge($course->settings ?? [], ['dummy_data' => $made])])->save();
        AuditLog::record('dummy.generated', $course, collect($made)->map(fn ($ids) => count($ids))->all());

        $this->table(['What', 'How many'], collect($made)->map(fn ($ids, $k) => [str_replace('_', ' ', $k), count($ids)])->values()->all());
        $this->info("Sign in as any dummy student with password LearnBoard2026, e.g. {$this->firstEmail()}.");

        return self::SUCCESS;
    }

    private function generate(Course $course, int $count): array
    {
        // Course-specific content (GE 13, GE 5, ITPC 113); anything else gets the ITCC 100 content
        $content = \App\Support\DummyCourseContent::for($course->code) + [
            'quizzes' => $this->quizzes(), 'activities' => $this->activities(), 'meetings' => [[1, 'LAB'], [2, 'LEC']],
            'live' => [[2, 'Online consultation: Foundations of Computing', 'meet'], [5, 'Online consultation: Operating Systems', 'zoom'], [8, 'Midterm exam review', 'meet'],
                [12, 'Online lecture: Emerging Technologies', 'zoom'], [16, 'Final project consultation', 'meet'], [17, 'Final exam review', 'zoom']],
            'announcements' => $this->announcements(), 'prep' => null, 'projects' => null, 'project_title' => null,
        ];
        $from = max(1, (int) $this->option('from'));
        $section = (string) $this->option('section');
        $teacher = $course->instructor ?? User::where('role', 'super_admin')->first();
        $now = now();
        $week = fn (int $n, int $day = 0, int $hour = 23) => $course->weekStart($n)->copy()->addDays($day)->setTime($hour, 59);
        $made = ['students' => [], 'assignments' => [], 'quizzes' => [], 'attendance_sessions' => [], 'lessons' => [], 'announcements' => [], 'attachments' => [], 'submission_files' => [], 'online_classes' => []];
        $files = new DummyClassFiles($course);
        $dir = self::fileDir($course);
        $put = function (string $folder, string $name, string $bytes) use ($dir): string {
            $path = "{$dir}/{$folder}/".Str::random(24).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
            Storage::disk('local')->put($path, $bytes);

            return $path;
        };
        $attach = function ($model, string $folder, array $file, int $position) use ($put, $teacher, &$made) {
            [$name, $bytes] = $file;
            $name = trim(preg_replace(['/\s*[:\/]\s*/', '/[^\w.\- ]+/u'], [' - ', ''], $name)); // like real uploads: no colons or slashes
            $made['attachments'][] = $model->attachments()->create(['user_id' => $teacher?->id, 'name' => $name, 'path' => $put($folder, $name, $bytes),
                'mime' => null, 'size' => strlen($bytes), 'position' => $position])->id;
        };

        // Students: half male, half female; ability decides how well each one does
        $password = Hash::make('LearnBoard2026');
        $students = [];
        mt_srand(2026 + $from - 1); // the same student number always gets the same name, in every course
        for ($k = 1; $k <= $count; $k++) {
            $i = $from + $k - 1;
            $sex = $i % 2 ? 'male' : 'female';
            $first = $this->pick($sex === 'male' ? self::MALE : self::FEMALE);
            $last = self::LAST[($i * 7) % count(self::LAST)];
            $mi = chr(65 + mt_rand(0, 25));
            $email = strtolower(preg_replace('/[^a-z]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT', substr($first, 0, 1).$last))).str_pad((string) $i, 2, '0', STR_PAD_LEFT).'@'.self::DOMAIN;
            $u = User::where('email', $email)->first() ?? User::create([
                'name' => "{$first} {$mi}. {$last}", 'first_name' => $first, 'middle_initial' => "{$mi}.", 'last_name' => $last, 'sex' => $sex,
                'email' => $email, 'password' => $password, 'role' => 'student', 'status' => 'active',
                'student_number' => sprintf('DM-%06d', $i), 'year_section' => $section,
            ]);
            $u->forceFill(['email_verified_at' => $now, 'privacy_ack_version' => Privacy::noticeVersion(), 'privacy_ack_at' => $now, 'last_login_at' => $week(18)->subDays(mt_rand(0, 20))])->save();
            // ability is the share of points a student earns: most earn 60–98%, about one in nine struggles. With the 50% base grade
            // 50% of the points is a passing 75, so a struggling student lands on 4.00 (conditional) or 5.00 (failure)
            $ability = $k % 9 === 0 ? mt_rand(12, 46) / 100 : mt_rand(60, 98) / 100;
            // The first student who struggles has an incomplete (INC) mark, e.g. for a missing requirement
            Enrollment::updateOrCreate(['course_id' => $course->id, 'user_id' => $u->id], ['status' => $k === $count ? 'dropped' : 'active', 'grade_mark' => $k === 9 ? 'INC' : null]);
            $students[] = ['user' => $u, 'ability' => $ability, 'dropped' => $k === $count];
            $made['students'][] = $u->id;
        }

        mt_srand(crc32($course->code)); // scores differ from course to course, the same every run

        // Quizzes and term exams, with questions and graded attempts
        foreach ($content['quizzes'] as [$title, $wk, $category, $questions]) {
            $due = $week($wk, 4, 17);
            $quiz = Quiz::create(['course_id' => $course->id, 'title' => $title, 'category' => $category, 'term' => $wk <= Course::MIDTERM_EXAM_WEEK ? 'midterm' : 'final',
                'description' => $category === 'exam' ? 'Term examination. One attempt, 60 minutes.' : 'Short quiz on this unit.', 'time_limit_minutes' => $category === 'exam' ? 60 : 15,
                'max_attempts' => 1, 'due_at' => $due, 'published' => true]);
            $made['quizzes'][] = $quiz->id;
            $qs = collect($questions)->values()->map(fn ($q, $pos) => $quiz->questions()->create([
                'type' => count($q[1]) === 2 && $q[1] === ['True', 'False'] ? 'true_false' : 'multiple_choice',
                'prompt' => $q[0], 'options' => $q[1], 'answer' => $q[2], 'points' => $category === 'exam' ? 4 : 2, 'position' => $pos + 1,
            ]));
            foreach ($students as $s) {
                if (($s['dropped'] && $wk > 6) || mt_rand(1, 100) <= 3) {
                    continue; // dropped out, or missed it
                }
                $answers = [];
                $score = 0;
                foreach ($qs as $q) {
                    $right = mt_rand(1, 1000) / 1000 <= min(0.99, $s['ability'] + ($category === 'exam' ? -0.02 : 0.03));
                    $answers[$q->id] = $right ? $q->answer : collect($q->options)->reject(fn ($o) => $o === $q->answer)->random();
                    $score += $right ? $q->points : 0;
                }
                $started = $due->copy()->subDays(mt_rand(0, 3))->setTime(mt_rand(8, 20), mt_rand(0, 59));
                QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $s['user']->id, 'question_order' => $qs->pluck('id')->all(), 'answers' => $answers,
                    'started_at' => $started, 'submitted_at' => $started->copy()->addMinutes(mt_rand(6, $category === 'exam' ? 58 : 14)), 'score' => $score, 'max_score' => $qs->sum('points')]);
            }
        }

        // Performance tasks and requirements/projects from the instructional matrix
        foreach ($content['activities'] as $activity) {
            [$title, $wk, $category, $instructions] = $activity;
            $pool = $activity[4] ?? null;
            $due = $week($wk, 6);
            $a = Assignment::create(['course_id' => $course->id, 'title' => $title, 'category' => $category, 'instructions' => $instructions, 'due_at' => $due,
                'points' => 100, 'allow_late' => true, 'late_penalty_percent' => 10, 'published' => true]);
            $made['assignments'][] = $a->id;
            foreach ($files->activityFiles($a) as $i => $file) {
                $attach($a, 'activities', $file, $i + 1);
            }
            foreach ($students as $s) {
                if (($s['dropped'] && $wk > 6) || mt_rand(1, 100) <= ($s['ability'] < 0.6 ? 25 : 4)) {
                    continue; // not submitted
                }
                $late = mt_rand(1, 100) <= 8;
                $raw = max(40, min(100, (int) round($s['ability'] * 100 + mt_rand(-8, 6))));
                $score = $late ? (int) round($raw * 0.9) : $raw;
                $submitted = $late ? $due->copy()->addDays(mt_rand(1, 3)) : $due->copy()->subDays(mt_rand(0, 4))->setTime(mt_rand(7, 22), mt_rand(0, 59));
                [$fileName, $bytes] = $files->submission($a, $s['user'], $pool);
                $made['submission_files'][] = 1;
                Submission::create(['assignment_id' => $a->id, 'user_id' => $s['user']->id, 'body' => 'Submitted for '.$title.'. My file is attached.', 'link' => null,
                    'file_path' => $put('submissions/'.$a->id, $fileName, $bytes), 'file_name' => $fileName,
                    'submitted_at' => $submitted, 'is_late' => $late, 'score' => $score, 'feedback' => $this->feedback($score),
                    'graded_at' => $submitted->copy()->addDays(mt_rand(2, 6)), 'graded_by' => $teacher?->id]);
            }
        }

        // Attendance: LAB Tuesday and LEC Wednesday, weeks 1–18
        for ($wk = 1; $wk <= Course::SEMESTER_WEEKS; $wk++) {
            foreach ($content['meetings'] as [$day, $kind]) {
                $label = match ($wk) { Course::MIDTERM_EXAM_WEEK => 'Midterm Examination', Course::FINAL_EXAM_WEEK => 'Final Examination', default => "Week {$wk}" };
                $session = AttendanceSession::create(['course_id' => $course->id, 'held_on' => $course->weekStart($wk)->copy()->addDays($day)->toDateString(), 'title' => "{$kind} · {$label}"]);
                $made['attendance_sessions'][] = $session->id;
                $rows = [];
                foreach ($students as $s) {
                    if ($s['dropped'] && $wk > 6) {
                        continue;
                    }
                    $r = mt_rand(1, 100);
                    $absentChance = $s['ability'] < 0.6 ? 18 : 4;
                    $status = $r <= $absentChance ? 'absent' : ($r <= $absentChance + 6 ? 'late' : ($r <= $absentChance + 8 ? 'excused' : 'present'));
                    $rows[] = ['attendance_session_id' => $session->id, 'user_id' => $s['user']->id, 'status' => $status, 'note' => $status === 'excused' ? 'Medical certificate' : null, 'created_at' => $now, 'updated_at' => $now];
                }
                AttendanceRecord::insert($rows);
            }
        }

        // Lessons in each unit module, and who finished them
        foreach ($course->modules()->orderBy('position')->get() as $module) {
            if (str_contains($module->title, 'Examination')) {
                continue;
            }
            $topics = array_map(fn ($t) => rtrim(ucfirst(preg_replace('/^and\s+/', '', $t)), '.'), array_slice(array_map('trim', explode(',', preg_replace('/^.*?·\s*/', '', (string) $module->summary))), 0, 3));
            $unitLessons = [];
            foreach ($topics as $pos => $topic) {
                $lesson = Lesson::create(['module_id' => $module->id, 'title' => $topic, 'type' => 'text', 'position' => (int) $module->lessons()->max('position') + 1,
                    'body' => "## {$topic}\n\nLecture notes for {$module->title}.\n\n- Read the notes before class.\n- Bring questions to the lab session.\n- Check the course plan board for this week's tasks."]);
                $made['lessons'][] = $lesson->id;
                $unitLessons[] = $lesson;
                $rows = [];
                foreach ($students as $s) {
                    if (! ($s['dropped'] && $module->position > 6) && mt_rand(1, 100) <= (int) ($s['ability'] * 100) + 3) {
                        $rows[] = ['lesson_id' => $lesson->id, 'user_id' => $s['user']->id, 'completed_at' => $module->available_from?->copy()->addDays(mt_rand(0, 10)) ?? $now];
                    }
                }
                LessonCompletion::insert($rows);
            }
            // Unit files: slides and a handout on the first lesson, a reading guide on the second, a practice sheet on the third
            if ($unitLessons) {
                $attach($unitLessons[0], 'lessons', $files->slides($module, $topics), 1);
                $attach($unitLessons[0], 'lessons', $files->handout($module, $topics), 2);
                $attach($unitLessons[1] ?? $unitLessons[0], 'lessons', $files->readingGuide($module, $topics), 3);
                if ($sheet = $files->practiceSheet($module)) {
                    $attach($unitLessons[2] ?? $unitLessons[0], 'lessons', $sheet, 4);
                }
            }
        }

        // Online classes: a consultation every few weeks and an exam review before each exam
        foreach ($content['live'] as [$wk, $title, $provider]) {
            $url = $provider === 'meet'
                ? 'https://meet.google.com/'.Str::lower(Str::random(3)).'-'.Str::lower(Str::random(4)).'-'.Str::lower(Str::random(3))
                : 'https://zoom.us/j/'.mt_rand(100000000, 999999999).mt_rand(10, 99);
            $made['online_classes'][] = LiveSession::create(['course_id' => $course->id, 'title' => $title, 'provider' => $provider, 'join_url' => $url,
                'starts_at' => $course->weekStart($wk)->copy()->addDays(3)->setTime(19, 0), 'duration_minutes' => 60])->id;
        }

        // Announcements
        foreach ($content['announcements'] as [$wk, $day, $title, $body, $priority, $pinned]) {
            $at = $course->weekStart($wk)->copy()->addDays($day)->setTime(9, 0);
            $a = Announcement::create(['course_id' => $course->id, 'user_id' => $teacher?->id, 'title' => $title, 'body' => $body, 'priority' => $priority]);
            $a->forceFill(['created_at' => $at, 'updated_at' => $at, 'publish_at' => $at, 'notified_at' => $at, 'pinned_at' => $pinned ? $at : null])->save();
            $made['announcements'][] = $a->id;
            // Most students open an announcement within a couple of days; less active ones often never do
            foreach ($students as $s) {
                if (! $s['dropped'] && mt_rand(1, 100) <= ($priority === 'important' ? 70 : 45) + (int) round($s['ability'] * 30)) {
                    \Illuminate\Support\Facades\DB::table('announcement_reads')->insertOrIgnore(['announcement_id' => $a->id, 'user_id' => $s['user']->id, 'read_at' => $at->copy()->addMinutes(mt_rand(20, 3000))]);
                }
            }
        }

        $this->boards($course, $teacher, $students, $week, $put, $made, $content);

        return $made;
    }

    private function announcements(): array
    {
        return [
            [1, 0, 'Welcome to ITCC 100!', "Welcome to Introduction to Computing. Please check the modules for this week's topics and join the LAB on Tuesday and LEC on Wednesday.\n\nGrading: Midterm 40%, Final term 60%.\n\nClass rules:\n- Be on time. Three lates count as one absence.\n- Bring your own USB drive for laboratory work.\n- Phones on silent during lectures.\n- Ask questions in the Discussion tab so everyone benefits.\n\nSee you in class!", 'normal', true],
            [5, 1, 'Laboratory moved to Lab 2 this week', 'Our Tuesday laboratory is in Lab 2 (ground floor, ICT building) this week while Lab 1 is being repaired. Same time.', 'normal', false],
            [8, 3, 'Midterm examination next week (Week 9)', "The midterm examination covers Units 1–6. Review your quizzes and the lessons in each module.\n\nBring a black or blue pen and your school ID. No phones during the exam.", 'important', false],
            [13, 2, 'No classes on Monday: university event', 'Classes are suspended on Monday for the university foundation day. Lessons for that day are posted in the Unit 8 module; finish them before Wednesday.', 'normal', false],
            [17, 3, 'Final examination next week (Week 18)', 'The final examination covers Units 7–10. Submit your integrated computing project before the exam week.', 'important', false],
            [18, 6, 'Final grades are being computed', 'Thank you for a good semester. Check your grades in the Grades tab; the grade sheet goes to the registrar after review.', 'normal', false],
        ];
    }

    /**
     * Boards: the course plan board gets a week-by-week teaching plan (in new Week 4–18 and wrap-up groups, next to
     * the board's own Week 1–3), and the final project gets one board per student team.
     */
    private function boards(Course $course, ?User $teacher, array $students, \Closure $week, \Closure $put, array &$made, array $content = []): void
    {
        $made += ['board_items' => [], 'board_groups' => [], 'board_activities' => [], 'boards' => []];
        if (! $teacher) {
            return;
        }
        $at = fn (Carbon $t) => ['created_at' => $t, 'updated_at' => $t];
        $log = function (Board $b, ?BoardItem $item, ?User $by, string $text, Carbon $t) use (&$made) {
            $made['board_activities'][] = BoardActivity::create(['board_id' => $b->id, 'board_item_id' => $item?->id, 'user_id' => $by?->id, 'description' => $text, 'created_at' => $t])->id;
        };
        $files = new DummyClassFiles($course);

        // 1. The course plan board (the Board tab opens the course's first board)
        $plan = $course->boards()->where('kind', 'course')->where('is_template', false)->orderBy('id')->first()
            ?? app(\App\Http\Controllers\CourseController::class)->createCourseBoard($course, $teacher);
        $cols = $plan->columns()->get()->keyBy('type');
        $status = $cols['status'] ?? null;
        $owner = $cols['person'] ?? null;
        $due = $plan->columns()->where('type', 'date')->first();
        $notes = $cols['text'] ?? null;
        $groups = $plan->groups()->get()->keyBy('title');
        $group = function (string $title, string $color) use ($plan, &$groups, &$made) {
            if (! isset($groups[$title])) {
                $groups[$title] = $plan->groups()->create(['title' => $title, 'color' => $color, 'position' => (int) $plan->groups()->max('position') + 1]);
                $made['board_groups'][] = $groups[$title]->id;
            }

            return $groups[$title];
        };
        // Only the teacher's own to-dos: lessons, activities, quizzes and online classes appear on the planner by themselves
        $tasks = [
            [1, 'Check the class list against the registrar enrollment', $week(1, 1), 'Done', 'Two late enrollees added.'],
            [1, 'Explain the course policies and grading system', $week(1, 0, 10), 'Done', null],
            [8, 'Print the midterm exam papers', $week(8, 4), 'Done', '45 copies plus 5 extra.'],
            [9, 'Item analysis of the midterm exam', $week(9, 5), 'Done', 'Items 7 and 12 to be reviewed in class.'],
            [11, 'Consultation hour for students with low midterm grades', $week(11, 2, 14), 'Done', 'Six students came.'],
            [15, 'Group the class into project teams', $week(15, 4), 'Done', 'Eight teams; boards made for each team.'],
            [17, 'Book the AVR for the project presentations', $week(17, 0), 'Done', null],
            [17, 'Print the final exam papers', $week(17, 4), 'Done', null],
        ];
        foreach ($content['prep'] ?? [[3, 'Book the computer laboratory for the hands-on weeks', 0, 'Done', 'Lab 2 reserved for Weeks 4 to 7.'], [4, 'Check that Lab 2 computers have the office suite installed', 0, 'Done', 'Three units had no spreadsheet app; fixed by the lab technician.']] as [$wk, $title, $day, $state, $note]) {
            $tasks[] = [$wk, $title, $week($wk, $day, $wk === 4 ? 8 : 23), $state, $note];
        }
        $tasks[] = [9, 'Encode midterm grades', $week(10, 2), 'Done', 'Midterm grades posted on LearnBoard.'];
        $tasks[] = [18, 'Encode final term grades', $week(18, 6), 'Done', null];
        $end = $week(18, 6, 17);
        $wrap = [
            ['Review the grade sheet before sending', $end->copy()->addDays(5), 'In review', 'Check the INC and dropped entries.'],
            ['Submit the grade sheet to the registrar', $end->copy()->addDays(9), 'In progress', 'Signed copy plus the Excel file.'],
            ['Follow up students with missing final projects', $end->copy()->addDays(4), 'Stuck', 'Two students have not replied to messages.'],
            ['Write the course evaluation summary', $end->copy()->addDays(30), 'Not started', 'Use the end-of-term survey results.'],
            ['Archive the course files for the next term', $end->copy()->addDays(35), 'Not started', null],
        ];
        usort($tasks, fn ($x, $y) => [$x[0], $x[2]] <=> [$y[0], $y[2]]);
        $items = [];
        $pos = [];
        $make = function (BoardGroup $g, string $title, Carbon $dueAt, string $state, ?string $note) use ($plan, $teacher, $status, $owner, $due, $notes, $at, $log, &$made, &$pos) {
            $created = $dueAt->copy()->subDays(10)->setTime(9, 0);
            $item = BoardItem::create(['board_id' => $plan->id, 'board_group_id' => $g->id, 'title' => mb_substr($title, 0, 190), 'position' => $pos[$g->id] = ($pos[$g->id] ?? 0) + 1, 'created_by' => $teacher->id]);
            $item->forceFill($at($created))->save();
            $status && $item->setValue($status, $state);
            $owner && $item->setValue($owner, $teacher->id);
            $due && $item->setValue($due, $dueAt->toDateString());
            $note && $notes && $item->setValue($notes, $note);
            $made['board_items'][] = $item->id;
            $log($plan, $item, $teacher, 'Created "'.$item->title.'"', $created);
            if ($state === 'Done') {
                $log($plan, $item, $teacher, 'Status → Done', min($dueAt->copy()->addDay(), now()));
            }

            return $item;
        };
        foreach ($tasks as [$wk, $title, $dueAt, $state, $note]) {
            $color = in_array($wk, [Course::MIDTERM_EXAM_WEEK, Course::FINAL_EXAM_WEEK], true) ? '#C0362C' : ['#0B5D1E', '#C8961A', '#3A8D4B'][$wk % 3];
            $items[$title] = $make($group('Week '.$wk, $color), $title, $dueAt, $state, $note);
        }
        foreach ($wrap as [$title, $dueAt, $state, $note]) {
            $items[$title] = $make($group('After the semester', '#7C5CFF'), $title, $dueAt, $state, $note);
        }
        // A few updates on the plan, with files
        $update = function (BoardItem $item, User $by, string $body, Carbon $t, ?array $file = null) use ($put) {
            $u = BoardItemUpdate::create(['board_item_id' => $item->id, 'user_id' => $by->id, 'body' => $body] + ($file ? ['file_path' => $put('boards', $file[0], $file[1]), 'file_name' => $file[0]] : []));
            $u->forceFill(['created_at' => $t, 'updated_at' => $t])->save();
        };
        if ($exam = $items['Item analysis of the midterm exam'] ?? null) {
            $rows = [['Item', 'Topic', '% correct']];
            foreach (range(1, 15) as $n) {
                $rows[] = [$n, 'Unit '.(1 + intdiv($n - 1, 3)), mt_rand(48, 97)];
            }
            $update($exam, $teacher, 'Item analysis attached. Items 7 and 12 were the hardest; I will review them in Week 10.', $week(9, 5, 15), ['Midterm item analysis.xlsx', \App\Support\OfficeFiles::xlsx(['Item analysis' => $rows])]);
        }
        if ($item = $items['Submit the grade sheet to the registrar'] ?? null) {
            $update($item, $teacher, 'Checklist for sending the grade sheet attached.', $end->copy()->addDays(2), ['Grade sheet checklist.docx', \App\Support\OfficeFiles::docx([['title', 'Grade sheet checklist'], ['li', 'All midterm and final term grades encoded'], ['li', 'INC and dropped students marked'], ['li', 'Printed and signed by the instructor'], ['li', 'Excel copy sent to the registrar'], ['li', 'Program chair signature']])]);
        }
        if ($item = $items['Follow up students with missing final projects'] ?? null) {
            $update($item, $teacher, 'Sent a second message through LearnBoard. Waiting for replies before giving INC.', $end->copy()->addDays(3));
        }

        // 2. One board per final-project team
        $active = array_values(array_filter($students, fn ($s) => ! $s['dropped']));
        $projects = $content['projects'] ?? [
            ['Agila', 'Barangay health schedule reminders', 'Text and social media reminders for free health check-ups.'],
            ['Narra', 'Canteen pre-order app', 'Order lunch before break time to shorten the canteen line.'],
            ['Tarsier', 'Campus lost and found website', 'Post and claim lost items on campus.'],
            ['Sampaguita', 'Farm produce price board', 'Daily market prices so farmers can sell at a fair price.'],
            ['Kalamansi', 'Flood alert sign-up', 'Residents near the river get a text when the water rises.'],
            ['Mangga', 'Library book reservation', 'Reserve books online and pick them up at the counter.'],
            ['Pili', 'Tricycle fare guide', 'Look up the official fare between two places in town.'],
            ['Durian', 'Waste segregation reminders', 'Collection-day reminders and a segregation guide for households.'],
        ];
        $teams = array_chunk($active, (int) ceil(count($active) / count($projects)));
        $plan16 = $week(16, 0, 8);
        $project = Assignment::whereIn('id', $made['assignments'])->where('title', 'like', isset($content['project_title']) ? $content['project_title'] : '%Technology-Based Project%')->first();
        $steps = [
            ['Plan', '#C8961A', [['Interview five residents about the problem', 0], ['Write the problem statement', 1], ['Choose the tools and technology', 2], ['Submit the proposal', 2]]],
            ['Build', '#0B5D1E', [['Sketch the screens on paper', 3], ['Build the first version', 7], ['Prepare sample data', 6]]],
            ['Test and present', '#7C5CFF', [['Test with five users and record the results', 9], ['Fix the problems found in testing', 10], ['Make the presentation slides', 10], ['Rehearse the presentation', 11]]],
        ];
        foreach ($teams as $t => $members) {
            if (! isset($projects[$t]) || ! $members) {
                continue;
            }
            [$name, $idea, $pitch] = $projects[$t];
            $leader = $members[0]['user'];
            $strength = array_sum(array_column($members, 'ability')) / count($members);
            $board = Board::create(['kind' => 'team', 'assignment_id' => $project?->id, 'name' => "Team {$name}: {$idea}", 'course_id' => $course->id, 'owner_id' => $teacher->id, 'visibility' => 'course', 'members_can_edit' => false, 'description' => $pitch]);
            foreach ($members as $k => $m) {
                $board->members()->attach($m['user']->id, ['role' => $k === 0 ? 'leader' : 'member']);
            }
            $board->forceFill($at($plan16))->save();
            $made['boards'][] = $board->id;
            $c = [
                'status' => $board->columns()->create(['title' => 'Status', 'type' => 'status', 'position' => 1]),
                'person' => $board->columns()->create(['title' => 'Owner', 'type' => 'person', 'position' => 2]),
                'date' => $board->columns()->create(['title' => 'Due date', 'type' => 'date', 'position' => 3]),
                'progress' => $board->columns()->create(['title' => 'Progress', 'type' => 'progress', 'position' => 4]),
                'rating' => $board->columns()->create(['title' => 'Effort', 'type' => 'rating', 'position' => 5]),
            ];
            $log($board, null, $leader, 'Board created', $plan16);
            $n = 0;
            $teamItems = [];
            foreach ($steps as $g => [$gTitle, $gColor, $list]) {
                $grp = $board->groups()->create(['title' => $gTitle, 'color' => $gColor, 'position' => $g]);
                foreach ($list as $p => [$title, $dayOffset]) {
                    $who = $members[$n % count($members)]['user'];
                    $dueAt = $plan16->copy()->addDays($dayOffset);
                    // Weaker teams fall behind near the end
                    $state = match (true) {
                        $strength < 0.82 && $g === 2 && $p >= 2 => $p === 2 ? 'Stuck' : 'In progress',
                        $strength < 0.86 && $g === 2 && $p === 3 => 'In review',
                        default => 'Done',
                    };
                    $item = BoardItem::create(['board_id' => $board->id, 'board_group_id' => $grp->id, 'title' => $title, 'position' => $p + 1, 'created_by' => $leader->id]);
                    $item->forceFill($at($plan16))->save();
                    $item->setValue($c['status'], $state);
                    $item->setValue($c['person'], $who->id);
                    $item->setValue($c['date'], $dueAt->toDateString());
                    $item->setValue($c['progress'], ['Done' => 100, 'In review' => 90, 'In progress' => 60, 'Stuck' => 30][$state]);
                    $item->setValue($c['rating'], mt_rand(1, 5));
                    $log($board, $item, $leader, 'Created "'.$title.'"', $plan16);
                    if ($state === 'Done') {
                        $log($board, $item, $who, 'Status → Done', $dueAt->copy()->setTime(mt_rand(9, 21), mt_rand(0, 59)));
                    } elseif ($state === 'Stuck') {
                        $log($board, $item, $who, 'Status → Stuck', $dueAt->copy()->setTime(20, 15));
                    }
                    $teamItems[$title] = [$item, $who];
                    $n++;
                }
            }
            // Updates: notes and files from the team, a comment from the instructor
            [$item, $who] = $teamItems['Interview five residents about the problem'];
            $notesDoc = \App\Support\OfficeFiles::docx([['title', 'Interview notes'], ['p', "Team {$name} · {$idea}"],
                ['h1', 'What we asked'], ['li', 'How do you find out about this today?'], ['li', 'What is hard about it?'], ['li', 'Would you use a phone app or text messages?'],
                ['h1', 'What we heard'], ['li', 'Four of five residents use a mobile phone every day.'], ['li', 'Most prefer text messages to an app.'], ['li', 'Older residents want large text and simple words.']], $who->name);
            $update($item, $who, 'Uploaded our interview notes. Most people prefer text messages.', $plan16->copy()->addDays(1)->setTime(19, 30), ['Interview notes.docx', $notesDoc]);
            [$item, $who] = $teamItems['Test with five users and record the results'];
            $rows = [['Tester', 'Task', 'Finished?', 'Time (min)', 'Comment']];
            foreach (range(1, 5) as $k) {
                $rows[] = ['Tester '.$k, 'Use the main feature once', mt_rand(1, 10) > 2 ? 'Yes' : 'No', mt_rand(2, 9), ['Easy to use', 'Text too small', 'Liked the reminders', 'Needed help at first', 'Would use it again'][$k - 1]];
            }
            $update($item, $who, 'Test results are in the sheet. We will make the text bigger.', $plan16->copy()->addDays(9)->setTime(18, 0), ['Test results.xlsx', \App\Support\OfficeFiles::xlsx(['Results' => $rows])]);
            [$item] = $teamItems['Submit the proposal'];
            $update($item, $teacher, $strength < 0.82 ? 'Good idea. Please make the scope smaller so you can finish in two weeks.' : 'Approved. Clear problem and a realistic plan. Good work!', $plan16->copy()->addDays(3)->setTime(10, 0));
        }
    }

    /** Delete what an earlier run made (listed in the course settings) and every @dummy student. */
    private function remove(Course $course): void
    {
        $made = $course->setting('dummy_data', []);
        DB::transaction(function () use ($made, $course) {
            Assignment::withoutGlobalScopes()->whereIn('id', $made['assignments'] ?? [])->get()->each->forceDelete();
            Quiz::withoutGlobalScopes()->whereIn('id', $made['quizzes'] ?? [])->get()->each->forceDelete();
            AttendanceSession::whereIn('id', $made['attendance_sessions'] ?? [])->delete();
            Lesson::whereIn('id', $made['lessons'] ?? [])->delete();
            Announcement::whereIn('id', $made['announcements'] ?? [])->delete();
            Attachment::whereIn('id', $made['attachments'] ?? [])->delete();
            LiveSession::whereIn('id', $made['online_classes'] ?? [])->delete();
            BoardItem::withTrashed()->whereIn('id', $made['board_items'] ?? [])->forceDelete();
            BoardGroup::whereIn('id', $made['board_groups'] ?? [])->delete();
            BoardActivity::whereIn('id', $made['board_activities'] ?? [])->delete();
            Board::withTrashed()->whereIn('id', $made['boards'] ?? [])->forceDelete();
            // Dummy students go with the course, unless another course still has them
            $dummy = User::where('email', 'like', '%@'.self::DOMAIN);
            Enrollment::where('course_id', $course->id)->whereIn('user_id', (clone $dummy)->select('id'))->delete();
            $dummy->whereDoesntHave('enrollments')->get()->each->forceDelete();
            $settings = $course->settings ?? [];
            unset($settings['dummy_data']);
            $course->forceFill(['settings' => $settings])->save();
        });
        Storage::disk('local')->deleteDirectory(self::fileDir($course));
    }

    private static function fileDir(Course $course): string
    {
        return 'dummy/'.$course->id;
    }

    private function quizzes(): array
    {
        $tf = ['True', 'False'];

        return [
            ['Short Quiz 1: Foundations of Computing', 2, 'quiz', [
                ['Which generation of computers used vacuum tubes?', ['First', 'Second', 'Third', 'Fourth'], 'First'],
                ['Transistors replaced vacuum tubes in the second generation.', $tf, 'True'],
                ['Which type of computer is used for weather forecasting and scientific simulations?', ['Supercomputer', 'Microcomputer', 'Embedded computer', 'Tablet'], 'Supercomputer'],
                ['The microprocessor is associated with which generation?', ['Fourth', 'First', 'Second', 'Third'], 'Fourth'],
                ['A smartwatch is an example of an embedded or wearable computer.', $tf, 'True'],
            ]],
            ['Quiz 1: Hardware and Software', 3, 'quiz', [
                ['Which of these is an input device?', ['Scanner', 'Monitor', 'Printer', 'Speaker'], 'Scanner'],
                ['RAM is volatile memory.', $tf, 'True'],
                ['Which is system software?', ['Operating system', 'Word processor', 'Web browser', 'Photo editor'], 'Operating system'],
                ['An antivirus program is an example of…', ['Utility software', 'Application software', 'Firmware', 'Hardware'], 'Utility software'],
                ['The CPU stores files permanently.', $tf, 'False'],
            ]],
            ['Short Quiz 2: Data and Information', 4, 'quiz', [
                ['Processed data that has meaning is called…', ['Information', 'Raw data', 'Input', 'A bit'], 'Information'],
                ['How many bits are in one byte?', ['8', '4', '16', '10'], '8'],
                ['The binary number 1010 equals which decimal number?', ['10', '8', '12', '5'], '10'],
                ['Which unit is the largest?', ['Terabyte', 'Gigabyte', 'Megabyte', 'Kilobyte'], 'Terabyte'],
                ['A .png file is a compressed image format.', $tf, 'True'],
            ]],
            ['Quiz 2: Operating Systems', 6, 'quiz', [
                ['Which is NOT a function of an operating system?', ['Typing a report', 'Managing memory', 'Managing files', 'Running programs'], 'Typing a report'],
                ['Android is a mobile operating system.', $tf, 'True'],
                ['In a spreadsheet, a cell reference like B3 names…', ['Column B, row 3', 'Row B, column 3', 'Sheet B, page 3', 'A formula'], 'Column B, row 3'],
                ['Which tool is best for a slide presentation?', ['Presentation software', 'Spreadsheet', 'Database', 'Compiler'], 'Presentation software'],
                ['Cloud-based tools let several people edit the same document.', $tf, 'True'],
            ]],
            ['Quiz 3: Networks and Internet', 7, 'quiz', [
                ['A network covering a single building is a…', ['LAN', 'WAN', 'MAN', 'PAN'], 'LAN'],
                ['Which device forwards data between different networks?', ['Router', 'Monitor', 'Keyboard', 'Speaker'], 'Router'],
                ['The Internet and the World Wide Web are exactly the same thing.', $tf, 'False'],
                ['Which is a valid IPv4 address?', ['192.168.1.10', '300.1.1.1', '192.168.1', 'abc.def.1.2'], '192.168.1.10'],
                ['Google Drive is an example of a cloud storage service.', $tf, 'True'],
            ]],
            ['Quiz 4: Cybersecurity Fundamentals', 8, 'quiz', [
                ['An email pretending to be your bank and asking for your password is…', ['Phishing', 'Spam filtering', 'Encryption', 'A firewall'], 'Phishing'],
                ['Multi-factor authentication adds a second proof of identity.', $tf, 'True'],
                ['Which password is strongest?', ['T!m3-2-Le@rn#26', 'password123', 'juan2006', '12345678'], 'T!m3-2-Le@rn#26'],
                ['Malware that locks files and demands payment is…', ['Ransomware', 'Adware', 'Spyware', 'A cookie'], 'Ransomware'],
                ['It is safe to reuse one password on every site.', $tf, 'False'],
            ]],
            ['Midterm Examination', Course::MIDTERM_EXAM_WEEK, 'exam', [
                ['Integrated circuits are associated with which generation?', ['Third', 'First', 'Second', 'Fifth'], 'Third'],
                ['Which device is both input and output?', ['Touchscreen', 'Mouse', 'Printer', 'Microphone'], 'Touchscreen'],
                ['ROM keeps its contents when the power is off.', $tf, 'True'],
                ['1 kilobyte is about…', ['1,000 bytes', '100 bytes', '1,000,000 bytes', '8 bytes'], '1,000 bytes'],
                ['The data processing cycle is input, processing, output and…', ['Storage', 'Printing', 'Deleting', 'Typing'], 'Storage'],
                ['Which OS feature organizes files into folders?', ['File management', 'Device drivers', 'Booting', 'Compilation'], 'File management'],
                ['A WAN can span countries.', $tf, 'True'],
                ['HTTPS means the connection to the website is encrypted.', $tf, 'True'],
                ['Tricking people into giving information is called…', ['Social engineering', 'Debugging', 'Formatting', 'Streaming'], 'Social engineering'],
                ['Which is application software?', ['Spreadsheet program', 'BIOS', 'Device driver', 'Kernel'], 'Spreadsheet program'],
            ]],
            ['Quiz 5: Information Systems', 11, 'quiz', [
                ['The components of an information system are people, processes, data and…', ['Technology', 'Weather', 'Money', 'Luck'], 'Technology'],
                ['A hospital patient records system is an example of IT in healthcare.', $tf, 'True'],
                ['Online tax filing is an example of IT in…', ['Government', 'Agriculture', 'Entertainment', 'Sports'], 'Government'],
                ['Digital transformation only means buying new computers.', $tf, 'False'],
                ['Soil moisture sensors on farms are IT in…', ['Agriculture', 'Banking', 'Education', 'Tourism'], 'Agriculture'],
            ]],
            ['Quiz 6: Emerging Technologies', 13, 'quiz', [
                ['Everyday objects connected to the Internet are called…', ['Internet of Things', 'Blockchain', 'Big Data', 'Robotics'], 'Internet of Things'],
                ['Blockchain is a shared, tamper-resistant ledger.', $tf, 'True'],
                ['Overlaying digital images on the real world is…', ['Augmented reality', 'Virtual reality', 'Cloud computing', 'Big Data'], 'Augmented reality'],
                ['Very large data sets analysed for patterns are called…', ['Big Data', 'Small data', 'Metadata only', 'Malware'], 'Big Data'],
                ['AI systems can never make mistakes.', $tf, 'False'],
            ]],
            ['Quiz 7: Digital Citizenship and Ethics', 15, 'quiz', [
                ['The Philippine law that protects personal information is…', ['RA 10173 (Data Privacy Act)', 'RA 9165', 'RA 7610', 'RA 8293 only'], 'RA 10173 (Data Privacy Act)'],
                ['Copying software without a license is software piracy.', $tf, 'True'],
                ['The gap between people with and without access to technology is the…', ['Digital divide', 'Digital footprint', 'Firewall', 'Bandwidth'], 'Digital divide'],
                ['Your digital footprint disappears when you delete a post.', $tf, 'False'],
                ['Using AI responsibly includes…', ['Checking its output and citing its use', 'Copying answers without checking', 'Sharing private data with it', 'Hiding its use'], 'Checking its output and citing its use'],
            ]],
            ['Final Examination', Course::FINAL_EXAM_WEEK, 'exam', [
                ['An information system that supports a whole business is an…', ['Enterprise system', 'Operating system', 'Embedded system', 'File system'], 'Enterprise system'],
                ['Which emerging technology lets machines learn from data?', ['Machine learning', 'Blockchain', 'Virtual reality', '3D printing'], 'Machine learning'],
                ['Robots in factories are an example of automation.', $tf, 'True'],
                ['Posting a classmate\'s photo without permission can violate their privacy.', $tf, 'True'],
                ['Intellectual property includes…', ['Copyrights, patents and trademarks', 'Only physical property', 'Public roads', 'Weather data'], 'Copyrights, patents and trademarks'],
                ['The first step of a technology-based project is…', ['Identifying the problem', 'Buying equipment', 'Writing the reflection', 'Presenting'], 'Identifying the problem'],
                ['Cloud computing delivers computing services over the Internet.', $tf, 'True'],
                ['Which is a good way to evaluate a proposed solution?', ['Feasibility and social impact', 'Its colour', 'Its price only', 'How many slides it has'], 'Feasibility and social impact'],
                ['A digital citizen respects others\' rights online.', $tf, 'True'],
                ['Which helps close the digital divide?', ['Free community Wi-Fi and training', 'Higher device prices', 'Fewer schools online', 'Blocking libraries'], 'Free community Wi-Fi and training'],
            ]],
        ];
    }

    private function activities(): array
    {
        return [
            ['Activity 1: Computer Generations Timeline', 2, 'project', 'Make a timeline of the five computer generations with one key invention each.'],
            ['Performance Task: Hardware and Software Matching', 3, 'performance_task', 'Identify the lab computer\'s components and match each program to its software type.'],
            ['Activity: Data Processing Cycle', 4, 'project', 'Draw the data processing cycle for a school enrollment system.'],
            ['Performance Task: Digital Productivity Portfolio', 6, 'performance_task', 'Submit a formatted document, a spreadsheet with formulas and a five-slide presentation.'],
            ['Activity: Create a Basic Network Diagram', 7, 'project', 'Diagram the computer laboratory network: devices, connections and Internet access.'],
            ['Performance Task: Phishing Detection Activity', 8, 'performance_task', 'Sort ten sample messages into phishing and legitimate, and explain the warning signs.'],
            ['Infographic: Cybersecurity and Online Safety', 8, 'project', 'Make a one-page infographic on safe online habits for first-year students.'],
            ['Group Presentation: Computing Applications in Different Industries', 11, 'project', 'Present how IT is used in one industry (education, health, business, government or agriculture).'],
            ['Technology Research Presentation', 13, 'performance_task', 'Research one emerging technology: how it works, where it is used, benefits and risks.'],
            ['Performance Task: Digital Citizenship Campaign', 15, 'performance_task', 'Create a short campaign (poster or video) on responsible technology use.'],
            ['Final Project Proposal', 16, 'project', 'Describe a real-world problem in your community and the technology you propose to address it.'],
            ['Digital/Technology-Based Project', 17, 'project', 'Build and document your technology-based solution.'],
            ['Reflection Paper: Future of Computing', 17, 'project', 'Write 500 words on how computing will change your chosen field in ten years.'],
        ];
    }

    private function feedback(int $score): string
    {
        return match (true) {
            $score >= 93 => 'Excellent work. Clear, complete and well presented.',
            $score >= 85 => 'Very good. A few details could be more precise.',
            $score >= 75 => 'Good effort. Review the parts marked in class.',
            default => 'Please see me during consultation hours to go over this.',
        };
    }

    private function pick(array $list): string
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    private function firstEmail(): string
    {
        return (string) User::where('email', 'like', '%@'.self::DOMAIN)->orderBy('id')->value('email');
    }
}
