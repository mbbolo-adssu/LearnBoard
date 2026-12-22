<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Course extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'title', 'description', 'program_id', 'term_id', 'instructor_id', 'enrollment_code', 'status', 'settings'];

    /** ADSSU semester: 18 class weeks, midterm examination in week 9, final examination in week 18. */
    public const SEMESTER_WEEKS = 18;

    public const MIDTERM_EXAM_WEEK = 9;

    public const FINAL_EXAM_WEEK = 18;

    /** Monday-based start of class week $n (1–18), counted from the semester's start date. */
    public function weekStart(int $n): ?\Carbon\Carbon
    {
        $this->loadMissing('term');
        $start = $this->term?->starts_on;

        return $start ? $start->copy()->startOfDay()->addWeeks($n - 1) : null;
    }

    public function weekEnd(int $n): ?\Carbon\Carbon
    {
        return $this->weekStart($n)?->addDays(6)->endOfDay();
    }

    /** Where today falls in the 18-week semester: 0 before it starts, 1–18 during it, 19 once it has ended; null without a term start date. */
    public function semesterWeek(?\Carbon\Carbon $on = null): ?int
    {
        $start = $this->weekStart(1);
        if (! $start) {
            return null;
        }
        $on ??= now();
        if ($on->lt($start)) {
            return 0;
        }

        return min(self::SEMESTER_WEEKS + 1, intdiv((int) $start->diffInDays($on), 7) + 1);
    }

    /** Grading periods for term-based grading (ADSSU: Midterm 40%, Final term 60%). */
    public const TERMS = ['midterm' => 'Midterm', 'final' => 'Final term'];

    /** Grade categories and their labels (quizzes and term exams come from quizzes; the rest from assignments). */
    public const GRADE_CATEGORIES = ['quiz' => 'Quizzes / assignments', 'performance_task' => 'Performance task', 'project' => 'Requirements / project', 'assignment' => 'Assignments', 'exam' => 'Term exam'];

    /** How grades are built (Sec. 86): Student output 60% (quizzes, performance tasks, requirements) and the term exam 40%. */
    public const GRADE_PROFILES = [
        'non_lab' => ['label' => 'Course without laboratory', 'hint' => 'Quizzes / assignments / performance tasks 40% · Requirement / project 20% · Term exam 40%',
            'weights' => ['quiz' => 40, 'performance_task' => 0, 'project' => 20, 'assignment' => 0, 'exam' => 40]],
        'lab' => ['label' => 'Course with laboratory', 'hint' => 'Quizzes / assignments 20% · Performance task 20% · Requirement / project 20% · Term exam 40%',
            'weights' => ['quiz' => 20, 'performance_task' => 20, 'project' => 20, 'assignment' => 0, 'exam' => 40]],
    ];

    protected function casts(): array
    {
        return ['settings' => 'array', 'grades_locked_at' => 'datetime'];
    }

    /** Midterm/final grading: each term is graded with the category weights, then terms are combined with term weights. */
    public function usesTerms(): bool
    {
        return $this->setting('grading_mode') === 'term';
    }

    public function termWeights(): array
    {
        return $this->setting('term_weights', ['midterm' => 40, 'final' => 60]);
    }

    /** The grading period of an item: its own setting, else by due date (on or before the end of week 9 = midterm), else final. */
    public function termOf(?string $term, ?\Carbon\CarbonInterface $due): string
    {
        if (isset(self::TERMS[$term ?? ''])) {
            return $term;
        }
        $this->loadMissing('term');
        $cut = $this->setting('midterm_ends_on')
            ? \Carbon\Carbon::parse($this->setting('midterm_ends_on'))->endOfDay()
            : $this->weekEnd(self::MIDTERM_EXAM_WEEK);

        return $due && $cut && $due->lte($cut) ? 'midterm' : 'final';
    }

    protected static function booted(): void
    {
        static::creating(function (Course $course) {
            $course->enrollment_code ??= self::newEnrollmentCode();
        });
    }

    public static function newEnrollmentCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (self::withTrashed()->where('enrollment_code', $code)->exists());

        return $code;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    /** Category weights in percent, e.g. ['assignment' => 40, 'quiz' => 30, ...]. */
    /** non_lab, lab or custom. Courses set up before profiles existed are recognised by their saved weights. */
    public function gradeProfile(): string
    {
        $p = $this->setting('grading_profile');
        if ($p === 'custom' || isset(self::GRADE_PROFILES[$p])) {
            return $p;
        }
        $saved = $this->setting('weights');
        if ($saved === null) {
            return 'non_lab';
        }
        foreach (self::GRADE_PROFILES as $key => $profile) {
            if (array_map('floatval', $saved) + array_fill_keys(array_keys($profile['weights']), 0.0) == array_map('floatval', $profile['weights'])) {
                return $key;
            }
        }

        return 'custom';
    }

    public function gradeWeights(): array
    {
        $profile = $this->gradeProfile();

        return $profile === 'custom' ? $this->setting('weights', ['assignment' => 40, 'project' => 20, 'exam' => 20, 'quiz' => 20]) : self::GRADE_PROFILES[$profile]['weights'];
    }

    /** The category an item counts under. Under a profile the college's categories apply: with no laboratory, quizzes and performance tasks share one 40%. */
    public function gradeCategoryOf(string $category): string
    {
        return match ($this->gradeProfile()) {
            'non_lab' => in_array($category, ['quiz', 'performance_task', 'assignment'], true) ? 'quiz' : $category,
            'lab' => $category === 'assignment' ? 'quiz' : $category, // assignments count together with quizzes
            default => $category,
        };
    }

    public function aiEnabled(): bool
    {
        return (bool) $this->setting('ai_enabled', true) && Setting::get('ai.enabled', '0') === '1';
    }

    public function program(): BelongsTo { return $this->belongsTo(Program::class); }
    public function term(): BelongsTo { return $this->belongsTo(Term::class); }
    public function instructor(): BelongsTo { return $this->belongsTo(User::class, 'instructor_id'); }
    public function sections(): HasMany { return $this->hasMany(Section::class); }
    public function enrollments(): HasMany { return $this->hasMany(Enrollment::class); }
    public function modules(): HasMany { return $this->hasMany(Module::class)->orderBy('position'); }
    public function assignments(): HasMany { return $this->hasMany(Assignment::class); }
    public function quizzes(): HasMany { return $this->hasMany(Quiz::class); }
    public function announcements(): HasMany { return $this->hasMany(Announcement::class)->latest(); }
    public function threads(): HasMany { return $this->hasMany(DiscussionThread::class); }
    public function liveSessions(): HasMany { return $this->hasMany(LiveSession::class)->orderBy('starts_at'); }
    public function attendanceSessions(): HasMany { return $this->hasMany(AttendanceSession::class)->orderByDesc('held_on'); }
    public function boards(): HasMany { return $this->hasMany(Board::class); }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments')
            ->wherePivot('status', 'active')
            ->withPivot('section_id')
            ->orderBy('name');
    }

    public function lessons()
    {
        return Lesson::whereIn('module_id', $this->modules()->pluck('id'));
    }

    public function isManagedBy(User $user): bool
    {
        return $user->isAdmin() || $this->instructor_id === $user->id;
    }

    public function hasStudent(User $user): bool
    {
        return $this->enrollments()->where('user_id', $user->id)->where('status', 'active')->exists();
    }

    public function isVisibleTo(User $user): bool
    {
        if ($this->isManagedBy($user) || $this->hasStudent($user)) {
            return true;
        }

        return $user->isParent() && $this->enrollments()->whereIn('user_id', $user->children()->pluck('users.id'))->exists();
    }

    /** Percent of lessons a student has completed. */
    public function progressFor(User $user): int
    {
        $lessonIds = $this->lessons()->pluck('id');
        if ($lessonIds->isEmpty()) {
            return 0;
        }
        $done = LessonCompletion::where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->count();

        return (int) round($done / $lessonIds->count() * 100);
    }
}
