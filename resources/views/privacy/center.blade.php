@use('App\Support\Ui')
<x-layouts.app title="Privacy center">
    <div class="page-head"><div><h1>Privacy center</h1><div class="sub">Your rights under the Data Privacy Act of 2012 (RA 10173)</div></div>
        <div class="row"><a class="btn btn-secondary" href="{{ route('privacy.notice') }}">Read the privacy notice</a><a class="btn" href="{{ route('privacy.export') }}">{{ Ui::icon('download') }} Download my data</a></div></div>

    <div class="grid grid-main">
        <div>
            <div class="card">
                <h2>Consent</h2>
                <p class="small muted">You acknowledged privacy notice version {{ $user->privacy_ack_version }} on {{ $user->privacy_ack_at?->format('M j, Y') }}. Withdrawing consent stops that processing right away; it does not affect what was done before.</p>
                @foreach ($people as $p)
                    @if ($people->count() > 1)<h3 style="margin-top:1rem">{{ $p['user']->id === $user->id ? 'You' : $p['user']->name.' (under 18)' }}</h3>@endif
                    @foreach ($p['consents'] as $purpose => $c)
                        <div class="row between" style="padding:.6rem 0;border-top:1px solid var(--line);align-items:flex-start;flex-wrap:nowrap">
                            <div><div>{{ $c['label'] }}</div>
                                <div class="small muted">@if ($c['latest']){{ $c['latest']->granted ? 'Given' : 'Withdrawn' }} {{ $c['latest']->created_at->format('M j, Y') }}@else No choice made yet @endif</div></div>
                            <div class="row nowrap">
                                {{ Ui::pill($c['granted'] ? 'On' : 'Off', $c['granted'] ? '#22A06B' : '#9AA3B2') }}
                                @if ($c['canDecide'])
                                    <form method="post" action="{{ route('privacy.consent') }}">@csrf
                                        <input type="hidden" name="user_id" value="{{ $p['user']->id }}"><input type="hidden" name="purpose" value="{{ $purpose }}"><input type="hidden" name="granted" value="{{ $c['granted'] ? 0 : 1 }}">
                                        <button class="btn btn-sm {{ $c['granted'] ? 'btn-danger' : '' }}">{{ $c['granted'] ? 'Withdraw' : 'Give consent' }}</button></form>
                                @else
                                    <span class="small muted">Your guardian decides</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endforeach
            </div>

            <div class="card">
                <h2>Make a request to the Data Protection Officer</h2>
                <form method="post" action="{{ route('privacy.requests.store') }}">@csrf
                    <div class="field"><label for="type">What would you like to do?</label>
                        <select id="type" name="type" required>@foreach ($types as $k => $label)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $label }}</option>@endforeach</select></div>
                    <div class="field"><label for="details">Details</label><textarea id="details" name="details" rows="4" required maxlength="5000" placeholder="For a correction, say what is wrong and what it should be.">{{ old('details') }}</textarea></div>
                    <button class="btn">Send request</button>
                </form>
            </div>

            <div class="card"><h2>My requests</h2>
                <div class="table-wrap"><table class="table"><thead><tr><th>Reference</th><th>Type</th><th>Filed</th><th>Reply due</th><th>Status</th></tr></thead><tbody>
                @forelse ($requests as $r)
                    <tr><td class="nowrap">{{ $r->reference }}</td><td>{{ $r->typeLabel() }}</td><td class="small">{{ $r->created_at->format('M j, Y') }}</td><td class="small">{{ $r->due_at->format('M j, Y') }}</td>
                        <td>{{ Ui::pill(\App\Models\PrivacyRequest::STATUSES[$r->status][0], \App\Models\PrivacyRequest::STATUSES[$r->status][1]) }}</td></tr>
                    @if ($r->response)<tr><td colspan="5" class="small"><strong>Reply:</strong> {{ $r->response }}</td></tr>@endif
                @empty
                    <tr><td colspan="5" class="muted">No requests yet.</td></tr>
                @endforelse
                </tbody></table></div>
            </div>
        </div>

        <div>
            <div class="card"><h3>Your rights</h3>
                <ul class="small" style="padding-left:1.1rem">
                    <li>Be informed (Sec. 16(a))</li><li>Object (16(b))</li><li>Access (16(c))</li><li>Correct (16(d))</li><li>Erase or block (16(e))</li><li>Damages (16(f))</li><li>Data portability (Sec. 18)</li><li>Complain to the <a href="https://privacy.gov.ph" rel="noopener">National Privacy Commission</a></li>
                </ul>
                <p class="small">You can fix your name, phone and photo yourself in <a href="{{ route('profile.edit') }}">Profile</a>.</p>
            </div>
            <div class="card"><h3>Data Protection Officer</h3>
                <p class="small">{{ $dpo['name'] }}@if ($dpo['email'])<br><a href="mailto:{{ $dpo['email'] }}">{{ $dpo['email'] }}</a>@endif @if ($dpo['phone'])<br>{{ $dpo['phone'] }}@endif</p></div>
            <div class="card"><h3>Consent history</h3>
                @forelse ($history as $h)
                    <p class="small" style="margin:.3rem 0">{{ $h->created_at->format('M j, Y g:i A') }} · {{ $h->purpose === 'ai' ? 'AI features' : 'Privacy notice '.$h->version }}: <strong>{{ $h->granted ? 'yes' : 'no' }}</strong>@if ($h->given_by && $h->given_by !== $h->user_id) <span class="muted">by {{ $h->giver?->name }}</span>@endif</p>
                @empty <p class="small muted">Nothing recorded.</p> @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
