<x-layouts.guest title="Check-in">
    <div class="center">
        <div class="att-result-ico bad-ico" aria-hidden="true">⟳</div>
        @if ($closed)
            <h1 style="font-size:1.3rem">Check-in is closed</h1>
            <p class="muted">Your instructor has closed check-in for this class. Talk to them if you were there.</p>
        @else
            <h1 style="font-size:1.3rem">This code has expired</h1>
            <p class="muted">The QR code changes every 30 seconds so it can't be shared. Scan the code on the screen again.</p>
        @endif
        <a class="btn" href="{{ route('login') }}">Go to LearnBoard</a>
    </div>
</x-layouts.guest>
