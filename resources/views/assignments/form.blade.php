<x-layouts.app :title="$assignment->exists ? 'Edit assignment' : 'New assignment'">
    @include('courses._nav')
    <form class="card" method="post" enctype="multipart/form-data" action="{{ $assignment->exists ? route('assignments.update', [$course, $assignment]) : route('assignments.store', $course) }}" style="max-width:860px">
        @csrf @if ($assignment->exists) @method('put') @endif
        <h2>{{ $assignment->exists ? 'Edit assignment' : 'New assignment' }}</h2>
        <div class="field"><label for="title">Title</label><input id="title" type="text" name="title" value="{{ old('title', $assignment->title) }}" required></div>
        <div class="field"><label for="instructions">Instructions</label><textarea id="instructions" name="instructions" rows="8">{{ old('instructions', $assignment->instructions) }}</textarea></div>
        <div class="form-row">
            <div class="field"><label for="category">Type</label><select id="category" name="category">@foreach (\App\Models\Assignment::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $assignment->category) === $k)>{{ $v }}</option>@endforeach</select><div class="hint">Decides which grade weight applies.</div></div>
            @include('partials.term-select', ['value' => old('term', $assignment->term)])
            <div class="field"><label for="due_at">Due</label><input id="due_at" type="datetime-local" name="due_at" min="{{ \App\Support\Deadline::min($assignment->due_at) }}" data-min-now="{{ $assignment->due_at?->isPast() ? 0 : 1 }}" value="{{ old('due_at', $assignment->due_at?->format('Y-m-d\TH:i')) }}"></div>
            <div class="field"><label for="points">Points</label><input id="points" type="number" name="points" min="1" max="1000" value="{{ old('points', $assignment->points) }}" required></div>
        </div>
        <div class="form-row">
            <div class="field"><label class="check"><input type="checkbox" name="allow_late" value="1" @checked(old('allow_late', $assignment->allow_late))> Accept late work</label></div>
            <div class="field"><label for="late_penalty_percent">Late penalty (% shown to graders)</label><input id="late_penalty_percent" type="number" name="late_penalty_percent" min="0" max="100" value="{{ old('late_penalty_percent', $assignment->late_penalty_percent) }}"></div>
        </div>
        @include('partials.attachments-field', ['model' => $assignment, 'library' => $library ?? collect()])
        <div class="field"><label class="check"><input type="checkbox" name="published" value="1" @checked(old('published', $assignment->published))> Published (students can see it and are notified)</label></div>
        <div class="row"><button class="btn">Save assignment</button>
            @if ($assignment->exists)<a class="btn btn-ghost" href="{{ route('assignments.show', [$course, $assignment]) }}">Cancel</a>@endif</div>
    </form>
</x-layouts.app>
