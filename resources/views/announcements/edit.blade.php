<x-layouts.app title="Edit announcement">
    <nav class="crumbs small" aria-label="Breadcrumb"><a href="{{ route('announcements.show', $a) }}">← Back to the announcement</a></nav>
    <div class="ann-edit card">
        <h1>Edit announcement</h1>
        @unless ($a->isScheduled() || $a->notified_at === null)
            <p class="small muted">People were already notified. Changes show up right away, marked “edited”; nobody is notified again.</p>
        @endunless
        @include('announcements._form', ['a' => $a, 'audiences' => $audiences])
    </div>
</x-layouts.app>
