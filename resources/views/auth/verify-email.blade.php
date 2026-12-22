<x-layouts.guest title="Verify your email">
    <h1 style="font-size:1.35rem">Check your inbox</h1>
    <p>We sent a link to <strong>{{ auth()->user()->email }}</strong>. Open it to verify your email and start using LearnBoard.</p>
    <form method="post" action="{{ route('verification.send') }}">@csrf<button class="btn" style="width:100%">Send the link again</button></form>
    <form method="post" action="{{ route('logout') }}" style="margin-top:.75rem">@csrf<button class="btn btn-ghost" style="width:100%">Sign out</button></form>
</x-layouts.guest>
