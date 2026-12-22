<x-layouts.guest title="Set up two-factor sign-in">
    <h1 style="font-size:1.35rem">Set up two-factor sign-in</h1>
    <ol style="padding-left:1.1rem">
        <li>Open an authenticator app (Google Authenticator, Microsoft Authenticator, Authy).</li>
        <li>Add an account by entering this key:</li>
    </ol>
    <div class="code-box" style="margin-bottom:.4rem">{{ trim(chunk_split($secret, 4, ' ')) }}</div>
    <p class="small muted">Or on this device: <a href="{{ $uri }}">open in authenticator app</a>.</p>
    <form method="post" action="{{ route('two-factor.confirm') }}">
        @csrf
        <div class="field"><label for="code">3. Type the 6-digit code it shows</label><input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></div>
        <button class="btn" style="width:100%">Turn on two-factor sign-in</button>
    </form>
    <form method="post" action="{{ route('logout') }}" style="margin-top:.75rem">@csrf<button class="btn btn-ghost" style="width:100%">Sign out</button></form>
</x-layouts.guest>
