<x-layouts.app title="Boards">
    <div class="page-head"><div><h1>Boards</h1><div class="sub">Each course has a planner that builds itself from the course. Team boards are for group projects; other boards are for anything else you want to track.</div></div></div>
    @php($sections = ['course' => ['Course planners', 'The semester week by week: lessons, activities, quizzes and classes, with your to-dos.'], 'team' => ['Team projects', 'Group work boards with members and their tasks.'], 'general' => ['Other boards', 'Personal and school-wide boards.']])
    <div class="grid grid-main">
        <div>
            @if ($boards->isEmpty())
                <div class="card empty"><strong>Nothing planned yet.</strong>Create your first board on the right.</div>
            @endif
            @foreach ($sections as $kind => [$heading, $hint])
                @php($list = $boards->where('kind', $kind))
                @continue($list->isEmpty())
                <section class="boards-section">
                    <h2>{{ $heading }} <span class="count-pill">{{ $list->count() }}</span></h2>
                    <p class="small muted">{{ $hint }}</p>
                    <div class="grid grid-2">
                        @foreach ($list as $b)
                            @php($planner = $kind === 'course' && $b->course)
                            <a class="course-card" href="{{ $planner ? route('courses.board', $b->course) : route('boards.show', $b) }}"><div class="band"></div><div class="body">
                                <div class="code">{{ $b->course?->code ?? 'Board' }}</div><strong>{{ $planner ? $b->course->title : $b->name }}</strong>
                                <div class="small muted">
                                    @if ($planner)
                                        Planner · {{ $b->items_count }} {{ $b->items_count === 1 ? 'to-do' : 'to-dos' }}
                                    @elseif ($kind === 'team')
                                        {{ $b->members_count }} {{ $b->members_count === 1 ? 'member' : 'members' }} · {{ $b->items_count }} tasks{{ $b->assignment ? ' · '.$b->assignment->title : '' }}
                                    @else
                                        {{ $b->items_count }} items · {{ \App\Models\Board::VISIBILITY[$b->visibility] }} · {{ $b->owner->name }}
                                    @endif
                                </div>
                            </div></a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        @unless (auth()->user()->isParent())
            <div>
                <form class="card" method="post" action="{{ route('boards.store') }}">@csrf
                    <h3>New board</h3>
                    <div class="field"><label for="b_name">Name</label><input id="b_name" type="text" name="name" required maxlength="150" placeholder="Capstone project"></div>
                    <div class="field"><label for="b_course">Course (optional; makes it a team board)</label><select id="b_course" name="course_id"><option value="">None</option>@foreach ($courses as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->title }}</option>@endforeach</select></div>
                    <div class="field"><label for="b_vis">Who can see it</label><select id="b_vis" name="visibility">@foreach (\App\Models\Board::VISIBILITY as $k => $v)@if (! (auth()->user()->isStudent() && $k === 'everyone'))<option value="{{ $k }}">{{ $v }}</option>@endif @endforeach</select></div>
                    <div class="field"><label for="b_tpl">Start from</label><select id="b_tpl" name="template_id"><option value="">Blank board</option>@foreach ($templates as $t)<option value="{{ $t->id }}">Template: {{ $t->name }}</option>@endforeach</select></div>
                    <button class="btn">Create board</button>
                </form>
                @if ($templates->isNotEmpty())
                    <div class="card"><h3>Templates</h3>
                        @foreach ($templates as $t)<p class="small"><a href="{{ route('boards.show', $t) }}">{{ $t->name }}</a><br><span class="muted">{{ $t->description }}</span></p>@endforeach</div>
                @endif
            </div>
        @endunless
    </div>
</x-layouts.app>
