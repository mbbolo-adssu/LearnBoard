@use('App\Support\Ui')
@use('App\Support\Grades')
@forelse ($children as $c)
    <section class="card child">
        <div class="child-head">
            <div class="cell-person">{{ Ui::avatar($c['child']) }}<div><h2 style="margin:0">{{ $c['child']->name }}</h2><div class="small muted">{{ $c['rows']->count() }} active {{ $c['rows']->count() === 1 ? 'course' : 'courses' }}</div></div></div>
            <dl class="mini-stats wide">
                <div><dt>Average grade</dt><dd @class(['bad' => $c['grade'] !== null && ! Grades::passes($c['grade'])])>{{ $c['grade'] !== null ? $c['grade'].'% · '.Grades::letter($c['grade']) : '–' }}</dd></div>
                <div><dt>Attendance</dt><dd @class(['warn' => $c['attendance'] !== null && $c['attendance'] < 80])>{{ $c['attendance'] !== null ? $c['attendance'].'%' : '–' }}</dd></div>
                <div><dt>Missing work</dt><dd @class(['bad' => $c['missing'] > 0])>{{ $c['missing'] }}</dd></div>
            </dl>
            <a class="btn btn-sm btn-secondary" href="{{ route('reports.student', $c['child']) }}">Full report</a>
        </div>

        @if ($c['alerts']->isNotEmpty())
            <ul class="list alerts" style="margin-bottom:1rem">
                @foreach ($c['alerts'] as $alert)<li class="alert-warn"><span class="alert-tag">Check</span><div class="grow">{{ $alert }}</div></li>@endforeach
            </ul>
        @else
            <p class="ok-note">✓ No missing work, failing grades or attendance concerns.</p>
        @endif

        <div class="grid grid-main" style="gap:1.2rem">
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Course</th><th>Lessons</th><th class="num">Attendance</th><th class="num">Grade</th></tr></thead>
                <tbody>
                @forelse ($c['rows'] as $row)
                    <tr><td><strong>{{ $row['course']->code }}</strong> <span class="muted">{{ $row['course']->title }}</span></td>
                        <td style="min-width:120px"><div class="progress thin" aria-hidden="true"><span style="width:{{ $row['progress'] }}%"></span></div><span class="small muted">{{ $row['progress'] }}%</span></td>
                        <td class="num">{{ $row['attendance'] !== null ? $row['attendance'].'%' : '–' }}</td>
                        <td class="num">@if ($row['grade'] !== null)<strong @class(['grade-fail' => ! Grades::passes($row['grade'])])>{{ $row['grade'] }}% ({{ $row['mark'] }})</strong>@else<span class="muted">–</span>@endif</td></tr>
                @empty
                    <tr><td colspan="4" class="muted">No active courses.</td></tr>
                @endforelse
                </tbody></table></div>
            <div>
                <h3>Coming up</h3>
                @forelse ($c['upcoming'] as $u)
                    <div class="row between" style="flex-wrap:nowrap;padding:.35rem 0;border-bottom:1px solid var(--line)"><div class="small"><strong>{{ $u['assignment']->title }}</strong><div class="muted">{{ $u['assignment']->course->code }} · {{ $u['assignment']->due_at->format('D, M j') }}</div></div>
                        {{ $u['submitted'] ? Ui::status('done') : Ui::status('not_started') }}</div>
                @empty
                    <p class="small muted">Nothing due in the next two weeks.</p>
                @endforelse
                @if ($c['instructors']->isNotEmpty())
                    <h3 style="margin-top:1rem">Contact a teacher</h3>
                    @foreach ($c['instructors'] as $t)<div class="small" style="padding:.2rem 0">{{ $t->name }} · <a href="mailto:{{ $t->email }}">{{ $t->email }}</a></div>@endforeach
                @endif
            </div>
        </div>
    </section>
@empty
    <div class="card empty"><strong>No students linked yet.</strong>Ask the registrar to link your child’s account to yours. Once linked, you’ll see their grades, attendance and upcoming work here.</div>
@endforelse

<div class="grid grid-2 side-grid">@include('dashboard._side')</div>
