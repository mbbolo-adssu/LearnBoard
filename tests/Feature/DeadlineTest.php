<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Due dates, quiz closing dates and online class times cannot be set in the past. */
class DeadlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_past_deadlines_are_refused_but_a_passed_one_can_be_kept(): void
    {
        $this->seed(DatabaseSeeder::class);
        $course = Course::whereNotNull('instructor_id')->firstOrFail();
        $teacher = User::findOrFail($course->instructor_id);
        $this->actingAs($teacher);
        $past = now()->subDay()->format('Y-m-d\TH:i');
        $future = now()->addWeek()->format('Y-m-d\TH:i');
        $base = ['category' => 'assignment', 'points' => 100, 'published' => 1];

        $this->post(route('assignments.store', $course), $base + ['title' => 'Old', 'due_at' => $past])->assertSessionHasErrors('due_at');
        $this->post(route('assignments.store', $course), $base + ['title' => 'New', 'due_at' => $future])->assertSessionHasNoErrors();
        $this->post(route('assignments.store', $course), $base + ['title' => 'No date'])->assertSessionHasNoErrors();

        // An assignment whose deadline already passed: editing it with the same date works; moving it to another past date does not
        $a = Assignment::create(['course_id' => $course->id, 'title' => 'Lab 0', 'category' => 'assignment', 'points' => 10, 'published' => true, 'due_at' => now()->subDays(3)->startOfMinute()]);
        $this->put(route('assignments.update', [$course, $a]), $base + ['title' => 'Lab 0 (renamed)', 'due_at' => $a->due_at->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame('Lab 0 (renamed)', $a->fresh()->title);
        $this->put(route('assignments.update', [$course, $a]), $base + ['title' => 'Lab 0', 'due_at' => $past])->assertSessionHasErrors('due_at');
        $this->get(route('assignments.edit', [$course, $a]))->assertSee('min="'.$a->due_at->format('Y-m-d\TH:i').'"', false);
        $this->get(route('assignments.create', $course))->assertSee('min="'.now()->format('Y-m-d\TH:i').'"', false);

        $this->post(route('quizzes.store', $course), ['title' => 'Q', 'max_attempts' => 1, 'due_at' => $past])->assertSessionHasErrors('due_at');
        $this->post(route('live.store', $course), ['title' => 'Live', 'provider' => array_key_first(\App\Models\LiveSession::PROVIDERS), 'join_url' => 'https://meet.example.com/x', 'starts_at' => $past, 'duration_minutes' => 60])->assertSessionHasErrors('starts_at');
    }
    public function test_board_due_date_cells_refuse_past_days(): void
    {
        $this->seed(DatabaseSeeder::class);
        $board = \App\Models\Board::whereNotNull('course_id')->where('is_template', false)->firstOrFail();
        $due = $board->columns()->where('type', 'date')->firstOrFail();
        $this->assertTrue($due->isDeadline());
        $item = $board->items()->firstOrFail();
        $url = route('items.value', [$board, $item]);
        $this->actingAs(User::findOrFail($board->owner_id));

        $this->patchJson($url, ['column_id' => $due->id, 'value' => now()->subDay()->toDateString()])->assertStatus(422)->assertJsonPath('message', $due->title.' cannot be in the past. Pick today or a later date.');
        $this->patchJson($url, ['column_id' => $due->id, 'value' => today()->toDateString()])->assertOk();
        $this->patchJson($url, ['column_id' => $due->id, 'value' => ''])->assertOk(); // clearing is fine

        // A date that already passed can stay; a plain date column (not a deadline) accepts the past
        $item->setValue($due, now()->subWeek()->toDateString());
        $this->patchJson($url, ['column_id' => $due->id, 'value' => now()->subWeek()->toDateString()])->assertOk();
        $started = $board->columns()->create(['title' => 'Started on', 'type' => 'date', 'position' => 9]);
        $this->assertFalse($started->isDeadline());
        $this->patchJson($url, ['column_id' => $started->id, 'value' => now()->subMonth()->toDateString()])->assertOk();
    }
}
