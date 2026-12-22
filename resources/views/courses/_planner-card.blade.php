@use('App\Support\Ui')
{{-- One card on the course planner. $c comes from App\Support\CoursePlanner. --}}
@php($icons = ['lesson' => 'book', 'activity' => 'pencil', 'quiz' => 'question', 'exam' => 'flag', 'class' => 'video', 'todo' => 'check'])
@php($labels = ['lesson' => 'Lesson', 'activity' => 'Activity', 'quiz' => 'Quiz', 'exam' => 'Exam', 'class' => 'Online class', 'todo' => 'To-do'])
<article class="pl-card t-{{ $c['type'] }} tone-{{ $c['tone'] }} @if ($c['done']) is-done @endif" data-type="{{ $c['type'] }}" data-attn="{{ $c['attention'] ? 1 : 0 }}">
    @if ($c['type'] === 'todo' && isset($c['item']))
        <form method="post" action="{{ route('planner.todos.toggle', [$course, $c['item']]) }}" class="pl-tick-form" data-pl-tick>@csrf @method('patch')
            <button class="pl-tick" role="checkbox" aria-checked="{{ $c['done'] ? 'true' : 'false' }}" aria-label="Mark “{{ $c['title'] }}” {{ $c['done'] ? 'not done' : 'done' }}">{{ Ui::icon('check') }}</button>
        </form>
    @else
        <span class="pl-ico" aria-hidden="true">{{ Ui::icon($icons[$c['type']]) }}</span>
    @endif
    <div class="pl-body">
        <div class="pl-kind">{{ $labels[$c['type']] }}@if ($c['when'] && $c['type'] !== 'class' && $c['type'] !== 'lesson') · {{ $c['when']->format('D, M j') }}@endif</div>
        @if ($c['url'])
            <a class="pl-title" href="{{ $c['url'] }}" @if ($c['external']) target="_blank" rel="noopener" @endif>{{ $c['title'] }}</a>
        @else
            <span class="pl-title">{{ $c['title'] }}</span>
        @endif
        @if ($c['meta'])<div class="pl-meta">{{ $c['meta'] }}</div>@endif
        @if ($c['progress'] !== null)<div class="pl-prog" aria-hidden="true"><i style="width:{{ $c['progress'] }}%"></i></div>@endif
    </div>
    @if ($c['state'])<span class="pl-state" @if (! empty($c['color']) && $c['type'] === 'todo') style="--sc:{{ $c['color'] }}" @endif>{{ $c['state'] }}</span>@endif
    @if ($c['type'] === 'todo' && isset($c['item']))
        <form method="post" action="{{ route('planner.todos.destroy', [$course, $c['item']]) }}" data-confirm="Delete this to-do?">@csrf @method('delete')
            <button class="icon-btn pl-del" aria-label="Delete “{{ $c['title'] }}”">{{ Ui::icon('close') }}</button>
        </form>
    @endif
</article>
