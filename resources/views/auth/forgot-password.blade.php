<x-layouts.guest title="Reset password">
    <h1 style="font-size:1.35rem">Reset your password</h1>
    <p class="muted">Enter your email and we'll send you a reset link.</p>
    <form method="post" action="{{ route('password.email') }}">
        @csrf
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus></div>
        <button class="btn" style="width:100%">Send reset link</button>
    </form>
    <p class="center small" style="margin:1rem 0 0"><a href="{{ route('login') }}">Back to sign in</a></p>
</x-layouts.guest>
