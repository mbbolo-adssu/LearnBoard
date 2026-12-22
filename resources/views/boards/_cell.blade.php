@use('App\Support\Ui')
@php($v = $item->value($column))
@php($url = route('items.value', [$board, $item]))
@if (! $canEdit)
    @switch($column->type)
        @case('status') {{ Ui::pill($v ?? '–', $column->colorFor($v)) }} @break
        @case('person') @if ($v && isset($byId[$v]))<span class="row" style="gap:.35rem">{{ Ui::avatar($byId[$v], 'sm') }}{{ $byId[$v]->name }}</span>@else – @endif @break
        @case('date') {{ $v ? \Illuminate\Support\Carbon::parse($v)->format('M j, Y') : '–' }} @break
        @case('rating') <span class="stars" aria-label="{{ (int) $v }} of 5">{{ str_repeat('★', (int) $v) }}<span style="color:#D5D9E3">{{ str_repeat('★', 5 - (int) $v) }}</span></span> @break
        @case('progress') <div class="progress" style="min-width:80px"><span style="width:{{ (int) $v }}%"></span></div><span class="small muted">{{ (int) $v }}%</span> @break
        @case('link') @if ($v)<a href="{{ $v }}" target="_blank" rel="noopener noreferrer">Open ↗</a>@else – @endif @break
        @default {{ $v ?? '–' }}
    @endswitch
@else
    @php($label = $column->title.' for '.$item->title)
    @switch($column->type)
        @case('status')
            <select class="cell-input status-select" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}" style="--dot:{{ $column->colorFor($v) }};--tint:{{ $column->colorFor($v) }}33">
                <option value="">–</option>
                @foreach ($column->labels() as $l)<option value="{{ $l['label'] }}" @selected($v === $l['label'])>{{ $l['label'] }}</option>@endforeach
            </select> @break
        @case('person')
            <select class="cell-input" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}">
                <option value="">–</option>
                @foreach ($people as $p)<option value="{{ $p->id }}" @selected($v == $p->id)>{{ $p->name }}</option>@endforeach
            </select> @break
        @case('date')
            <input class="cell-input" type="date" value="{{ $v }}" @if ($column->isDeadline()) min="{{ $v && $v < today()->toDateString() ? $v : today()->toDateString() }}" @endif data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}"> @break
        @case('number')
            <input class="cell-input" type="number" step="any" value="{{ $v }}" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}" style="max-width:110px"> @break
        @case('rating')
            <select class="cell-input" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}">
                @for ($i = 0; $i <= 5; $i++)<option value="{{ $i }}" @selected((int) $v === $i)>{{ $i ? str_repeat('★', $i) : '–' }}</option>@endfor
            </select> @break
        @case('progress')
            <select class="cell-input" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}">
                @foreach ([0, 10, 25, 50, 75, 90, 100] as $p)<option value="{{ $p }}" @selected((int) $v === $p)>{{ $p }}%</option>@endforeach
            </select> @break
        @case('link')
            <span class="row" style="gap:.2rem;flex-wrap:nowrap"><input class="cell-input" type="url" value="{{ $v }}" placeholder="https://" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}">@if ($v)<a href="{{ $v }}" target="_blank" rel="noopener noreferrer" aria-label="Open link">↗</a>@endif</span> @break
        @default
            <input class="cell-input" type="text" value="{{ $v }}" data-value-url="{{ $url }}" data-column="{{ $column->id }}" aria-label="{{ $label }}">
    @endswitch
@endif
