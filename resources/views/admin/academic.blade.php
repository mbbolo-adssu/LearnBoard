<x-layouts.app title="Academic setup">
    <div class="page-head"><h1>Academic setup</h1></div>
    <div class="grid grid-3">
        <div class="card"><h2>Terms</h2>
            <ul class="list">@foreach ($terms as $t)
                <li><div><strong>{{ $t->name }}</strong> @if ($t->is_current)<span class="badge badge-teal">Current</span>@endif<div class="small muted">{{ $t->starts_on->format('M j, Y') }} – {{ $t->ends_on->format('M j, Y') }} · {{ $t->courses_count }} courses</div></div>
                    <div class="actions">@unless ($t->is_current)<form method="post" action="{{ route('admin.terms.current', $t) }}">@csrf<button class="btn btn-sm btn-ghost">Make current</button></form>@endunless
                        @if (! $t->courses_count)<form method="post" action="{{ route('admin.terms.destroy', $t) }}" data-confirm="Delete this term?">@csrf @method('delete')<button class="btn btn-sm btn-ghost" aria-label="Delete {{ $t->name }}">✕</button></form>@endif</div></li>
            @endforeach</ul>
            <form method="post" action="{{ route('admin.terms.store') }}" style="margin-top:1rem">@csrf
                <div class="field"><label for="t_name">New term</label><input id="t_name" type="text" name="name" placeholder="1st Semester 2027–2028" required></div>
                <div class="form-row"><div><label for="t_s">Starts</label><input id="t_s" type="date" name="starts_on" required></div><div><label for="t_e">Ends</label><input id="t_e" type="date" name="ends_on" required></div></div>
                <button class="btn btn-sm" style="margin-top:.6rem">Add term</button></form></div>
        <div class="card"><h2>Departments</h2>
            <ul class="list">@foreach ($departments as $d)
                <li><div><strong>{{ $d->code }}</strong> {{ $d->name }}<div class="small muted">{{ $d->programs_count }} programs</div></div>
                    <form method="post" action="{{ route('admin.departments.destroy', $d) }}" data-confirm="Delete this department?">@csrf @method('delete')<button class="btn btn-sm btn-ghost" aria-label="Delete {{ $d->name }}">✕</button></form></li>
            @endforeach</ul>
            <form method="post" action="{{ route('admin.departments.store') }}" style="margin-top:1rem">@csrf
                <div class="form-row"><div><label for="d_code">Code</label><input id="d_code" type="text" name="code" required></div><div><label for="d_name">Name</label><input id="d_name" type="text" name="name" required></div></div>
                <button class="btn btn-sm" style="margin-top:.6rem">Add department</button></form></div>
        <div class="card"><h2>Programs</h2>
            <ul class="list">@foreach ($programs as $p)
                <li><div><strong>{{ $p->code }}</strong> {{ $p->name }}<div class="small muted">{{ $p->department->code }} · {{ $p->courses_count }} courses</div></div>
                    <form method="post" action="{{ route('admin.programs.destroy', $p) }}" data-confirm="Delete this program? Its courses are kept.">@csrf @method('delete')<button class="btn btn-sm btn-ghost" aria-label="Delete {{ $p->name }}">✕</button></form></li>
            @endforeach</ul>
            @if ($departments->isNotEmpty())
                <form method="post" action="{{ route('admin.programs.store') }}" style="margin-top:1rem">@csrf
                    <div class="field"><label for="p_dep">Department</label><select id="p_dep" name="department_id">@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->code }}</option>@endforeach</select></div>
                    <div class="form-row"><div><label for="p_code">Code</label><input id="p_code" type="text" name="code" required></div><div><label for="p_name">Name</label><input id="p_name" type="text" name="name" required></div></div>
                    <button class="btn btn-sm" style="margin-top:.6rem">Add program</button></form>
            @endif</div>
    </div>
</x-layouts.app>
