<x-layouts.app :title="$lesson->exists ? 'Edit lesson' : 'New lesson'">
    @include('courses._nav')
    <form class="card" method="post" enctype="multipart/form-data" action="{{ $lesson->exists ? route('lessons.update', [$course, $lesson]) : route('lessons.store', $course) }}" style="max-width:860px">
        @csrf @if ($lesson->exists) @method('put') @endif
        <h2>{{ $lesson->exists ? 'Edit lesson' : 'New lesson' }}</h2>
        <div class="form-row">
            <div class="field"><label for="module_id">Module</label><select id="module_id" name="module_id" required>@foreach ($course->modules as $m)<option value="{{ $m->id }}" @selected(old('module_id', $lesson->module_id) == $m->id)>{{ $m->title }}</option>@endforeach</select></div>
            <div class="field"><label for="type">Type</label><select id="type" name="type">@foreach (\App\Models\Lesson::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $lesson->type) === $k)>{{ $v }}</option>@endforeach</select></div>
        </div>
        <div class="field"><label for="title">Title</label><input id="title" type="text" name="title" value="{{ old('title', $lesson->title) }}" required></div>
        <div class="field"><label for="body">Lesson text</label><textarea id="body" name="body" rows="14">{{ old('body', $lesson->body) }}</textarea>
            <div class="hint">Plain text. Line breaks and links are kept. This text also feeds the AI tutor and quiz drafting.</div></div>
        <div class="field"><label for="url">Video or link URL <span class="muted small" style="font-weight:500" data-video-required>· required for a video</span></label><input id="url" type="url" name="url" value="{{ old('url', $lesson->url) }}" placeholder="https://www.youtube.com/watch?v=…">
            <div class="hint">Videos are added as links, not uploaded. YouTube, Vimeo and Google Drive videos play inside the lesson (for Drive, set sharing to “Anyone with the link”). Other links open in a new tab, or show inline for the Embed type.</div></div>
        @include('partials.attachments-field', ['model' => $lesson, 'library' => $library])
        <div class="row"><button class="btn">Save lesson</button>
            <a class="btn btn-ghost" href="{{ $lesson->exists ? route('lessons.show', [$course, $lesson]) : route('courses.show', $course) }}">Cancel</a></div>
    </form>
</x-layouts.app>
