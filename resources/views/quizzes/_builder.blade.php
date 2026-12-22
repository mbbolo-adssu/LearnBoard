{{-- Question builder: pick the type, type the choices and click the correct one. Used to add and to edit a question. --}}
@php($q = $question ?? null)
@php($uid = $q ? 'e'.$q->id : 'new')
@php($type = old('type', $q?->type ?? 'multiple_choice'))
@php($choices = $q && $q->type === 'multiple_choice' ? $q->options : (old('choices') ?: ['', '', '', '']))
@php($correct = $q && $q->type === 'multiple_choice' ? array_search($q->answer, $q->options, true) : (int) old('correct', 0))
<form class="qb" method="post" action="{{ $q ? route('quizzes.questions.update', [$course, $quiz, $q]) : route('quizzes.questions.store', [$course, $quiz]) }}" data-builder>
    @csrf @if ($q) @method('put') @endif
    <div class="qb-types" role="radiogroup" aria-label="Question type">
        @foreach (['multiple_choice' => ['◉', 'Multiple choice'], 'true_false' => ['⇄', 'True / false'], 'short_answer' => ['✎', 'Short answer']] as $k => [$ico, $label])
            <label class="qb-type"><input type="radio" name="type" value="{{ $k }}" @checked($type === $k)><span><i aria-hidden="true">{{ $ico }}</i>{{ $label }}</span></label>
        @endforeach
    </div>
    <div class="field"><label for="qp-{{ $uid }}">Question</label><textarea id="qp-{{ $uid }}" name="prompt" rows="3" required placeholder="What does CPU stand for?">{{ $q ? $q->prompt : old('prompt') }}</textarea></div>

    <div class="qb-part" data-for="multiple_choice">
        <div class="qb-label">Choices <span class="muted small">· click the circle of the correct answer</span></div>
        <div class="qb-choices" data-choices>
            @foreach ($choices as $j => $c)
                <div class="qb-choice c{{ $j % 6 }}"><label class="qb-correct" title="Mark as correct"><input type="radio" name="correct" value="{{ $j }}" @checked($correct === $j)><span class="sr-only">Correct answer</span></label>
                    <span class="qb-letter" aria-hidden="true">{{ chr(65 + $j) }}</span>
                    <input type="text" name="choices[]" value="{{ $c }}" placeholder="Choice {{ chr(65 + $j) }}" aria-label="Choice {{ chr(65 + $j) }}" maxlength="500">
                    <button type="button" class="qb-x" data-remove-choice aria-label="Remove choice">×</button></div>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm btn-ghost" data-add-choice>+ Add choice</button>
    </div>
    <div class="qb-part" data-for="true_false">
        <div class="qb-label">Correct answer</div>
        <div class="qb-tf">
            @foreach (['True' => '✓', 'False' => '✕'] as $v => $ico)
                <label class="qb-tf-opt {{ strtolower($v) }}"><input type="radio" name="answer" value="{{ $v }}" @checked(($q?->type === 'true_false' ? $q->answer : old('answer', 'True')) === $v) @disabled($type !== 'true_false')><span><i aria-hidden="true">{{ $ico }}</i>{{ $v }}</span></label>
            @endforeach
        </div>
    </div>
    <div class="qb-part" data-for="short_answer">
        <div class="field"><label for="qa-{{ $uid }}">Accepted answers</label><input id="qa-{{ $uid }}" type="text" name="answer" value="{{ $q?->type === 'short_answer' ? str_replace('|', ' | ', $q->answer) : '' }}" placeholder="CPU | Central Processing Unit" @disabled($type !== 'short_answer')>
            <div class="hint">Separate answers that count as correct with |. Capital letters and extra spaces are ignored.</div></div>
    </div>
    <div class="qb-foot">
        <div class="field qb-points"><label for="qpts-{{ $uid }}">Points</label><input id="qpts-{{ $uid }}" type="number" name="points" value="{{ $q?->points ?? old('points', 1) }}" min="1" max="100"></div>
        <button class="btn">{{ $q ? 'Save question' : 'Add question' }}</button>
    </div>
</form>
