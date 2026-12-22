@use('App\Support\Ui')
@use('App\Support\CoursePlanner')
{{-- Course planner (Board tab): the semester week by week, built from the course's own content. See App\Support\CoursePlanner. --}}
@php
    $icons = ['lesson' => 'book', 'activity' => 'pencil', 'quiz' => 'question', 'exam' => 'flag', 'class' => 'video', 'todo' => 'check'];
    $types = array_intersect_key(CoursePlanner::TYPES, $plan['totals']['byType']);
    $current = $plan['current'];
    $t = $plan['totals'];
    $pct = $t['total'] ? (int) round($t['done'] / $t['total'] * 100) : 0;
    // Open: this week and the next two, anything that needs attention, and the wrap-up; past weeks start folded
    $isOpen = fn ($w) => $w['attention'] > 0 || $w['when'] === 'now' || ($w['when'] === 'next' && ($current === null || $w['n'] <= max(1, $current) + 2)) || $w['n'] > \App\Models\Course::SEMESTER_WEEKS || ($current === 0 && $w['n'] <= 3);
@endphp
<x-layouts.app :title="$course->code.' · Board'">
    @include('courses._nav', ['course' => $course])

    <nav class="board-switch" aria-label="Boards in this course">
        <a href="{{ route('courses.board', $course) }}" aria-current="page">{{ Ui::icon('calendar') }} Course planner</a>
        @include('courses._team-switch', ['teams' => $teams])
    </nav>

    <section class="pl-head">
        <div>
            <h2>Course planner</h2>
            <p class="sub">
                @if ($manage)
                    The semester week by week, built from this course’s lessons, activities, quizzes and online classes. It updates itself: change a due date and the item moves. Add your own to-dos to any week.
                @elseif ($student && $student->id !== auth()->id())
                    {{ $student->first_name ?? $student->name }}’s semester week by week: what’s done, what’s due and what’s missing.
                @else
                    Your semester week by week: what’s done, what’s due and what’s missing.
                @endif
            </p>
            @if ($children->count() > 1)
                <form method="get" class="row small" style="gap:.4rem">
                    <label for="child">Showing</label>
                    <select id="child" name="child" data-autosubmit>@foreach ($children as $c)<option value="{{ $c->id }}" @selected($c->id === $student?->id)>{{ $c->name }}</option>@endforeach</select>
                </form>
            @endif
        </div>
        <div class="pl-sum">
            @if ($manage)
                <div class="pl-stat {{ $t['attention'] ? 'warn' : 'ok' }}"><b>{{ $t['attention'] }}</b><span>{{ $t['attention'] === 1 ? 'needs' : 'need' }} attention</span></div>
                @if ($planBoard)<a class="btn btn-secondary btn-sm" href="{{ route('boards.show', $planBoard) }}" title="Your to-dos as a full board: table, kanban, calendar and automations">{{ Ui::icon('board') }} To-dos as a table</a>@endif
            @elseif ($student)
                <span class="qz-ring" style="--p:{{ $pct }}"><b>{{ $pct }}<small>%</small></b></span>
                <div class="pl-stat"><b>{{ $t['done'] }}/{{ $t['total'] }}</b><span>done</span></div>
                @if ($t['attention'])<div class="pl-stat bad"><b>{{ $t['attention'] }}</b><span>to catch up</span></div>@endif
            @endif
        </div>
    </section>

    <div class="pl-bar" role="toolbar" aria-label="Show">
        <div class="pl-chips">
            <button type="button" class="pl-chip active" data-pl-filter="all" aria-pressed="true">All</button>
            <button type="button" class="pl-chip attn" data-pl-filter="attention" aria-pressed="false">{{ $manage ? 'Needs attention' : 'To do now' }} @if ($t['attention'])<span class="count-pill">{{ $t['attention'] }}</span>@endif</button>
            @foreach ($types as $k => $label)
                <button type="button" class="pl-chip t-{{ $k }}" data-pl-filter="{{ $k }}" aria-pressed="false">{{ Ui::icon($icons[$k]) }} {{ $label }}</button>
            @endforeach
        </div>
        <div class="pl-tools">
            @if ($current >= 1 && $current <= \App\Models\Course::SEMESTER_WEEKS)<a class="btn btn-sm btn-ghost" href="#week-{{ $current }}" data-pl-jump>Jump to this week</a>@endif
            <button type="button" class="btn btn-sm btn-ghost" data-pl-expand>Open all weeks</button>
        </div>
    </div>

    <div class="pl-weeks" data-planner>
        @foreach ($plan['weeks'] as $w)
            <details class="pl-week when-{{ $w['when'] }} @if ($w['exam']) exam @endif" id="week-{{ $w['n'] }}" @if ($isOpen($w)) open @endif>
                <summary>
                    <span class="pl-wk-n">@if ($w['n'] >= 1 && $w['n'] <= \App\Models\Course::SEMESTER_WEEKS)<small>Week</small><b>{{ $w['n'] }}</b>@else<b>{{ $w['n'] === 0 ? '·' : '✓' }}</b>@endif</span>
                    <span class="pl-wk-main">
                        <span class="pl-wk-title">
                            @if ($w['n'] >= 1 && $w['n'] <= \App\Models\Course::SEMESTER_WEEKS){{ $w['unit'] ?? $w['label'] }}@else{{ $w['label'] }}@endif
                            @if ($w['when'] === 'now')<span class="badge badge-teal">This week</span>@endif
                            @if ($w['exam'])<span class="badge badge-red">{{ $w['n'] === \App\Models\Course::MIDTERM_EXAM_WEEK ? 'Midterm exam' : 'Final exam' }}</span>@endif
                        </span>
                        <span class="pl-wk-meta">
                            @if ($w['start']){{ $w['start']->format('M j') }} – {{ $w['end']->format('M j') }}@endif
                            @if ($w['attendance'])<span>· {{ Ui::icon('qr') }} {{ $w['attendance']['label'] }}</span>@endif
                        </span>
                    </span>
                    <span class="pl-wk-side">
                        @if ($w['attention'])<span class="pl-attn">{{ $w['attention'] }} {{ $manage ? 'to act on' : 'to do' }}</span>@endif
                        @if ($w['total'] && ! $manage)
                            <span class="pl-wk-prog" title="{{ $w['done'] }} of {{ $w['total'] }} done"><i style="width:{{ round($w['done'] / $w['total'] * 100) }}%"></i></span><small>{{ $w['done'] }}/{{ $w['total'] }}</small>
                        @elseif ($w['total'])
                            <small class="muted">{{ count($w['cards']) }} {{ count($w['cards']) === 1 ? 'item' : 'items' }}</small>
                        @endif
                        <span class="pl-caret" aria-hidden="true">{{ Ui::icon('chevron') }}</span>
                    </span>
                </summary>
                <div class="pl-cards">
                    @forelse ($w['cards'] as $c)
                        @include('courses._planner-card', ['c' => $c])
                    @empty
                        <p class="pl-empty">Nothing scheduled this week.</p>
                    @endforelse
                    <p class="pl-none" hidden>Nothing here for this filter.</p>
                    @if ($manage)
                        <details class="pl-add">
                            <summary>+ Add a to-do</summary>
                            <form method="post" action="{{ route('planner.todos.store', $course) }}" class="pl-add-form">@csrf
                                <input type="hidden" name="week" value="{{ $w['n'] }}">
                                <label class="sr-only" for="todo-{{ $w['n'] }}">To-do for {{ $w['label'] }}</label>
                                <input id="todo-{{ $w['n'] }}" name="title" type="text" required maxlength="190" placeholder="e.g. Print the lab worksheets">
                                <label class="sr-only" for="due-{{ $w['n'] }}">Due date</label>
                                <input id="due-{{ $w['n'] }}" name="due" type="date" @if ($w['start']) value="{{ $w['start']->copy()->addDays(4)->toDateString() }}" @endif>
                                <button class="btn btn-sm">Add</button>
                            </form>
                        </details>
                    @endif
                </div>
            </details>
        @endforeach

        @if ($plan['unscheduled'])
            <details class="pl-week when-next" id="week-none" open>
                <summary><span class="pl-wk-n"><b>?</b></span><span class="pl-wk-main"><span class="pl-wk-title">No date yet</span><span class="pl-wk-meta">Give these a due date or a module start to place them in a week.</span></span><span class="pl-wk-side"><span class="pl-caret" aria-hidden="true">{{ Ui::icon('chevron') }}</span></span></summary>
                <div class="pl-cards">@foreach ($plan['unscheduled'] as $c)@include('courses._planner-card', ['c' => $c])@endforeach<p class="pl-none" hidden>Nothing here for this filter.</p></div>
            </details>
        @endif
    </div>

    @if (! $course->weekStart(1))
        <p class="flash flash-warn">This course’s term has no start date, so items can’t be placed in weeks. Set the term’s start date in Academic setup.</p>
    @endif
</x-layouts.app>
