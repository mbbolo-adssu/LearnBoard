@use('App\Support\Ui')
@use('App\Models\AttendanceRecord')
@use('App\Models\AttendanceSession')
<x-layouts.app :title="'Attendance · '.$course->code">
    @include('courses._nav')

    @if ($kpi['open'])
        <a class="att-banner" href="{{ route('attendance.edit', [$course, $kpi['open']]) }}">
            <span class="att-pulse" aria-hidden="true"></span>
            <span><strong>Check-in is open</strong> for {{ $kpi['open']->label() }} · closes {{ $kpi['open']->checkin_closes_at->format('g:i A') }}</span>
            <span class="att-banner-cta">Show QR code →</span>
        </a>
    @endif

    <div class="kpis">
        <div class="kpi"><span class="kpi-n">{{ $kpi['held'] }}</span><span class="kpi-l">Class meetings</span><span class="kpi-h">recorded so far</span></div>
        <div @class(['kpi', 'good' => ($kpi['average'] ?? 0) >= 90, 'warn' => $kpi['average'] !== null && $kpi['average'] < 90 && $kpi['average'] >= AttendanceSession::AT_RISK, 'bad' => $kpi['average'] !== null && $kpi['average'] < AttendanceSession::AT_RISK])>
            <span class="kpi-n">{{ $kpi['average'] !== null ? $kpi['average'].'%' : '–' }}</span><span class="kpi-l">Average attendance</span><span class="kpi-h">late counts as attended</span></div>
        <div @class(['kpi', 'bad' => $kpi['atRisk'] > 0, 'good' => $kpi['atRisk'] === 0])><span class="kpi-n">{{ $kpi['atRisk'] }}</span><span class="kpi-l">Below {{ AttendanceSession::AT_RISK }}%</span><span class="kpi-h">students to follow up</span></div>
        <div class="kpi"><span class="kpi-n">{{ $rows->count() }}</span><span class="kpi-l">Students</span><span class="kpi-h"><a href="{{ route('reports.attendance', ['course' => $course->id]) }}">Report by date range</a></span></div>
    </div>

    <div class="grid grid-main">
        <div>
            <div class="card">
                <div class="card-head"><h2>Class meetings</h2><span class="small muted">{{ $sessions->count() }}</span></div>
                @forelse ($sessions as $s)
                    @if ($loop->index === 8)<details class="att-more"><summary>Show all {{ $sessions->count() }} meetings</summary>@endif
                    @php($st = $sessionStats[$s->id])
                    @php($c = $st['counts'])
                    @php($marked = $c->sum())
                    <a class="att-meet" href="{{ route('attendance.edit', [$course, $s]) }}">
                        <span class="att-date"><b>{{ $s->held_on->format('M') }}</b><span>{{ $s->held_on->format('j') }}</span><small>{{ $s->held_on->format('D') }}</small></span>
                        <span class="att-meet-main">
                            <span class="att-meet-title">{{ $s->label() }} @if ($s->section)<span class="badge badge-gray">{{ $s->section->name }}</span>@endif
                                @if ($s->isCheckinOpen())<span class="att-live-chip"><span class="att-pulse" aria-hidden="true"></span>Check-in open</span>@endif</span>
                            <span class="att-stack" role="img" aria-label="{{ $c['present'] ?? 0 }} present, {{ $c['late'] ?? 0 }} late, {{ $c['absent'] ?? 0 }} absent, {{ $c['excused'] ?? 0 }} excused, {{ max(0, $st['expected'] - $marked) }} not marked">
                                @foreach (['present', 'late', 'excused', 'absent'] as $k)
                                    @if (($c[$k] ?? 0) > 0)<i class="s-{{ $k }}" style="flex:{{ $c[$k] }}"></i>@endif
                                @endforeach
                                @if ($st['expected'] > $marked)<i class="s-none" style="flex:{{ $st['expected'] - $marked }}"></i>@endif
                            </span>
                        </span>
                        <span class="att-meet-n"><b>{{ ($c['present'] ?? 0) + ($c['late'] ?? 0) }}</b>/{{ $st['expected'] }}<small>attended</small></span>
                    </a>
                    @if ($loop->last && $loop->count > 8)</details>@endif
                @empty
                    <div class="empty"><div class="att-empty-ico" aria-hidden="true">{{ Ui::icon('qr') }}</div><strong>No class meetings yet.</strong>Start QR check-in at the beginning of class, or mark attendance by hand.</div>
                @endforelse
            </div>

            <div class="card">
                <div class="card-head"><h2>Students</h2>
                    <div class="seg" role="group" aria-label="Show">
                        <button type="button" class="active" data-att-filter="all">All</button>
                        <button type="button" data-att-filter="risk">Below {{ AttendanceSession::AT_RISK }}%</button>
                    </div></div>
                @if ($recent->isNotEmpty())
                    <p class="small muted att-legend">Last {{ $recent->count() }} meetings, oldest first:
                        @foreach (AttendanceRecord::STATUSES as $k => $label)<span><i class="att-dot s-{{ $k }}"></i>{{ $label }}</span>@endforeach<span><i class="att-dot s-none"></i>Not marked</span></p>
                @endif
                <div class="table-wrap"><table class="table att-table"><thead><tr><th>Student</th><th class="hide-sm">Recent meetings</th><th class="num">Absent</th><th class="num">Late</th><th>Attendance</th></tr></thead><tbody>
                @forelse ($rows as $r)
                    @php($risk = $r['rate'] !== null && $r['rate'] < AttendanceSession::AT_RISK)
                    <tr data-risk="{{ $risk ? 1 : 0 }}">
                        <td><span class="att-who">{{ Ui::avatar($r['student'], 'sm') }}{{ $r['student']->name }}</span></td>
                        <td class="hide-sm"><span class="att-dots">@foreach ($r['dots'] as $i => $d)@if ($d)<i class="att-dot s-{{ $d }}" title="{{ $recent[$i]->held_on->format('M j') }}: {{ AttendanceRecord::STATUSES[$d] ?? 'Not marked' }}"></i>@else<i class="att-dot s-na" title="{{ $recent[$i]->held_on->format('M j') }}: other section"></i>@endif @endforeach</span></td>
                        <td class="num">{{ $r['counts']['absent'] ?? 0 }}</td>
                        <td class="num">{{ $r['counts']['late'] ?? 0 }}</td>
                        <td><span class="att-rate">@if ($r['rate'] !== null)<span class="att-rate-bar"><i @class(['bad' => $risk, 'warn' => ! $risk && $r['rate'] < 90]) style="width:{{ $r['rate'] }}%"></i></span><b @class(['grade-fail' => $risk])>{{ $r['rate'] }}%</b>@else<span class="muted">–</span>@endif</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No students enrolled.</td></tr>
                @endforelse
                </tbody></table></div>
            </div>
        </div>

        <form class="card att-start" method="post" action="{{ route('attendance.store', $course) }}" data-att-start>@csrf
            <h3>Take attendance</h3>
            <div class="att-modes" role="radiogroup" aria-label="How">
                <label class="att-mode"><input type="radio" name="mode" value="qr" @checked(old('mode', 'qr') === 'qr')><span><i aria-hidden="true">{{ Ui::icon('qr') }}</i><b>QR check-in</b><small>Students scan with their phone</small></span></label>
                <label class="att-mode"><input type="radio" name="mode" value="manual" @checked(old('mode') === 'manual')><span><i aria-hidden="true">✓</i><b>By hand</b><small>Tick names on the class list</small></span></label>
            </div>
            <div class="field"><label for="held_on">Date</label><input id="held_on" type="date" name="held_on" value="{{ old('held_on', now()->toDateString()) }}" required>@error('held_on')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="a_title">Label <span class="muted">(optional)</span></label><input id="a_title" type="text" name="title" value="{{ old('title') }}" placeholder="Lecture · Week {{ max(1, min(18, $course->semesterWeek())) }}"></div>
            @if ($course->sections->isNotEmpty())<div class="field"><label for="a_sec">Section</label><select id="a_sec" name="section_id"><option value="">All students</option>@foreach ($course->sections as $sec)<option value="{{ $sec->id }}">{{ $sec->name }}</option>@endforeach</select></div>@endif
            <div class="form-row" data-qr-only>
                <div class="field"><label for="a_min">Open for</label><select id="a_min" name="minutes">@foreach ([5, 10, 15, 20, 30, 45, 60, 90] as $m)<option value="{{ $m }}" @selected($m === 15)>{{ $m }} min</option>@endforeach</select></div>
                <div class="field"><label for="a_late">Late after</label><select id="a_late" name="late_after">@foreach ([0 => 'Never late', 5 => '5 min', 10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min'] as $m => $l)<option value="{{ $m }}" @selected($m === 15)>{{ $l }}</option>@endforeach</select></div>
            </div>
            <button class="btn btn-lg att-go" style="width:100%">Start</button>
            <p class="small muted" data-qr-only style="margin:.7rem 0 0">A QR code appears for you to project. It changes every 30 seconds, so a photo sent to someone outside the room stops working.</p>
        </form>
    </div>
</x-layouts.app>
