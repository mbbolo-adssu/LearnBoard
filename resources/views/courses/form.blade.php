<x-layouts.app :title="$course->exists ? 'Edit course' : 'New course'">
    <div class="page-head"><h1>{{ $course->exists ? 'Edit '.$course->code : 'New course' }}</h1></div>
    <div class="grid grid-main">
        <form class="card" method="post" action="{{ $course->exists ? route('courses.update', $course) : route('courses.store') }}">
            @csrf @if ($course->exists) @method('put') @endif
            <div class="form-row">
                <div class="field"><label for="code">Course code</label><input id="code" type="text" name="code" value="{{ old('code', $course->code) }}" required maxlength="30" placeholder="CS101"></div>
                <div class="field" style="grid-column:span 2"><label for="title">Title</label><input id="title" type="text" name="title" value="{{ old('title', $course->title) }}" required maxlength="200"></div>
            </div>
            <div class="field"><label for="description">Description and outline</label><textarea id="description" name="description" rows="6">{{ old('description', $course->description) }}</textarea></div>
            <div class="form-row">
                <div class="field"><label for="program_id">Program</label><select id="program_id" name="program_id"><option value="">None</option>@foreach ($programs as $p)<option value="{{ $p->id }}" @selected(old('program_id', $course->program_id) == $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</select></div>
                <div class="field"><label for="term_id">Term</label><select id="term_id" name="term_id"><option value="">None</option>@foreach ($terms as $t)<option value="{{ $t->id }}" @selected(old('term_id', $course->term_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
                @if (auth()->user()->isAdmin())
                    <div class="field"><label for="instructor_id">Instructor</label><select id="instructor_id" name="instructor_id"><option value="">Not assigned</option>@foreach ($instructors as $i)<option value="{{ $i->id }}" @selected(old('instructor_id', $course->instructor_id) == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
                @endif
            </div>
            <div class="field"><label class="check"><input type="checkbox" name="self_enroll" value="1" @checked(old('self_enroll', $course->setting('self_enroll', true)))> Students can join with the enrollment code</label></div>
            <div class="field"><label class="check"><input type="checkbox" name="ai_enabled" value="1" @checked(old('ai_enabled', $course->setting('ai_enabled', true)))> Allow AI features in this course (tutor, quiz drafting)</label>
                <div class="hint">AI also has to be switched on by the administrator.</div></div>
            @if ($course->exists)
                <div class="field"><label class="check"><input type="checkbox" name="new_code" value="1"> Make a new enrollment code (current: <code>{{ $course->enrollment_code }}</code>)</label></div>
            @endif
            <div class="row"><button class="btn">{{ $course->exists ? 'Save course' : 'Create course' }}</button>
                <a class="btn btn-ghost" href="{{ $course->exists ? route('courses.show', $course) : route('courses.index') }}">Cancel</a></div>
        </form>
        <div>
            @unless ($course->exists)
                <div class="card"><h3>What you get</h3><p class="muted small">Every new course comes with a planning board (Week 1–3, status, owner and due date columns) and an enrollment code to share with students.</p></div>
            @endunless
        </div>
    </div>
</x-layouts.app>
