<x-layouts.app title="Privacy notice">
    <div class="page-head"><div><h1>{{ $updated ? 'Our privacy notice has changed' : 'Before you start: your privacy' }}</h1>
        <div class="sub">Please read how we handle your personal data under the Data Privacy Act of 2012.</div></div></div>
    <div class="card" style="max-height:60vh;overflow:auto">@include('privacy._notice')</div>
    <form method="post" action="{{ route('privacy.acknowledge.store') }}" class="card">
        @csrf
        <label class="check"><input type="checkbox" name="acknowledge" value="1" required> I have read and understood this privacy notice.</label>
        @unless (auth()->user()->is_minor)
            <label class="check" style="margin-top:.6rem;align-items:flex-start"><input type="checkbox" name="ai_consent" value="1"> <span>Optional: I agree to use AI features. {{ \App\Support\Privacy::PURPOSES['ai'] }}</span></label>
        @else
            <p class="small muted" style="margin-top:.6rem">You are registered as under 18, so your parent or guardian decides whether you can use AI features.</p>
        @endunless
        <div class="row" style="margin-top:1rem"><button class="btn">Continue</button>
            <a class="btn btn-ghost" href="{{ route('privacy.notice') }}" target="_blank">Open in new tab</a></div>
    </form>
</x-layouts.app>
