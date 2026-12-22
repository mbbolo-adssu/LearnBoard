<x-layouts.guest title="Create account" :split="true">
    <h1 style="font-size:1.35rem">Create your student account</h1>
    @if (\App\Http\Controllers\Auth\GoogleController::enabled())
        <a class="btn btn-google" href="{{ route('auth.google') }}"><svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg> Sign up with Google</a>
        <div class="or-line"><span>or sign up with your email</span></div>
    @endif
    <form method="post" action="{{ route('register') }}">
        @csrf
        <div class="field"><label for="name">Full name</label><input id="name" name="name" type="text" value="{{ old('name') }}" required autocomplete="name"></div>
        <div class="field"><label for="email">School email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="new-password">
            <div class="hint">At least 10 characters, with upper and lower case letters and a number.</div></div>
        <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <div class="field"><label class="check"><input type="checkbox" name="is_minor" value="1" @checked(old('is_minor'))> I am under 18</label>
            <div class="hint">If you are under 18, your parent or guardian decides on optional uses of your data, such as AI features.</div></div>
        <div class="field"><label class="check" style="align-items:flex-start"><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))> <span>I have read the <a href="{{ route('privacy.notice') }}" target="_blank">privacy notice</a> and understand how my personal data is used under the Data Privacy Act of 2012.</span></label></div>
        <button class="btn" style="width:100%">Create account</button>
    </form>
    <p class="center small" style="margin:1rem 0 0">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
</x-layouts.guest>
