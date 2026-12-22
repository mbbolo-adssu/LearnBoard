<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Support\Attachments;
use App\Support\Deadline;
use App\Support\Grades;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** #44 quizzes, #45 timed attempts and limits, #46 auto-grading; one-question-at-a-time player with autosave and analytics. */
class QuizController extends Controller
{
    private const GRACE_SECONDS = 90;

    public function index(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $user = $request->user();
        $manage = $user->can('manage-course', $course);
        $quizzes = $course->quizzes()->when(! $manage, fn ($q) => $q->where('published', true))
            ->withCount('questions')->withSum('questions', 'points')->orderByRaw('due_at is null, due_at')->get();
        $submitted = QuizAttempt::whereIn('quiz_id', $quizzes->pluck('id'))->whereNotNull('submitted_at')->get(['id', 'quiz_id', 'user_id', 'score', 'max_score']);
        $best = $submitted->where('user_id', $user->id)->groupBy('quiz_id')->map(fn ($g) => $g->sortByDesc('score')->first());
        $used = $manage ? collect() : QuizAttempt::where('user_id', $user->id)->whereIn('quiz_id', $quizzes->pluck('id'))->get()->countBy('quiz_id');
        // For teachers: how many students took each quiz and their average (best attempt each)
        $stats = $manage ? $submitted->groupBy('quiz_id')->map(function ($g) {
            $bests = $g->groupBy('user_id')->map(fn ($a) => $a->sortByDesc('score')->first());

            return ['students' => $bests->count(), 'avg' => round($bests->avg(fn ($a) => $a->max_score ? $a->score / $a->max_score * 100 : 0), 1)];
        }) : collect();
        $enrolled = $manage ? $course->students()->count() : 0;

        return view('quizzes.index', compact('course', 'quizzes', 'manage', 'best', 'used', 'stats', 'enrolled'));
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $quiz = $course->quizzes()->create($this->validated($request) + ['published' => false]);
        Attachments::sync($quiz, $request, $course, 'quizzes/'.$course->id);

        return redirect()->route('quizzes.show', [$course, $quiz])->with('status', 'Quiz created. Add questions, then publish it.');
    }

    public function show(Request $request, Course $course, Quiz $quiz)
    {
        $this->authorize('view-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        $user = $request->user();
        $manage = $user->can('manage-course', $course);
        abort_if(! $manage && ! $quiz->published, 404);
        $quiz->load('questions', 'attachments');

        $data = compact('course', 'quiz', 'manage');
        if ($manage) {
            $data['attempts'] = $quiz->attempts()->whereNotNull('submitted_at')->with('user:id,name,email')->latest('submitted_at')->get();
            $data['analytics'] = $this->analytics($course, $quiz, $data['attempts']);
            $data['lessons'] = $course->lessons()->orderBy('title')->get(['id', 'title']);
            $data['aiReady'] = app(\App\Services\Ai\AiService::class)->allowedFor($user, $course);
            $data['library'] = Attachments::library($course);
        } else {
            $data['myAttempts'] = $quiz->attempts()->where('user_id', $user->id)->latest()->get();
        }

        return view('quizzes.show', $data);
    }

    public function update(Request $request, Course $course, Quiz $quiz)
    {
        $this->authorize('manage-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        if ($request->has('publish')) {
            if ($request->boolean('publish') && $quiz->questions()->count() === 0) {
                return back()->withErrors(['title' => 'Add at least one question before publishing.']);
            }
            $quiz->update(['published' => $request->boolean('publish')]);
            if ($quiz->published) {
                Notify::send($course->students()->get(), 'New quiz: '.$quiz->title, $course->code, route('quizzes.show', [$course, $quiz]), 'due');
            }

            return back()->with('status', $quiz->published ? 'Quiz published.' : 'Quiz hidden from students.');
        }
        $quiz->update($this->validated($request, $quiz->due_at));
        Attachments::sync($quiz, $request, $course, 'quizzes/'.$course->id);

        return redirect()->to(route('quizzes.show', [$course, $quiz]).'#settings')->with('status', 'Quiz settings saved.');
    }

    public function destroy(Course $course, Quiz $quiz)
    {
        $this->authorize('manage-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        $quiz->delete();

        return redirect()->route('quizzes.index', $course)->with('status', 'Quiz moved to the trash.');
    }

    public function storeQuestion(Request $request, Course $course, Quiz $quiz)
    {
        $this->authorize('manage-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        $quiz->questions()->create($this->questionData($request) + ['position' => (int) $quiz->questions()->max('position') + 1]);

        return redirect()->to(route('quizzes.show', [$course, $quiz]).'#questions')->with('status', 'Question added.');
    }

    public function updateQuestion(Request $request, Course $course, Quiz $quiz, QuizQuestion $question)
    {
        $this->authorize('manage-course', $course);
        abort_unless($question->quiz_id === $quiz->id && $quiz->course_id === $course->id, 404);
        if ($request->has('direction')) {
            $list = $quiz->questions()->get()->values();
            $i = $list->search(fn ($q) => $q->id === $question->id);
            $j = $request->input('direction') === 'up' ? $i - 1 : $i + 1;
            if (isset($list[$j])) {
                [$a, $b] = [$list[$i]->position, $list[$j]->position];
                $list[$i]->update(['position' => $b === $a ? $a + ($j > $i ? 1 : -1) : $b]);
                $list[$j]->update(['position' => $a]);
            }

            return redirect()->to(route('quizzes.show', [$course, $quiz]).'#q'.$question->id);
        }
        $question->update($this->questionData($request) + ['ai_generated' => false]);

        return redirect()->to(route('quizzes.show', [$course, $quiz]).'#q'.$question->id)->with('status', 'Question saved.');
    }

    public function destroyQuestion(Course $course, Quiz $quiz, QuizQuestion $question)
    {
        $this->authorize('manage-course', $course);
        abort_unless($question->quiz_id === $quiz->id && $quiz->course_id === $course->id, 404);
        $question->delete();

        return redirect()->to(route('quizzes.show', [$course, $quiz]).'#questions')->with('status', 'Question removed.');
    }

    /** Teachers try the quiz exactly as students see it; nothing is saved. */
    public function preview(Request $request, Course $course, Quiz $quiz)
    {
        $this->authorize('manage-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        $questions = $quiz->questions()->get();
        $attempt = new QuizAttempt(['question_order' => $questions->pluck('id')->all(), 'started_at' => now(), 'answers' => []]);
        $attempt->setRelation('quiz', $quiz);

        return view('quizzes.attempt', ['course' => $course, 'quiz' => $quiz, 'attempt' => $attempt, 'questions' => $questions, 'preview' => true, 'checked' => []]);
    }

    public function start(Request $request, Course $course, Quiz $quiz)
    {
        $user = $request->user();
        abort_unless($course->hasStudent($user) && $quiz->course_id === $course->id && $quiz->published, 403);
        $open = $quiz->attempts()->where('user_id', $user->id)->whereNull('submitted_at')->latest()->first();
        if ($open && (! $open->deadline() || $open->deadline()->addSeconds(self::GRACE_SECONDS)->isFuture())) {
            return redirect()->route('quizzes.attempt', [$course, $quiz, $open]);
        }
        if ($open) {
            $this->grade($open, $open->answers ?? []); // time ran out on an abandoned attempt
        }
        if ($quiz->due_at && $quiz->due_at->isPast()) {
            return back()->withErrors(['quiz' => 'This quiz closed on '.$quiz->due_at->format('M j, g:i A').'.']);
        }
        $used = $quiz->attempts()->where('user_id', $user->id)->count();
        if ($used >= $quiz->max_attempts) {
            return back()->withErrors(['quiz' => 'You have used all '.$quiz->max_attempts.' attempt(s).']);
        }
        $ids = $quiz->questions()->pluck('id');
        $attempt = $quiz->attempts()->create([
            'user_id' => $user->id,
            'question_order' => ($quiz->shuffle_questions ? $ids->shuffle() : $ids)->values()->all(),
            'started_at' => now(),
        ]);

        return redirect()->route('quizzes.attempt', [$course, $quiz, $attempt]);
    }

    public function attempt(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeAttempt($request, $course, $quiz, $attempt);
        $questions = $this->questionsOf($attempt);
        $manage = $request->user()->can('manage-course', $course);
        $data = compact('course', 'quiz', 'attempt', 'questions') + ['preview' => false];

        if ($attempt->submitted_at) {
            $answers = $attempt->answers ?? [];
            $data['reveal'] = $manage || $quiz->revealsAnswersTo($attempt->user);
            $data['manage'] = $manage;
            $data['counts'] = [
                'correct' => $questions->filter(fn ($q) => $q->isCorrect($answers[$q->id] ?? null))->count(),
                'blank' => $questions->filter(fn ($q) => blank($answers[$q->id] ?? null))->count(),
            ];
            $data['counts']['wrong'] = $questions->count() - $data['counts']['correct'] - $data['counts']['blank'];
            $data['canRetry'] = ! $manage && $quiz->isOpen() && $quiz->attempts()->where('user_id', $attempt->user_id)->count() < $quiz->max_attempts;

            return view('quizzes.result', $data);
        }
        // Practice mode: questions already answered stay locked with their feedback
        $data['checked'] = $quiz->feedback === 'instant'
            ? $questions->filter(fn ($q) => filled($attempt->answers[$q->id] ?? null))
                ->mapWithKeys(fn ($q) => [$q->id => ['correct' => $q->isCorrect($attempt->answers[$q->id]), 'answer' => $q->answerLabel()]])->all()
            : [];

        return view('quizzes.attempt', $data);
    }

    /** Autosave one answer while the attempt is open. In practice mode the first answer counts and is checked at once. */
    public function answer(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeAttempt($request, $course, $quiz, $attempt);
        abort_unless($attempt->user_id === $request->user()->id, 403);
        if ($attempt->submitted_at || ($attempt->deadline() && now()->greaterThan($attempt->deadline()->addSeconds(self::GRACE_SECONDS)))) {
            return response()->json(['message' => 'This attempt is closed. Your saved answers were submitted.'], 409);
        }
        $data = $request->validate(['question_id' => ['required', 'integer', Rule::in($attempt->question_order ?? [])], 'answer' => ['nullable', 'string', 'max:1000']]);
        $question = QuizQuestion::findOrFail($data['question_id']);
        $answers = $attempt->answers ?? [];
        $instant = $quiz->feedback === 'instant';
        $locked = $instant && filled($answers[$question->id] ?? null);
        if (! $locked) {
            $answers[$question->id] = mb_substr((string) ($data['answer'] ?? ''), 0, 1000);
            $attempt->update(['answers' => $answers]);
        }

        return response()->json(['saved' => true] + ($instant && filled($answers[$question->id] ?? null) ? [
            'locked' => true,
            'correct' => $question->isCorrect($answers[$question->id]),
            'given' => $answers[$question->id],
            'answer' => $question->answerLabel(),
            'points' => $question->points,
        ] : []));
    }

    public function submit(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeAttempt($request, $course, $quiz, $attempt);
        if ($attempt->submitted_at) {
            return redirect()->route('quizzes.attempt', [$course, $quiz, $attempt]);
        }
        $saved = $attempt->answers ?? [];
        $given = collect($request->input('answers', []))->only($attempt->question_order ?? [])->map(fn ($a) => mb_substr((string) $a, 0, 1000))->all();
        $late = $attempt->deadline() && now()->greaterThan($attempt->deadline()->addSeconds(self::GRACE_SECONDS));
        // Late: only what was saved in time counts. Practice mode: checked answers cannot change.
        $answers = $late ? $saved : ($quiz->feedback === 'instant' ? array_replace($given, array_filter($saved, 'filled')) : array_replace($saved, $given));
        $this->grade($attempt, $answers);

        return redirect()->route('quizzes.attempt', [$course, $quiz, $attempt])->with('status', $late ? 'Time ran out, so answers sent after the limit were not counted.' : 'Quiz submitted.');
    }

    private function grade(QuizAttempt $attempt, array $answers): void
    {
        $questions = QuizQuestion::whereIn('id', $attempt->question_order ?? [])->get();
        $score = $questions->sum(fn ($q) => $q->isCorrect($answers[$q->id] ?? null) ? $q->points : 0);
        $attempt->update(['answers' => $answers, 'submitted_at' => now(), 'score' => $score, 'max_score' => $questions->sum('points')]);
    }

    private function questionsOf(QuizAttempt $attempt): Collection
    {
        $order = $attempt->question_order ?? [];

        return QuizQuestion::whereIn('id', $order)->get()->sortBy(fn ($q) => array_search($q->id, $order))->values();
    }

    /** Class results from each student's best attempt: summary, score spread and how each question went. */
    private function analytics(Course $course, Quiz $quiz, Collection $attempts): array
    {
        $best = $attempts->groupBy('user_id')->map(fn ($g) => $g->sortByDesc('score')->first())->values();
        $pct = $best->map(fn ($a) => (float) $a->percent())->sort()->values();
        $pass = Grades::rawPassingPercent(); // the raw score that earns the passing grade once the base grade is applied
        $bands = [['0–49', 0, 50], ['50–59', 50, 60], ['60–74', 60, 75], ['75–84', 75, 85], ['85–94', 85, 95], ['95–100', 95, 101]];
        $questions = $quiz->questions->map(function ($q) use ($best) {
            $given = $best->map(fn ($a) => $a->answers[$q->id] ?? null);
            // Group wrong answers ignoring case and spacing, but show them as the first student typed them
            $wrong = $given->filter(fn ($g) => filled($g) && ! $q->isCorrect($g))->groupBy(fn ($g) => mb_strtolower(trim($g)))
                ->mapWithKeys(fn ($g) => [trim($g->first()) => $g->count()])->sortDesc();

            return [
                'question' => $q,
                'correct' => $best->isEmpty() ? null : round($given->filter(fn ($g) => $q->isCorrect($g))->count() / $best->count() * 100),
                'blank' => $given->filter(fn ($g) => blank($g))->count(),
                'commonWrong' => $wrong->isNotEmpty() ? [$wrong->keys()->first(), $wrong->first()] : null,
            ];
        });

        return [
            'students' => $best->count(),
            'enrolled' => $course->students()->count(),
            'avg' => $pct->isEmpty() ? null : round($pct->avg(), 1),
            'median' => $pct->isEmpty() ? null : $pct->median(),
            'high' => $pct->max(), 'low' => $pct->min(),
            'passRate' => $pct->isEmpty() ? null : round($pct->filter(fn ($p) => $p >= $pass)->count() / $pct->count() * 100),
            'pass' => $pass,
            'bands' => collect($bands)->map(fn ($b) => ['label' => $b[0], 'count' => $pct->filter(fn ($p) => $p >= $b[1] && $p < $b[2])->count(), 'fail' => $b[2] <= $pass])->all(),
            'questions' => $questions,
            'hardest' => $questions->filter(fn ($r) => $r['correct'] !== null)->sortBy('correct')->take(3)->values(),
            'avgTime' => $this->avgTime($best),
        ];
    }

    private function avgTime(Collection $attempts): ?string
    {
        $secs = $attempts->filter(fn ($a) => $a->started_at && $a->submitted_at)->map(fn ($a) => $a->started_at->diffInSeconds($a->submitted_at));
        if ($secs->isEmpty()) {
            return null;
        }
        $s = (int) $secs->avg();

        return intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    }

    private function authorizeAttempt(Request $request, Course $course, Quiz $quiz, QuizAttempt $attempt): void
    {
        abort_unless($quiz->course_id === $course->id && $attempt->quiz_id === $quiz->id, 404);
        abort_unless($attempt->user_id === $request->user()->id || $request->user()->can('manage-course', $course), 403);
    }

    /**
     * A question from the builder: choices with the correct one picked (choices[] + correct), True/False,
     * or accepted short answers. The older format (options one per line + answer text) still works.
     */
    private function questionData(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(QuizQuestion::TYPES))],
            'prompt' => ['required', 'string', 'max:5000'],
            'choices' => ['nullable', 'array', 'max:8'],
            'choices.*' => ['nullable', 'string', 'max:500'],
            'correct' => ['nullable', 'integer'],
            'options' => ['nullable', 'string', 'max:5000'],
            'answer' => ['nullable', 'string', 'max:500'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $options = null;
        $answer = trim((string) ($data['answer'] ?? ''));
        if ($data['type'] === 'multiple_choice') {
            if (! empty($data['choices'])) {
                $choices = collect($data['choices'])->map(fn ($c) => trim((string) $c));
                $answer = (string) ($choices[$data['correct'] ?? -1] ?? '');
                $options = $choices->filter(fn ($c) => $c !== '')->unique()->values()->all();
            } else {
                $options = collect(preg_split('/\r?\n/', (string) ($data['options'] ?? '')))->map(fn ($o) => trim($o))->filter()->values()->all();
            }
            if (count($options) < 2) {
                throw ValidationException::withMessages(['choices' => 'Give at least two choices.']);
            }
            if ($answer === '' || ! in_array($answer, $options, true)) {
                throw ValidationException::withMessages(['correct' => 'Pick which choice is correct.']);
            }
        } elseif ($data['type'] === 'true_false') {
            $options = ['True', 'False'];
            $answer = ucfirst(strtolower($answer));
            if (! in_array($answer, $options, true)) {
                throw ValidationException::withMessages(['answer' => 'Pick True or False.']);
            }
        } else {
            $answer = collect(explode('|', $answer))->map(fn ($a) => trim($a))->filter()->implode('|');
            if ($answer === '') {
                throw ValidationException::withMessages(['answer' => 'Give at least one accepted answer.']);
            }
        }

        return ['type' => $data['type'], 'prompt' => trim($data['prompt']), 'options' => $options, 'answer' => $answer, 'points' => $data['points']];
    }

    private function validated(Request $request, ?\Carbon\Carbon $currentDue = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'due_at' => ['nullable', 'date', Deadline::rule($currentDue)],
            'category' => ['nullable', 'in:quiz,exam'],
            'term' => ['nullable', 'in:midterm,final'],
            'feedback' => ['nullable', Rule::in(array_keys(Quiz::FEEDBACK))],
        ] + Attachments::rules());
        $data = Arr::except($data, Attachments::FIELDS);
        $data['category'] = $data['category'] ?? 'quiz';
        $data['term'] = $data['term'] ?? null;
        $data['feedback'] = $data['feedback'] ?? 'after_submit';
        $data['shuffle_questions'] = $request->boolean('shuffle_questions');
        $data['shuffle_options'] = $request->boolean('shuffle_options');

        return $data;
    }
}
