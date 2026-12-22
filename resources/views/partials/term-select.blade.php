{{-- Grading period of an assignment or quiz. $value is the stored term (null = by due date). --}}
<div class="field"><label for="{{ $id ?? 'term' }}">Term</label>
    <select id="{{ $id ?? 'term' }}" name="term">
        <option value="">By due date</option>
        @foreach (\App\Models\Course::TERMS as $k => $label)<option value="{{ $k }}" @selected(($value ?? null) === $k)>{{ $label }}</option>@endforeach
    </select>
    @unless ($course->usesTerms())<div class="hint">Used when the gradebook is set to midterm and final term.</div>@endunless
</div>
