<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Automation;
use App\Models\Board;
use App\Models\Course;
use App\Models\Department;
use App\Models\DiscussionThread;
use App\Models\Enrollment;
use App\Models\LessonCompletion;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\Term;
use App\Models\User;
use App\Support\Grades;
use Illuminate\Database\Seeder;

/** Demo data for every role. Password for all demo accounts: LearnBoard2026 */
class DatabaseSeeder extends Seeder
{
    public const PASSWORD = 'LearnBoard2026';

    public function run(): void
    {
        // Data Privacy Act of 2012: notice version and DPO details (edit in Settings)
        Setting::put('privacy.notice_version', '2026-01-01');
        Setting::put('privacy.dpo_name', 'Data Protection Officer, Agusan del Sur State University');
        Setting::put('privacy.dpo_email', 'dpo@learnboard.test');
        Setting::put('privacy.pic_address', 'Agusan del Sur State University, Agusan del Sur, Philippines');

        // Demo users have already read the notice, so they go straight to the dashboard.
        $u = fn (string $name, string $email, string $role, array $extra = []) => tap(User::create(array_merge([
            'name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'role' => $role, 'status' => 'active',
        ], $extra)), function ($m) {
            $m->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => '2026-01-01', 'privacy_ack_at' => now()])->save();
            \App\Models\ConsentRecord::create(['user_id' => $m->id, 'given_by' => $m->id, 'purpose' => 'privacy_notice', 'version' => '2026-01-01', 'granted' => true, 'created_at' => now()]);
        });

        $super = $u('Sam Reyes', 'superadmin@learnboard.test', 'super_admin');
        $admin = $u('Alex Santos', 'registrar@learnboard.test', 'admin');
        $maria = $u('Dr. Maria Lopez', 'instructor@learnboard.test', 'instructor');
        $james = $u('Prof. James Tan', 'james.tan@learnboard.test', 'instructor');

        $names = ['Ana Cruz', 'Ben Garcia', 'Carla Mendoza', 'Diego Ramos', 'Elena Bautista', 'Felix Aquino', 'Gina Flores', 'Hugo Villanueva', 'Isla Navarro', 'Jon Castillo', 'Kara Dizon', 'Leo Pascual'];
        $students = collect($names)->map(fn ($n, $i) => $u($n, $i === 0 ? 'student@learnboard.test' : strtolower(str_replace(' ', '.', $n)).'@learnboard.test', 'student', ['student_number' => '2026-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT)]));
        $parent = $u('Rosa Cruz', 'parent@learnboard.test', 'parent');
        $parent->children()->attach($students[0]->id);
        $students[0]->update(['is_minor' => true]); // Ana is 17: her mother decides on optional processing such as AI

        \App\Models\PrivacyRequest::create(['user_id' => $students[1]->id, 'type' => 'correction', 'status' => 'open', 'due_at' => now()->addWeekdays(15),
            'details' => 'My middle initial is missing from my name. It should be Ben R. Garcia.']);

        Setting::put('school.name', 'Agusan del Sur State University');
        Setting::put('grading.scale', Grades::DEFAULT_SCALE);

        $ccis = Department::create(['code' => 'CCIS', 'name' => 'College of Computing and Information Sciences']);
        $cas = Department::create(['code' => 'CAS', 'name' => 'College of Arts and Sciences']);
        $bscs = $ccis->programs()->create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $bsit = $ccis->programs()->create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $cas->programs()->create(['code' => 'BAComm', 'name' => 'BA Communication']);

        Term::create(['name' => '1st Semester 2026–2027', 'starts_on' => '2026-08-10', 'ends_on' => '2026-12-18']);
        $term = Term::create(['name' => '2nd Semester 2026–2027', 'starts_on' => now()->subWeeks(3)->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString(), 'is_current' => true]);

        // ---------- CS101 ----------
        $cs = Course::create(['code' => 'CS101', 'title' => 'Introduction to Programming', 'description' => "Learn to think like a programmer: variables, control flow, functions and simple data structures, using Python.\n\nGrading: assignments 40%, project 20%, exam 20%, quizzes 20%.", 'program_id' => $bscs->id, 'term_id' => $term->id, 'instructor_id' => $maria->id, 'settings' => ['ai_enabled' => true, 'self_enroll' => true]]);
        $secA = $cs->sections()->create(['name' => 'Section A']);
        $secB = $cs->sections()->create(['name' => 'Section B']);
        foreach ($students as $i => $s) {
            Enrollment::create(['course_id' => $cs->id, 'user_id' => $s->id, 'section_id' => $i % 2 ? $secB->id : $secA->id]);
        }
        $m1 = $cs->modules()->create(['title' => 'Week 1: Getting started', 'summary' => 'Set up Python and write your first program.', 'position' => 1]);
        $m2 = $cs->modules()->create(['title' => 'Week 2: Making decisions', 'summary' => 'Booleans, if/else and loops.', 'position' => 2]);
        $m3 = $cs->modules()->create(['title' => 'Week 3: Functions', 'summary' => 'Break programs into reusable pieces.', 'position' => 3, 'available_from' => now()->addDays(5)]);
        $lessons = collect([
            $m1->lessons()->create(['title' => 'What is a program?', 'type' => 'text', 'position' => 1, 'body' => "A program is a list of instructions a computer follows exactly.\n\nPython reads your file from top to bottom and runs each line in order. A line like print(\"Hello\") tells Python to show the word Hello on the screen.\n\nKey ideas:\n- A variable is a name that stores a value, for example age = 19.\n- Values have types: int (whole numbers), float (decimals), str (text) and bool (True or False).\n- You can change a variable later; the newest value wins."]),
            $m1->lessons()->create(['title' => 'Installing Python', 'type' => 'video', 'position' => 2, 'url' => 'https://www.youtube.com/watch?v=YYXdXT2l-Gg', 'body' => 'Watch the setup video, then run python --version in your terminal to check it worked.']),
            $m2->lessons()->create(['title' => 'If, elif and else', 'type' => 'text', 'position' => 1, 'body' => "Programs make decisions with if statements.\n\nif score >= 90:\n    print(\"A\")\nelif score >= 80:\n    print(\"B\")\nelse:\n    print(\"Keep going\")\n\nPython checks each condition from the top and runs only the first block whose condition is True. Indentation (4 spaces) shows which lines belong to the block."]),
            $m2->lessons()->create(['title' => 'Loops: for and while', 'type' => 'text', 'position' => 2, 'body' => "A for loop repeats once for each item: for name in names: print(name).\n\nrange(5) gives the numbers 0, 1, 2, 3, 4, so for i in range(5) repeats five times.\n\nA while loop repeats as long as its condition stays True. Make sure something inside the loop changes the condition, or the loop never ends (an infinite loop)."]),
            $m3->lessons()->create(['title' => 'Defining functions', 'type' => 'text', 'position' => 1, 'body' => "Define a function with def: def greet(name): return \"Hi \" + name.\n\nParameters are the names in the brackets; arguments are the values you pass in. return sends a value back to the caller."]),
        ]);
        foreach ($students->take(8) as $i => $s) {
            foreach ($lessons->take(4 - $i % 4) as $l) {
                LessonCompletion::create(['lesson_id' => $l->id, 'user_id' => $s->id, 'completed_at' => now()->subDays(rand(1, 14))]);
            }
        }

        $a1 = $cs->assignments()->create(['title' => 'Lab 1: Hello, variables', 'instructions' => "Write a program that stores your name, age and favourite food in variables and prints a sentence using all three.\n\nSubmit your .py file or paste the code.", 'category' => 'assignment', 'due_at' => now()->subDays(6), 'points' => 20, 'late_penalty_percent' => 10]);
        $a2 = $cs->assignments()->create(['title' => 'Lab 2: Grade calculator', 'instructions' => 'Ask for a score from 0 to 100 and print the letter grade using if/elif/else.', 'category' => 'assignment', 'due_at' => now()->addDays(2), 'points' => 30]);
        $cs->assignments()->create(['title' => 'Mini project: Number guessing game', 'instructions' => 'Build a game where the computer picks a number from 1–100 and the player guesses, with higher/lower hints. Use a while loop.', 'category' => 'project', 'due_at' => now()->addDays(16), 'points' => 100]);
        foreach ($students as $i => $s) {
            if ($i < 10) {
                $graded = $i < 7;
                Submission::create(['assignment_id' => $a1->id, 'user_id' => $s->id, 'body' => "name = \"{$s->name}\"\nage = ".(18 + $i)."\nfood = \"adobo\"\nprint(f\"I am {name}, {age}, and I love {food}.\")", 'submitted_at' => now()->subDays(7 - ($i % 3)), 'is_late' => $i === 9,
                    'score' => $graded ? [20, 18, 19, 15, 17, 6, 20][$i] : null, 'feedback' => $graded ? 'Clear variable names. Nice work.' : null, 'graded_at' => $graded ? now()->subDays(3) : null, 'graded_by' => $graded ? $maria->id : null]);
            }
            if ($i < 4) {
                Submission::create(['assignment_id' => $a2->id, 'user_id' => $s->id, 'body' => "score = int(input())\nif score >= 90: print('A')\nelif score >= 80: print('B')\nelse: print('C')", 'submitted_at' => now()->subDay()]);
            }
        }

        $quiz = $cs->quizzes()->create(['title' => 'Quiz 1: Python basics', 'description' => 'Ten minutes, two tries. Your best score counts.', 'time_limit_minutes' => 10, 'max_attempts' => 2, 'due_at' => now()->addDays(4), 'published' => true]);
        $qs = [
            ['multiple_choice', 'Which type stores the value 3.14?', ['int', 'float', 'str', 'bool'], 'float'],
            ['multiple_choice', 'How many times does for i in range(5) repeat?', ['4', '5', '6', 'Forever'], '5'],
            ['true_false', 'Python runs every elif block whose condition is True.', ['True', 'False'], 'False'],
            ['short_answer', 'Which keyword sends a value back from a function?', null, 'return'],
        ];
        foreach ($qs as $p => [$type, $prompt, $options, $answer]) {
            $quiz->questions()->create(compact('type', 'prompt', 'options', 'answer') + ['points' => 1, 'position' => $p + 1]);
        }
        $order = $quiz->questions()->pluck('id')->all();
        foreach ($students->take(6) as $i => $s) {
            $answers = array_combine($order, $i % 3 === 0 ? ['float', '5', 'False', 'return'] : ['int', '5', 'True', 'return']);
            $score = $i % 3 === 0 ? 4 : 2;
            $quiz->attempts()->create(['user_id' => $s->id, 'question_order' => $order, 'answers' => $answers, 'started_at' => now()->subDays(2), 'submitted_at' => now()->subDays(2)->addMinutes(7), 'score' => $score, 'max_score' => 4]);
        }

        foreach ([-14, -12, -7, -5, -1] as $offset) {
            $session = $cs->attendanceSessions()->create(['held_on' => now()->addDays($offset)->toDateString(), 'title' => 'Lecture']);
            foreach ($students as $i => $s) {
                $status = ($i === 10 && $offset > -10) || ($i === 11 && $offset === -1) ? 'absent' : (($i + $offset) % 7 === 0 ? 'late' : 'present');
                AttendanceRecord::create(['attendance_session_id' => $session->id, 'user_id' => $s->id, 'status' => $status]);
            }
        }
        $cs->liveSessions()->create(['title' => 'Office hours: Lab 2 help', 'provider' => 'meet', 'join_url' => 'https://meet.google.com/abc-defg-hij', 'starts_at' => now()->addDay()->setTime(15, 0), 'duration_minutes' => 45]);
        $cs->liveSessions()->create(['title' => 'Week 1 online lecture', 'provider' => 'zoom', 'join_url' => 'https://zoom.us/j/1234567890', 'starts_at' => now()->subDays(13)->setTime(10, 0), 'duration_minutes' => 90, 'recording_url' => 'https://zoom.us/rec/share/example']);

        Announcement::create(['course_id' => $cs->id, 'user_id' => $maria->id, 'title' => 'Lab 2 is due Friday', 'body' => "Reminder: Lab 2 (grade calculator) is due this Friday. Come to office hours tomorrow at 3 PM if you're stuck."]);
        Announcement::create(['course_id' => null, 'user_id' => $admin->id, 'title' => 'Enrollment for summer classes opens next week', 'body' => 'Check the registrar page for the schedule. Late enrollment fees apply after the deadline.']);

        $thread = DiscussionThread::create(['course_id' => $cs->id, 'user_id' => $students[1]->id, 'title' => 'Why does my while loop never stop?', 'body' => "My loop keeps printing forever:\n\ni = 0\nwhile i < 5:\n    print(i)"]);
        $thread->posts()->create(['user_id' => $students[2]->id, 'body' => 'You never change i inside the loop. Add i += 1 at the end.']);
        $thread->posts()->create(['user_id' => $maria->id, 'body' => 'Exactly right, @Ben Garcia. Something inside the loop has to move the condition toward False.']);

        // Course plan board (created the same way the app does for new courses)
        $plan = Board::create(['kind' => 'course', 'name' => 'CS101 course plan', 'course_id' => $cs->id, 'owner_id' => $maria->id, 'visibility' => 'course', 'description' => 'Weekly plan for Introduction to Programming']);
        $status = $plan->columns()->create(['title' => 'Status', 'type' => 'status', 'position' => 1]);
        $owner = $plan->columns()->create(['title' => 'Owner', 'type' => 'person', 'position' => 2]);
        $due = $plan->columns()->create(['title' => 'Due date', 'type' => 'date', 'position' => 3]);
        $prog = $plan->columns()->create(['title' => 'Progress', 'type' => 'progress', 'position' => 4]);
        $plan->columns()->create(['title' => 'Notes', 'type' => 'text', 'position' => 5]);
        $groups = collect(['Week 1' => '#0B5D1E', 'Week 2' => '#C8961A', 'Week 3' => '#3A8D4B'])->map(fn ($c, $t) => $plan->groups()->create(['title' => $t, 'color' => $c, 'position' => array_search($t, ['Week 1', 'Week 2', 'Week 3'])]))->values();
        $rows = [
            [0, 'Post Week 1 slides', 'Done', $maria, -15, 100], [0, 'Grade Lab 1', 'In review', $maria, -2, 70], [0, 'Record setup video', 'Done', $james, -16, 100],
            [1, 'Write Lab 2 brief', 'Done', $maria, -4, 100], [1, 'Office hours', 'In progress', $maria, 1, 50], [1, 'Quiz 1 questions', 'Stuck', $james, 0, 25],
            [2, 'Functions slides', 'Not started', $maria, 5, 0], [2, 'Mini project rubric', 'Not started', $james, 9, 0],
        ];
        foreach ($rows as $p => [$g, $title, $st, $who, $d, $pc]) {
            $item = $plan->items()->create(['board_group_id' => $groups[$g]->id, 'title' => $title, 'position' => $p, 'created_by' => $maria->id]);
            $item->forceFill(['created_at' => now()->subDays(20 - $p)])->save();
            $item->values()->createMany([
                ['board_column_id' => $status->id, 'value' => $st], ['board_column_id' => $owner->id, 'value' => (string) $who->id],
                ['board_column_id' => $due->id, 'value' => now()->addDays($d)->toDateString()], ['board_column_id' => $prog->id, 'value' => (string) $pc],
            ]);
        }
        $plan->log('Board created');
        Automation::create(['board_id' => $plan->id, 'created_by' => $maria->id, 'name' => 'Late-work alert', 'trigger_type' => 'status_changed', 'trigger_config' => ['status' => 'Stuck'], 'action_type' => 'notify', 'action_config' => ['target' => 'owner', 'message' => 'An item is stuck']]);
        Automation::create(['board_id' => $plan->id, 'created_by' => $maria->id, 'name' => 'Two-day due reminder', 'trigger_type' => 'date_arrived', 'trigger_config' => ['offset_days' => -2, 'column_id' => $due->id], 'action_type' => 'notify', 'action_config' => ['target' => 'person', 'message' => 'Due in 2 days']]);

        // Student group project board
        $proj = Board::create(['kind' => 'team', 'name' => 'Team Byte: guessing game', 'course_id' => $cs->id, 'owner_id' => $students[0]->id, 'visibility' => 'course', 'members_can_edit' => true, 'description' => 'Group project board for Ana, Ben and Carla']);
        $proj->members()->attach([$students[0]->id => ['role' => 'leader'], $students[1]->id => ['role' => 'member'], $students[2]->id => ['role' => 'member']]);
        $ps = $proj->columns()->create(['title' => 'Status', 'type' => 'status', 'position' => 1]);
        $pp = $proj->columns()->create(['title' => 'Owner', 'type' => 'person', 'position' => 2]);
        $pd = $proj->columns()->create(['title' => 'Due date', 'type' => 'date', 'position' => 3]);
        $proj->columns()->create(['title' => 'Effort', 'type' => 'rating', 'position' => 4]);
        $todo = $proj->groups()->create(['title' => 'Sprint 1', 'color' => '#C8961A', 'position' => 0]);
        foreach ([['Pick a random number', 'Done', 0, -3], ['Read guesses in a loop', 'In progress', 1, 2], ['Higher/lower hints', 'Not started', 2, 5], ['Write README', 'Not started', 0, 10]] as $p => [$t, $st, $who, $d]) {
            $item = $proj->items()->create(['board_group_id' => $todo->id, 'title' => $t, 'position' => $p, 'created_by' => $students[0]->id]);
            $item->values()->createMany([['board_column_id' => $ps->id, 'value' => $st], ['board_column_id' => $pp->id, 'value' => (string) $students[$who]->id], ['board_column_id' => $pd->id, 'value' => now()->addDays($d)->toDateString()]]);
        }

        // Template
        $tpl = Board::create(['name' => 'Weekly course plan', 'owner_id' => $admin->id, 'visibility' => 'everyone', 'is_template' => true, 'description' => 'Three weeks of planning with status, owner, due date and notes.']);
        $tpl->columns()->createMany([['title' => 'Status', 'type' => 'status', 'position' => 1], ['title' => 'Owner', 'type' => 'person', 'position' => 2], ['title' => 'Due date', 'type' => 'date', 'position' => 3], ['title' => 'Notes', 'type' => 'text', 'position' => 4]]);
        foreach (['Week 1', 'Week 2', 'Week 3'] as $i => $t) {
            $g = $tpl->groups()->create(['title' => $t, 'color' => ['#0B5D1E', '#C8961A', '#3A8D4B'][$i], 'position' => $i]);
            foreach (['Prepare slides', 'Post lesson', 'Grade work'] as $p => $title) {
                $tpl->items()->create(['board_group_id' => $g->id, 'title' => $title, 'position' => $p]);
            }
        }

        // ---------- IT201 ----------
        $web = Course::create(['code' => 'IT201', 'title' => 'Web Development Fundamentals', 'description' => 'HTML, CSS and how the web works.', 'program_id' => $bsit->id, 'term_id' => $term->id, 'instructor_id' => $james->id, 'settings' => ['ai_enabled' => true, 'self_enroll' => true]]);
        foreach ($students->slice(4, 6) as $s) {
            Enrollment::create(['course_id' => $web->id, 'user_id' => $s->id]);
        }
        $wm = $web->modules()->create(['title' => 'HTML basics', 'position' => 1]);
        $wm->lessons()->create(['title' => 'Elements and tags', 'type' => 'text', 'position' => 1, 'body' => "HTML describes the structure of a page with elements. Most elements have an opening tag and a closing tag, like <p>text</p>.\n\nHeadings go from <h1> (most important) to <h6>. Links use <a href=\"…\">. Images use <img src=\"…\" alt=\"description\">; always write alt text for screen readers."]);
        $web->assignments()->create(['title' => 'Build a personal profile page', 'instructions' => 'One HTML page with a heading, a photo with alt text, a list and a link.', 'category' => 'assignment', 'due_at' => now()->addDays(6), 'points' => 50]);
        tap(Board::create(['kind' => 'course', 'name' => 'IT201 course plan', 'course_id' => $web->id, 'owner_id' => $james->id, 'visibility' => 'course']), function (Board $b) {
                $b->columns()->createMany([['title' => 'Status', 'type' => 'status', 'position' => 1], ['title' => 'Owner', 'type' => 'person', 'position' => 2], ['title' => 'Due date', 'type' => 'date', 'position' => 3]]);
                $b->groups()->create(['title' => 'Week 1', 'position' => 0]);
            });

        // An archived course from last term
        Course::create(['code' => 'CS100', 'title' => 'Computing Concepts', 'program_id' => $bscs->id, 'term_id' => Term::first()->id, 'instructor_id' => $maria->id, 'status' => 'archived']);

        $this->command?->info('Demo accounts (password '.self::PASSWORD.'): superadmin@, registrar@, instructor@, student@, parent@learnboard.test');
    }
}
