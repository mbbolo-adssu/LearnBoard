@use('App\Support\Ui')
@php
    $verbs = [
        'user.created' => 'added a user', 'user.role_changed' => 'changed a user’s role', 'user.2fa_reset' => 'reset two-factor sign-in',
        'user.email_verified_manually' => 'verified an email manually', 'user.minor_changed' => 'updated an under-18 flag',
        'settings.updated' => 'changed system settings', 'login.failed' => 'had a failed sign-in',
        'privacy.consent_granted' => 'gave consent', 'privacy.consent_withdrawn' => 'withdrew consent', 'privacy.request_filed' => 'filed a privacy request',
        'privacy.viewed_student_report' => 'viewed a student report', 'privacy.notice_published' => 'published a new privacy notice',
        'privacy.breach_logged' => 'logged a breach incident', 'privacy.anonymized' => 'erased an account',
    ];
    $levelLabel = ['bad' => 'Urgent', 'warn' => 'Attention', 'info' => 'FYI'];
@endphp
<div class="grid grid-main">
    <div>
        <section class="card">
            <div class="card-head"><h2>Needs attention</h2>@if ($alerts->isNotEmpty())<span class="small muted">{{ $alerts->count() }} item{{ $alerts->count() === 1 ? '' : 's' }}</span>@endif</div>
            @if ($alerts->isEmpty())
                <div class="empty"><strong>All clear.</strong>Privacy requests, incidents, courses and system settings look good.</div>
            @else
                <ul class="list alerts">
                    @foreach ($alerts as $a)
                        <li class="alert-{{ $a['level'] }}"><span class="alert-tag">{{ $levelLabel[$a['level']] }}</span>
                            <div class="grow">{{ $a['text'] }}</div>
                            <a class="btn btn-sm btn-secondary" href="{{ $a['url'] }}">{{ $a['action'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card">
            <div class="card-head"><h2>Active courses</h2><a class="small" href="{{ route('courses.index') }}">All courses</a></div>
            @if ($courseTable->isEmpty())
                <div class="empty"><strong>No active courses.</strong><a href="{{ route('courses.create') }}">Create a course</a> or copy one from last term.</div>
            @else
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Course</th><th>Instructor</th><th class="num">Students</th><th class="num">Ungraded</th></tr></thead>
                    <tbody>
                    @foreach ($courseTable->take(8) as $r)
                        <tr><td><a href="{{ route('courses.show', $r['course']) }}"><strong>{{ $r['course']->code }}</strong></a> <span class="muted">{{ $r['course']->title }}</span></td>
                            <td>@if ($r['course']->instructor){{ $r['course']->instructor->name }}@else<span class="badge badge-red">None</span>@endif</td>
                            <td class="num">{{ $r['students'] }}</td>
                            <td class="num">@if ($r['backlog'])<span @class(['warn-text' => $r['backlog'] >= 5])>{{ $r['backlog'] }}</span>@else<span class="muted">0</span>@endif</td></tr>
                    @endforeach
                    </tbody></table></div>
                @if ($courseTable->count() > 8)<p class="small muted" style="margin:.6rem 0 0">Showing the 8 with the most ungraded work of {{ $courseTable->count() }}.</p>@endif
            @endif
        </section>

        <section class="card">
            <div class="card-head"><h2>Recent changes</h2><a class="small" href="{{ route('admin.audit') }}">Audit log</a></div>
            <p class="small muted" style="margin-top:-.4rem">{{ $signIns }} {{ $signIns === 1 ? 'person has' : 'people have' }} signed in today. Sign-ins are left out below.</p>
            <ul class="list changes">
                @forelse ($activity as $log)
                    <li><div><strong>{{ $log->user?->name ?? 'System' }}</strong> {{ $verbs[$log->action] ?? str_replace(['.', '_'], ' ', $log->action) }}</div><span class="small muted nowrap">{{ $log->created_at->diffForHumans(null, true) }} ago</span></li>
                @empty
                    <li class="muted">No changes recorded yet.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <div>
        <section class="card">
            <div class="card-head"><h2>AI this month</h2><a class="small" href="{{ route('admin.ai.usage') }}">Usage</a></div>
            @if (! $ai['enabled'])
                <p class="small muted" style="margin:0">AI features are off.@if ($user->isSuperAdmin()) <a href="{{ route('admin.settings') }}">Turn them on in Settings</a>.@endif</p>
            @else
                <div class="row between"><span class="kpi-inline">${{ number_format($ai['spend'], 2) }}</span><span class="small muted">{{ number_format($ai['requests']) }} requests</span></div>
                @if ($ai['budget'] > 0)
                    @php($pct = min(100, round($ai['spend'] / $ai['budget'] * 100)))
                    <div class="progress thin" style="margin:.5rem 0 .3rem" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Share of monthly AI budget used"><span style="width:{{ $pct }}%;{{ $pct >= 80 ? 'background:#E5484D' : '' }}"></span></div>
                    <div class="small muted">{{ $pct }}% of the ${{ number_format($ai['budget'], 2) }} monthly budget</div>
                @else
                    <div class="small muted">No monthly budget set.</div>
                @endif
            @endif
        </section>
        @include('dashboard._side')
    </div>
</div>
