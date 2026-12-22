@use('App\Support\Ui')
@use('App\Models\PrivacyRequest')
<x-layouts.app title="Request {{ $pr->reference }}">
    <div class="page-head"><div><h1>Request {{ $pr->reference }}</h1><div class="sub">{{ $types[$pr->type] ?? $pr->type }}</div></div>
        <a class="btn btn-secondary" href="{{ route('admin.privacy') }}">Back</a></div>
    <div class="grid grid-main">
        <div class="card">
            <p><strong>From:</strong> {{ $pr->user?->name ?? 'Deleted account' }} @if ($pr->user)<span class="muted">· {{ $pr->user->email }} · {{ $pr->user->roleLabel() }}</span>@endif</p>
            <p><strong>Filed:</strong> {{ $pr->created_at->format('M j, Y g:i A') }} · <strong>Reply due:</strong> {{ $pr->due_at->format('M j, Y') }} @if ($pr->isOverdue()){{ Ui::pill('Overdue', '#E5484D') }}@endif</p>
            <div class="card" style="background:var(--cloud);white-space:pre-wrap">{{ $pr->details }}</div>
            @if ($pr->user && ! $pr->user->anonymized_at)
                <p class="small">Help: <a href="{{ route('admin.users.edit', $pr->user) }}">open the account</a> to correct details.
                    Their data export (access and portability) is available to them in the Privacy center.</p>
            @endif
            @if ($pr->handler)<p class="small muted">Last handled by {{ $pr->handler->name }}@if ($pr->resolved_at), resolved {{ $pr->resolved_at->format('M j, Y') }}@endif</p>@endif
        </div>
        <form method="post" action="{{ route('admin.privacy.requests.update', $pr) }}" class="card">@csrf @method('put')
            <div class="field"><label for="status">Status</label><select id="status" name="status">@foreach (PrivacyRequest::STATUSES as $k => [$label])<option value="{{ $k }}" @selected($pr->status === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="response">Reply to the person</label><textarea id="response" name="response" rows="5">{{ old('response', $pr->response) }}</textarea>
                <div class="hint">If you deny the request, give the legal reason (for example, records the school must keep under CHED or DepEd rules).</div></div>
            @if ($pr->user && ! $pr->user->anonymized_at && in_array($pr->type, ['erasure', 'blocking', 'objection'], true))
                <fieldset class="field" style="border:1px solid #F4C7C3;border-radius:8px;padding:.8rem"><legend class="small" style="font-weight:600">Act on the account (cannot be undone)</legend>
                    <label class="check"><input type="radio" name="action" value="" checked> No action</label>
                    <label class="check"><input type="radio" name="action" value="block"> Block: deactivate the account and stop processing</label>
                    <label class="check"><input type="radio" name="action" value="anonymize"> Erase: remove name, email, phone, photo and sign-in data; keep anonymous academic records</label>
                </fieldset>
            @endif
            <button class="btn">Save</button>
        </form>
    </div>
</x-layouts.app>
