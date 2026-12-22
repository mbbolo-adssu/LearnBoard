<x-layouts.app title="Check class list">
    @php
        $counts = collect($rows)->countBy('status');
        $ok = collect($rows)->whereIn('status', ['new', 'existing'])->count();
        $labels = ['new' => ['New account', 'badge-teal'], 'existing' => ['Existing account', 'badge'], 'enrolled' => ['Already enrolled', 'badge-gray'], 'error' => ['Skipped', 'badge-red']];
        $metaLabels = ['code' => 'Course No.', 'title' => 'Descriptive title', 'class_block' => 'Course and year', 'semester' => 'Semester', 'academic_year' => 'A.Y.', 'schedule' => 'Schedule', 'gradesheet_id' => 'Gradesheet ID'];
    @endphp
    <div class="page-head"><div><h1>Check the class list</h1>
        <p class="muted">{{ $upload['file'] }} · {{ count($rows) }} {{ Str::plural('student', count($rows)) }} ·
            @if ($course) into <strong>{{ $course->code }}</strong> {{ $course->title }} @elseif ($upload['course_id'] === 'new') into a <strong>new course</strong> @else accounts only, no course @endif</p></div></div>

    @foreach ($errors_list as $e)<div class="flash flash-err">{{ $e }}</div>@endforeach

    <div class="cl-review">
        <div class="card">
            <div class="status-counts">
                @foreach ($labels as $k => [$label, $cls])<div><span class="badge {{ $cls }}">{{ $label }}</span> <strong>{{ $counts[$k] ?? 0 }}</strong></div>@endforeach
            </div>
            <div class="table-wrap"><table class="table table-sticky cl-table">
                <thead><tr><th>No.</th><th>What happens</th><th>Student ID</th><th>Name</th><th>Sex</th><th>Course &amp; year</th><th>Email</th></tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr @class(['row-muted' => $r['status'] === 'error'])>
                        <td class="num muted">{{ $r['no'] ?: $loop->iteration }}</td>
                        <td class="cl-status"><span class="badge {{ $labels[$r['status']][1] }}">{{ $labels[$r['status']][0] }}</span>
                            @if ($r['error'])<div class="small" style="color:#B42318">{{ $r['error'] }} (line {{ $r['line'] }})</div>@endif</td>
                        <td class="nowrap">{{ $r['student_number'] }}</td>
                        <td><strong>{{ $r['last_name'] }}</strong>{{ $r['last_name'] && $r['first_name'] ? ', ' : '' }}{{ $r['first_name'] }} {{ $r['middle_initial'] }}</td>
                        <td>{{ $r['sex'] ? ucfirst($r['sex']) : '–' }}</td>
                        <td class="nowrap">{{ $r['year_section'] }}</td>
                        <td class="cl-email">{{ $r['email'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
        <div>
            <form class="card" method="post" action="{{ route('class-lists.confirm', $token) }}">@csrf
                <h3>Import</h3>
                @if (! empty($meta))
                    <dl class="meta-list small">@foreach ($metaLabels as $k => $label)@if (! empty($meta[$k]))<dt>{{ $label }}</dt><dd>{{ $meta[$k] }}</dd>@endif @endforeach</dl>
                    @if ($course)
                        <div class="field"><label class="check"><input type="checkbox" name="apply_meta" value="1" checked> Save the semester, schedule and course &amp; year on {{ $course->code }}</label></div>
                    @endif
                @endif
                <div class="field"><label class="check"><input type="checkbox" name="invite" value="1" checked> Email new students a link to set their password</label>
                    <div class="hint">Otherwise they can use “Forgot password” with their school email.</div></div>
                <p class="small muted">Existing accounts are not changed, except that blank details (Student ID, name parts, sex, course &amp; year) are filled in.</p>
                <div class="row"><button class="btn" @disabled($ok === 0)>Import {{ $ok }} {{ Str::plural('student', $ok) }}</button></div>
            </form>
            <form method="post" action="{{ route('class-lists.discard', $token) }}" style="margin-top:.5rem">@csrf @method('delete')<button class="btn btn-ghost btn-sm">Discard and upload another file</button></form>
        </div>
    </div>
</x-layouts.app>
