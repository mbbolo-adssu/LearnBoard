@use('App\Support\Ui')
{{--
    Write or edit an announcement.
    $fixedCourse: post to this course only (course page). $audiences: value => [label, people notified] (Announcements page).
    $a: the announcement being edited. $compact: start folded (course page).
--}}
@php
    $a = $a ?? null;
    $editing = $a !== null;
    $fixedCourse = $fixedCourse ?? ($editing ? $a->course : null);
    $audiences = $audiences ?? [];
    if ($fixedCourse && ! $editing) {
        $audiences = [$fixedCourse->id => [$fixedCourse->code.' · '.$fixedCourse->title, $fixedCourse->students()->where('users.status', 'active')->count()]];
    }
    $selected = old('course_id', $editing ? $a->course_id : ($fixedCourse?->id ?? array_key_first($audiences)));
    $scheduled = old('when', $editing && $a->isScheduled() ? 'later' : 'now') === 'later';
    $canReschedule = ! $editing || $a->isScheduled() || $a->notified_at === null;
    $uid = $editing ? 'e'.$a->id : ($fixedCourse ? 'c'.$fixedCourse->id : 'n');
    $ai = app(\App\Services\Ai\AiService::class)->allowedFor(auth()->user(), $fixedCourse);
@endphp
<form method="post" action="{{ $editing ? route('announcements.update', $a) : route('announcements.store') }}" enctype="multipart/form-data" class="ann-form" data-ann-form>
    @csrf
    @if ($editing) @method('put') @endif
    <input type="hidden" name="ai_generated" value="{{ old('ai_generated', $editing && $a->ai_generated ? 1 : 0) }}" data-ai-flag>

    @unless ($editing)
        @if ($fixedCourse)
            <input type="hidden" name="course_id" value="{{ $fixedCourse->id }}">
        @else
            <div class="field">
                <label for="a_course_{{ $uid }}">Who sees it</label>
                <select id="a_course_{{ $uid }}" name="course_id" data-ann-audience>
                    @foreach ($audiences as $value => [$label, $count])
                        <option value="{{ $value }}" data-count="{{ $count }}" @selected((string) $selected === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    @else
        <p class="ann-audience-fixed">{{ Ui::icon('users') }} {{ $a->course ? $a->course->code.' · '.$a->course->title : 'Everyone (school-wide)' }}</p>
    @endunless

    <div class="field">
        <div class="label-row"><label for="a_title_{{ $uid }}">Title</label><span class="char-count" data-count-for="a_title_{{ $uid }}" data-max="200"></span></div>
        <input id="a_title_{{ $uid }}" type="text" name="title" required maxlength="200" value="{{ old('title', $a?->title) }}" placeholder="e.g. No class on Friday, Nov 27" data-ann-title>
        @error('title')<div class="error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <div class="label-row"><label for="a_body_{{ $uid }}">Message</label>
            @if ($ai && ! $editing)<button type="button" class="btn btn-ghost btn-sm" data-ai-draft="#a_body_{{ $uid }}" data-url="{{ route('ai.draft') }}">✦ Draft with AI</button>@endif</div>
        <textarea id="a_body_{{ $uid }}" name="body" required rows="{{ ($compact ?? false) ? 4 : 6 }}" maxlength="20000" placeholder="What do students need to know? Add the date, time and place, and what they should do." data-ann-body>{{ old('body', $a?->body) }}</textarea>
        <div class="hint">Line breaks are kept and links become clickable.</div>
        @error('body')<div class="error">{{ $message }}</div>@enderror
    </div>

    <fieldset class="field ann-prio">
        <legend>How important?</legend>
        <div class="seg seg-radio">
            @foreach (\App\Models\Announcement::PRIORITIES as $p => $label)
                <label><input type="radio" name="priority" value="{{ $p }}" @checked(old('priority', $a?->priority ?? 'normal') === $p)><span>@if ($p === 'important'){{ Ui::icon('alert') }}@endif {{ $label }}</span></label>
            @endforeach
        </div>
        <div class="hint">Important ones stand out in red and in the notification.</div>
    </fieldset>

    <label class="check ann-pin"><input type="checkbox" name="pinned" value="1" @checked(old('pinned', $a?->pinned_at !== null))> {{ Ui::icon('pin') }} Pin to the top</label>

    @if ($canReschedule)
        <fieldset class="field ann-when">
            <legend>When</legend>
            <div class="seg seg-radio">
                <label><input type="radio" name="when" value="now" @checked(! $scheduled) data-ann-when> <span>Post now</span></label>
                <label><input type="radio" name="when" value="later" @checked($scheduled) data-ann-when> <span>{{ Ui::icon('clock') }} Schedule</span></label>
            </div>
            <div class="ann-later" data-ann-later @unless ($scheduled) hidden @endunless>
                <label for="a_at_{{ $uid }}" class="sr-only">Post on</label>
                <input id="a_at_{{ $uid }}" type="datetime-local" name="publish_at" value="{{ old('publish_at', $editing && $a->isScheduled() ? $a->publish_at->format('Y-m-d\TH:i') : '') }}" min="{{ \App\Support\Deadline::min() }}" data-min-now="1">
                <div class="hint">People are notified at that time. Until then only you and the course's instructors can see it.</div>
            </div>
            @error('publish_at')<div class="error">{{ $message }}</div>@enderror
        </fieldset>
    @endif

    @include('partials.attachments-field', ['model' => $a ?? new \App\Models\Announcement, 'library' => $fixedCourse ? \App\Support\Attachments::library($fixedCourse) : collect()])

    <details class="ann-preview-box" data-ann-preview-box>
        <summary>{{ Ui::icon('eye') }} Preview</summary>
        <article class="ann-card ann-preview" data-ann-preview>
            <div class="ann-flags" data-pv-flags></div>
            <h3 class="ann-title" data-pv-title>Your title</h3>
            <div class="ann-body" data-pv-body>Your message…</div>
        </article>
    </details>

    <div class="ann-submit">
        <button class="btn" data-ann-submit data-label-now="{{ $editing ? 'Save changes' : 'Post and notify' }}" data-label-later="{{ $editing ? 'Save schedule' : 'Schedule' }}">{{ $editing ? 'Save changes' : ($scheduled ? 'Schedule' : 'Post and notify') }}</button>
        @unless ($editing)<span class="small muted" data-ann-reach>@if ($audiences)Notifies {{ $audiences[$selected][1] ?? 0 }} {{ \Illuminate\Support\Str::plural('person', $audiences[$selected][1] ?? 0) }}@endif</span>@endunless
        @if ($editing)<a class="btn btn-ghost" href="{{ route('announcements.show', $a) }}">Cancel</a>@endif
    </div>
</form>
