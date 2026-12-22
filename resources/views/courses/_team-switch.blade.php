@use('App\Support\Ui')
{{-- Team boards in the course's board switcher: chips for a few, a menu for many (your own team first). Needs $teams; optional $currentId. --}}
@php($mine = $teams->filter(fn ($b) => $b->members->contains('id', auth()->id())))
@php($rest = $teams->reject(fn ($b) => $mine->contains('id', $b->id)))
@foreach ($mine as $tb)
    <a href="{{ route('boards.show', $tb) }}" @if (($currentId ?? null) === $tb->id) aria-current="page" @endif>{{ Ui::icon('users') }} {{ $tb->name }} <span class="badge badge-teal">Your team</span></a>
@endforeach
@if ($rest->count() <= 3)
    @foreach ($rest as $tb)
        <a href="{{ route('boards.show', $tb) }}" @if (($currentId ?? null) === $tb->id) aria-current="page" @endif>{{ Ui::icon('users') }} {{ $tb->name }}</a>
    @endforeach
@else
    @php($cur = $rest->firstWhere('id', $currentId ?? 0))
    <details class="dd board-switch-more">
        <summary @if ($cur) aria-current="page" @endif>{{ Ui::icon('users') }} {{ $cur ? $cur->name : ($mine->isNotEmpty() ? 'Other teams' : 'Team boards') }} <span class="count-pill">{{ $rest->count() }}</span> ▾</summary>
        <div class="dd-panel user-menu" style="width:320px">
            @foreach ($rest as $tb)
                <a href="{{ route('boards.show', $tb) }}">{{ $tb->name }}<br><span class="small muted">{{ $tb->members->pluck('name')->map(fn ($n) => explode(' ', $n)[0])->implode(', ') ?: 'No members yet' }}</span></a>
            @endforeach
        </div>
    </details>
@endif
