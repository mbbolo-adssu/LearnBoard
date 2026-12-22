@use('App\Support\Ui')
<x-layouts.app :title="'Assignments · '.$course->code">
    @include('courses._nav')
    <div class="card">
        <div class="card-head"><h2>Assignments</h2>@if ($manage)<a class="btn btn-sm" href="{{ route('assignments.create', $course) }}">New assignment</a>@endif</div>
        @if ($assignments->isEmpty())
            <div class="empty"><strong>Nothing planned yet.</strong>{{ $manage ? 'Create the first assignment.' : 'No assignments yet.' }}</div>
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Title</th><th>Type</th><th>Due</th><th class="num">Points</th><th>{{ $manage ? 'Submitted / graded' : 'Status' }}</th>@unless ($manage)<th class="num">Score</th>@endunless</tr></thead>
                <tbody>
                @foreach ($assignments as $a)
                    <tr><td><a href="{{ route('assignments.show', [$course, $a]) }}"><strong>{{ $a->title }}</strong></a> @unless ($a->published)<span class="badge badge-gray">Draft</span>@endunless</td>
                        <td>{{ \App\Models\Assignment::CATEGORIES[$a->category] }}</td>
                        <td>@if ($manage){{ $a->due_at?->format('M j, g:i A') ?? '–' }}@else{{ Ui::due($a->due_at, (bool) $mine->get($a->id)?->submitted_at) }}@endif</td>
                        <td class="num">{{ $a->points }}</td>
                        <td>@if ($manage){{ $a->submitted_count }} / {{ $a->graded_count }}@else
                            @php($s = $mine->get($a->id))
                            @if ($s?->graded_at){{ Ui::status('done') }}@elseif ($s?->submitted_at){{ Ui::status($s->is_late ? 'late' : 'review') }}@elseif ($a->isPastDue()){{ Ui::status('late') }}@else{{ Ui::status('not_started') }}@endif
                        @endif</td>@unless ($manage)<td class="num">@if ($s?->graded_at)<strong>{{ Ui::score($s->score) }}</strong><span class="muted">/{{ $a->points }}</span>@else<span class="muted">–</span>@endif</td>@endunless</tr>
                @endforeach
                </tbody></table></div>
        @endif
    </div>
</x-layouts.app>
