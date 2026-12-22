<x-layouts.guest title="Two-factor sign-in">
    <h1 style="font-size:1.35rem">Enter your 6-digit code</h1>
    <p class="muted">Open your authenticator app and type the current code for LearnBoard.</p>
    <form method="post" action="{{ route('two-factor.verify') }}">
        @csrf
        <div class="field"><label for="code">Code</label><input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" required autofocus></div>
        <button class="btn" style="width:100%">Verify</button>
    </form>
    <form method="post" action="{{ route('logout') }}" style="margin-top:.75rem">@csrf<button class="btn btn-ghost" style="width:100%">Sign out</button></form>
</x-layouts.guest>
