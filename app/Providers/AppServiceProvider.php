<?php

namespace App\Providers;

use App\Models\Board;
use App\Models\Course;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
        // Short names for files attached to lessons, assignments and quizzes
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap(['lesson' => \App\Models\Lesson::class, 'assignment' => \App\Models\Assignment::class, 'quiz' => \App\Models\Quiz::class, 'announcement' => \App\Models\Announcement::class]);

        // #91 password policy
        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers());

        // #97 rate limiting
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);
        RateLimiter::for('ai', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));

        // #89 authorization: one place for record-level checks
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);
        Gate::define('admin', fn (User $user) => $user->isAdmin());
        Gate::define('view-course', fn (User $user, Course $course) => $course->isVisibleTo($user));
        Gate::define('manage-course', fn (User $user, Course $course) => $course->isManagedBy($user));
        Gate::define('learn-in-course', fn (User $user, Course $course) => $course->hasStudent($user));
        Gate::define('view-board', fn (User $user, Board $board) => $board->canView($user));
        Gate::define('edit-board', fn (User $user, Board $board) => $board->canEdit($user));
        Gate::define('manage-board', fn (User $user, Board $board) => $board->canManage($user));
    }
}
