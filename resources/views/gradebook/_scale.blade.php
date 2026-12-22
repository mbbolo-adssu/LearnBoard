@use('App\Support\Grades')
{{-- The college grading system (Sec. 84 to 86), shown as reference --}}
@if (Grades::numeric())
    <div class="table-wrap"><table class="table table-compact gscale">
        <thead><tr><th>Grade</th><th>Equivalent</th><th>Rating</th><th>Transmutation</th></tr></thead>
        <tbody>
        @php($rows = Grades::TABLE)
        @foreach ($rows as $i => [$grade, $min, $rating, $range])
            @php($max = $i === 0 ? 100 : $rows[$i - 1][1] - 1)
            <tr @class(['gs-pass' => (float) $grade <= 3, 'gs-cond' => (float) $grade === 4.0, 'gs-bad' => (float) $grade === 5.0])>
                <td><strong>{{ $grade }}</strong></td>
                <td>{{ $min === 0 ? 'Below '.$rows[$i - 1][1] : ($min === $max ? $min : $min.' – '.$max) }}</td>
                <td>{{ $rating }}</td><td class="muted">{{ $range }}</td></tr>
        @endforeach
        @foreach (Grades::MARKS as $code => $label)<tr><td><strong>{{ $code }}</strong></td><td class="muted">–</td><td>{{ $label }}</td><td class="muted">–</td></tr>@endforeach
        </tbody></table></div>
    <p class="small muted" style="margin:.6rem 0 0">
        @if (Grades::basePercent() > 0)<strong>{{ rtrim(rtrim(number_format(Grades::basePercent(), 1), '0'), '.') }}% base grade:</strong> scoring {{ rtrim(rtrim(number_format(Grades::rawPassingPercent(), 1), '0'), '.') }}% of the points is a passing {{ rtrim(rtrim(number_format(Grades::passingPercent(), 1), '0'), '.') }}.
        @endif
        The semestral grade is the Midterm grade × 40% + the Final term grade × 60%, then transmuted to the official grade.</p>
@else
    <p class="small">@foreach (Grades::scale() as $l => $min){{ $l }} ≥ {{ $min }}%@if (! $loop->last) · @endif @endforeach</p>
@endif
