@use('App\Support\Ui')
<x-layouts.app :title="'People · '.$course->code">
    @include('courses._nav')
    <div class="grid grid-main">
        <div class="card">
            <div class="card-head"><h2>Students <span class="badge badge-gray">{{ $enrollments->where('status', 'active')->count() }}</span></h2></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Name</th>@if ($manage)<th>Email</th>@endif<th>Section</th><th>Status</th>@if ($manage)<th></th>@endif</tr></thead>
                <tbody>
                @forelse ($enrollments as $e)
                    <tr><td><div class="row" style="gap:.5rem">{{ Ui::avatar($e->user, 'sm') }}<span>{{ $e->user->name }}</span></div></td>
                        @if ($manage)<td class="small">{{ $e->user->email }}</td>@endif
                        <td>
                            @if ($manage)
                                <form method="post" action="{{ route('enrollments.update', [$course, $e]) }}">@csrf @method('put')<input type="hidden" name="status" value="{{ $e->status }}">
                                    <select name="section_id" data-autosubmit aria-label="Section for {{ $e->user->name }}"><option value="">–</option>@foreach ($course->sections as $s)<option value="{{ $s->id }}" @selected($e->section_id === $s->id)>{{ $s->name }}</option>@endforeach</select></form>
                            @else
                                {{ $e->section?->name ?? '–' }}
                            @endif
                        </td>
                        <td>{{ $e->status === 'active' ? Ui::pill('Active', '#22A06B') : Ui::pill('Dropped', '#9AA3B2') }}</td>
                        @if ($manage)<td class="right">
                            @if ($e->status === 'active')
                                <a class="btn btn-sm btn-ghost" href="{{ route('reports.student', $e->user) }}">Progress</a>
                                <form method="post" action="{{ route('enrollments.destroy', [$course, $e]) }}" class="inline-form" data-confirm="Drop {{ $e->user->name }} from this course?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Drop</button></form>
                            @else
                                <form method="post" action="{{ route('enrollments.update', [$course, $e]) }}" class="inline-form">@csrf @method('put')<input type="hidden" name="status" value="active"><button class="btn btn-sm btn-ghost">Re-enroll</button></form>
                            @endif
                        </td>@endif
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><strong>No students yet.</strong>{{ $manage ? 'Add them on the right, or share the enrollment code.' : '' }}</div></td></tr>
                @endforelse
                </tbody></table></div>
        </div>
        <div>
            <div class="card"><h3>Instructor</h3><div class="row">{{ Ui::avatar($course->instructor) }}<strong>{{ $course->instructor?->name ?? 'Not assigned' }}</strong></div></div>
            @if ($manage)
                <div class="card">
                    <h3>Add students</h3>
                    <form method="post" action="{{ route('enrollments.store', $course) }}">@csrf
                        <div class="field"><label for="emails">Student emails</label><textarea id="emails" name="emails" rows="4" placeholder="one@school.edu, two@school.edu" required></textarea><div class="hint">Separate with commas, spaces or new lines. Students need an account first.</div></div>
                        <div class="field"><label for="sec">Section</label><select id="sec" name="section_id"><option value="">None</option>@foreach ($course->sections as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                        <button class="btn">Enroll</button></form>
                    <hr>
                    <p class="small">Or share the enrollment code: <span class="code-box" style="display:inline-block;padding:.1rem .5rem">{{ $course->enrollment_code }}</span></p>
                </div>
                <div class="card">
                    <h3>Registrar's grade sheet</h3>
                    <p class="small muted">Upload the class list from the registrar to create accounts and enroll everyone at once. Export the same sheet with final grades at the end of the term.</p>
                    <div class="row">
                        <a class="btn btn-sm" href="{{ route('class-lists.create', ['course' => $course->id]) }}">Import class list</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('grade-sheet.show', $course) }}">Grade sheet</a>
                        <a class="btn btn-sm btn-ghost" href="{{ route('class-lists.template') }}">Template</a>
                    </div>
                </div>
                <div class="card">
                    <h3>Sections</h3>
                    @foreach ($course->sections as $s)
                        <div class="row between" style="padding:.3rem 0"><span>{{ $s->name }}</span>
                            <form method="post" action="{{ route('sections.destroy', [$course, $s]) }}" data-confirm="Remove section {{ $s->name }}?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Remove</button></form></div>
                    @endforeach
                    <form method="post" action="{{ route('sections.store', $course) }}" class="row" style="margin-top:.5rem">@csrf
                        <label for="secname" class="sr-only">Section name</label><input id="secname" type="text" name="name" placeholder="Section A" required style="flex:1"><button class="btn btn-sm btn-secondary">Add</button></form>
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
