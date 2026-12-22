@use('App\Support\Ui')
@use('App\Support\CalendarEvents')
<x-layouts.app title="Calendar">
    @php
        $q = fn (array $p) => '?'.http_build_query(array_filter($p + ['view' => $view === 'agenda' ? 'agenda' : null]));
        $prev = $month->copy()->subMonth()->format('Y-m');
        $next = $month->copy()->addMonth()->format('Y-m');
        $dayList = fn (string $date) => $byDay[$date] ?? collect();
        $chipIcons = ['assignment' => 'pencil', 'quiz' => 'question', 'exam' => 'flag', 'live' => 'video', 'board' => 'board'];
        $student = auth()->user()->isStudent();
    @endphp

    <div class="cal-head">
        <div>
            <h1>Calendar</h1>
            <p class="sub">Due dates, exams, online classes and your board tasks from all your courses.</p>
        </div>
        <div class="cal-summary" aria-label="This month">
            <span><b>{{ $summary['due'] }}</b> due</span>
            @if ($summary['exams'])<span class="x-exam"><b>{{ $summary['exams'] }}</b> {{ Str::plural('exam', $summary['exams']) }}</span>@endif
            <span><b>{{ $summary['classes'] }}</b> online {{ Str::plural('class', $summary['classes']) }}</span>
            @if ($summary['missing'])<span class="x-missing"><b>{{ $summary['missing'] }}</b> missing</span>@endif
            @if ($summary['grade'])<span class="x-grade"><b>{{ $summary['grade'] }}</b> to grade</span>@endif
        </div>
    </div>

    <div class="cal-toolbar">
        <div class="cal-nav">
            <a class="icon-btn cal-arrow" href="{{ $q(['month' => $prev]) }}" aria-label="Previous month" title="Previous month (←)" data-cal-prev>‹</a>
            <a class="icon-btn cal-arrow" href="{{ $q(['month' => $next]) }}" aria-label="Next month" title="Next month (→)" data-cal-next>›</a>
            <h2 class="cal-title" aria-live="polite">{{ $month->format('F') }} <span>{{ $month->year }}</span></h2>
            @unless ($month->isSameMonth(now()))<a class="btn btn-sm btn-secondary" href="{{ $q(['month' => now()->format('Y-m')]) }}" title="Go to today (T)">Today</a>@endunless
        </div>
        <div class="cal-tools">
            <form method="get" class="cal-jump" data-cal-jump>
                <label for="cal-month" class="sr-only">Go to month</label>
                <input id="cal-month" type="month" name="month" value="{{ $month->format('Y-m') }}">
                @if ($view === 'agenda')<input type="hidden" name="view" value="agenda">@endif
                <noscript><button class="btn btn-sm btn-secondary">Go</button></noscript>
            </form>
            <div class="seg" role="group" aria-label="View">
                <a href="?{{ http_build_query(['month' => $month->format('Y-m')]) }}" @if ($view === 'month') aria-current="page" @endif>{{ Ui::icon('calendar') }} Month</a>
                <a href="?{{ http_build_query(['month' => $month->format('Y-m'), 'view' => 'agenda']) }}" @if ($view === 'agenda') aria-current="page" @endif>{{ Ui::icon('board') }} Agenda</a>
            </div>
        </div>
    </div>

    <div class="cal-filters" role="group" aria-label="Show">
        @foreach (CalendarEvents::TYPES as $t => $label)
            <button type="button" class="cal-chip t-{{ $t }}" data-cal-type="{{ $t }}" aria-pressed="true"><i aria-hidden="true"></i>{{ $label }}<span class="n">{{ $inMonth->where('type', $t)->count() }}</span></button>
        @endforeach
        @if ($courses->count() > 1)
            <label for="cal-course" class="sr-only">Course</label>
            <select id="cal-course" class="cal-course" data-cal-course><option value="">All courses</option>@foreach ($courses as $id => $code)<option value="{{ $id }}">{{ $code }}</option>@endforeach</select>
        @endif
    </div>

    <div class="cal-layout">
        <section class="cal-main" aria-label="{{ $month->format('F Y') }}">
            @if ($view === 'month')
                <div class="cal-grid" role="grid" aria-label="{{ $month->format('F Y') }}" data-cal-grid>
                    <div class="cal-row cal-dows" role="row"><div class="cal-wk" aria-hidden="true"></div>@foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d)<div role="columnheader" class="cal-dow"><abbr title="{{ Carbon\Carbon::parse('next '.$d)->format('l') }}">{{ $d }}</abbr></div>@endforeach</div>
                    @for ($week = $start->copy(); $week->lte($end); $week->addWeek())
                        @php($wl = $weekLabel($week))
                        <div class="cal-row" role="row">
                            <div @class(['cal-wk', 'is-exam' => $wl['exam'] ?? false]) title="{{ $wl ? 'Semester week '.$wl['n'].(($wl['exam'] ?? false) ? ' · exam week' : '') : '' }}">@if ($wl)<span>Wk</span>{{ $wl['n'] }}@endif</div>
                            @for ($i = 0, $d = $week->copy(); $i < 7; $i++, $d->addDay())
                                @php($list = $dayList($d->toDateString()))
                                @php($date = $d->toDateString())
                                <div role="gridcell" data-date="{{ $date }}" @class(['cal-day', 'other' => ! $d->isSameMonth($month), 'today' => $d->isToday(), 'past' => $d->lt(now()->startOfDay()), 'weekend' => $d->isWeekend(), 'selected' => $d->isSameDay($day), 'has' => $list->isNotEmpty()]) @if ($d->isSameDay($day)) aria-selected="true" @endif>
                                    <a class="cal-dnum" href="{{ $q(['month' => $d->format('Y-m'), 'day' => $date]) }}" data-cal-day="{{ $date }}" tabindex="{{ $d->isSameDay($day) ? 0 : -1 }}"
                                       aria-label="{{ $d->format('l, F j') }}{{ $d->isToday() ? ', today' : '' }}{{ $list->isNotEmpty() ? ', '.$list->count().' '.Str::plural('event', $list->count()) : ', nothing scheduled' }}">{{ $d->day }}</a>
                                    <div class="cal-evs">
                                        @foreach ($list as $k => $e)
                                            <a href="{{ $e['url'] }}" class="cal-ev t-{{ $e['type'] }} @if ($e['status']) s-{{ $e['status'] }} @endif" data-type="{{ $e['type'] }}" data-course="{{ $e['course_id'] ?? '' }}" @if ($k >= 3) hidden data-overflow @endif
                                               title="{{ $e['course'] }} · {{ $e['title'] }}{{ $e['meta'] ? ' · '.$e['meta'] : '' }}">@if ($e['status'] === 'done' || $e['status'] === 'graded')<b class="ok" aria-label="Done">✓</b>@elseif ($e['status'] === 'missing')<b class="bad" aria-label="Missing">!</b>@endif<span class="t">{{ $e['all_day'] ? '' : $e['at']->format('g:ia') }}</span> {{ $e['title'] }}</a>
                                        @endforeach
                                        <a class="cal-more" href="{{ $q(['month' => $d->format('Y-m'), 'day' => $date]) }}" data-cal-day="{{ $date }}" tabindex="-1" @if ($list->count() <= 3) hidden @endif>+{{ max(0, $list->count() - 3) }} more</a>
                                    </div>
                                    <div class="cal-dots" aria-hidden="true">@foreach ($list->take(4) as $e)<i class="t-{{ $e['type'] }}" data-type="{{ $e['type'] }}" data-course="{{ $e['course_id'] ?? '' }}"></i>@endforeach</div>
                                </div>
                            @endfor
                        </div>
                    @endfor
                </div>
                <p class="cal-keys small muted">Tip: use the arrow keys to move between days, <kbd>T</kbd> for today, and <kbd>[</kbd> <kbd>]</kbd> for the previous or next month.</p>
            @else
                @php($days = $inMonth->groupBy(fn ($e) => $e['at']->toDateString()))
                <div class="cal-agenda" data-cal-agenda>
                    @forelse ($days as $date => $list)
                        @php($d = Carbon\Carbon::parse($date))
                        <section @class(['ag-day', 'today' => $d->isToday(), 'past' => $d->lt(now()->startOfDay())]) id="d-{{ $date }}">
                            <h3 class="ag-date"><span class="ag-num">{{ $d->day }}</span><span><b>{{ $d->isToday() ? 'Today' : ($d->isTomorrow() ? 'Tomorrow' : $d->format('l')) }}</b>{{ $d->format('M j') }}</span></h3>
                            <div class="ag-list">@foreach ($list as $e)@include('calendar._event', ['e' => $e])@endforeach</div>
                        </section>
                    @empty
                        <div class="card empty"><strong>Nothing scheduled in {{ $month->format('F') }}.</strong>Due dates and online classes from your courses will show up here.</div>
                    @endforelse
                    <div class="card empty" data-cal-none hidden><strong>Nothing matches these filters.</strong>Turn a type back on above to see more.</div>
                </div>
            @endif
        </section>

        <aside class="cal-side">
            @if ($view === 'month')
                <div class="card cal-panel" aria-live="polite" data-cal-panel>
                    @foreach ($byDay as $date => $list)
                        @continue(! Carbon\Carbon::parse($date)->isSameMonth($month) && $date !== $day->toDateString())
                        @php($d = Carbon\Carbon::parse($date))
                        <div class="cal-daylist" data-day="{{ $date }}" @unless ($d->isSameDay($day)) hidden @endunless>
                            <div class="cal-panel-head"><div><span class="kicker">{{ $d->isToday() ? 'Today' : ($d->isTomorrow() ? 'Tomorrow' : ($d->isYesterday() ? 'Yesterday' : $d->format('l'))) }}</span><h3>{{ $d->format('F j') }}</h3></div><span class="count-pill">{{ $list->count() }}</span></div>
                            <div class="cal-items">@foreach ($list as $e)@include('calendar._event', ['e' => $e])@endforeach</div>
                            <p class="small muted cal-filtered" hidden>Some items are hidden by your filters.</p>
                        </div>
                    @endforeach
                    <div class="cal-daylist cal-empty-day" data-day="empty" @if ($byDay->has($day->toDateString())) hidden @endif>
                        <div class="cal-panel-head"><div><span class="kicker" data-empty-kicker>{{ $day->isToday() ? 'Today' : $day->format('l') }}</span><h3 data-empty-title>{{ $day->format('F j') }}</h3></div></div>
                        <div class="cal-free">{{ Ui::icon('check') }}<p><strong>Nothing scheduled.</strong> A free day.</p></div>
                    </div>
                </div>
            @endif

            <div class="card cal-upcoming">
                <div class="cal-panel-head"><div><span class="kicker">Next 7 days</span><h3>Coming up</h3></div></div>
                @forelse ($upcoming as $e)
                    @include('calendar._event', ['e' => $e, 'showDate' => true])
                @empty
                    <p class="small muted" style="margin:0">Nothing due in the next 7 days.@if ($student) Enjoy the break!@endif</p>
                @endforelse
            </div>

            <details class="card cal-sub">
                <summary><span>{{ Ui::icon('calendar') }}</span><div><strong>Add to Google Calendar, Outlook or Apple</strong><small>Your LearnBoard dates, kept up to date on your phone.</small></div></summary>
                <ol class="small">
                    <li>Copy your private link.</li>
                    <li><b>Google Calendar:</b> Other calendars → <i>+</i> → From URL. <b>Outlook:</b> Add calendar → Subscribe from web. <b>Apple:</b> File → New Calendar Subscription.</li>
                    <li>Paste the link. New due dates appear on their own (your app may take a few hours to refresh).</li>
                </ol>
                <div class="cal-link"><input type="text" readonly value="{{ $feedUrl }}" aria-label="Your private calendar link" onfocus="this.select()"><button type="button" class="btn btn-sm" data-copy="{{ $feedUrl }}">Copy</button></div>
                <p class="small muted" style="margin:.6rem 0 0">Anyone with this link can see your schedule. If it was shared by mistake, make a new one.</p>
                <form method="post" action="{{ route('calendar.feed.reset') }}" data-confirm="Make a new link? The old link will stop working in every calendar app that uses it.">@csrf<button class="btn btn-sm btn-ghost">Make a new link</button></form>
            </details>
        </aside>
    </div>
</x-layouts.app>
