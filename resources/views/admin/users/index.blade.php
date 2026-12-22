@use('App\Support\Ui')
<x-layouts.app title="Users">
    <div class="page-head"><h1>Users</h1></div>
    @if (session('import_errors'))<div class="flash flash-err"><ul>@foreach (session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <div class="grid grid-main">
        <div>
            <form class="board-bar" method="get">
                <label for="u_q" class="sr-only">Search</label><input id="u_q" type="search" name="q" value="{{ request('q') }}" placeholder="Name, email or student no.">
                <select name="role" data-autosubmit aria-label="Role"><option value="">All roles</option>@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected(request('role') === $k)>{{ $v }}</option>@endforeach</select>
                <select name="status" data-autosubmit aria-label="Status"><option value="">Any status</option>@foreach (['active', 'inactive', 'archived'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                <label class="check small"><input type="checkbox" name="trashed" value="1" data-autosubmit @checked(request('trashed'))> Deleted</label>
                <button class="btn btn-sm btn-secondary">Filter</button>
            </form>
            <div class="card" style="padding:0">
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
                    <tbody>@forelse ($users as $u)
                        <tr><td><div class="cell-person">{{ Ui::avatar($u, 'sm') }}<div><strong>{{ $u->name }}</strong><div class="small muted">{{ $u->email }}@if ($u->student_number) <span class="nowrap">· {{ $u->student_number }}</span>@endif</div></div></div></td>
                            <td>{{ $u->roleLabel() }}</td>
                            <td>{{ Ui::pill(ucfirst($u->status), ['active' => '#22A06B', 'inactive' => '#F5A623', 'archived' => '#9AA3B2'][$u->status] ?? '#9AA3B2') }}</td>
                            <td class="small">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                            <td class="right">@if ($u->trashed())<form method="post" action="{{ route('admin.users.restore', $u) }}">@csrf<button class="btn btn-sm btn-secondary">Restore</button></form>@else<a class="btn btn-sm btn-secondary" href="{{ route('admin.users.edit', $u) }}">Edit</a>@endif</td></tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><strong>No users match.</strong></div></td></tr>
                    @endforelse</tbody></table></div>
            </div>
            {{ $users->links() }}
        </div>
        <div>
            <form class="card" method="post" action="{{ route('admin.users.store') }}">@csrf
                <h3>Add a user</h3>
                <div class="field"><label for="n_name">Name</label><input id="n_name" type="text" name="name" required></div>
                <div class="field"><label for="n_email">Email</label><input id="n_email" type="email" name="email" required></div>
                <div class="form-row"><div class="field"><label for="n_role">Role</label><select id="n_role" name="role">@foreach ($roles as $k => $v)<option value="{{ $k }}" @selected($k === 'student')>{{ $v }}</option>@endforeach</select></div>
                    <div class="field"><label for="n_sn">Student no.</label><input id="n_sn" type="text" name="student_number"></div></div>
                <button class="btn">Add and email invite</button>
                <p class="hint">They get an email link to choose a password.</p>
            </form>
            <form class="card" method="post" action="{{ route('admin.users.import') }}" enctype="multipart/form-data">@csrf
                <h3>Import from CSV</h3>
                <p class="small">For students, use the registrar's grade sheet instead: <a href="{{ route('class-lists.create') }}">import a class list</a> (.xlsx or .csv, with enrollment).</p>
                <p class="small muted">Columns: <code>name, email, role, student_number, is_minor</code> (is_minor: yes or blank). Role is one of {{ implode(', ', array_keys($roles)) }} (defaults to student). Everyone gets a set-password email.</p>
                <div class="field"><label for="csv" class="sr-only">CSV file</label><input id="csv" type="file" name="file" accept=".csv,text/csv" required></div>
                <button class="btn btn-secondary">Import</button>
            </form>
        </div>
    </div>
</x-layouts.app>
