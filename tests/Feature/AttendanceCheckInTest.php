<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\User;
use App\Support\QrCode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QR / code check-in for attendance, the projector feed, closing, manual overrides and the attendance rate. */
class AttendanceCheckInTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->course = Course::whereNotNull('instructor_id')->whereHas('enrollments', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $this->teacher = User::findOrFail($this->course->instructor_id);
        $this->student = $this->course->students()->firstOrFail();
    }

    private function openSession(array $attrs = []): AttendanceSession
    {
        $this->actingAs($this->teacher)->post(route('attendance.store', $this->course), $attrs + ['held_on' => today()->toDateString(), 'mode' => 'qr', 'minutes' => 15, 'late_after' => 10, 'title' => 'Lecture 7'])
            ->assertRedirect();

        return AttendanceSession::latest('id')->firstOrFail();
    }

    private function token(AttendanceSession $s): string
    {
        return $s->fresh()->credentials()[0];
    }

    public function test_qr_encoder_draws_a_valid_symbol(): void
    {
        $m = QrCode::matrix('https://lms.example.edu/a/12/0123456789ab');
        $this->assertCount(29, $m); // version 3
        foreach ([[0, 0], [0, 22], [22, 0]] as [$y, $x]) { // finder patterns: dark ring, light ring, dark core
            $this->assertTrue($m[$y][$x] && $m[$y + 6][$x + 6] && $m[$y + 3][$x + 3]);
            $this->assertFalse($m[$y + 1][$x + 1]);
        }
        $this->assertSame($m, QrCode::matrix('https://lms.example.edu/a/12/0123456789ab'));
        $this->assertStringStartsWith('<svg', QrCode::svg('hello'));
    }

    public function test_instructor_starts_qr_check_in_and_sees_the_projector_panel(): void
    {
        $session = $this->openSession();
        $this->assertTrue($session->isCheckinOpen());
        $this->assertSame(10, $session->late_after);
        [$token, $code] = $session->credentials();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{12}$/', $token);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $code);

        $this->get(route('attendance.edit', [$this->course, $session]))->assertOk()
            ->assertSee('data-att-live', false)->assertSee('Scan to check in')->assertSee('<svg', false)->assertSee(substr($code, 0, 3));
        $this->get(route('attendance.index', $this->course))->assertOk()->assertSee('Check-in is open');

        $this->get(route('attendance.live', [$this->course, $session]))->assertOk()
            ->assertJsonPath('open', true)->assertJsonPath('code', $code)->assertJsonPath('in', 0)->assertJsonMissingPath('checkin_secret');
        $this->actingAs($this->student)->get(route('attendance.live', [$this->course, $session]))->assertForbidden();

        // QR check-in is only for today's class
        $this->actingAs($this->teacher)->post(route('attendance.store', $this->course), ['held_on' => today()->addDay()->toDateString(), 'mode' => 'qr'])->assertSessionHasErrors('held_on');
    }

    public function test_student_scans_and_is_checked_in_once(): void
    {
        $session = $this->openSession();
        $scan = route('attendance.scan', [$session->id, $this->token($session)]);

        $this->actingAs($this->student)->get($scan)->assertRedirect(route('attendance.checkin', $session->id));
        $this->get(route('attendance.checkin', $session->id))->assertOk()->assertSee('checked in')->assertSee('Present');
        $rec = AttendanceRecord::where('attendance_session_id', $session->id)->where('user_id', $this->student->id)->firstOrFail();
        $this->assertSame(['present', 'qr'], [$rec->status, $rec->method]);
        $this->assertNotNull($rec->checked_in_at);

        // A second scan keeps the first mark
        $this->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id))->assertOk()->assertSee('Already recorded');
        $this->assertSame(1, AttendanceRecord::where('attendance_session_id', $session->id)->count());

        $this->actingAs($this->teacher)->get(route('attendance.live', [$this->course, $session]))->assertJsonPath('in', 1)->assertJsonPath('recent.0.status', 'present');
    }

    public function test_scanning_while_signed_out_completes_after_login(): void
    {
        $session = $this->openSession();
        auth()->logout();
        $this->get(route('attendance.scan', [$session->id, $this->token($session)]))->assertRedirect(route('attendance.checkin', $session->id));
        $this->get(route('attendance.checkin', $session->id))->assertRedirect(route('login'));

        // Signing in takes a while: the scanned code has expired by now, but the pass from the scan still counts
        $this->travel(3)->minutes();
        $this->actingAs($this->student)->get(route('attendance.checkin', $session->id))->assertOk()->assertSee('checked in');
        $this->assertSame('present', AttendanceRecord::where('attendance_session_id', $session->id)->value('status'));
    }

    public function test_old_codes_expire_and_late_arrivals_are_marked_late(): void
    {
        $session = $this->openSession();
        $old = $this->token($session);
        $this->travel(2)->minutes();
        $this->actingAs($this->student)->get(route('attendance.scan', [$session->id, $old]))->assertStatus(410)->assertSee('This code has expired');
        $this->get(route('attendance.scan', [$session->id, 'ffffffffffff']))->assertStatus(410);

        $this->travel(9)->minutes(); // 11 minutes after opening, late after 10
        $this->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id))->assertSee('Checked in, late');
        $this->assertSame('late', AttendanceRecord::where('attendance_session_id', $session->id)->value('status'));
    }

    public function test_students_can_type_the_code_instead(): void
    {
        $session = $this->openSession();
        [, $code] = $session->fresh()->credentials();

        $this->actingAs($this->student)->get(route('attendance.index', $this->course))->assertOk()->assertSee('Check-in is open')->assertSee('name="code"', false);
        $this->from(route('attendance.index', $this->course))->post(route('attendance.code', $this->course), ['code' => 'AAAAAA'])->assertSessionHasErrors('code');
        $this->post(route('attendance.code', $this->course), ['code' => strtolower(substr($code, 0, 3).' '.substr($code, 3))])->assertOk()->assertSee('checked in');
        $this->assertSame('code', AttendanceRecord::where('attendance_session_id', $session->id)->value('method'));
        $this->get(route('attendance.index', $this->course))->assertSee('You\'re checked in for Lecture 7', false);
    }

    public function test_only_expected_students_can_check_in(): void
    {
        $sectionA = $this->course->sections()->firstOrFail();
        $session = $this->openSession(['section_id' => $sectionA->id]);
        $outsider = $this->course->students()->get()->first(fn ($s) => (int) $s->pivot->section_id !== $sectionA->id);
        $this->assertNotNull($outsider, 'seed has students in another section');

        $this->actingAs($outsider)->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id))->assertOk()->assertSee('not on this class list');
        $this->actingAs($this->teacher)->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id))->assertSee('not on this class list');
        $this->assertSame(0, AttendanceRecord::where('attendance_session_id', $session->id)->count());
    }

    public function test_closing_marks_the_rest_absent_and_stops_check_in(): void
    {
        $session = $this->openSession();
        $this->actingAs($this->student)->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id));
        $expected = $session->expectedStudents()->count();
        $token = $this->token($session);

        $this->actingAs($this->teacher)->delete(route('attendance.close', [$this->course, $session]), ['mark_absent' => 1])
            ->assertSessionHas('status', 'Check-in closed. '.($expected - 1).' not checked in marked absent.');
        $this->assertFalse($session->fresh()->isCheckinOpen());
        $this->assertSame($expected - 1, AttendanceRecord::where('attendance_session_id', $session->id)->where('status', 'absent')->count());
        $this->get(route('attendance.scan', [$session->id, $token]))->assertStatus(410)->assertSee('Check-in is closed');

        // Reopening lets an absent student check in (late counts from the first opening)
        $other = $session->expectedStudents()->firstWhere('id', '!=', $this->student->id);
        $this->post(route('attendance.open', [$this->course, $session]), ['minutes' => 5])->assertRedirect();
        $this->actingAs($other)->get(route('attendance.scan', [$session->id, $this->token($session)]));
        $this->get(route('attendance.checkin', $session->id))->assertSee('checked in');
        $this->assertSame('present', AttendanceRecord::where('attendance_session_id', $session->id)->where('user_id', $other->id)->value('status'));
    }

    public function test_manual_marks_and_rate(): void
    {
        $this->actingAs($this->teacher)->post(route('attendance.store', $this->course), ['held_on' => today()->subDay()->toDateString(), 'mode' => 'manual'])->assertRedirect();
        $session = AttendanceSession::latest('id')->firstOrFail();
        $this->get(route('attendance.edit', [$this->course, $session]))->assertOk()->assertDontSee('data-att-live', false)->assertSee('data-roster', false);

        $this->put(route('attendance.update', [$this->course, $session]), ['status' => [$this->student->id => 'excused'], 'note' => [$this->student->id => 'Sick']])->assertRedirect();
        $rec = AttendanceRecord::where('attendance_session_id', $session->id)->firstOrFail();
        $this->assertSame(['excused', 'manual', 'Sick'], [$rec->status, $rec->method, $rec->note]);

        // Excused meetings do not count against the rate; late counts as attended
        $this->assertNull(AttendanceRecord::rate(collect([$rec])));
        $this->assertSame(50, AttendanceRecord::rate(collect([new AttendanceRecord(['status' => 'late']), new AttendanceRecord(['status' => 'absent']), $rec])));

        $this->actingAs($this->student)->get(route('attendance.index', $this->course))->assertOk()->assertSee('Excused')->assertSee('Sick');
        $this->actingAs($this->teacher)->get(route('attendance.index', $this->course))->assertOk()->assertSee('Average attendance');
        $this->delete(route('attendance.destroy', [$this->course, $session]))->assertRedirect(route('attendance.index', $this->course));
        $this->assertNull(AttendanceSession::find($session->id));
    }
}
