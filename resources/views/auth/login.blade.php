<x-layouts.guest title="Sign in" :split="true" :inline-errors="true">
    @php
        $emailError = $errors->first('email');
        $passwordError = $errors->first('password');
        $google = \App\Http\Controllers\Auth\GoogleController::enabled();
    @endphp
    <div class="auth-head">
        <h1>Sign in</h1>
        <p>Welcome back! Use your school account to continue.</p>
    </div>

    @if (session()->has('attendance_pass'))
        <div class="flash flash-info" role="status">Sign in to finish your attendance check-in.</div>
    @endif

    @if ($google)
        <a class="btn btn-google btn-lg" href="{{ route('auth.google') }}"><svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg> Continue with Google</a>
        <div class="or-line"><span>or use your email</span></div>
    @endif

    <form method="post" action="{{ route('login') }}" class="auth-form" data-auth-form>
        @csrf
        <div class="field">
            <label for="email">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required @unless ($google) autofocus @endunless autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="you@adssu.edu.ph"
                @if ($emailError) aria-invalid="true" aria-describedby="email-error" @endif>
            @if ($emailError)<p class="field-error" id="email-error" role="alert">{{ $emailError }}</p>@endif
        </div>
        <div class="field">
            <div class="label-row"><label for="password">Password</label><a href="{{ route('password.request') }}">Forgot password?</a></div>
            <div class="pw-wrap">
                <input id="password" type="password" name="password" required autocomplete="current-password" @if ($emailError && old('email')) autofocus @endif
                    aria-describedby="caps-hint{{ $passwordError ? ' password-error' : '' }}" @if ($passwordError) aria-invalid="true" @endif>
                <button type="button" class="pw-toggle" data-pw-toggle aria-controls="password" aria-pressed="false">Show</button>
            </div>
            <p class="field-hint caps-hint" id="caps-hint" hidden>Caps Lock is on.</p>
            @if ($passwordError)<p class="field-error" id="password-error" role="alert">{{ $passwordError }}</p>@endif
        </div>
        <label class="check remember"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Keep me signed in on this device</label>
        <button class="btn btn-lg auth-submit" data-loading-text="Signing in…"><span>Sign in</span></button>
        <p class="auth-legal">By signing in you agree to the <a href="{{ route('privacy.notice') }}" target="_blank" rel="noopener">Data Privacy Agreement</a>.</p>
    </form>

    <div class="auth-alt">
        @if (\App\Models\Setting::get('auth.allow_registration', '1') === '1')
            <p>New student? <a href="{{ route('register') }}"><strong>Create an account</strong></a></p>
        @endif
        <p class="muted small">Faculty and staff accounts are made by the registrar. Locked out? Ask the registrar's office for help.</p>
    </div>
</x-layouts.guest>
