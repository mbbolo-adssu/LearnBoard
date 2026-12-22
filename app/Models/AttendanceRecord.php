<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    public const STATUSES = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'];
    public const COLORS = ['present' => '#22A06B', 'late' => '#F5A623', 'absent' => '#E5484D', 'excused' => '#7C5CFF'];
    public const METHODS = ['qr' => 'QR scan', 'code' => 'Code', 'manual' => 'Marked by instructor'];

    protected $fillable = ['attendance_session_id', 'user_id', 'status', 'note', 'checked_in_at', 'method'];

    protected function casts(): array
    {
        return ['checked_in_at' => 'datetime'];
    }

    public function session(): BelongsTo { return $this->belongsTo(AttendanceSession::class, 'attendance_session_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Attendance rate in %: present and late count as attended; excused meetings are left out. Null when nothing is marked yet. */
    public static function rate(\Illuminate\Support\Collection $records): ?int
    {
        $attended = $records->whereIn('status', ['present', 'late'])->count();
        $counted = $attended + $records->where('status', 'absent')->count();

        return $counted ? (int) round($attended / $counted * 100) : null;
    }

    public function attended(): bool
    {
        return in_array($this->status, ['present', 'late'], true);
    }
}
