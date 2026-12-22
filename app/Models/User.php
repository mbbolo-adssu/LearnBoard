<?php

namespace App\Models;

use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use MustVerifyEmailTrait, Notifiable, SoftDeletes;

    public const ROLES = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin / Registrar',
        'instructor' => 'Instructor',
        'student' => 'Student',
        'parent' => 'Parent / Guardian',
    ];

    protected $fillable = [
        'name', 'last_name', 'first_name', 'middle_initial', 'sex', 'year_section', 'email', 'password', 'role', 'status', 'is_minor', 'student_number', 'phone', 'timezone', 'notification_prefs',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'google_id'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'notification_prefs' => 'array',
            'is_minor' => 'boolean',
            'privacy_ack_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isSuperAdmin(): bool { return $this->role === 'super_admin'; }
    public function isAdmin(): bool { return in_array($this->role, ['super_admin', 'admin'], true); }
    public function isInstructor(): bool { return $this->role === 'instructor'; }
    public function isStudent(): bool { return $this->role === 'student'; }
    public function isParent(): bool { return $this->role === 'parent'; }
    public function isStaff(): bool { return in_array($this->role, ['super_admin', 'admin', 'instructor'], true); }

    /** Roles that must use two-step verification: chosen by a super admin in System settings. */
    public static function twoFactorRoles(): array
    {
        $saved = Setting::get('security.2fa_roles');
        if ($saved === null) { // never chosen: the server default (REQUIRE_STAFF_2FA)
            return config('learnboard.require_staff_2fa') ? ['super_admin', 'admin', 'instructor'] : [];
        }

        return array_values(array_intersect(array_keys(self::ROLES), explode(',', $saved)));
    }

    public function requiresTwoFactor(): bool
    {
        return in_array($this->role, self::twoFactorRoles(), true);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function wantsNotification(string $channel): bool
    {
        $prefs = $this->notification_prefs ?? [];

        return $prefs[$channel] ?? true;
    }

    /** First name without titles such as Dr. or Prof. */
    public function firstName(): string
    {
        $parts = array_values(array_filter(explode(' ', $this->name), fn ($p) => ! preg_match('/^(dr|prof|mr|mrs|ms|engr|atty)\.?$/i', $p)));

        return $parts[0] ?? $this->name;
    }

    /** Surname, first name and middle initial as on the registrar's grade sheet (falls back to splitting the display name). */
    public function sheetName(): array
    {
        if ($this->last_name) {
            return [$this->last_name, (string) $this->first_name, (string) $this->middle_initial];
        }
        $parts = preg_split('/\s+/', trim(preg_replace('/^(Dr|Prof|Mr|Ms|Mrs|Engr|Atty)\.?\s+/i', '', $this->name)));
        $last = count($parts) > 1 ? array_pop($parts) : '';
        $mi = count($parts) > 1 && preg_match('/^[A-Z]\.?$/u', end($parts)) ? array_pop($parts) : '';

        return [$last, implode(' ', $parts), rtrim($mi, '.').($mi ? '.' : '')];
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }

    public function teachingCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function enrolledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'enrollments')->withPivot('section_id', 'status')->withTimestamps();
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'guardian_id', 'student_id');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'student_id', 'guardian_id');
    }

    /** Courses this user can open, whatever their role. */
    public function visibleCourses()
    {
        return match (true) {
            $this->isAdmin() => Course::query(),
            $this->isInstructor() => Course::where('instructor_id', $this->id),
            $this->isParent() => Course::whereHas('enrollments', fn ($q) => $q->whereIn('user_id', $this->children()->pluck('users.id'))),
            default => Course::whereHas('enrollments', fn ($q) => $q->where('user_id', $this->id)->where('status', 'active')),
        };
    }
}
