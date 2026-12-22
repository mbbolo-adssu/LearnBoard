@use('App\Support\Ui')
@use('App\Models\PrivacyRequest')
@use('App\Models\BreachIncident')
<x-layouts.app title="Data privacy">
    <div class="page-head"><div><h1>Data privacy (DPO)</h1><div class="sub">Data Privacy Act of 2012 compliance: requests, breaches, records of processing</div></div>
        <a class="btn btn-secondary" href="{{ route('privacy.notice') }}">View privacy notice</a></div>

    <div class="grid grid-4" style="margin-bottom:1.2rem">
        <div class="card stat plan"><div class="n">{{ $consents['notice'] }}/{{ $consents['users'] }}</div><div class="l">Active users on the current notice</div></div>
        <div class="card stat track"><div class="n">{{ $consents['ai'] }}</div><div class="l">Consented to AI features</div></div>
        <div class="card stat learn"><div class="n">{{ $requests->whereIn('status', ['open', 'in_progress'])->count() }}</div><div class="l">Open requests ({{ $requests->filter->isOverdue()->count() }} overdue)</div></div>
        <div class="card stat ink"><div class="n">{{ $consents['minors'] }}</div><div class="l">Users under 18 (guardian consent)</div></div>
    </div>

    <div class="card"><h2>Data subject requests</h2>
        <div class="table-wrap"><table class="table"><thead><tr><th>Reference</th><th>Person</th><th>Type</th><th>Filed</th><th>Due</th><th>Status</th></tr></thead><tbody>
        @forelse ($requests as $r)
            <tr><td><a href="{{ route('admin.privacy.requests.show', $r) }}">{{ $r->reference }}</a></td><td>{{ $r->user?->name ?? 'Deleted' }}</td><td>{{ $r->typeLabel() }}</td>
                <td class="small">{{ $r->created_at->format('M j, Y') }}</td>
                <td class="small nowrap">{{ $r->due_at->format('M j, Y') }} @if ($r->isOverdue()){{ Ui::pill('Overdue', '#E5484D') }}@endif</td>
                <td>{{ Ui::pill(PrivacyRequest::STATUSES[$r->status][0], PrivacyRequest::STATUSES[$r->status][1]) }}</td></tr>
        @empty
            <tr><td colspan="6" class="muted">No requests yet. People file them from their Privacy center.</td></tr>
        @endforelse
        </tbody></table></div>
    </div>

    <div class="grid grid-2">
        <div class="card"><h2>Breach register</h2>
            <p class="small muted">Log every security incident. When a breach involves sensitive personal information and could lead to identity fraud or serious harm, notify the NPC and affected people within 72 hours of discovery (NPC Circular 16-03).</p>
            @forelse ($incidents as $i)
                <div class="row between" style="padding:.5rem 0;border-top:1px solid var(--line)">
                    <div><a href="{{ route('admin.privacy.incidents.show', $i) }}"><strong>{{ $i->title }}</strong></a><div class="small muted">Discovered {{ $i->discovered_at->format('M j, Y g:i A') }} · {{ $i->affected_count }} affected</div></div>
                    <div class="row">@if ($i->notificationOverdue()){{ Ui::pill('Notification overdue', '#E5484D') }}@endif {{ Ui::pill(BreachIncident::STATUSES[$i->status][0], BreachIncident::STATUSES[$i->status][1]) }}</div>
                </div>
            @empty <p class="muted small">No incidents logged.</p> @endforelse
            <details style="margin-top:1rem"><summary class="btn btn-secondary btn-sm">Log an incident</summary>
                <form method="post" action="{{ route('admin.privacy.incidents.store') }}" style="margin-top:1rem">@csrf
                    @include('admin.privacy._incident_fields', ['incident' => null])
                    <button class="btn">Log incident</button>
                </form>
            </details>
        </div>

        <div class="card"><div class="row between"><h2>Record of processing activities</h2><a class="btn btn-sm btn-secondary" href="{{ route('admin.privacy.ropa') }}">{{ Ui::icon('download') }} CSV</a></div>
            <p class="small muted">Keep this up to date for NPC registration and compliance checks. Edit it in config/privacy.php.</p>
            @foreach ($activities as $a)
                <details style="border-top:1px solid var(--line);padding:.5rem 0"><summary><strong>{{ $a['name'] }}</strong> @if ($a['sensitive']){{ Ui::pill('Sensitive', '#7C5CFF') }}@endif</summary>
                    <dl class="small" style="margin:.5rem 0 0">
                        <dt class="muted">Purpose</dt><dd>{{ $a['purpose'] }}</dd><dt class="muted">Data subjects</dt><dd>{{ $a['subjects'] }}</dd><dt class="muted">Personal data</dt><dd>{{ $a['data'] }}</dd>
                        <dt class="muted">Legal basis</dt><dd>{{ $a['basis'] }}</dd><dt class="muted">Recipients</dt><dd>{{ $a['recipients'] }}</dd><dt class="muted">Retention</dt><dd>{{ $a['retention'] }}</dd>
                    </dl></details>
            @endforeach
        </div>
    </div>
</x-layouts.app>
