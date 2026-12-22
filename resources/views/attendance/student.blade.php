@use('App\Support\Ui')
@use('App\Models\AttendanceRecord')
@use('App\Models\AttendanceSession')
<x-layouts.app :title="'Attendance · '.$course->code">
    @include('courses._nav')

    @foreach ($open as $s)
        @php($rec = $records->where('attendance_session_id', $s->id)->firstWhere('user_id', auth()->id()))
        @if ($rec && $rec->status !== 'absent')
            <div class="att-checkin done"><span class="att-check-ico" aria-hidden="true">✓</span>
                <div><strong>You're checked in for {{ $s->label() }}</strong><div class="small">{{ AttendanceRecord::STATUSES[$rec->status] }}@if ($rec->checked_in_at) · {{ $rec->checked_in_at->format('g:i A') }}@endif</div></div></div>
        @else
            <section class="att-checkin" aria-labelledby="ci-{{ $s->id }}">
                <div class="att-checkin-head"><span class="att-pulse" aria-hidden="true"></span>
                    <div><strong id="ci-{{ $s->id }}">Check-in is open · {{ $s->label() }}</strong>
                        <div class="small">Closes {{ $s->checkin_closes_at->format('g:i A') }}@if ($s->late_after && $s->checkin_opened_at) · after {{ $s->checkin_opened_at->copy()->addMinutes($s->late_after)->format('g:i A') }} counts as late{{ "" }}@endif</div></div></div>
                <p class="small" style="margin:.2rem 0 .8rem">Scan the QR code on the screen with your phone camera, or type the code under it.</p>
                <form class="att-code-form" method="post" action="{{ route('attendance.code', $course) }}">@csrf
                    <label class="sr-only" for="code-{{ $s->id }}">Code on the screen</label>
                    <input id="code-{{ $s->id }}" name="code" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="7" placeholder="ABC123" value="{{ old('code') }}" required>
                    <button class="btn">Check in</button>
                    <button type="button" class="btn btn-secondary" data-qr-scan hidden>{{ Ui::icon('camera') }} Scan</button>
                </form>
                @error('code')<div class="error" role="alert">{{ $message }}</div>@enderror
            </section>
        @endif
    @endforeach
    @if ($open->isEmpty())@error('code')<div class="flash flash-err" role="alert">{{ $message }}</div>@enderror @endif

    <dialog class="att-scanner" data-scanner aria-label="Scan the QR code">
        <video playsinline muted></video>
        <div class="att-scanner-frame" aria-hidden="true"></div>
        <p>Point at the QR code on the screen</p>
        <button type="button" class="btn btn-secondary" data-scanner-close>Cancel</button>
    </dialog>

    @foreach ($mine as $m)
        @php($risk = $m['rate'] !== null && $m['rate'] < AttendanceSession::AT_RISK)
        <section class="att-me">
            @if ($mine->count() > 1 || ! auth()->user()->isStudent())<h2 class="att-me-name">{{ Ui::avatar($m['student'], 'sm') }} {{ $m['student']->name }}</h2>@endif
            <div class="att-me-top card">
                <span @class(['qz-ring', 'lg', 'att-ring', 'risk' => $risk]) style="--p:{{ $m['rate'] ?? 0 }}"><b>{{ $m['rate'] ?? '–' }}@if ($m['rate'] !== null)<small>%</small>@endif</b></span>
                <div class="grow">
                    <div class="small muted">Attendance in {{ $course->code }}</div>
                    <strong class="att-me-msg">{{ $m['rate'] === null ? 'Nothing recorded yet' : ($risk ? 'Below '.AttendanceSession::AT_RISK.'%: talk to your instructor' : ($m['rate'] >= 95 ? 'Excellent attendance' : 'Good standing')) }}</strong>
                    <div class="att-me-tiles">
                        @foreach (AttendanceRecord::STATUSES as $k => $label)<span class="s-{{ $k }}"><b>{{ $m['counts'][$k] ?? 0 }}</b>{{ $label }}</span>@endforeach
                    </div>
                    @if ($risk)<p class="small" style="margin:.6rem 0 0">Too many absences can affect your standing in the course. Check the university's attendance rules and talk to your instructor about any missed classes.</p>@endif
                </div>
            </div>
            <div class="card">
                <h3>Class meetings</h3>
                @forelse ($m['history'] as $h)
                    @php($r = $h['record'])
                    <div class="att-hist">
                        <span class="att-date sm"><b>{{ $h['session']->held_on->format('M') }}</b><span>{{ $h['session']->held_on->format('j') }}</span></span>
                        <span class="grow">{{ $h['session']->label() }}@if ($r?->note)<small class="muted"> · {{ $r->note }}</small>@endif</span>
                        @if ($r?->checked_in_at)<small class="muted">{{ $r->checked_in_at->format('g:i A') }}</small>@endif
                        @if ($r){{ Ui::pill(AttendanceRecord::STATUSES[$r->status], AttendanceRecord::COLORS[$r->status]) }}@else<span class="small muted">{{ $h['session']->isCheckinOpen() ? 'Open now' : 'Not marked' }}</span>@endif
                    </div>
                @empty
                    <p class="muted small">No class meetings recorded yet.</p>
                @endforelse
            </div>
        </section>
    @endforeach
</x-layouts.app>
