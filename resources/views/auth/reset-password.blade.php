<x-layouts.guest title="Choose a new password">
    <h1 style="font-size:1.35rem">Choose a new password</h1>
    <form method="post" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $email) }}" required></div>
        <div class="field"><label for="password">New password</label><input id="password" type="password" name="password" required autocomplete="new-password">
            <div class="hint">At least 10 characters, with upper and lower case letters and a number.</div></div>
        <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <button class="btn" style="width:100%">Save password</button>
    </form>
</x-layouts.guest>
