<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The quiz builder, the one-question-at-a-time player, autosave, practice mode, answer reveal and results analytics. */
class QuizExperienceTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->course = Course::whereNotNull('instructor_id')->whereHas('enrollments', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $this->teacher = User::findOrFail($this->course->instructor_id);
        $this->student = $this->course->students()->firstOrFail();
    }

    private function quiz(array $attrs = []): Quiz
    {
        $quiz = Quiz::create($attrs + ['course_id' => $this->course->id, 'title' => 'Hardware check', 'category' => 'quiz', 'max_attempts' => 2, 'published' => true, 'due_at' => now()->addWeek()]);
        $quiz->questions()->create(['type' => 'multiple_choice', 'prompt' => 'What does CPU stand for?', 'options' => ['Central Processing Unit', 'Computer Power Unit', 'Core Program Utility'], 'answer' => 'Central Processing Unit', 'points' => 2, 'position' => 1]);
        $quiz->questions()->create(['type' => 'true_false', 'prompt' => 'RAM keeps data after power off.', 'options' => ['True', 'False'], 'answer' => 'False', 'points' => 1, 'position' => 2]);
        $quiz->questions()->create(['type' => 'short_answer', 'prompt' => 'Name the brain of the computer.', 'answer' => 'CPU|processor', 'points' => 1, 'position' => 3]);

        return $quiz->load('questions');
    }

    private function startAttempt(Quiz $quiz): QuizAttempt
    {
        $this->actingAs($this->student)->post(route('quizzes.start', [$this->course, $quiz]))->assertRedirect();

        return $quiz->attempts()->where('user_id', $this->student->id)->latest('id')->firstOrFail();
    }

    public function test_builder_creates_edits_and_reorders_questions(): void
    {
        $quiz = Quiz::create(['course_id' => $this->course->id, 'title' => 'Built', 'category' => 'quiz', 'max_attempts' => 1]);
        $this->actingAs($this->teacher);
        $store = route('quizzes.questions.store', [$this->course, $quiz]);

        $this->post($store, ['type' => 'multiple_choice', 'prompt' => 'Pick B', 'choices' => ['A', 'B', '', 'D'], 'correct' => 1, 'points' => 3])->assertSessionHasNoErrors();
        $q = $quiz->questions()->firstOrFail();
        $this->assertSame(['A', 'B', 'D'], $q->options);
        $this->assertSame('B', $q->answer);

        $this->post($store, ['type' => 'multiple_choice', 'prompt' => 'Bad', 'choices' => ['Only one'], 'correct' => 0, 'points' => 1])->assertSessionHasErrors('choices');
        $this->post($store, ['type' => 'multiple_choice', 'prompt' => 'Bad', 'choices' => ['A', 'B', ''], 'correct' => 2, 'points' => 1])->assertSessionHasErrors('correct');
        $this->post($store, ['type' => 'true_false', 'prompt' => 'Sky is blue', 'answer' => 'True', 'points' => 1])->assertSessionHasNoErrors();
        $this->post($store, ['type' => 'short_answer', 'prompt' => 'Capital?', 'answer' => ' Manila |  manila city ', 'points' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Manila|manila city', $quiz->questions()->where('type', 'short_answer')->value('answer'));

        $this->put(route('quizzes.questions.update', [$this->course, $quiz, $q]), ['type' => 'multiple_choice', 'prompt' => 'Pick C', 'choices' => ['A', 'B', 'C'], 'correct' => 2, 'points' => 2])->assertSessionHasNoErrors();
        $this->assertSame('C', $q->fresh()->answer);

        $this->put(route('quizzes.questions.update', [$this->course, $quiz, $q]), ['direction' => 'down']);
        $this->assertSame(['Sky is blue', 'Pick C', 'Capital?'], $quiz->questions()->get()->pluck('prompt')->all());

        // Teacher page shows the tabs, the builder and the answer key; students cannot use the builder
        $this->get(route('quizzes.show', [$this->course, $quiz]))->assertOk()->assertSee('data-qz-tabs', false)->assertSee('data-builder', false)->assertSee('Add a question');
        $this->actingAs($this->student)->post($store, ['type' => 'true_false', 'prompt' => 'x', 'answer' => 'True'])->assertForbidden();
    }

    public function test_answers_autosave_and_submit_keeps_them(): void
    {
        $quiz = $this->quiz();
        [$mc, $tf, $sa] = $quiz->questions->all();
        $attempt = $this->startAttempt($quiz);
        $save = route('quizzes.answer', [$this->course, $quiz, $attempt]);

        $this->get(route('quizzes.attempt', [$this->course, $quiz, $attempt]))->assertOk()->assertSee('data-quiz-player', false)->assertDontSee('data-key-answer', false);
        $this->patchJson($save, ['question_id' => $mc->id, 'answer' => 'Central Processing Unit'])->assertOk()->assertJsonMissingPath('correct');
        $this->patchJson($save, ['question_id' => $sa->id, 'answer' => ' processor '])->assertOk();
        $this->patchJson($save, ['question_id' => 999999, 'answer' => 'x'])->assertStatus(422);
        $this->assertSame('Central Processing Unit', $attempt->fresh()->answers[$mc->id]);

        // Another student cannot write to this attempt
        $other = $this->course->students()->where('users.id', '!=', $this->student->id)->first();
        if ($other) {
            $this->actingAs($other)->patchJson($save, ['question_id' => $mc->id, 'answer' => 'Computer Power Unit'])->assertForbidden();
            $this->actingAs($this->student);
        }

        // The form only carries the T/F answer: saved answers are merged in
        $this->post(route('quizzes.submit', [$this->course, $quiz, $attempt]), ['answers' => [$tf->id => 'False']])->assertRedirect();
        $attempt->refresh();
        $this->assertEquals(4, $attempt->score);
        $this->assertEquals(4, $attempt->max_score);
        $this->patchJson($save, ['question_id' => $mc->id, 'answer' => 'Computer Power Unit'])->assertStatus(409);

        $this->get(route('quizzes.attempt', [$this->course, $quiz, $attempt]))->assertOk()->assertSee('qr-hero top', false)->assertSee('Correct 3', false)->assertSee('Try again', false);
    }

    public function test_practice_mode_locks_the_first_answer_and_explains(): void
    {
        $quiz = $this->quiz(['feedback' => 'instant']);
        [$mc] = $quiz->questions->all();
        $attempt = $this->startAttempt($quiz);
        $save = route('quizzes.answer', [$this->course, $quiz, $attempt]);

        $this->patchJson($save, ['question_id' => $mc->id, 'answer' => 'Computer Power Unit'])->assertOk()
            ->assertJson(['locked' => true, 'correct' => false, 'answer' => 'Central Processing Unit']);
        $this->patchJson($save, ['question_id' => $mc->id, 'answer' => 'Central Processing Unit'])->assertJson(['correct' => false, 'given' => 'Computer Power Unit']);
        $this->get(route('quizzes.attempt', [$this->course, $quiz, $attempt]))->assertSee('data-locked="1"', false);

        // Submitting a changed answer does not override the checked one
        $this->post(route('quizzes.submit', [$this->course, $quiz, $attempt]), ['answers' => [$mc->id => 'Central Processing Unit']]);
        $this->assertSame('Computer Power Unit', $attempt->fresh()->answers[$mc->id]);
        $this->assertEquals(0, $attempt->fresh()->score);
    }

    public function test_answers_stay_hidden_until_the_quiz_closes(): void
    {
        $quiz = $this->quiz(['feedback' => 'after_close']);
        $attempt = $this->startAttempt($quiz);
        $this->post(route('quizzes.submit', [$this->course, $quiz, $attempt]), ['answers' => [$quiz->questions[0]->id => 'Computer Power Unit']]);
        $url = route('quizzes.attempt', [$this->course, $quiz, $attempt]);

        $this->get($url)->assertOk()->assertSee('qr-hidden', false)->assertDontSee('Central Processing Unit');
        $this->actingAs($this->teacher)->get($url)->assertOk()->assertSee('Central Processing Unit'); // teachers always see the key

        $quiz->update(['due_at' => now()->subMinute()]);
        $this->actingAs($this->student)->get($url)->assertSee('Central Processing Unit')->assertDontSee('qr-hidden', false);
    }

    public function test_preview_is_for_teachers_and_saves_nothing(): void
    {
        $quiz = $this->quiz(['published' => false]);
        $this->actingAs($this->teacher)->get(route('quizzes.preview', [$this->course, $quiz]))->assertOk()
            ->assertSee('data-preview="1"', false)->assertSee('data-key-answer="CPU|processor"', false);
        $this->assertSame(0, QuizAttempt::where('quiz_id', $quiz->id)->count());
        $this->actingAs($this->student)->get(route('quizzes.preview', [$this->course, $quiz]))->assertForbidden();
    }

    public function test_results_tab_shows_class_analytics(): void
    {
        $quiz = $this->quiz();
        [$mc, $tf] = $quiz->questions->all();
        $attempt = $this->startAttempt($quiz);
        $this->post(route('quizzes.submit', [$this->course, $quiz, $attempt]), ['answers' => [$mc->id => 'Computer Power Unit', $tf->id => 'False']]);

        $this->actingAs($this->teacher)->get(route('quizzes.show', [$this->course, $quiz]))->assertOk()
            ->assertSee('Class average')->assertSee('25%')
            ->assertSee('How each question went')->assertSee('Most common wrong answer: “Computer Power Unit” (1)', false)
            ->assertSee('Re-teach these')->assertSee($this->student->name);
        $this->get(route('quizzes.index', $this->course))->assertOk()->assertSee('qz-card', false)->assertSee('avg <strong>25%</strong>', false);
        $this->actingAs($this->student)->get(route('quizzes.index', $this->course))->assertOk()->assertSee('Retake', false);
        $this->get(route('quizzes.show', [$this->course, $quiz]))->assertOk()->assertSee('Best score')->assertDontSee('Class average');
    }

    public function test_shuffled_choices_are_stable_for_an_attempt(): void
    {
        $quiz = $this->quiz(['shuffle_options' => true]);
        $mc = $quiz->questions[0];
        $mc->update(['options' => ['A1', 'B2', 'C3', 'D4', 'E5', 'F6'], 'answer' => 'A1']);
        $attempt = $this->startAttempt($quiz);
        $first = $attempt->optionsFor($mc->fresh());
        $this->assertSame($first, $attempt->fresh()->optionsFor($mc->fresh()));
        $this->assertEqualsCanonicalizing(['A1', 'B2', 'C3', 'D4', 'E5', 'F6'], $first);
        $quiz->update(['shuffle_options' => false]);
        $this->assertSame(['A1', 'B2', 'C3', 'D4', 'E5', 'F6'], $attempt->fresh()->optionsFor($mc->fresh()));
    }
}
