<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Quiz;
use App\Services\Ai\AiService;
use App\Services\Ai\AiUnavailable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #115 course tutor, #120 quiz generation, #125 message drafting. Every output is labelled AI (#113). */
class AiController extends Controller
{
    public function __construct(private AiService $ai) {}

    public function tutor(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);

        return view('ai.tutor', [
            'course' => $course,
            'history' => $request->session()->get($this->key($course), []),
            'available' => $this->ai->allowedFor($request->user(), $course),
            'needsConsent' => $this->ai->needsConsent($request->user(), $course),
        ]);
    }

    public function ask(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $data = $request->validate(['question' => ['required', 'string', 'max:2000']]);
        $history = $request->session()->get($this->key($course), []);
        $history[] = ['role' => 'user', 'content' => $data['question']];

        $system = "You are the LearnBoard tutor for the course {$course->code}: {$course->title}.\n"
            ."Answer using only the course materials below. If they do not cover the question, say so plainly and suggest asking the instructor; do not answer from general knowledge.\n"
            ."Help the student understand. Do not write graded work for them: for assignment questions, explain the idea and give hints instead of finished answers.\n"
            ."Keep answers short, friendly and clear. Name the lesson you used.\n\n"
            ."<course_materials>\n".$this->materials($course)."\n</course_materials>";

        try {
            $answer = $this->ai->ask($request->user(), 'tutor', $system, array_slice($history, -12), $course)['text'];
            $history[] = ['role' => 'assistant', 'content' => $answer];
            $request->session()->put($this->key($course), array_slice($history, -20));
        } catch (AiUnavailable $e) {
            return back()->withInput()->withErrors(['question' => $e->getMessage()]);
        }

        return back();
    }

    public function reset(Request $request, Course $course)
    {
        $request->session()->forget($this->key($course));

        return back();
    }

    /** Drafts questions into the quiz. They stay unpublished until the instructor reviews them. */
    public function generateQuiz(Request $request, Course $course, Quiz $quiz)
    {
        $this->authorize('manage-course', $course);
        abort_unless($quiz->course_id === $course->id, 404);
        $data = $request->validate([
            'lesson_ids' => ['required', 'array', 'min:1'],
            'lesson_ids.*' => ['integer'],
            'count' => ['required', 'integer', 'min:1', 'max:20'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => [Rule::in(['multiple_choice', 'true_false', 'short_answer'])],
        ]);
        $lessons = $course->lessons()->whereIn('id', $data['lesson_ids'])->get();
        abort_if($lessons->isEmpty(), 422);
        $source = $lessons->map(fn ($l) => "## {$l->title}\n".strip_tags((string) $l->body))->implode("\n\n");

        $schema = [
            'type' => 'object',
            'properties' => ['questions' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => $data['types']],
                    'prompt' => ['type' => 'string'],
                    'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'answer' => ['type' => 'string'],
                ],
                'required' => ['type', 'prompt', 'options', 'answer'],
                'additionalProperties' => false,
            ]]],
            'required' => ['questions'],
            'additionalProperties' => false,
        ];
        $system = 'You write fair, clear quiz questions for a university course, based only on the lesson text given. '
            .'For multiple_choice give 4 options and make "answer" exactly equal to one option. '
            .'For true_false use options ["True","False"] and answer "True" or "False". '
            .'For short_answer give an empty options list and a short answer; list accepted variants separated by "|".';
        $prompt = 'Write '.$data['count'].' questions using these types: '.implode(', ', $data['types']).".\n\n<lessons>\n".$source."\n</lessons>";

        try {
            $result = $this->ai->ask($request->user(), 'quiz_generation', $system, [['role' => 'user', 'content' => $prompt]], $course, $schema);
        } catch (AiUnavailable $e) {
            return back()->withErrors(['ai' => $e->getMessage()]);
        }

        $added = 0;
        $position = (int) $quiz->questions()->max('position');
        foreach (array_slice($result['json']['questions'] ?? [], 0, $data['count']) as $q) {
            $options = $q['type'] === 'true_false' ? ['True', 'False'] : ($q['type'] === 'multiple_choice' ? array_values(array_filter($q['options'] ?? [])) : null);
            if (empty($q['prompt']) || empty($q['answer']) || ($q['type'] === 'multiple_choice' && ! in_array($q['answer'], $options ?? [], true))) {
                continue; // skip anything that would not auto-grade correctly
            }
            $quiz->questions()->create(['type' => $q['type'], 'prompt' => $q['prompt'], 'options' => $options, 'answer' => $q['answer'], 'points' => 1, 'position' => ++$position, 'ai_generated' => true]);
            $added++;
        }
        $quiz->update(['published' => false]);

        return back()->with('status', "Added {$added} AI-drafted question(s). Review them before you publish.");
    }

    /** Drafts an announcement; the instructor edits and posts it. */
    public function draft(Request $request)
    {
        $data = $request->validate(['topic' => ['required', 'string', 'max:1000'], 'course_id' => ['nullable', 'integer']]);
        $course = isset($data['course_id']) ? Course::find($data['course_id']) : null;
        if ($course) {
            $this->authorize('manage-course', $course);
        } else {
            abort_unless($request->user()->isStaff(), 403);
        }
        try {
            $text = $this->ai->ask($request->user(), 'drafting',
                'You draft short announcements from a school instructor or registrar to students. Friendly, clear and direct, under 150 words. Output only the announcement body, no subject line.',
                [['role' => 'user', 'content' => 'Draft an announcement about: '.$data['topic']]], $course)['text'];
        } catch (AiUnavailable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $text]);
    }

    private function key(Course $course): string
    {
        return 'tutor.'.$course->id;
    }

    /** The course's own materials, newest-first cap at ~400k characters. */
    private function materials(Course $course): string
    {
        $out = 'Course description: '.strip_tags((string) $course->description)."\n";
        foreach ($course->modules()->with('lessons')->get() as $module) {
            foreach ($module->lessons as $lesson) {
                $out .= "\n## Lesson: {$lesson->title} (module: {$module->title})\n".strip_tags((string) $lesson->body)."\n";
            }
        }
        foreach ($course->assignments()->where('published', true)->get() as $a) {
            $out .= "\n## Assignment brief: {$a->title}\n".strip_tags((string) $a->instructions)."\n";
        }

        return mb_substr($out, 0, 400000);
    }
}
