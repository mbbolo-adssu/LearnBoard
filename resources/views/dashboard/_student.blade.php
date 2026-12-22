@use('App\Support\Ui')
@use('App\Support\Grades')
<div class="grid grid-main">
    <div>
        <section class="card" id="next-up">
            <div class="card-head"><h2>Next up</h2><a class="small" href="{{ route('calendar') }}">Calendar</a></div>
            @if ($work->isEmpty())
                <div class="empty"><strong>Nothing due.</strong>You’re all caught up. New work from your instructors will show here.</div>
            @else
                <ul class="list work">
                    @php($lastGroup = null)
                    @foreach ($work as $w)
                        @php($group = $w['overdue'] ? 'Overdue' : (! $w['due'] ? 'Later' : ($w['due']->isToday() ? 'Today' : ($w['due']->lte(now()->endOfWeek()) ? 'This week' : 'Later'))))
                        @if ($group !== $lastGroup)<li class="work-group {{ strtolower(str_replace(' ', '-', $group)) }}" role="presentation">{{ $group }}</li>@php($lastGroup = $group)@endif
                        <li @class(['is-overdue' => $w['overdue']])>
                            <span class="type-dot {{ $w['type'] === 'Quiz' ? 'quiz' : '' }}" aria-hidden="true"></span>
                            <div class="grow"><a href="{{ $w['url'] }}"><strong>{{ $w['title'] }}</strong></a>
                                <div class="small"><span class="muted">{{ $w['course'] }} · {{ $w['type'] }} ·</span> {{ Ui::due($w['due']) }}</div></div>
                            @if ($w['overdue'] && ! $w['canSubmit'])<span class="small muted">Closed</span>
                            @else<a class="btn btn-sm {{ $w['overdue'] ? 'btn-danger' : 'btn-secondary' }}" href="{{ $w['url'] }}">{{ $w['type'] === 'Quiz' ? 'Start' : ($w['overdue'] ? 'Submit late' : 'Open') }}</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card">
            <div class="card-head"><h2>My courses</h2><a class="small" href="{{ route('courses.index') }}">All courses</a></div>
            @if ($courseRows->isEmpty())
                <div class="empty"><strong>No courses yet.</strong>Join one with the enrollment code from your instructor, using the box at the top of this page.</div>
            @else
                <div class="grid grid-2">
                    @foreach ($courseRows as $r)
                        <div class="course-card"><div class="band"></div><div class="body">
                            <div class="row between"><span class="code">{{ $r['course']->code }}</span>
                                @if ($r['grade'] !== null)<span @class(['grade-chip', 'fail' => ! Grades::passes($r['grade'])]) title="Current grade">{{ $r['mark'] }} · {{ $r['grade'] }}%</span>@endif</div>
                            <a href="{{ route('courses.show', $r['course']) }}" class="stretch"><strong>{{ $r['course']->title }}</strong></a>
                            <div class="small muted">{{ $r['course']->instructor?->name ?? 'No instructor yet' }}</div>
                            <div class="progress" style="margin-top:.7rem" role="progressbar" aria-valuenow="{{ $r['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Lessons completed"><span style="width:{{ $r['progress'] }}%"></span></div>
                            <div class="row between small" style="margin-top:.35rem"><span class="muted">{{ $r['done'] }} of {{ $r['lessons'] }} lessons</span>
                                @if ($r['next'])<a class="continue" href="{{ route('lessons.show', [$r['course'], $r['next']]) }}">Continue: {{ \Illuminate\Support\Str::limit($r['next']->title, 26) }} →</a>@elseif ($r['lessons'] && $r['done'] >= $r['lessons'])<span class="muted">All lessons done ✓</span>@elseif ($r['lessons'])<span class="muted">More lessons open soon</span>@endif</div>
                        </div></div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div>
        @if ($recentGrades->isNotEmpty())
            <section class="card">
                <div class="card-head"><h2>Recent grades</h2><a class="small" href="{{ route('reports.student', $user) }}">My progress</a></div>
                <ul class="list">
                    @foreach ($recentGrades as $g)
                        @php($pct = $g->assignment->points ? $g->score / $g->assignment->points * 100 : null)
                        <li><div><a href="{{ route('assignments.show', [$g->assignment->course_id, $g->assignment_id]) }}">{{ $g->assignment->title }}</a>
                            <div class="small muted">{{ $g->assignment->course->code }} · {{ $g->graded_at->diffForHumans() }}@if ($g->feedback) · <span title="Your instructor left feedback">💬 feedback</span>@endif</div></div>
                            <span @class(['score', 'fail' => $pct !== null && ! Grades::passes($pct)])><strong>{{ Ui::score($g->score) }}</strong>/{{ $g->assignment->points }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @include('dashboard._side')
    </div>
</div>
