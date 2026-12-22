@use('App\Support\Ui')
<x-layouts.app title="AI usage">
    <div class="page-head"><div><h1>AI usage and audit</h1><div class="sub">Since {{ $since->format('M j, Y') }}</div></div>
        <form method="get" class="row"><label for="from" class="sr-only">Since</label><input id="from" type="date" name="from" value="{{ $since->toDateString() }}"><button class="btn btn-sm btn-secondary">Show</button></form></div>
    <div class="grid grid-4" style="margin-bottom:1.2rem">
        <div class="card stat plan"><div class="n">{{ number_format($totals->requests ?? 0) }}</div><div class="l">Requests</div></div>
        <div class="card stat track"><div class="n">{{ number_format(($totals->input_tokens ?? 0) / 1000, 1) }}k</div><div class="l">Input tokens</div></div>
        <div class="card stat learn"><div class="n">{{ number_format(($totals->output_tokens ?? 0) / 1000, 1) }}k</div><div class="l">Output tokens</div></div>
        <div class="card stat ink"><div class="n">${{ number_format($totals->cost ?? 0, 2) }}</div><div class="l">Estimated spend</div></div>
    </div>
    <div class="grid grid-3">
        <div class="card"><h3>By feature</h3>@forelse ($byFeature as $r)<p class="row between"><span>{{ \App\Services\Ai\AiService::FEATURES[$r->feature] ?? $r->feature }}</span><span>{{ $r->n }} · ${{ number_format($r->cost, 2) }}</span></p>@empty<p class="muted small">No use yet.</p>@endforelse</div>
        <div class="card"><h3>By user</h3>@forelse ($byUser as $r)<p class="row between"><span>{{ $r->user?->name ?? 'Deleted' }}</span><span>{{ $r->n }} · ${{ number_format($r->cost, 2) }}</span></p>@empty<p class="muted small">No use yet.</p>@endforelse</div>
        <div class="card"><h3>By course</h3>@forelse ($byCourse as $r)<p class="row between"><span>{{ $r->course?->code ?? '–' }}</span><span>{{ $r->n }} · ${{ number_format($r->cost, 2) }}</span></p>@empty<p class="muted small">No use yet.</p>@endforelse</div>
    </div>
    <div class="card"><h2>AI audit log</h2>
        <p class="small muted">Every prompt (after personal data is masked) and every output, with who triggered it.</p>
        <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>User</th><th>Feature</th><th>Prompt</th><th>Output</th><th>Status</th></tr></thead><tbody>
        @forelse ($log as $r)
            <tr><td class="small nowrap">{{ $r->created_at->format('M j g:i A') }}</td><td class="small">{{ $r->user?->name }}<div class="muted">{{ $r->course?->code }}</div></td><td class="small">{{ $r->feature }}</td>
                <td class="small" style="max-width:280px">{{ \Illuminate\Support\Str::limit($r->prompt, 160) }}</td><td class="small" style="max-width:280px">{{ \Illuminate\Support\Str::limit($r->response, 160) }}</td>
                <td>{{ Ui::pill(ucfirst($r->status), $r->status === 'ok' ? '#22A06B' : ($r->status === 'failed' ? '#E5484D' : '#9AA3B2')) }}</td></tr>
        @empty
            <tr><td colspan="6" class="muted">No AI requests yet.</td></tr>
        @endforelse
        </tbody></table></div>
        {{ $log->links() }}
    </div>
</x-layouts.app>
