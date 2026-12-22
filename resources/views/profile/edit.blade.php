@use('App\Support\Ui')
<x-layouts.app title="Profile">
    <div class="page-head"><div><h1>Profile and security</h1><div class="sub">{{ $user->roleLabel() }}</div></div></div>
    <div class="grid grid-2">
        <div>
            <div class="card">
                <h2>Your details</h2>
                <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data">
                    @csrf @method('put')
                    <div class="row field">{{ Ui::avatar($user) }}<div style="flex:1"><label for="avatar">Photo</label><input id="avatar" type="file" name="avatar" accept="image/*"></div></div>
                    <div class="field"><label for="name">Name</label><input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required></div>
                    <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required><div class="hint">Changing it means verifying the new address.</div></div>
                    <div class="form-row">
                        <div class="field"><label for="phone">Phone</label><input id="phone" type="text" name="phone" value="{{ old('phone', $user->phone) }}"></div>
                        <div class="field"><label for="timezone">Timezone</label><select id="timezone" name="timezone">@foreach (timezone_identifiers_list() as $tz)<option @selected($tz === old('timezone', $user->timezone))>{{ $tz }}</option>@endforeach</select></div>
                    </div>
                    <button class="btn">Save details</button>
                </form>
            </div>
            <div class="card">
                <h2>Password</h2>
                <form method="post" action="{{ route('profile.password') }}">
                    @csrf @method('put')
                    <div class="field"><label for="current_password">Current password</label><input id="current_password" type="password" name="current_password" required autocomplete="current-password"></div>
                    <div class="field"><label for="password">New password</label><input id="password" type="password" name="password" required autocomplete="new-password"><div class="hint">At least 10 characters, with upper and lower case letters and a number.</div></div>
                    <div class="field"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
                    <button class="btn">Change password</button>
                </form>
            </div>
            <div class="card">
                <h2>Your data</h2>
                <p class="muted">Download everything LearnBoard stores about you: profile, enrollments, submissions, quiz attempts and attendance.</p>
                <a class="btn btn-secondary" href="{{ route('profile.export') }}">Download my data (JSON)</a>
                <p class="small muted" style="margin:.7rem 0 0">To delete your account, contact the registrar. Grades must be kept for the school's records.</p>
            </div>
        </div>
        <div>
            <div class="card">
                <h2>Two-factor sign-in</h2>
                @if ($user->hasTwoFactor())
                    <p>{{ Ui::status('done') }} On since {{ $user->two_factor_confirmed_at->format('M j, Y') }}.</p>
                    @unless ($user->requiresTwoFactor())
                        <form method="post" action="{{ route('two-factor.disable') }}" class="row">@csrf @method('delete')
                            <label for="pw2" class="sr-only">Password</label><input id="pw2" type="password" name="password" placeholder="Your password" required style="max-width:220px">
                            <button class="btn btn-danger">Turn off</button></form>
                    @else
                        <p class="small muted">Your role requires two-factor sign-in.</p>
                    @endunless
                @else
                    <p class="muted">Add a code from your phone when you sign in.{{ $user->isStaff() ? ' Recommended for staff accounts.' : '' }}</p>
                    <a class="btn" href="{{ route('two-factor.setup') }}">Set up two-factor sign-in</a>
                @endif
            </div>
            <div class="card">
                <h2>Signed-in devices</h2>
                <ul class="list">
                    @foreach ($sessions as $s)
                        <li><div><strong>{{ \Illuminate\Support\Str::limit($s->user_agent, 60) }}</strong><div class="small muted">{{ $s->ip_address }} · {{ \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity)->diffForHumans() }}</div></div>
                            @if ($s->id === session()->getId())<span class="badge badge-teal">This device</span>@endif</li>
                    @endforeach
                </ul>
                <form method="post" action="{{ route('profile.sessions.destroy') }}" class="row" style="margin-top:.8rem">@csrf @method('delete')
                    <label for="pw3" class="sr-only">Password</label><input id="pw3" type="password" name="password" placeholder="Your password" required style="max-width:220px">
                    <button class="btn btn-secondary">Sign out other devices</button></form>
            </div>
            <div class="card">
                <h2>Notifications</h2>
                @php($p = $user->notification_prefs ?? [])
                <form method="post" action="{{ route('profile.notifications') }}">
                    @csrf @method('put')
                    <div class="row field"><label class="check"><input type="checkbox" name="app" value="1" @checked($p['app'] ?? true)> In-app</label><label class="check"><input type="checkbox" name="email" value="1" @checked($p['email'] ?? true)> Email</label></div>
                    <table class="table"><thead><tr><th>Alert</th><th class="center">In-app</th><th class="center">Email</th></tr></thead><tbody>
                        @foreach ($kinds as $key => $label)
                            <tr><td>{{ $label }}</td>
                                <td class="center"><input type="checkbox" name="app_{{ $key }}" value="1" aria-label="{{ $label }} in-app" @checked($p['app_'.$key] ?? true)></td>
                                <td class="center"><input type="checkbox" name="email_{{ $key }}" value="1" aria-label="{{ $label }} by email" @checked($p['email_'.$key] ?? true)></td></tr>
                        @endforeach
                    </tbody></table>
                    <button class="btn" style="margin-top:.8rem">Save notification settings</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
