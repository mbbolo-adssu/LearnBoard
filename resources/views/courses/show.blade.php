@use('App\Support\Ui')
<x-layouts.app :title="$course->code">
    @include('courses._nav')
    <div class="grid grid-main">
        <div>
            @if ($progress !== null)
                <div class="card"><div class="row between"><strong>Your progress</strong><span class="small muted">{{ $progress }}% complete</span></div>
                    <div class="progress" style="margin-top:.5rem"><span style="width:{{ $progress }}%"></span></div>
                    @if ($progress === 100)<p class="small" style="margin:.6rem 0 0">Course complete. Nice work.</p>@endif</div>
            @endif

            @if ($course->description)
                <div class="card"><h2>About this course</h2>
                    <div class="read-more" data-read-more><div class="read-more-body">{{ Ui::text($course->description) }}</div>
                        <button type="button" class="btn-link small read-more-btn" aria-expanded="false">Read more</button></div></div>
            @endif

            @php($nowWeek = $course->semesterWeek())
            @php($currentModule = ($nowWeek >= 1 && $nowWeek <= \App\Models\Course::SEMESTER_WEEKS) ? $course->modules->filter(fn ($m) => $m->available_from && $m->available_from->lte(now()))->last()?->id : null)
            <div class="card-head modules-head"><h2>Modules <span class="count-pill">{{ $course->modules->count() }}</span></h2>
                @if ($course->modules->count() > 1)<div class="row" style="gap:.3rem"><button type="button" class="btn btn-sm btn-ghost" data-modules="collapse">Collapse all</button><button type="button" class="btn btn-sm btn-ghost" data-modules="expand">Expand all</button></div>@endif</div>
            <div class="modules" data-course="{{ $course->id }}">
            @forelse ($course->modules as $module)
                @php($done = $progress !== null ? $module->lessons->filter(fn ($l) => isset($completed[$l->id]))->count() : null)
                @php($isExam = str_contains(strtolower($module->title), 'examination'))
                <section @class(['module', 'is-current' => $module->id === $currentModule, 'is-exam' => $isExam, 'is-locked' => ! $module->isAvailable()]) data-module="{{ $module->id }}">
                    <div class="module-head">
                        <button type="button" class="module-toggle" aria-expanded="true" aria-controls="mod-{{ $module->id }}">
                            <span class="module-num" aria-hidden="true">{{ $isExam ? '✎' : $loop->iteration }}</span>
                            <span class="module-titles">
                                <span class="module-title">{{ $module->title }}
                                    @if ($module->id === $currentModule)<span class="badge badge-now">This week</span>@endif
                                    @if (! $module->isAvailable())<span class="badge badge-gray">Opens {{ $module->available_from->format('M j') }}</span>@endif</span>
                                @if ($module->summary)<span class="module-sum">{{ $module->summary }}</span>@endif
                            </span>
                            <span class="module-count">@if ($done !== null && $module->lessons->count()){{ $done }}/{{ $module->lessons->count() }} done @else{{ $module->lessons->count() }} {{ \Illuminate\Support\Str::plural('lesson', $module->lessons->count()) }}@endif</span>
                            <span class="module-chev" aria-hidden="true">{{ Ui::icon('chevron') }}</span>
                        </button>
                        @if ($manage)
                            <div class="module-actions">
                                <a class="btn btn-sm btn-secondary" href="{{ route('lessons.create', [$course, 'module' => $module->id]) }}">+ Lesson</a>
                                <details class="dd"><summary class="icon-btn" aria-label="More actions for {{ $module->title }}">{{ Ui::icon('dots') }}</summary>
                                    <div class="dd-panel user-menu" style="width:300px">
                                        @unless ($loop->first)<form method="post" action="{{ route('modules.update', [$course, $module]) }}">@csrf @method('put')<input type="hidden" name="direction" value="up"><button>↑ Move up</button></form>@endunless
                                        @unless ($loop->last)<form method="post" action="{{ route('modules.update', [$course, $module]) }}">@csrf @method('put')<input type="hidden" name="direction" value="down"><button>↓ Move down</button></form>@endunless
                                        <details class="menu-sub"><summary>✎ Edit details</summary>
                                            <form method="post" action="{{ route('modules.update', [$course, $module]) }}" style="padding:.4rem .6rem">@csrf @method('put')
                                                <div class="field"><label for="mt{{ $module->id }}">Title</label><input id="mt{{ $module->id }}" type="text" name="title" value="{{ $module->title }}" required></div>
                                                <div class="field"><label for="ms{{ $module->id }}">Summary</label><textarea id="ms{{ $module->id }}" name="summary" rows="3" style="min-height:0">{{ $module->summary }}</textarea></div>
                                                <div class="field"><label for="mf{{ $module->id }}">Opens on (optional)</label><input id="mf{{ $module->id }}" type="datetime-local" name="available_from" value="{{ $module->available_from?->format('Y-m-d\TH:i') }}"></div>
                                                <button class="btn btn-sm">Save</button></form></details>
                                        <form method="post" action="{{ route('modules.destroy', [$course, $module]) }}" data-confirm="Delete this module and its lessons?">@csrf @method('delete')<button class="danger-item">Delete module</button></form>
                                    </div></details>
                            </div>
                        @endif
                    </div>
                    <div class="module-body" id="mod-{{ $module->id }}">
                    @forelse ($module->lessons as $lesson)
                        <div class="lesson-row">
                            @if ($progress !== null)<span class="tick {{ isset($completed[$lesson->id]) ? 'on' : '' }}" aria-label="{{ isset($completed[$lesson->id]) ? 'Completed' : 'Not completed' }}">{{ isset($completed[$lesson->id]) ? '✓' : '' }}</span>@endif
                            <span class="lesson-type t-{{ $lesson->type }}" aria-hidden="true"></span>
                            @if ($manage || $module->isAvailable())
                                <a class="lesson-link" href="{{ route('lessons.show', [$course, $lesson]) }}">{{ $lesson->title }}</a>
                            @else
                                <span style="flex:1" class="muted">{{ $lesson->title }}</span>
                            @endif
                            @if ($lesson->attachments_count)<span class="clip-count" title="{{ $lesson->attachments_count }} {{ \Illuminate\Support\Str::plural('file', $lesson->attachments_count) }}">📎 {{ $lesson->attachments_count }}</span>@endif
                            <span class="badge badge-gray">{{ \App\Models\Lesson::TYPES[$lesson->type] }}</span>
                        </div>
                    @empty
                        <div class="lesson-row muted small">{{ $isExam ? 'Examination week.' : 'Nothing planned yet.' }} @if ($manage && ! $isExam)<a href="{{ route('lessons.create', [$course, 'module' => $module->id]) }}">Add the first lesson</a>@endif</div>
                    @endforelse
                    </div>
                </section>
            @empty
                <div class="card empty"><strong>Nothing planned yet.</strong>{{ $manage ? 'Add your first module below.' : 'Your instructor has not added content yet.' }}</div>
            @endforelse
            </div>

            @if ($manage)
                <form class="card" method="post" action="{{ route('modules.store', $course) }}">@csrf
                    <h3>Add a module</h3>
                    <div class="form-row"><div><label for="m_title">Title</label><input id="m_title" type="text" name="title" required placeholder="Week 1: Getting started"></div>
                        <div><label for="m_from">Opens on (optional)</label><input id="m_from" type="datetime-local" name="available_from"></div></div>
                    <button class="btn" style="margin-top:.8rem">Add module</button>
                </form>
            @endif
        </div>

        <div>
            @if ($manage)
                <div class="card">
                    <h3>Course tools</h3>
                    <p class="small">Enrollment code: <span class="code-box" style="display:inline-block;padding:.1rem .5rem">{{ $course->enrollment_code }}</span></p>
                    <div class="actions">
                        <a class="btn btn-sm btn-secondary" href="{{ route('courses.edit', $course) }}">Settings</a>
                        <form method="post" action="{{ route('courses.archive', $course) }}" data-confirm="{{ $course->status === 'archived' ? 'Restore this course?' : 'Archive this course? Students keep read access.' }}">@csrf<button class="btn btn-sm btn-secondary">{{ $course->status === 'archived' ? 'Restore' : 'Archive' }}</button></form>
                        @if (auth()->user()->isAdmin())<form method="post" action="{{ route('courses.destroy', $course) }}" data-confirm="Move this course to the trash?">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete</button></form>@endif
                    </div>
                    <details style="margin-top:.8rem"><summary class="small" style="cursor:pointer;font-weight:600">Copy to a new term</summary>
                        <form method="post" action="{{ route('courses.clone', $course) }}" style="margin-top:.6rem">@csrf
                            <select name="term_id" aria-label="Term for the copy">@foreach (\App\Models\Term::orderByDesc('starts_on')->get() as $t)<option value="{{ $t->id }}" @selected($t->is_current)>{{ $t->name }}</option>@endforeach</select>
                            <p class="hint">Copies modules, lessons, assignments, quizzes and boards. Not students or grades.</p>
                            <button class="btn btn-sm">Copy course</button></form></details>
                </div>
            @endif

            <div class="card">
                <h3>Instructor</h3>
                <div class="row">{{ Ui::avatar($course->instructor) }}<div><strong>{{ $course->instructor?->name ?? 'Not assigned' }}</strong><div class="small muted">{{ $course->instructor?->email }}</div></div></div>
            </div>

            <div class="card">
                <div class="card-head"><h3>Online classes</h3></div>
                @forelse ($live as $l)
                    <div style="margin-bottom:.8rem">
                        <strong>{{ $l->title }}</strong> <span class="badge badge-gray">{{ \App\Models\LiveSession::PROVIDERS[$l->provider] }}</span>
                        <div class="small muted">{{ $l->starts_at->format('D, M j · g:i A') }} · {{ $l->duration_minutes }} min</div>
                        <div class="actions" style="margin-top:.3rem">
                            @if ($l->endsAt()->isFuture())<a class="btn btn-sm {{ $l->isJoinable() ? 'btn-coral' : 'btn-secondary' }}" href="{{ route('live.join', [$course, $l]) }}" target="_blank" rel="noopener">Join</a>@endif
                            @if ($l->recording_url)<a class="btn btn-sm btn-secondary" href="{{ $l->recording_url }}" target="_blank" rel="noopener">Recording</a>@endif
                            @if ($manage)
                                <form method="post" action="{{ route('live.destroy', [$course, $l]) }}" data-confirm="Remove this online class?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Remove</button></form>
                            @endif
                        </div>
                        @if ($manage && $l->starts_at->isPast() && ! $l->recording_url)
                            <form method="post" action="{{ route('live.update', [$course, $l]) }}" class="row" style="margin-top:.3rem;gap:.3rem">@csrf @method('put')
                                <input type="url" name="recording_url" placeholder="Recording link (https://…)" aria-label="Recording link" style="flex:1"><button class="btn btn-sm btn-secondary">Save</button></form>
                        @endif
                    </div>
                @empty
                    <p class="small muted">No online classes scheduled.</p>
                @endforelse
                @if ($manage)
                    <details><summary class="small" style="cursor:pointer;font-weight:600">Schedule a online class</summary>
                        <form method="post" action="{{ route('live.store', $course) }}" style="margin-top:.6rem">@csrf
                            <div class="field"><label for="l_title">Title</label><input id="l_title" type="text" name="title" required></div>
                            <div class="field"><label for="l_provider">Platform</label><select id="l_provider" name="provider">@foreach (\App\Models\LiveSession::PROVIDERS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                            <div class="field"><label for="l_url">Meeting link</label><input id="l_url" type="url" name="join_url" required placeholder="https://zoom.us/j/…"><div class="hint">Create the meeting in Zoom, Meet or Teams, then paste its link.</div></div>
                            <div class="form-row"><div class="field"><label for="l_at">Starts</label><input id="l_at" type="datetime-local" name="starts_at" required min="{{ \App\Support\Deadline::min() }}" data-min-now="1"></div>
                                <div class="field"><label for="l_dur">Minutes</label><input id="l_dur" type="number" name="duration_minutes" value="60" min="5" max="600"></div></div>
                            <button class="btn btn-sm">Schedule and notify</button></form></details>
                @endif
            </div>

            <div class="card">
                <div class="card-head"><h3>Announcements</h3><a class="small" href="{{ route('announcements.index', ['course' => $course->id]) }}">All</a></div>
                @forelse ($announcements as $a)
                    <a class="ann ann-link @if (isset($unreadAnnouncements[$a->id])) is-unread @endif @if ($a->priority === 'important') is-important @endif" href="{{ route('announcements.show', $a) }}">
                        <div class="row between" style="flex-wrap:nowrap;align-items:baseline;gap:.5rem"><strong>@if ($a->pinned_at)<span class="ann-pin-ic" title="Pinned">{{ Ui::icon('pin') }}</span>@endif{{ $a->title }}</strong>@if (isset($unreadAnnouncements[$a->id]))<span class="badge">New</span>@elseif ($a->priority === 'important')<span class="badge badge-red">Important</span>@endif</div>
                        <div class="small muted">{{ $a->postedAt()->diffForHumans() }}@if ($a->author) · {{ $a->author->name }}@endif @if ($a->ai_generated){{ Ui::ai() }}@endif</div>
                        <p class="small clamp-2">{{ $a->body }}</p>
                    </a>
                @empty
                    <p class="small muted">No announcements yet.</p>
                @endforelse
            </div>
            @if ($manage)
                <details class="card ann-compose" @if ($errors->has('title') || $errors->has('body')) open @endif>
                    <summary><span class="ann-compose-ic">{{ Ui::icon('megaphone') }}</span><div><strong>Post an announcement</strong><small>Notifies everyone in {{ $course->code }}</small></div></summary>
                    @include('announcements._form', ['a' => null, 'fixedCourse' => $course, 'compact' => true])
                </details>
            @endif

            @if ($canEvaluate)
                <div class="card">
                    <h3>Course feedback</h3>
                    <p class="small muted">Anonymous. Your instructor sees only totals and comments, never who wrote them.</p>
                    <form method="post" action="{{ route('courses.evaluate', $course) }}">@csrf
                        <div class="form-row">
                            <div class="field"><label for="cr">Course (1–5)</label><select id="cr" name="course_rating">@for ($i = 5; $i >= 1; $i--)<option>{{ $i }}</option>@endfor</select></div>
                            <div class="field"><label for="ir">Instructor (1–5)</label><select id="ir" name="instructor_rating">@for ($i = 5; $i >= 1; $i--)<option>{{ $i }}</option>@endfor</select></div>
                        </div>
                        <div class="field"><label for="cc">Comments</label><textarea id="cc" name="comments" rows="3"></textarea></div>
                        <button class="btn btn-sm">Send feedback</button></form>
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
