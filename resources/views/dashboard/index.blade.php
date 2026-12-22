@use('App\Support\Ui')
{{-- Role-based home: greeting banner with quick actions and the week at a glance, what needs doing right now, four key numbers, then the role's own sections. --}}
<x-layouts.app title="Home">
    <section class="home-hero">
        <div class="home-hero-main">
            <div class="home-eyebrow">{{ now()->format('l, F j') }} · {{ $user->roleLabel() }}</div>
            <h1>{{ now()->hour < 12 ? 'Good morning' : (now()->hour < 18 ? 'Good afternoon' : 'Good evening') }}, {{ $user->firstName() }}</h1>
            <p class="home-summary">{{ $summary }}</p>
            <div class="home-actions">
                @if ($user->isStudent())
                    <form method="post" action="{{ route('courses.join') }}" class="home-join join-form">@csrf
                        <label for="join" class="sr-only">Enrollment code</label>
                        <input id="join" name="code" type="text" placeholder="Enrollment code" autocomplete="off" required>
                        <button class="btn btn-gold">Join course</button>
                    </form>
                    <a class="home-chip" href="{{ route('calendar') }}">{{ Ui::icon('calendar') }} Calendar</a>
                    <a class="home-chip" href="{{ route('reports.student', $user) }}">{{ Ui::icon('chart') }} My progress</a>
                @elseif ($user->isInstructor())
                    <a class="btn btn-gold" href="{{ route('courses.create') }}">New course</a>
                    <a class="home-chip" href="{{ route('announcements.index') }}">{{ Ui::icon('megaphone') }} Post announcement</a>
                    <a class="home-chip" href="{{ route('calendar') }}">{{ Ui::icon('calendar') }} Calendar</a>
                    <a class="home-chip" href="{{ route('reports.attendance') }}">{{ Ui::icon('qr') }} Attendance report</a>
                @elseif ($user->isAdmin())
                    <a class="btn btn-gold" href="{{ route('admin.users.index') }}">Add users</a>
                    <a class="home-chip" href="{{ route('courses.create') }}">{{ Ui::icon('book') }} New course</a>
                    <a class="home-chip" href="{{ route('reports.enrollment') }}">{{ Ui::icon('chart') }} Reports</a>
                    <a class="home-chip" href="{{ route('admin.privacy') }}">{{ Ui::icon('shield') }} Data privacy</a>
                @else
                    <a class="home-chip" href="{{ route('calendar') }}">{{ Ui::icon('calendar') }} Calendar</a>
                    <a class="home-chip" href="{{ route('announcements.index') }}">{{ Ui::icon('megaphone') }} Announcements</a>
                @endif
            </div>
        </div>
        @if ($week)
            @php($weekTotal = collect($week)->sum('count'))
            <a class="home-week" href="{{ route('calendar') }}" aria-label="This week: {{ $weekTotal }} due. Open the calendar">
                <span class="home-week-h">This week <b>{{ $weekTotal ? $weekTotal.' due' : 'Nothing due' }}</b></span>
                <span class="home-week-days" aria-hidden="true">
                    @foreach ($week as $d)
                        <span @class(['today' => $d['today'], 'past' => $d['past'], 'has' => $d['count']]) title="{{ $d['date']->format('l') }}: {{ $d['count'] }} due">
                            <small>{{ $d['date']->format('D') }}</small><b>{{ $d['date']->format('j') }}</b>
                            <i>@for ($k = 0; $k < min(3, $d['count']); $k++)<em></em>@endfor</i>
                        </span>
                    @endforeach
                </span>
            </a>
        @endif
    </section>

    @if ($rightNow->isNotEmpty())
        <section class="home-now" aria-label="Right now">
            @foreach ($rightNow as $n)
                <a class="home-now-card {{ $n['kind'] }}" href="{{ $n['url'] }}" @if (! empty($n['external'])) target="_blank" rel="noopener" @endif>
                    <span class="home-now-ico" aria-hidden="true">{{ Ui::icon(['checkin' => 'qr', 'live' => 'users', 'quiz' => 'list'][$n['kind']]) }}</span>
                    <span class="home-now-txt"><small><span class="att-pulse" aria-hidden="true"></span>{{ $n['label'] }}</small><b>{{ $n['title'] }}</b><span>{{ $n['meta'] }}</span></span>
                    <span class="home-now-cta">{{ $n['cta'] }} →</span>
                </a>
            @endforeach
        </section>
    @endif

    @if (! empty($resume))
        <a class="home-resume" href="{{ route('lessons.show', [$resume['course'], $resume['next']]) }}">
            <span class="qz-ring" style="--p:{{ $resume['progress'] }}"><b>{{ $resume['progress'] }}<small>%</small></b></span>
            <span class="home-resume-txt"><small>Continue learning · {{ $resume['course']->code }}</small><b>{{ $resume['next']->title }}</b><span>{{ $resume['done'] }} of {{ $resume['lessons'] }} lessons done in {{ $resume['course']->title }}</span></span>
            <span class="btn">Resume {{ Ui::icon('arrow') }}</span>
        </a>
    @endif

    @isset($kpis)
        <div class="kpis" role="list">
            @foreach ($kpis as $k)
                <a role="listitem" class="kpi {{ $k['tone'] ?? '' }}" href="{{ $k['url'] }}">
                    <span class="kpi-n">{{ $k['value'] }}</span>
                    <span class="kpi-l">{{ $k['label'] }}</span>
                    @if (! empty($k['hint']))<span class="kpi-h">{{ $k['hint'] }}</span>@endif
                </a>
            @endforeach
        </div>
    @endisset

    @if ($user->isAdmin())
        @include('dashboard._admin')
    @elseif ($user->isInstructor())
        @include('dashboard._instructor')
    @elseif ($user->isParent())
        @include('dashboard._parent')
    @else
        @include('dashboard._student')
    @endif
</x-layouts.app>
