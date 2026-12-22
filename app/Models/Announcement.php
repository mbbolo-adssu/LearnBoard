<?php

namespace App\Models;

use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/**
 * A course or school-wide announcement. publish_at in the future = scheduled (only its author and the course's
 * instructors see it until then); notified_at is set once the audience was notified.
 */
class Announcement extends Model
{
    public const PRIORITIES = ['normal' => 'Normal', 'important' => 'Important'];

    protected $fillable = ['course_id', 'user_id', 'title', 'body', 'ai_generated', 'priority', 'pinned_at', 'publish_at', 'notified_at', 'edited_at'];

    protected function casts(): array
    {
        return ['ai_generated' => 'boolean', 'pinned_at' => 'datetime', 'publish_at' => 'datetime', 'notified_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function attachments(): MorphMany { return $this->morphMany(Attachment::class, 'attachable')->orderBy('position'); }
    public function readers(): BelongsToMany { return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at'); }

    public function isScheduled(): bool { return $this->publish_at !== null && $this->publish_at->isFuture(); }
    public function isImportant(): bool { return $this->priority === 'important'; }
    public function postedAt(): \Illuminate\Support\Carbon { return $this->publish_at ?? $this->created_at; }

    /** Announcements this user may see: published ones for their courses and school-wide, plus scheduled ones they can manage. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $courseIds = $user->visibleCourses()->pluck('id');
        $managed = $user->isAdmin() ? null : $user->teachingCourses()->pluck('id');

        return $q->where(fn ($w) => $w->whereNull('course_id')->orWhereIn('course_id', $courseIds))
            ->where(fn ($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now())
                ->orWhere('user_id', $user->id)
                ->when($managed === null, fn ($x) => $x->orWhereRaw('1 = 1'), fn ($x) => $x->orWhereIn('course_id', $managed)));
    }

    public function scopeUnreadBy(Builder $q, User $user): Builder
    {
        return $q->where('user_id', '!=', $user->id)
            ->where(fn ($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->whereDoesntHave('readers', fn ($r) => $r->where('users.id', $user->id));
    }

    public static function unreadCount(User $user): int
    {
        return once(fn () => static::visibleTo($user)->unreadBy($user)->count());
    }

    public function canManage(User $user): bool
    {
        return $user->isAdmin() || $this->user_id === $user->id || ($this->course && $this->course->isManagedBy($user));
    }

    public function canView(User $user): bool
    {
        if ($this->course && ! $this->course->isVisibleTo($user)) {
            return false;
        }

        return ! $this->isScheduled() || $this->canManage($user);
    }

    /** Who it is for: the course's students, or every active user for a school-wide one. */
    public function audience(): Collection
    {
        return $this->course_id ? $this->course->students()->where('users.status', 'active')->get() : User::where('status', 'active')->get();
    }

    public function audienceCount(): int
    {
        return $this->course_id ? $this->course->students()->where('users.status', 'active')->count() : User::where('status', 'active')->count();
    }

    public function markReadBy(User $user): void
    {
        if ($user->id !== $this->user_id && ! $this->isScheduled()) {
            $this->readers()->syncWithoutDetaching([$user->id => ['read_at' => now()]]);
        }
    }

    /** Tell the audience, once. */
    public function notifyAudience(): void
    {
        if ($this->notified_at || $this->isScheduled()) {
            return;
        }
        $this->forceFill(['notified_at' => now()])->save();
        // Everyone it is for except its author, even when a viewer's page load is what sends it out
        Notify::send($this->audience()->reject(fn ($u) => $u->id === $this->user_id), ($this->isImportant() ? 'Important: ' : '').($this->course ? $this->course->code.': ' : '').$this->title,
            mb_substr($this->body, 0, 200), route('announcements.show', $this), 'announcement', skipSelf: false);
    }

    /** Scheduled announcements whose time has come: notify their audience. Runs every minute and on page loads. */
    public static function publishDue(): int
    {
        $due = static::whereNull('notified_at')->whereNotNull('publish_at')->where('publish_at', '<=', now())->with('course')->get();
        $due->each->notifyAudience();

        return $due->count();
    }
}
