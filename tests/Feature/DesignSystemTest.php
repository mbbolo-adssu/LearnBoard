<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Support\CommandPalette;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Quick-jump palette, theme toggle and the course header. */
class DesignSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_palette_lists_only_what_the_user_can_reach(): void
    {
        $admin = User::where('role', 'super_admin')->firstOrFail();
        $titles = collect(CommandPalette::for($admin))->pluck('t');
        $this->assertContains('Settings', $titles);
        $this->assertContains('Users', $titles);

        $student = User::where('email', 'student@learnboard.test')->firstOrFail();
        $mine = $student->visibleCourses()->pluck('code');
        $entries = collect(CommandPalette::for($student));
        $this->assertNotContains('Users', $entries->pluck('t'));
        $this->assertNotContains('New course', $entries->pluck('t'));
        $courseCodes = $entries->where('g', 'Courses')->map(fn ($e) => strtok($e['t'], ' '))->unique()->values();
        $this->assertEqualsCanonicalizing($mine->all(), $courseCodes->all());
    }

    public function test_layout_has_palette_theme_toggle_and_course_header(): void
    {
        $admin = User::where('role', 'super_admin')->firstOrFail();
        $course = Course::firstOrFail();
        $this->actingAs($admin)->get(route('courses.show', $course))->assertOk()
            ->assertSee('id="cmdk-data"', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('class="course-hero"', false)
            ->assertSee('data-module=', false);
    }
}
