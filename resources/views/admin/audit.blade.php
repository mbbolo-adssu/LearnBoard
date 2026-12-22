<x-layouts.app title="Audit log">
    <div class="page-head"><h1>Audit log</h1><a class="btn btn-secondary" href="{{ route('admin.audit.export', request()->query()) }}">Export CSV</a></div>
    <form class="board-bar" method="get">
        <select name="action" aria-label="Action"><option value="">All actions</option>@foreach ($actions as $a)<option @selected(request('action') === $a)>{{ $a }}</option>@endforeach</select>
        <input type="search" name="user" value="{{ request('user') }}" placeholder="User email" aria-label="User email">
        <label class="small" for="a_f">From</label><input id="a_f" type="date" name="from" value="{{ request('from') }}">
        <label class="small" for="a_t">To</label><input id="a_t" type="date" name="to" value="{{ request('to') }}">
        <button class="btn btn-sm btn-secondary">Filter</button>
    </form>
    <div class="card" style="padding:0"><div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Subject</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>@forelse ($logs as $l)
            <tr><td class="small nowrap">{{ $l->created_at->format('M j, Y g:i:s A') }}</td><td class="small">{{ $l->user?->name ?? '–' }}</td><td><code>{{ $l->action }}</code></td>
                <td class="small">{{ $l->subject_type ? class_basename($l->subject_type).' #'.$l->subject_id : '' }}</td>
                <td class="small" style="max-width:320px;word-break:break-word">{{ $l->details ? json_encode($l->details, JSON_UNESCAPED_SLASHES) : '' }}</td><td class="small">{{ $l->ip_address }}</td></tr>
        @empty
            <tr><td colspan="6"><div class="empty"><strong>No entries.</strong></div></td></tr>
        @endforelse</tbody></table></div></div>
    {{ $logs->links() }}
</x-layouts.app>
