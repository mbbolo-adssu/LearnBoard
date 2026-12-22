<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Setting;
use App\Models\User;
use App\Support\Grades;
use App\Support\GradeSheet;
use App\Support\Xlsx;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Class list import and grade sheet export in the registrar's format. All names here are made up. */
class GradeSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** A sheet laid out like the registrar's: school block, course block, header, sub-header, Male/Female sections, footer. */
    private function registrarSheet(array $extraRows = []): string
    {
        $rows = [
            0 => [0 => 'AGUSAN DEL SUR STATE UNIVERSITY'],
            1 => [0 => 'Bunawan, Agusan del Sur'],
            3 => [7 => 'Gradesheet ID:', 8 => '99001'],
            5 => [0 => 'GRADE SHEET'],
            7 => [0 => 'Course No.:', 2 => 'TEST 100', 4 => 'Descriptive Title:', 6 => 'Sample Subject'],
            8 => [0 => 'Course and Year:', 2 => 'BSIT - 1A', 4 => 'Semester:', 5 => 'First Semester', 7 => 'A.Y.:', 8 => '2026-2027'],
            9 => [0 => 'No. of Students:', 2 => '4', 4 => 'Schedule:', 5 => 'LAB - T 08:00 AM - 11:00 AM (Room 1)'],
            10 => [0 => 'Dropped:', 1 => '0', 2 => 'Conditional:', 3 => '0', 4 => 'Passed:', 5 => '0', 6 => 'Failed:', 7 => '0'],
            12 => ['No.', 'Student ID', 'NAME OF STUDENTS', '', '', '', 'COURSE & YEAR', 'FINAL GRADE', 'REMARKS', 'EMAIL'],
            13 => [2 => 'Last', 3 => ',', 4 => 'First', 5 => 'MI'],
            14 => [0 => 'Male'],
            15 => ['1', 'TS-000001', 'SANTOS', ',', 'JUAN MIGUEL', 'R.', 'BSIT - 1A', '', 'No Grade', 'jmsantos@example.edu'],
            16 => ['2', 'TS-000002', 'DELA PEÑA', ',', 'CARLO', '', 'BSIT - 2A', '', 'No Grade', 'cdelapena@example.edu'],
            17 => [0 => 'Female'],
            18 => ['3', 'TS-000003', 'CASTAÑO', ',', 'ANA MARIE', 'L', 'BSIT - 1A', '', 'No Grade', 'amcastano@example.edu'],
            19 => ['4', 'TS-000004', 'REYES', ',', 'LIZA', 'B.', 'BSIT - 1A', '', 'No Grade', 'not-an-email'],
        ] + $extraRows;
        $rows[30] = [0 => 'Prepared by:'];
        $rows[32] = [1 => 'MS SAMPLE INSTRUCTOR'];
        ksort($rows);
        $path = tempnam(sys_get_temp_dir(), 'gs').'.xlsx';
        file_put_contents($path, Xlsx::write($rows));

        return $path;
    }

    public function test_parses_the_registrar_layout(): void
    {
        $parsed = GradeSheet::read($this->registrarSheet(), 'xlsx');

        $this->assertSame(['gradesheet_id' => '99001', 'code' => 'TEST 100', 'title' => 'Sample Subject', 'class_block' => 'BSIT - 1A', 'semester' => 'First Semester', 'academic_year' => '2026-2027', 'schedule' => 'LAB - T 08:00 AM - 11:00 AM (Room 1)'], $parsed['meta']);
        $this->assertCount(4, $parsed['rows']);
        [$a, $b, $c, $d] = $parsed['rows'];
        $this->assertSame(['Santos', 'Juan Miguel', 'R.', 'male', 'Juan Miguel R. Santos'], [$a['last_name'], $a['first_name'], $a['middle_initial'], $a['sex'], $a['name']]);
        $this->assertSame(['Dela Peña', '', 'BSIT - 2A'], [$b['last_name'], $b['middle_initial'], $b['year_section']]);
        $this->assertSame(['Castaño', 'L.', 'female'], [$c['last_name'], $c['middle_initial'], $c['sex']]);
        $this->assertSame('Email address is not valid', $d['error']);
    }

    public function test_parses_a_plain_csv_with_one_name_column(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gs');
        file_put_contents($path, "\xEF\xBB\xBFStudent ID,Name,Sex,Email\nTS-1,\"DELA CRUZ, PEDRO P.\",M,pdc@example.edu\nTS-2,Rosa Lim,F,rlim@example.edu\n");
        $rows = GradeSheet::read($path, 'csv')['rows'];

        $this->assertSame(['Dela Cruz', 'Pedro', 'P.', 'male'], [$rows[0]['last_name'], $rows[0]['first_name'], $rows[0]['middle_initial'], $rows[0]['sex']]);
        $this->assertSame(['Lim', 'Rosa', 'female'], [$rows[1]['last_name'], $rows[1]['first_name'], $rows[1]['sex']]);
    }

    public function test_instructor_imports_a_class_list_into_their_course(): void
    {
        $instructor = User::where('email', 'instructor@learnboard.test')->firstOrFail();
        $course = Course::where('code', 'CS101')->firstOrFail();
        // An existing student with the same email keeps their name; blank details are filled in
        $existing = User::create(['name' => 'Juan Santos', 'email' => 'jmsantos@example.edu', 'role' => 'student', 'password' => 'x', 'status' => 'active']);
        // A staff email in the sheet must not be turned into a student
        User::create(['name' => 'Staff Person', 'email' => 'cdelapena@example.edu', 'role' => 'instructor', 'password' => 'x', 'status' => 'active']);

        $file = new UploadedFile($this->registrarSheet(), 'class list.xlsx', null, null, true);
        $review = $this->actingAs($instructor)->post(route('class-lists.preview'), ['file' => $file, 'course_id' => $course->id]);
        $review->assertRedirect();
        $this->get($review->headers->get('Location'))->assertOk()
            ->assertSee('Castaño')->assertSee('Existing account')->assertSee('This email belongs to an instructor account', false)
            ->assertSee('Email address is not valid')->assertSee('Import 2 students');

        $token = basename(parse_url($review->headers->get('Location'), PHP_URL_PATH));
        $this->post(route('class-lists.confirm', $token), ['apply_meta' => 1, 'invite' => 1])->assertRedirect(route('enrollments.index', $course));

        $new = User::where('email', 'amcastano@example.edu')->firstOrFail();
        $this->assertSame(['student', 'Ana Marie L. Castaño', 'TS-000003', 'female', 'BSIT - 1A'], [$new->role, $new->name, $new->student_number, $new->sex, $new->year_section]);
        $this->assertNotNull($new->email_verified_at);
        $this->assertTrue($course->hasStudent($new));
        $existing->refresh();
        $this->assertSame(['Juan Santos', 'TS-000001', 'Santos'], [$existing->name, $existing->student_number, $existing->last_name]);
        $this->assertTrue($course->hasStudent($existing));
        $this->assertFalse(User::where('email', 'cdelapena@example.edu')->first()->isStudent());
        $this->assertSame('First Semester', $course->fresh()->setting('semester'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'classlist.import']);
        $this->assertNull(session('classlist.'.$token));
    }

    public function test_new_course_from_sheet_and_access_rules(): void
    {
        $instructor = User::where('email', 'instructor@learnboard.test')->firstOrFail();
        $file = new UploadedFile($this->registrarSheet(), 'list.xlsx', null, null, true);
        $review = $this->actingAs($instructor)->post(route('class-lists.preview'), ['file' => $file, 'course_id' => 'new']);
        $token = basename(parse_url($review->headers->get('Location'), PHP_URL_PATH));
        $this->post(route('class-lists.confirm', $token))->assertRedirect();

        $course = Course::where('code', 'TEST 100')->firstOrFail();
        $this->assertSame([$instructor->id, 'Sample Subject', 'BSIT - 1A', '99001'], [$course->instructor_id, $course->title, $course->setting('class_block'), $course->setting('gradesheet_id')]);
        $this->assertSame(3, $course->students()->count());

        // Another instructor cannot import into or export this course; students cannot reach the import page
        $other = User::where('role', 'instructor')->where('id', '!=', $instructor->id)->firstOrFail();
        $this->actingAs($other)->get(route('grade-sheet.export', $course))->assertForbidden();
        $this->actingAs($other)->post(route('class-lists.preview'), ['file' => new UploadedFile($this->registrarSheet(), 'l.xlsx', null, null, true), 'course_id' => $course->id])->assertForbidden();
        $this->actingAs(User::where('email', 'student@learnboard.test')->firstOrFail())->get(route('class-lists.create'))->assertForbidden();
    }

    public function test_exports_final_grades_in_the_registrar_format(): void
    {
        Setting::put('grading.scale', Grades::PH_SCALE);
        Setting::put('grading.passing_percent', '75');
        $instructor = User::where('email', 'instructor@learnboard.test')->firstOrFail();
        $course = Course::where('code', 'CS101')->firstOrFail();
        $course->students()->first()->update(['sex' => 'female', 'year_section' => 'BSCS - 1A']);

        $sheet = GradeSheet::build($course);
        $this->assertSame($course->students()->count(), $sheet['counts']['students']);
        $all = $sheet['groups']->flatMap(fn ($g) => $g['rows']);
        foreach ($all as $r) {
            $this->assertContains($r['remarks'], ['Passed', 'Conditional', 'Failed', 'No Grade', 'Dropped']);
            if ($r['percent'] !== null) {
                $this->assertSame(Grades::remarksOf($r['grade']), $r['remarks']);
                $this->assertMatchesRegularExpression('/^[1-5]\.\d\d$/', $r['grade']);
            }
        }

        $this->actingAs($instructor)->get(route('grade-sheet.show', $course))->assertOk()->assertSee('GRADE SHEET')->assertSee('Signature over printed name of Instructor')->assertSee('Female');
        $response = $this->get(route('grade-sheet.export', $course))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        // The export reads back in as a class list with the same students
        $path = tempnam(sys_get_temp_dir(), 'gs').'.xlsx';
        file_put_contents($path, $response->getContent());
        $back = GradeSheet::read($path, 'xlsx');
        $this->assertSame('CS101', $back['meta']['code']);
        $this->assertEqualsCanonicalizing($all->pluck('email')->all(), array_column($back['rows'], 'email'));
        $this->assertSame($all->pluck('remarks')->sort()->values()->all(), collect($back['rows'])->pluck('remarks')->sort()->values()->all());
    }

    public function test_template_downloads_and_reads_back(): void
    {
        $this->actingAs(User::where('email', 'instructor@learnboard.test')->firstOrFail());
        $xlsx = $this->get(route('class-lists.template'))->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'gs').'.xlsx';
        file_put_contents($path, $xlsx);
        $parsed = GradeSheet::read($path, 'xlsx');
        $this->assertSame([], $parsed['rows']);
        $this->assertSame(['No students were found under the header row.'], $parsed['errors']);
        $csv = $this->get(route('class-lists.template', ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Student ID","Last name","First name",MI,Sex,"Course & Year",Email', $csv);
    }

    public function test_passing_mark_drives_remarks(): void
    {
        Setting::put('grading.passing_percent', '75');
        Setting::put('grading.scale', Grades::PH_SCALE);
        $this->assertSame(['Passed', 'Conditional', 'Failed', 'No Grade'], [Grades::remarks(75), Grades::remarks(74.9), Grades::remarks(72.9), Grades::remarks(null)]);
        $this->assertSame(['1.00', '2.00', '3.00', '4.00', '5.00'], [Grades::letter(98), Grades::letter(88), Grades::letter(75), Grades::letter(73), Grades::letter(60)]);
    }

    public function test_super_admin_sets_scale_passing_mark_and_header(): void
    {
        $admin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Use the college scale (1.00–5.00)')->assertSee('Passing mark')->assertSee('Base grade');
        $form = ['school_name' => 'Agusan del Sur State University', 'school_address' => 'Bunawan, Agusan del Sur', 'school_website' => 'http://adssu.edu.ph', 'school_email' => 'op@adssu.edu.ph',
            'scale' => Grades::PH_SCALE, 'passing_percent' => '75', 'base_percent' => '50', 'ai_model' => 'claude-opus-5-5', 'ai_daily' => 50, 'ai_budget' => 0, 'dpo_name' => 'DPO',
            'ret_ai' => 180, 'ret_notifications' => 180, 'ret_audit' => 5, 'ret_inactive' => 0, 'response_days' => 15];
        $this->put('/admin/settings', $form)->assertSessionHasNoErrors();
        $this->assertSame(75.0, Grades::passingPercent());
        $this->assertSame(50.0, Grades::basePercent());
        $this->assertSame('1.00', array_key_first(Grades::scale()));
    }
}
