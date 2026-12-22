@use('App\Support\Ui')
<x-layouts.app :title="$user->name">
    <div class="page-head"><div><div class="small"><a href="{{ route('admin.users.index') }}">← Users</a></div><h1>{{ $user->name }}</h1><div class="sub">{{ $user->roleLabel() }} · joined {{ $user->created_at->format('M j, Y') }}</div></div></div>
    <div class="grid grid-2">
        <form class="card" method="post" action="{{ route('admin.users.update', $user) }}">@csrf @method('put')
            <h2>Details</h2>
            <div class="field"><label for="name">Name</label><input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required></div>
            <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required></div>
            <div class="form-row">
                <div class="field"><label for="role">Role</label><select id="role" name="role">@foreach ($roles as $k => $v)<option value="{{ $k }}" @selected($user->role === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="field"><label for="sn">Student no.</label><input id="sn" type="text" name="student_number" value="{{ $user->student_number }}"></div>
                <div class="field"><label class="check"><input type="checkbox" name="is_minor" value="1" @checked($user->is_minor)> Under 18</label><div class="hint">A linked parent or guardian gives consent for optional processing, such as AI features (RA 10173).</div></div>
                <div class="field"><label for="phone">Phone</label><input id="phone" type="text" name="phone" value="{{ $user->phone }}"></div>
            </div>
            <fieldset class="field"><legend class="small muted">As on the registrar's grade sheet</legend>
                <div class="form-row">
                    <div class="field"><label for="last_name">Last name</label><input id="last_name" type="text" name="last_name" value="{{ old('last_name', $user->last_name) }}" maxlength="80"></div>
                    <div class="field"><label for="first_name">First name</label><input id="first_name" type="text" name="first_name" value="{{ old('first_name', $user->first_name) }}" maxlength="120"></div>
                    <div class="field"><label for="middle_initial">MI</label><input id="middle_initial" type="text" name="middle_initial" value="{{ old('middle_initial', $user->middle_initial) }}" maxlength="10" style="max-width:5rem"></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="sex">Sex</label><select id="sex" name="sex"><option value="">Not given</option><option value="male" @selected(old('sex', $user->sex) === 'male')>Male</option><option value="female" @selected(old('sex', $user->sex) === 'female')>Female</option></select></div>
                    <div class="field"><label for="year_section">Course and year</label><input id="year_section" type="text" name="year_section" value="{{ old('year_section', $user->year_section) }}" maxlength="40" placeholder="BSIT - 1A"></div>
                </div>
            </fieldset>
            <div class="field"><label class="check"><input type="checkbox" name="send_reset" value="1"> Email a password reset link</label></div>
            @if ($user->hasTwoFactor())<div class="field"><label class="check"><input type="checkbox" name="reset_2fa" value="1"> Reset two-factor (lost phone)</label></div>@endif
            <button class="btn">Save</button>
        </form>
        <div>
            <div class="card">
                <h2>Account status</h2>
                <p>{{ Ui::pill(ucfirst($user->status), ['active' => '#22A06B', 'inactive' => '#F5A623', 'archived' => '#9AA3B2'][$user->status]) }}</p>
                <p class="small muted">Inactive and archived users can't sign in. Their history stays.</p>
                <form method="post" action="{{ route('admin.users.status', $user) }}" class="row">@csrf
                    <select name="status" aria-label="New status" style="max-width:180px">@foreach (['active', 'inactive', 'archived'] as $s)<option value="{{ $s }}" @selected($user->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                    <button class="btn btn-secondary">Change</button></form>
                @if ($user->id !== auth()->id())
                    <form method="post" action="{{ route('admin.users.destroy', $user) }}" data-confirm="Move {{ $user->name }} to the trash?" style="margin-top:1rem">@csrf @method('delete')<button class="btn btn-danger btn-sm">Delete user</button></form>
                @endif
            </div>
            @if ($user->isParent())
                <div class="card"><h2>Linked students</h2>
                    @foreach ($user->children as $c)<div class="row between" style="padding:.3rem 0"><span>{{ $c->name }} <span class="small muted">{{ $c->email }}</span></span>
                        <form method="post" action="{{ route('admin.users.children', $user) }}">@csrf<input type="hidden" name="email" value="{{ $c->email }}"><input type="hidden" name="unlink" value="{{ $c->id }}"><button class="btn btn-sm btn-ghost">Unlink</button></form></div>@endforeach
                    <form method="post" action="{{ route('admin.users.children', $user) }}" class="row" style="margin-top:.6rem">@csrf
                        <label for="ce" class="sr-only">Student email</label><input id="ce" type="email" name="email" placeholder="student@school.edu" required style="flex:1"><button class="btn btn-sm btn-secondary">Link</button></form></div>
            @endif
            @if ($user->guardians->isNotEmpty())
                <div class="card"><h2>Guardians</h2>@foreach ($user->guardians as $g)<p>{{ $g->name }} <span class="small muted">{{ $g->email }}</span></p>@endforeach</div>
            @endif
            <div class="card"><h2>Courses</h2>
                @forelse ($courses as $c)<p><a href="{{ route('courses.show', $c) }}">{{ $c->code }} · {{ $c->title }}</a></p>@empty<p class="small muted">None.</p>@endforelse
                @if ($user->isStudent())<a class="btn btn-sm btn-secondary" href="{{ route('reports.student', $user) }}">Progress report</a>@endif</div>
        </div>
    </div>
</x-layouts.app>
