<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each role gets a dashboard built around what it needs to do first. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail())->get('/dashboard')->assertOk();
    }

    public function test_student_dashboard(): void
    {
        $this->as('student@learnboard.test')->assertSee('Next up')->assertSee('Average grade')->assertSee('Lessons done')
            ->assertSee('Mini project: Number guessing game')->assertDontSee('Grading queue');
    }

    public function test_instructor_dashboard(): void
    {
        $this->as('instructor@learnboard.test')->assertSee('Grading queue')->assertSee('Start grading')
            ->assertSee('Students who may need help')->assertSee('Felix Aquino')->assertSee('Class average');
    }

    public function test_admin_dashboard_flags_work_and_hides_grading(): void
    {
        $this->as('registrar@learnboard.test')->assertSee('Needs attention')->assertSee('1 open data privacy request')
            ->assertSee('Active courses')->assertDontSee('Grading queue')->assertDontSee('Emails are not being sent');
        $this->as('superadmin@learnboard.test')->assertSee('Two-step verification is not required for Super Admin, Admin / Registrar, Instructor');
    }

    public function test_parent_dashboard(): void
    {
        $this->as('parent@learnboard.test')->assertSee('Ana Cruz')->assertSee('Missing work')->assertSee('Contact a teacher')
            ->assertSee('instructor@learnboard.test')->assertDontSee('Board progress');
    }
}
