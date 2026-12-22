<?php

namespace App\Support;

use App\Models\User;

/**
 * Entries for the ⌘K / Ctrl+K quick-jump palette: the pages the user can open, their courses and each course's tabs.
 * Only links are listed; every page still checks access itself.
 */
class CommandPalette
{
    private const COURSE_TABS = [
        'courses.show' => 'Overview', 'courses.board' => 'Board', 'assignments.index' => 'Assignments', 'quizzes.index' => 'Quizzes',
        'discussions.index' => 'Discussion', 'gradebook.show' => 'Grades', 'attendance.index' => 'Attendance', 'enrollments.index' => 'People',
    ];

    public static function for(User $user): array
    {
        $e = fn (string $title, string $group, string $url, string $keys = '') => ['t' => $title, 'g' => $group, 'u' => $url, 'k' => $keys];
        $items = [
            $e('Home', 'Go to', route('dashboard'), 'dashboard start'),
            $e('Courses', 'Go to', route('courses.index'), 'classes subjects'),
            $e('Boards', 'Go to', route('boards.index'), 'plans tasks'),
            $e('Calendar', 'Go to', route('calendar'), 'schedule due dates'),
            $e('Announcements', 'Go to', route('announcements.index'), 'news'),
            $e('Notifications', 'Go to', route('notifications.index'), 'alerts inbox'),
            $e('Profile and security', 'Go to', route('profile.edit'), 'account password two-factor 2fa'),
            $e('Privacy center', 'Go to', route('privacy.center'), 'data privacy ra 10173'),
            $user->isStudent()
                ? $e('My progress', 'Go to', route('reports.student', $user), 'grades report')
                : $e('Reports', 'Go to', route('reports.index'), 'analytics'),
        ];
        if ($user->isStaff()) {
            $items[] = $e('New course', 'Create', route('courses.create'), 'add class subject');
        }
        if ($user->isAdmin()) {
            foreach ([['Users', 'admin.users.index', 'accounts students instructors'], ['Academic setup', 'admin.academic', 'departments programs terms semesters'],
                ['Audit log', 'admin.audit', 'history activity'], ['AI usage', 'admin.ai.usage', 'claude tutor'], ['Data privacy', 'admin.privacy', 'requests incidents dpo'],
                ['Trash', 'admin.trash', 'deleted restore']] as [$t, $r, $k]) {
                $items[] = $e($t, 'Administration', route($r), $k);
            }
            if ($user->isSuperAdmin()) {
                $items[] = $e('Settings', 'Administration', route('admin.settings'), 'grading scale school ai');
            }
        }

        foreach ($user->visibleCourses()->where('status', '!=', 'archived')->orderBy('code')->limit(60)->get(['id', 'code', 'title']) as $c) {
            foreach (self::COURSE_TABS as $route => $tab) {
                $items[] = $tab === 'Overview'
                    ? $e("{$c->code} · {$c->title}", 'Courses', route($route, $c), 'course')
                    : $e("{$c->code} {$tab}", 'Courses', route($route, $c), $c->title);
            }
        }

        return $items;
    }
}
