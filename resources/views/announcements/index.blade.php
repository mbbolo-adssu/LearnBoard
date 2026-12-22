@use('App\Support\Ui')
@use('App\Http\Controllers\AnnouncementController')
<x-layouts.app title="Announcements">
    @php
        $user = auth()->user();
        $tabs = collect(AnnouncementController::FILTERS)->reject(fn ($l, $k) => in_array($k, ['scheduled', 'mine'], true) && ! $canPost);
        $link = fn (array $p) => route('announcements.index', array_filter(array_merge(['filter' => $filter === 'all' ? null : $filter, 'course' => $courseId, 'q' => $search ?: null], $p), fn ($v) => $v !== null && $v !== ''));
        $filtered = $filter !== 'all' || $courseId || $search !== '';
    @endphp

    <div class="ann-hero">
        <div>
            <h1>Announcements</h1>
            <p class="sub">News from your instructors and the school.@if ($unreadTotal) You have <b>{{ $unreadTotal }}</b> new.@else You’re all caught up.@endif</p>
        </div>
        <div class="actions">
            @if ($unreadTotal)
                <form method="post" action="{{ route('announcements.read-all') }}">@csrf<button class="btn btn-secondary btn-sm">{{ Ui::icon('check') }} Mark all as read</button></form>
            @endif
            @if ($canPost)<a class="btn" href="#compose" data-ann-compose>{{ Ui::icon('megaphone') }} New announcement</a>@endif
        </div>
    </div>

    <div class="ann-toolbar">
        <nav class="ann-tabs" aria-label="Show">
            @foreach ($tabs as $k => $label)
                <a href="{{ $link(['filter' => $k === 'all' ? null : $k]) }}" @if ($filter === $k) aria-current="page" @endif>{{ $label }}@if ($k === 'unread' && $unreadTotal)<span class="n">{{ $unreadTotal }}</span>@endif</a>
            @endforeach
        </nav>
        <form method="get" class="ann-find" role="search">
            @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <label for="ann-course" class="sr-only">Course</label>
            <select id="ann-course" name="course" onchange="this.form.submit()">
                <option value="">All courses</option>
                <option value="school" @selected($courseId === 'school')>School-wide only</option>
                @foreach ($filterCourses as $c)<option value="{{ $c->id }}" @selected((string) $courseId === (string) $c->id)>{{ $c->code }}</option>@endforeach
            </select>
            <div class="ann-search">{{ Ui::icon('search') }}<label for="ann-q" class="sr-only">Search announcements</label><input id="ann-q" type="search" name="q" value="{{ $search }}" placeholder="Search announcements"></div>
        </form>
    </div>

    <div @class(['ann-layout', 'has-compose' => $canPost])>
        <div class="ann-feed">
            @if ($filtered)
                <p class="ann-results small muted">{{ $announcements->total() }} {{ \Illuminate\Support\Str::plural('result', $announcements->total()) }}@if ($search !== '') for “{{ $search }}”@endif · <a href="{{ route('announcements.index') }}">Clear filters</a></p>
            @endif
            @php($pinnedShown = false)
            @forelse ($announcements as $a)
                @if (! $a->pinned_at && ! $pinnedShown && $loop->index > 0 && $announcements[$loop->index - 1]->pinned_at)
                    <div class="ann-divider"><span>Latest</span></div>
                @endif
                @include('announcements._card', ['a' => $a, 'new' => isset($unreadIds[$a->id]), 'stat' => $stats[$a->id] ?? null])
            @empty
                <div class="card empty ann-empty">
                    <span class="ann-empty-ic">{{ Ui::icon('megaphone') }}</span>
                    @if ($filtered)
                        <strong>Nothing matches.</strong>Try another filter or search word. <a href="{{ route('announcements.index') }}">Show all announcements</a>
                    @elseif ($canPost)
                        <strong>No announcements yet.</strong>Post your first one: class changes, reminders or good news for your students.
                    @else
                        <strong>No announcements yet.</strong>When your instructors or the school post news, it will appear here and you’ll get a notification.
                    @endif
                </div>
            @endforelse
            {{ $announcements->links() }}
        </div>

        @if ($canPost)
            <aside class="ann-side" id="compose">
                <details class="card ann-compose" @if ($errors->any() || $announcements->isEmpty()) open @endif data-ann-compose-box>
                    <summary><span class="ann-compose-ic">{{ Ui::icon('megaphone') }}</span><div><strong>New announcement</strong><small>Notify a class or the whole school</small></div></summary>
                    @include('announcements._form', ['a' => null, 'audiences' => $audiences, 'fixedCourse' => null])
                </details>
            </aside>
        @endif
    </div>
</x-layouts.app>
