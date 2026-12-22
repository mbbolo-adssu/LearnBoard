<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public const FILTERS = ['all' => 'All', 'unread' => 'Unread', 'pinned' => 'Pinned', 'important' => 'Important', 'scheduled' => 'Scheduled', 'mine' => 'Posted by me'];

    public function index(Request $request)
    {
        Announcement::publishDue();
        $user = $request->user();
        $filter = array_key_exists($request->query('filter'), self::FILTERS) ? $request->query('filter') : 'all';
        $courseId = (int) $request->query('course') ?: null;
        $search = trim((string) $request->query('q'));

        $base = Announcement::visibleTo($user);
        $list = (clone $base)
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId))
            ->when($request->query('course') === 'school', fn ($q) => $q->whereNull('course_id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.$search.'%')->orWhere('body', 'like', '%'.$search.'%')))
            ->when($filter === 'unread', fn ($q) => $q->unreadBy($user))
            ->when($filter === 'pinned', fn ($q) => $q->whereNotNull('pinned_at'))
            ->when($filter === 'important', fn ($q) => $q->where('priority', 'important'))
            ->when($filter === 'scheduled', fn ($q) => $q->where('publish_at', '>', now()))
            ->when($filter === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->with('author:id,name,role', 'course:id,code,title,instructor_id', 'attachments')
            ->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->orderByDesc('publish_at')->orderByDesc('id')
            ->paginate(10)->withQueryString();

        // What was new for this person before this visit; then count them as seen
        $read = $user->id ? DB::table('announcement_reads')->where('user_id', $user->id)->whereIn('announcement_id', $list->pluck('id'))->pluck('announcement_id')->flip() : collect();
        $unreadIds = $list->getCollection()->filter(fn ($a) => $a->user_id !== $user->id && ! $a->isScheduled() && ! isset($read[$a->id]))->pluck('id')->flip();
        $list->getCollection()->each(fn ($a) => $a->markReadBy($user));

        $courses = $this->postableCourses($user);

        return view('announcements.index', [
            'announcements' => $list, 'unreadIds' => $unreadIds, 'filter' => $filter, 'courseId' => $request->query('course'), 'search' => $search,
            'courses' => $courses, 'canPost' => $user->isAdmin() || $courses->isNotEmpty(),
            'unreadTotal' => (clone $base)->unreadBy($user)->count() + $unreadIds->count(),
            'filterCourses' => $user->visibleCourses()->where('status', 'active')->orderBy('code')->get(['id', 'code', 'title']),
            'stats' => $this->seenStats($list->getCollection(), $user),
            'audiences' => $this->audiences($user, $courses),
        ]);
    }

    public function show(Request $request, Announcement $announcement)
    {
        Announcement::publishDue();
        $user = $request->user();
        abort_unless($announcement->canView($user), 404);
        $announcement->load('author:id,name,role', 'course', 'attachments');
        $wasNew = $announcement->user_id !== $user->id && ! $announcement->readers()->where('users.id', $user->id)->exists();
        $announcement->markReadBy($user);
        $manage = $announcement->canManage($user);

        $notSeen = collect();
        if ($manage && ! $announcement->isScheduled() && $announcement->course_id) {
            $notSeen = $announcement->course->students()->where('users.status', 'active')
                ->whereNotIn('users.id', $announcement->readers()->pluck('users.id'))->orderBy('name')->get(['users.id', 'name']);
        }

        return view('announcements.show', [
            'a' => $announcement, 'manage' => $manage, 'wasNew' => $wasNew, 'notSeen' => $notSeen,
            'stats' => $this->seenStats(collect([$announcement]), $user),
            'more' => Announcement::visibleTo($user)->whereKeyNot($announcement->id)->where('course_id', $announcement->course_id)
                ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))->latest('publish_at')->limit(4)->get(),
        ]);
    }

    public function edit(Request $request, Announcement $announcement)
    {
        abort_unless($announcement->canManage($request->user()), 403);

        return view('announcements.edit', ['a' => $announcement->load('attachments', 'course'), 'audiences' => $this->audiences($request->user(), $this->postableCourses($request->user()))]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $this->validated($request);
        $course = ($data['course_id'] ?? null) ? Course::findOrFail($data['course_id']) : null;
        $course ? $this->authorize('manage-course', $course) : abort_unless($user->isAdmin(), 403, 'Only administrators can post school-wide announcements.');

        $a = Announcement::create([
            'course_id' => $course?->id, 'user_id' => $user->id, 'title' => $data['title'], 'body' => $data['body'],
            'ai_generated' => $request->boolean('ai_generated'), 'priority' => $data['priority'] ?? 'normal',
            'pinned_at' => $request->boolean('pinned') ? now() : null,
            'publish_at' => $this->publishAt($request, $data),
        ]);
        Attachments::sync($a, $request, $course, 'announcements');
        AuditLog::record('announcement.created', $a, ['scheduled' => $a->isScheduled()]);
        $a->load('course');
        $a->notifyAudience();

        return redirect()->route('announcements.show', $a)->with('status', $a->isScheduled()
            ? 'Scheduled for '.$a->publish_at->format('D, M j \a\t g:i A').'. People will be notified then.'
            : 'Posted. '.$a->audienceCount().' '.Str::plural('person', $a->audienceCount()).' notified.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        abort_unless($announcement->canManage($request->user()), 403);
        $data = $this->validated($request, $announcement);
        $changes = ['title' => $data['title'], 'body' => $data['body'], 'priority' => $data['priority'] ?? 'normal',
            'pinned_at' => $request->boolean('pinned') ? ($announcement->pinned_at ?? now()) : null];
        if ($announcement->isScheduled() || $announcement->notified_at === null) {
            $changes['publish_at'] = $this->publishAt($request, $data); // not yet out: the time can still change
        } elseif ($announcement->title !== $data['title'] || $announcement->body !== $data['body']) {
            $changes['edited_at'] = now();
        }
        $announcement->update($changes);
        Attachments::sync($announcement, $request, $announcement->course, 'announcements');
        AuditLog::record('announcement.updated', $announcement);
        $announcement->notifyAudience();

        return redirect()->route('announcements.show', $announcement)->with('status', 'Announcement updated.');
    }

    public function pin(Request $request, Announcement $announcement)
    {
        abort_unless($announcement->canManage($request->user()), 403);
        $announcement->update(['pinned_at' => $announcement->pinned_at ? null : now()]);

        return back()->with('status', $announcement->pinned_at ? 'Pinned to the top.' : 'Unpinned.');
    }

    public function readAll(Request $request)
    {
        $user = $request->user();
        $ids = Announcement::visibleTo($user)->unreadBy($user)->pluck('id');
        DB::table('announcement_reads')->insertOrIgnore($ids->map(fn ($id) => ['announcement_id' => $id, 'user_id' => $user->id, 'read_at' => now()])->all());

        return back()->with('status', $ids->isEmpty() ? 'You are all caught up.' : 'Marked '.$ids->count().' as read.');
    }

    public function destroy(Request $request, Announcement $announcement)
    {
        abort_unless($announcement->canManage($request->user()), 403);
        $announcement->attachments()->delete();
        $announcement->delete();
        AuditLog::record('announcement.deleted', null, ['title' => $announcement->title]);

        return redirect()->route('announcements.index')->with('status', 'Announcement deleted.');
    }

    private function validated(Request $request, ?Announcement $a = null): array
    {
        return $request->validate([
            'course_id' => [$a ? 'prohibited' : 'nullable', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'priority' => ['nullable', Rule::in(array_keys(Announcement::PRIORITIES))],
            'when' => ['nullable', Rule::in(['now', 'later'])],
            'publish_at' => ['nullable', 'required_if:when,later', 'date', 'after:now', 'before:'.now()->addYear()->toDateString()],
            'ai_generated' => ['nullable', 'boolean'],
        ] + Attachments::rules(), ['publish_at.after' => 'Pick a time in the future, or choose "Post now".', 'publish_at.required_if' => 'Pick when to post it.']);
    }

    private function publishAt(Request $request, array $data): \Illuminate\Support\Carbon
    {
        return ($data['when'] ?? 'now') === 'later' && ! empty($data['publish_at']) ? \Illuminate\Support\Carbon::parse($data['publish_at']) : now();
    }

    private function postableCourses(User $user): Collection
    {
        return $user->isAdmin() ? Course::where('status', 'active')->orderBy('code')->get() : $user->teachingCourses()->where('status', 'active')->orderBy('code')->get();
    }

    /** Audience options for the composer: value => [label, how many people are notified]. */
    private function audiences(User $user, Collection $courses): array
    {
        $out = [];
        if ($user->isAdmin()) {
            $out[''] = ['Everyone (school-wide)', User::where('status', 'active')->count() - 1];
        }
        $counts = \App\Models\Enrollment::whereIn('course_id', $courses->pluck('id'))->where('enrollments.status', 'active')
            ->join('users', 'users.id', '=', 'enrollments.user_id')->where('users.status', 'active')->where('users.role', 'student')
            ->selectRaw('course_id, count(*) n')->groupBy('course_id')->pluck('n', 'course_id');
        foreach ($courses as $c) {
            $out[$c->id] = [$c->code.' · '.$c->title, (int) ($counts[$c->id] ?? 0)];
        }

        return $out;
    }

    /** "Seen by 12 of 39" for announcements this user can manage. */
    private function seenStats(Collection $list, User $user): array
    {
        $mine = $list->filter(fn ($a) => ! $a->isScheduled() && $a->canManage($user));
        if ($mine->isEmpty()) {
            return [];
        }
        // Only people the announcement is for count: the course's active students, or every active user for school-wide ones
        $seen = DB::table('announcement_reads as r')->join('announcements as a', 'a.id', '=', 'r.announcement_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')->where('u.status', 'active')
            ->whereIn('r.announcement_id', $mine->pluck('id'))
            ->where(fn ($q) => $q->whereNull('a.course_id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('enrollments as e')
                ->whereColumn('e.course_id', 'a.course_id')->whereColumn('e.user_id', 'r.user_id')->where('e.status', 'active')->where('u.role', 'student')))
            ->selectRaw('r.announcement_id, count(*) n')->groupBy('r.announcement_id')->pluck('n', 'r.announcement_id');

        return $mine->mapWithKeys(fn ($a) => [$a->id => ['seen' => min((int) ($seen[$a->id] ?? 0), $a->audienceCount()), 'of' => max(1, $a->audienceCount())]])->all();
    }
}
