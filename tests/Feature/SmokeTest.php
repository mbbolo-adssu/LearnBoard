<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every page renders for every role that should see it. */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function pages(User $user): array
    {
        $cs = Course::where('code', 'CS101')->first();
        $board = Board::where('name', 'CS101 course plan')->first();
        $item = $board->items()->first();
        $lesson = $cs->lessons()->first();
        $assignment = $cs->assignments()->first();
        $quiz = Quiz::first();
        $thread = $cs->threads()->first();
        $student = User::where('email', 'student@learnboard.test')->first();

        $common = ['/dashboard', '/search?q=lo', '/profile', '/notifications', '/calendar', '/announcements', '/courses', '/courses?status=archived', '/boards',
            "/courses/{$cs->id}", "/courses/{$cs->id}/assignments", "/courses/{$cs->id}/quizzes", "/courses/{$cs->id}/discussions", "/courses/{$cs->id}/discussions/{$thread->id}",
            "/courses/{$cs->id}/gradebook", "/courses/{$cs->id}/attendance", "/courses/{$cs->id}/people", "/courses/{$cs->id}/lessons/{$lesson->id}",
            "/courses/{$cs->id}/assignments/{$assignment->id}", "/courses/{$cs->id}/quizzes/{$quiz->id}",
            "/boards/{$board->id}", "/boards/{$board->id}?view=kanban", "/boards/{$board->id}?view=calendar", "/boards/{$board->id}?view=timeline", "/boards/{$board->id}?item={$item->id}",
            "/boards/{$board->id}?status=Done&sort=title&dir=desc"];

        return match ($user->role) {
            'student' => array_merge($common, ["/courses/{$cs->id}/tutor", "/reports/student/{$user->id}"]),
            'parent' => array_merge(array_values(array_filter($common, fn ($p) => ! str_contains($p, 'quizzes/'))), ["/reports", "/reports/student/{$student->id}"]),
            default => array_merge($common, [
                '/courses/create', "/courses/{$cs->id}/edit", "/courses/{$cs->id}/lessons/create", "/courses/{$cs->id}/lessons/{$lesson->id}/edit",
                "/courses/{$cs->id}/assignments/create", "/courses/{$cs->id}/assignments/{$assignment->id}/edit", "/courses/{$cs->id}/assignments/{$assignment->id}?submission=".$assignment->submissions()->value('id'),
                "/courses/{$cs->id}/attendance/".$cs->attendanceSessions()->value('id'), "/boards/{$board->id}/automations", '/reports', "/reports/course/{$cs->id}", '/reports/attendance', "/reports/student/{$student->id}",
                "/courses/{$cs->id}/tutor",
            ], $user->isAdmin() ? ['/admin/users', "/admin/users/{$student->id}/edit", '/admin/academic', '/admin/audit', '/admin/ai-usage', '/admin/trash', '/reports/enrollment'] : [],
                $user->isSuperAdmin() ? ['/admin/settings'] : []),
        };
    }

    public static function roles(): array
    {
        return [['superadmin@learnboard.test'], ['registrar@learnboard.test'], ['instructor@learnboard.test'], ['student@learnboard.test'], ['parent@learnboard.test']];
    }

    #[DataProvider('roles')]
    public function test_pages_render(string $email): void
    {
        $user = User::where('email', $email)->first();
        foreach ($this->pages($user) as $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertSame(200, $response->status(), "{$email} GET {$url} returned {$response->status()}");
        }
    }

    public function test_guest_pages(): void
    {
        foreach (['/', '/login', '/register', '/forgot-password', '/reset-password/abc'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_csv_exports(): void
    {
        $admin = User::where('email', 'registrar@learnboard.test')->first();
        $cs = Course::where('code', 'CS101')->first();
        foreach (["/courses/{$cs->id}/gradebook/export", "/reports/course/{$cs->id}?format=csv", "/reports/attendance?format=csv&course={$cs->id}", '/reports/enrollment?format=csv', '/admin/audit/export', '/profile/export'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
