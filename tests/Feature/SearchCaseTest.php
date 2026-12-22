<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Searching ignores upper and lower case on every database (Postgres compares LIKE case by case). */
class SearchCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_searches_ignore_case(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'super_admin')->first();
        $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'MARIA LOPEZ']))->assertOk()->assertSee('instructor@learnboard.test');
        $this->get(route('courses.index', ['q' => 'introduction to programming']))->assertOk()->assertSee('CS101');
    }
}
