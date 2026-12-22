<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Public landing page. Shows only school-wide totals: no names or personal data. */
class HomeController extends Controller
{
    public function __invoke()
    {
        if (auth()->check()) {
            return redirect()->route('dashboard');
        }
        $stats = Cache::remember('landing.stats', 600, fn () => [
            'courses' => Course::where('status', 'active')->count(),
            'students' => User::where('role', 'student')->where('status', 'active')->count(),
            'lessons' => Lesson::count(),
            'quizzes' => QuizAttempt::whereNotNull('submitted_at')->count(),
            'checkins' => AttendanceRecord::whereIn('status', ['present', 'late'])->count(),
        ]);

        return view('welcome', [
            'stats' => $stats,
            'canRegister' => Setting::get('auth.allow_registration', '1') === '1',
        ]);
    }
}
