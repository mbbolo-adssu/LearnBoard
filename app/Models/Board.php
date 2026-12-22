<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A board is one of three kinds (see KINDS): a course planner, a team (group project) board, or a general board.
 * The course planner page (CoursePlanner) shows the course's real content week by week; this board only holds the
 * instructor's own to-dos. Team boards belong to members and can be linked to the activity they deliver.
 */
class Board extends Model
{
    use SoftDeletes;

    public const KINDS = ['course' => 'Course planner', 'team' => 'Team project', 'general' => 'Board'];

    public const VISIBILITY = ['course' => 'Course members', 'private' => 'Only me', 'everyone' => 'Everyone in the school'];

    protected $fillable = ['kind', 'name', 'description', 'course_id', 'assignment_id', 'owner_id', 'visibility', 'members_can_edit', 'is_template'];

    protected function casts(): array
    {
        return ['members_can_edit' => 'boolean', 'is_template' => 'boolean'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function assignment(): BelongsTo { return $this->belongsTo(Assignment::class); }
    public function members(): BelongsToMany { return $this->belongsToMany(User::class, 'board_members')->withPivot('role')->withTimestamps()->orderByPivot('role')->orderBy('name'); }

    public function isPlanner(): bool { return $this->kind === 'course'; }
    public function isTeam(): bool { return $this->kind === 'team'; }

    public function hasMember(User $user): bool
    {
        return $this->relationLoaded('members') ? $this->members->contains('id', $user->id) : $this->members()->whereKey($user->id)->exists();
    }
    public function columns(): HasMany { return $this->hasMany(BoardColumn::class)->orderBy('position'); }
    public function groups(): HasMany { return $this->hasMany(BoardGroup::class)->orderBy('position'); }
    public function items(): HasMany { return $this->hasMany(BoardItem::class); }
    public function automations(): HasMany { return $this->hasMany(Automation::class); }
    public function activities(): HasMany { return $this->hasMany(BoardActivity::class)->latest('created_at'); }

    public function canView(User $user): bool
    {
        if ($user->isAdmin() || $this->owner_id === $user->id || ($this->isTeam() && $this->hasMember($user))) {
            return true;
        }

        return match ($this->visibility) {
            'everyone' => true,
            'course' => $this->course !== null && $this->course->isVisibleTo($user),
            default => false,
        };
    }

    /** Can change structure: columns, groups, automations, settings. */
    public function canManage(User $user): bool
    {
        return $user->isAdmin() || $this->owner_id === $user->id || ($this->course && $this->course->instructor_id === $user->id);
    }

    /** Can add and edit items. */
    public function canEdit(User $user): bool
    {
        return $this->canManage($user) || ($this->isTeam() && $this->hasMember($user))
            || ($this->members_can_edit && $this->canView($user) && ! $user->isParent());
    }

    public function statusColumn(): ?BoardColumn
    {
        return $this->columns->firstWhere('type', 'status');
    }

    public function dateColumn(): ?BoardColumn
    {
        return $this->columns->firstWhere('type', 'date');
    }

    /** Users who can be picked in a person column. */
    public function people()
    {
        if ($this->course) {
            return User::whereIn('id', $this->course->enrollments()->pluck('user_id')->push($this->course->instructor_id)->push($this->owner_id))->orderBy('name')->get();
        }

        return User::where('status', 'active')->whereIn('role', ['super_admin', 'admin', 'instructor'])->orWhere('id', $this->owner_id)->orderBy('name')->get();
    }

    public function log(string $description, ?BoardItem $item = null): void
    {
        $this->activities()->create([
            'board_item_id' => $item?->id,
            'user_id' => auth()->id(),
            'description' => $description,
            'created_at' => now(),
        ]);
    }

    /** Deep copy: columns, groups and (optionally) items with their values. */
    public function duplicate(array $overrides, bool $withItems = true): Board
    {
        $copy = $this->replicate(['deleted_at']);
        $copy->fill($overrides)->save();
        $columnMap = [];
        foreach ($this->columns as $column) {
            $columnMap[$column->id] = $copy->columns()->create($column->only('title', 'type', 'settings', 'position'))->id;
        }
        foreach ($this->groups()->with('items.values')->get() as $group) {
            $newGroup = $copy->groups()->create($group->only('title', 'color', 'position'));
            if (! $withItems) {
                continue;
            }
            foreach ($group->items as $item) {
                $newItem = $copy->items()->create(['board_group_id' => $newGroup->id, 'title' => $item->title, 'position' => $item->position, 'created_by' => $overrides['owner_id'] ?? $item->created_by]);
                foreach ($item->values as $value) {
                    $column = $this->columns->firstWhere('id', $value->board_column_id);
                    // Person and date values belong to the old board's context; keep the rest.
                    if ($column && ! in_array($column->type, ['person', 'date'], true)) {
                        $newItem->values()->create(['board_column_id' => $columnMap[$value->board_column_id], 'value' => $value->value]);
                    }
                }
            }
        }

        return $copy;
    }
}
