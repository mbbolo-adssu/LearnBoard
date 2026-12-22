@use('App\Support\Ui')
@use('App\Models\AttendanceRecord')
<x-layouts.app :title="'Attendance · '.$session->held_on->format('M j').' · '.$course->code">
    @include('courses._nav')
    @php($counts = $records->whereIn("user_id", $students->pluck("id")->all())->countBy('status'))
    @php($unmarked = $students->count() - $counts->sum())

    <div class="att-head">
        <div>
            <a class="small" href="{{ route('attendance.index', $course) }}">← All class meetings</a>
            <h2>{{ $session->held_on->format('l, F j') }} <span class="muted">· {{ $session->label() }}</span></h2>
            <div class="row small muted" style="gap:.5rem">
                @if ($session->section)<span class="badge badge-gray">{{ $session->section->name }}</span>@endif
                <span>{{ $students->count() }} {{ \Illuminate\Support\Str::plural('student', $students->count()) }} expected</span>
                @if ($session->checkin_opened_at)<span>· check-in opened {{ $session->checkin_opened_at->format('g:i A') }}@if ($session->late_after), late after {{ $session->checkin_opened_at->copy()->addMinutes($session->late_after)->format('g:i A') }}@endif</span>@endif
            </div>
        </div>
        <details class="dd"><summary class="icon-btn" aria-label="More">{{ Ui::icon('dots') }}</summary>
            <div class="dd-panel user-menu" style="width:220px"><form method="post" action="{{ route('attendance.destroy', [$course, $session]) }}" data-confirm="Delete this class meeting and its attendance marks?">@csrf @method('delete')<button class="danger-item">Delete class meeting</button></form></div></details>
    </div>
    @error('checkin')<div class="flash flash-err">{{ $message }}</div>@enderror

    @if ($live)
        <section class="att-live" data-att-live data-url="{{ route('attendance.live', [$course, $session]) }}" aria-label="QR check-in">
            <div class="att-live-qr">
                <div class="att-qr" data-qr>{!! $live['svg'] !!}</div>
                <div class="att-window" aria-hidden="true"><span data-window-bar style="--left:{{ $live['windowLeft'] }};--win:{{ $live['window'] }}"></span></div>
                <p class="att-qr-note">New code in <b data-window-left>{{ $live['windowLeft'] }}</b>s</p>
            </div>
            <div class="att-live-side">
                <div class="att-live-course">{{ $course->code }} · {{ $session->label() }}</div>
                <h2>Scan to check in</h2>
                <p class="att-live-how">Point your phone camera at the code. No camera? Open <b>LearnBoard → {{ $course->code }} → Attendance</b> and type:</p>
                <div class="att-code" data-code aria-live="polite">{{ substr($live['code'], 0, 3) }}<span></span>{{ substr($live['code'], 3) }}</div>
                <div class="att-count">
                    <span class="att-count-ring" style="--p:{{ $live['total'] ? round($live['in'] / $live['total'] * 100) : 0 }}" data-ring><b data-in>{{ $live['in'] }}</b><small>of <span data-total>{{ $live['total'] }}</span></small></span>
                    <div>
                        <strong>checked in</strong>
                        <div class="small muted"><span data-c-present>{{ $live['counts']['present'] }}</span> on time · <span data-c-late>{{ $live['counts']['late'] }}</span> late</div>
                        @if ($live['lateAt'])<div class="small muted">After {{ $live['lateAt'] }} counts as late</div>@endif
                    </div>
                </div>
                <ul class="att-recent" data-recent aria-label="Latest check-ins">
                    @foreach ($live['recent'] as $r)<li class="s-{{ $r['status'] }}" data-key="{{ $r['name'].$r['time'] }}">{{ $r['name'] }} <small>{{ $r['time'] }}</small></li>@endforeach
                </ul>
                @if (in_array(parse_url($live['url'], PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true))<p class="att-warn" role="note">Phones can't open “localhost” links. Open LearnBoard using this computer's network address or the school server so students can scan.</p>@endif
                <p class="att-closes">Check-in closes in <b data-closes-left data-seconds="{{ $live['closesLeft'] }}">{{ gmdate($live['closesLeft'] >= 3600 ? 'G:i:s' : 'i:s', $live['closesLeft']) }}</b></p>
            </div>
            <div class="att-live-actions">
                <button type="button" class="btn btn-secondary" data-fullscreen>{{ Ui::icon('expand') }} Full screen</button>
                <form method="post" action="{{ route('attendance.open', [$course, $session]) }}">@csrf<input type="hidden" name="minutes" value="{{ (int) ceil($live['closesLeft'] / 60) + 5 }}"><button class="btn btn-secondary">+5 min</button></form>
                <details class="dd att-close"><summary class="btn">Close check-in</summary>
                    <form class="dd-panel" method="post" action="{{ route('attendance.close', [$course, $session]) }}">@csrf @method('delete')
                        <p class="small" style="margin:0 0 .6rem">Students can't check in after this. You can still change marks by hand.</p>
                        <label class="check"><input type="checkbox" name="mark_absent" value="1" checked> Mark everyone not checked in as absent</label>
                        <button class="btn" style="margin-top:.6rem;width:100%">Close check-in</button></form></details>
            </div>
        </section>
    @elseif ($session->held_on->isToday())
        <form class="card att-reopen" method="post" action="{{ route('attendance.open', [$course, $session]) }}">@csrf
            <span class="att-reopen-ico" aria-hidden="true">{{ Ui::icon('qr') }}</span>
            <div class="grow"><strong>{{ $session->checkin_opened_at ? 'Check-in is closed' : 'QR check-in' }}</strong>
                <div class="small muted">{{ $session->checkin_opened_at ? 'Reopen it for students who arrived late. Late still counts from the first opening.' : 'Project a QR code that students scan with their phones.' }}</div></div>
            <label class="sr-only" for="o_min">Open for</label><select id="o_min" name="minutes">@foreach ([5, 10, 15, 20, 30, 45, 60] as $m)<option value="{{ $m }}" @selected($m === ($session->checkin_opened_at ? 5 : 15))>{{ $m }} min</option>@endforeach</select>
            @unless ($session->checkin_opened_at)<label class="sr-only" for="o_late">Late after</label><select id="o_late" name="late_after">@foreach ([0 => 'Never late', 5 => 'Late after 5 min', 10 => 'Late after 10 min', 15 => 'Late after 15 min', 20 => 'Late after 20 min', 30 => 'Late after 30 min'] as $m => $l)<option value="{{ $m }}" @selected($m === $session->late_after)>{{ $l }}</option>@endforeach</select>@endunless
            <button class="btn">{{ $session->checkin_opened_at ? 'Reopen' : 'Open check-in' }}</button>
        </form>
    @endif

    <form class="card att-roster" method="post" action="{{ route('attendance.update', [$course, $session]) }}" data-roster>@csrf @method('put')
        <div class="att-tally" aria-label="Totals">
            @foreach (AttendanceRecord::STATUSES as $k => $label)
                <button type="button" class="att-tally-i s-{{ $k }}" data-filter="{{ $k }}"><b data-count="{{ $k }}">{{ $counts[$k] ?? 0 }}</b>{{ $label }}</button>
            @endforeach
            <button type="button" class="att-tally-i s-none" data-filter="none"><b data-count="none">{{ $unmarked }}</b>Not marked</button>
            <button type="button" class="att-tally-i active" data-filter="all"><b>{{ $students->count() }}</b>Everyone</button>
        </div>
        <div class="att-tools">
            <input type="search" placeholder="Find a student" aria-label="Find a student" data-roster-search>
            <span class="grow"></span>
            <button type="button" class="btn btn-sm btn-ghost" data-mark-rest="present">Rest present</button>
            <button type="button" class="btn btn-sm btn-ghost" data-mark-rest="absent">Rest absent</button>
        </div>
        <ul class="att-list">
            @forelse ($students as $s)
                @php($rec = $records[$s->id] ?? null)
                <li class="att-row" data-uid="{{ $s->id }}" data-status="{{ $rec->status ?? 'none' }}" data-name="{{ \Illuminate\Support\Str::lower($s->name) }}">
                    <span class="att-who">{{ Ui::avatar($s, 'sm') }}<span><b>{{ $s->name }}</b>
                        <small data-meta>@if ($rec?->checked_in_at){{ $rec->checked_in_at->format('g:i A') }} · {{ AttendanceRecord::METHODS[$rec->method] ?? 'Checked in' }}@elseif ($rec?->method === 'manual')Marked by you @endif</small></span></span>
                    <span class="att-seg" role="radiogroup" aria-label="{{ $s->name }}">
                        @foreach (AttendanceRecord::STATUSES as $k => $label)
                            <label class="s-{{ $k }}" title="{{ $label }}"><input type="radio" name="status[{{ $s->id }}]" value="{{ $k }}" @checked($rec?->status === $k)><span>{{ $label[0] }}<em>{{ $label }}</em></span></label>
                        @endforeach
                    </span>
                    <input class="att-note" type="text" name="note[{{ $s->id }}]" value="{{ $rec->note ?? '' }}" placeholder="Note" aria-label="Note for {{ $s->name }}" maxlength="190">
                </li>
            @empty
                <li class="muted" style="padding:1rem">No students in this {{ $session->section ? 'section' : 'class' }}.</li>
            @endforelse
        </ul>
        <div class="att-save"><span class="small muted" data-dirty-note></span><button class="btn">Save attendance</button></div>
    </form>
</x-layouts.app>
