@use('App\Support\Ui')
@use('App\Models\BreachIncident')
<x-layouts.app title="Incident">
    @php $deadline = $incident->notificationDeadline(); @endphp
    <div class="page-head"><div><h1>{{ $incident->title }}</h1><div class="sub">Logged by {{ $incident->reporter?->name }} · {{ Ui::pill(BreachIncident::STATUSES[$incident->status][0], BreachIncident::STATUSES[$incident->status][1]) }}</div></div>
        <a class="btn btn-secondary" href="{{ route('admin.privacy') }}">Back</a></div>

    <div class="card" style="border-left:4px solid {{ $incident->notificationOverdue() ? '#E5484D' : '#F5A623' }}">
        <h3>72-hour notification window (NPC Circular 16-03)</h3>
        <p>Deadline: <strong>{{ $deadline->format('M j, Y g:i A') }}</strong> ·
            @if ($incident->npc_notified_at && $incident->subjects_notified_at) <span class="countdown" style="color:#085D3A">Both notifications done</span>
            @elseif ($deadline->isPast()) <span class="countdown" style="color:#B42318">Overdue by {{ $deadline->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
            @else <span class="countdown">{{ $deadline->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE) }} left</span> @endif</p>
        <p class="small">NPC notified: <strong>{{ $incident->npc_notified_at?->format('M j, Y g:i A') ?? 'not yet' }}</strong> · Affected people notified: <strong>{{ $incident->subjects_notified_at?->format('M j, Y g:i A') ?? 'not yet' }}</strong></p>
        <p class="small muted">Notify the NPC through its breach notification channel at privacy.gov.ph, then record the time below. If notifying people individually is not possible, the NPC may allow a public notice.</p>
    </div>

    <div class="grid grid-main">
        <form method="post" action="{{ route('admin.privacy.incidents.update', $incident) }}" class="card">@csrf @method('put')
            @include('admin.privacy._incident_fields')
            <div class="grid grid-2" style="gap:.8rem">
                <div class="field"><label for="status">Status</label><select id="status" name="status">@foreach (BreachIncident::STATUSES as $k => [$label])<option value="{{ $k }}" @selected($incident->status === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="npc_notified_at">NPC notified at</label><input id="npc_notified_at" type="datetime-local" name="npc_notified_at" value="{{ $incident->npc_notified_at?->format('Y-m-d\TH:i') }}"></div>
            </div>
            <button class="btn">Save</button>
        </form>
        <form method="post" action="{{ route('admin.privacy.incidents.notify', $incident) }}" class="card">@csrf
            <h3>Notify affected people</h3>
            <p class="small muted">Sends an in-app notice and email. The notice should say what happened, what data was involved, what you are doing about it, what they can do, and how to reach the DPO.</p>
            <div class="field"><label for="emails">Emails of affected people</label><textarea id="emails" name="emails" rows="3" required placeholder="one per line, or type ALL for every active user"></textarea></div>
            <div class="field"><label for="message">Message</label><textarea id="message" name="message" rows="6" required></textarea></div>
            <button class="btn btn-coral">Send notice</button>
        </form>
    </div>
</x-layouts.app>
