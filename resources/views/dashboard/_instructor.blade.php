@use('App\Support\Ui')
@use('App\Support\Grades')
<div class="grid grid-main">
    <div>
        <section class="card" id="grading">
            <div class="card-head"><h2>Grading queue</h2>@if ($toGrade)<span class="small muted">{{ $toGrade }} waiting · oldest first</span>@endif</div>
            @if ($queue->isEmpty())
                <div class="empty"><strong>All caught up.</strong>No submissions are waiting for a grade.</div>
            @else
                <ul class="list queue">
                    @foreach ($queue as $q)
                        <li>
                            <span class="count-badge {{ $q['oldest']->lt(now()->subDays(5)) ? 'old' : '' }}" title="{{ $q['count'] }} waiting">{{ $q['count'] }}</span>
                            <div class="grow"><a href="{{ route('assignments.show', [$q['assignment']->course_id, $q['assignment']]) }}"><strong>{{ $q['assignment']->title }}</strong></a>
                                <div class="small muted">{{ $q['assignment']->course->code }} · oldest submitted {{ $q['oldest']->diffForHumans() }}@if ($q['late']) · <span style="color:#B42318">{{ $q['late'] }} late</span>@endif</div></div>
                            <a class="btn btn-sm" href="{{ route('assignments.show', [$q['assignment']->course_id, $q['assignment'], 'submission' => $q['first']->id]) }}#grade">Start grading</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card" id="at-risk">
            <div class="card-head"><h2>Students who may need help</h2>@if ($atRisk->count() > 6)<span class="small muted">Showing 6 of {{ $atRisk->count() }}</span>@endif</div>
            @if ($atRisk->isEmpty())
                <div class="empty"><strong>No one flagged.</strong>Students show here when their grade drops below 60%, they miss assignments, are often absent or stop submitting.</div>
            @else
                <ul class="list">
                    @foreach ($atRisk->take(6) as $r)
                        <li><div class="cell-person">{{ Ui::avatar($r['student'], 'sm') }}<div><a href="{{ route('reports.student', $r['student']) }}"><strong>{{ $r['student']->name }}</strong></a>
                            <div class="small muted">{{ $r['course']->code }} · {{ ucfirst(implode(', ', $r['risk'])) }}</div></div></div>
                            <span class="nowrap">@if ($r['percent'] !== null)<strong @class(['grade-fail' => ! Grades::passes($r['percent'])])>{{ $r['percent'] }}%</strong>@else<span class="muted">No grade</span>@endif</span></li>
                    @endforeach
                </ul>
                <p class="small muted" style="margin:.6rem 0 0">See the full list in each course’s <strong>Analytics</strong> tab.</p>
            @endif
        </section>

        <section class="card">
            <div class="card-head"><h2>My courses</h2><a class="small" href="{{ route('courses.index') }}">All courses</a></div>
            @if ($teaching->isEmpty())
                <div class="empty"><strong>No courses yet.</strong><a href="{{ route('courses.create') }}">Create your first course</a> to get started.</div>
            @else
                <div class="grid grid-2">
                    @foreach ($teaching as $t)
                        <div class="course-card"><div class="band"></div><div class="body">
                            <span class="code">{{ $t['course']->code }}</span>
                            <a href="{{ route('courses.show', $t['course']) }}" class="stretch"><strong>{{ $t['course']->title }}</strong></a>
                            <dl class="mini-stats">
                                <div><dt>Students</dt><dd>{{ $t['students'] }}</dd></div>
                                <div><dt>Class average</dt><dd>{{ $t['average'] !== null ? $t['average'].'%' : '–' }}</dd></div>
                                <div><dt>To grade</dt><dd @class(['warn' => $t['toGrade']])>{{ $t['toGrade'] }}</dd></div>
                                <div><dt>Need help</dt><dd @class(['bad' => $t['atRisk']])>{{ $t['atRisk'] }}</dd></div>
                            </dl>
                            <div class="quick-links small"><a href="{{ route('gradebook.show', $t['course']) }}">Gradebook</a><a href="{{ route('attendance.index', $t['course']) }}">Attendance</a><a href="{{ route('reports.course', $t['course']) }}">Analytics</a></div>
                        </div></div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div>
        @if ($thisWeek->isNotEmpty())
            <section class="card">
                <div class="card-head"><h2>Due this week</h2></div>
                <ul class="list">
                    @foreach ($thisWeek as $a)
                        @php($total = $enrolled[$a->course_id] ?? 0)
                        <li><div class="grow"><a href="{{ route('assignments.show', [$a->course_id, $a]) }}"><strong>{{ $a->title }}</strong></a>
                            <div class="small muted">{{ $a->course->code }} · {{ $a->due_at->format('D, M j') }}</div>
                            <div class="progress thin" style="margin-top:.35rem" aria-hidden="true"><span style="width:{{ $total ? round($a->submitted_count / $total * 100) : 0 }}%"></span></div></div>
                            <span class="small nowrap"><strong>{{ $a->submitted_count }}</strong>/{{ $total }} in</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @include('dashboard._side')
    </div>
</div>
