<x-layouts.app title="Notifications">
    <div class="page-head"><h1>Notifications</h1>
        <form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-secondary">Mark all read</button></form></div>
    <div class="card">
        @forelse ($notifications as $n)
            @if ($loop->first)<ul class="list">@endif
            <li><div><a href="{{ route('notifications.open', $n->id) }}" style="{{ $n->read_at ? '' : 'font-weight:700' }}">{{ $n->data['title'] ?? '' }}</a>
                <div class="small muted">{{ $n->data['body'] ?? '' }}</div></div><span class="small muted nowrap">{{ $n->created_at->diffForHumans() }}</span></li>
            @if ($loop->last)</ul>@endif
        @empty
            <div class="empty"><strong>You're all caught up.</strong>New alerts about due dates, grades and messages show up here.</div>
        @endforelse
        {{ $notifications->links() }}
    </div>
</x-layouts.app>
