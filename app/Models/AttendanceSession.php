<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AttendanceSession extends Model
{
    /** The QR code and the typed code change every WINDOW seconds; a code stays valid for GRACE more windows (60–90 s in all). */
    public const WINDOW = 30;
    public const GRACE = 2;
    /** No 0/O, 1/I/L, 2/Z, 5/S, 8/B: easy to read off a projector and type on a phone. */
    private const ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';
    /** Students below this attendance rate are flagged for follow-up. */
    public const AT_RISK = 80;

    protected $fillable = ['course_id', 'section_id', 'held_on', 'title', 'checkin_opened_at', 'checkin_closes_at', 'late_after', 'checkin_secret'];

    protected $hidden = ['checkin_secret'];

    protected function casts(): array
    {
        return ['held_on' => 'date', 'checkin_opened_at' => 'datetime', 'checkin_closes_at' => 'datetime', 'late_after' => 'integer'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function section(): BelongsTo { return $this->belongsTo(Section::class); }
    public function records(): HasMany { return $this->hasMany(AttendanceRecord::class); }

    public function label(): string
    {
        return $this->title ?: 'Class meeting';
    }

    public function isCheckinOpen(): bool
    {
        return $this->checkin_opened_at && $this->checkin_closes_at && $this->checkin_closes_at->isFuture() && $this->checkin_secret;
    }

    /** Students who should be at this meeting: the whole class, or one section. */
    public function expectedStudents(): Collection
    {
        return $this->studentsQuery()->get();
    }

    /** The course's active students, limited to this meeting's section. (wherePivot must be called on the relation itself, not inside when().) */
    private function studentsQuery(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        $query = $this->course->students();
        if ($this->section_id) {
            $query->wherePivot('section_id', $this->section_id);
        }

        return $query;
    }

    public function openCheckin(int $minutes, ?int $lateAfter = null): void
    {
        $this->forceFill([
            'checkin_secret' => $this->checkin_secret ?: Str::random(48),
            // Reopening keeps the first opening time, so "late" still counts from the start of class
            'checkin_opened_at' => $this->checkin_opened_at && $this->checkin_opened_at->isSameDay(now()) ? $this->checkin_opened_at : now(),
            'checkin_closes_at' => now()->addMinutes(max(1, min(240, $minutes))),
            'late_after' => $lateAfter ?? $this->late_after,
        ])->save();
    }

    /** Close check-in; optionally mark everyone who did not check in (and has no other mark) as absent. Returns how many were marked absent. */
    public function closeCheckin(bool $markRestAbsent = false): int
    {
        $this->forceFill(['checkin_closes_at' => now()])->save();
        if (! $markRestAbsent) {
            return 0;
        }
        $marked = $this->records()->pluck('user_id')->flip();
        $missing = $this->expectedStudents()->reject(fn ($s) => $marked->has($s->id));
        foreach ($missing as $s) {
            $this->records()->create(['user_id' => $s->id, 'status' => 'absent', 'method' => 'manual']);
        }

        return $missing->count();
    }

    public function window(?int $time = null): int
    {
        return intdiv($time ?? now()->getTimestamp(), self::WINDOW);
    }

    public function secondsLeftInWindow(): int
    {
        return self::WINDOW - now()->getTimestamp() % self::WINDOW;
    }

    /** @return array{0: string, 1: string} [token for the QR link, code students can type] */
    public function credentials(?int $window = null): array
    {
        $mac = hash_hmac('sha256', $this->id.':'.($window ?? $this->window()), (string) $this->checkin_secret, true);
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[ord($mac[16 + $i]) % strlen(self::ALPHABET)];
        }

        return [substr(bin2hex($mac), 0, 12), $code];
    }

    public function scanUrl(): string
    {
        return route('attendance.scan', [$this->id, $this->credentials()[0]]);
    }

    public function acceptsToken(string $token): bool
    {
        return $this->accepts(0, strtolower($token));
    }

    public function acceptsCode(string $code): bool
    {
        return $this->accepts(1, strtoupper(preg_replace('/[\s-]+/', '', $code)));
    }

    private function accepts(int $which, string $given): bool
    {
        if (! $this->isCheckinOpen() || $given === '') {
            return false;
        }
        $now = $this->window();
        for ($w = $now; $w >= $now - self::GRACE; $w--) {
            if (hash_equals($this->credentials($w)[$which], $given)) {
                return true;
            }
        }

        return false;
    }

    public function statusIfCheckingInNow(): string
    {
        return $this->late_after > 0 && $this->checkin_opened_at && now()->greaterThan($this->checkin_opened_at->copy()->addMinutes($this->late_after)) ? 'late' : 'present';
    }

    /**
     * Record a student's own check-in. Results: checked_in, already (kept as it was), not_expected (not in this class or section).
     * An "absent" mark made earlier is replaced while check-in is open; present/late/excused marks are kept.
     *
     * @return array{0: string, 1: ?AttendanceRecord}
     */
    public function checkIn(User $student, string $method): array
    {
        $expected = $this->studentsQuery()->where('users.id', $student->id)->exists();
        if (! $expected) {
            return ['not_expected', null];
        }
        $record = $this->records()->where('user_id', $student->id)->first();
        if ($record && $record->status !== 'absent') {
            return ['already', $record];
        }
        $record ??= new AttendanceRecord(['attendance_session_id' => $this->id, 'user_id' => $student->id]);
        $record->fill(['status' => $this->statusIfCheckingInNow(), 'checked_in_at' => now(), 'method' => $method])->save();

        return ['checked_in', $record];
    }
}
