<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public const NOTIFICATION_KINDS = ['due' => 'Due dates and reminders', 'grade' => 'Grades and feedback', 'announcement' => 'Announcements', 'message' => 'Comments and @mentions', 'board' => 'Board assignments', 'automation' => 'Automation alerts'];

    public function edit(Request $request)
    {
        $sessions = DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get();

        return view('profile.edit', ['user' => $request->user(), 'sessions' => $sessions, 'kinds' => self::NOTIFICATION_KINDS]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'timezone'],
            'avatar' => ['nullable', 'image', 'max:2048'],
        ]);
        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) {
                \App\Support\Uploads::disk()->delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars', \App\Support\Uploads::diskName());
        }
        unset($data['avatar']);
        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Profile saved.');
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $request->input('password')]);
        AuditLog::record('password.changed', $request->user());

        return back()->with('status', 'Password changed.');
    }

    public function notifications(Request $request)
    {
        $prefs = ['app' => $request->boolean('app'), 'email' => $request->boolean('email')];
        foreach (array_keys(self::NOTIFICATION_KINDS) as $kind) {
            $prefs['app_'.$kind] = $request->boolean('app_'.$kind);
            $prefs['email_'.$kind] = $request->boolean('email_'.$kind);
        }
        $request->user()->update(['notification_prefs' => $prefs]);

        return back()->with('status', 'Notification settings saved.');
    }

    public function logoutOthers(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password']]);
        Auth::logoutOtherDevices($request->input('password'));
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        AuditLog::record('sessions.revoked', $request->user());

        return back()->with('status', 'Signed out of all other devices.');
    }

    /** #99 personal data export */
    public function export(Request $request)
    {
        $user = $request->user()->load('enrollments.course:id,code,title');
        $data = [
            'about' => 'Your personal data held in LearnBoard (Data Privacy Act of 2012, Sec. 16(c) access and Sec. 18 data portability). Generated '.now()->toIso8601String(),
            'profile' => $user->only('name', 'last_name', 'first_name', 'middle_initial', 'sex', 'year_section', 'email', 'role', 'student_number', 'phone', 'timezone', 'is_minor', 'created_at', 'last_login_at', 'privacy_ack_version', 'privacy_ack_at'),
            'guardians' => $user->guardians()->get(['users.name', 'users.email'])->map->only('name', 'email'),
            'children' => $user->children()->get(['users.name', 'users.email'])->map->only('name', 'email'),
            'consents' => \App\Models\ConsentRecord::where('user_id', $user->id)->orderBy('id')->get(['purpose', 'version', 'granted', 'given_by', 'created_at']),
            'privacy_requests' => \App\Models\PrivacyRequest::where('user_id', $user->id)->get(['reference', 'type', 'details', 'status', 'response', 'created_at', 'resolved_at']),
            'enrollments' => $user->enrollments->map(fn ($e) => ['course' => $e->course?->code.' '.$e->course?->title, 'since' => $e->created_at]),
            'submissions' => \App\Models\Submission::where('user_id', $user->id)->with('assignment:id,title')->get()->map(fn ($s) => ['assignment' => $s->assignment?->title, 'submitted_at' => $s->submitted_at, 'score' => $s->score, 'feedback' => $s->feedback]),
            'quiz_attempts' => \App\Models\QuizAttempt::where('user_id', $user->id)->with('quiz:id,title')->get()->map(fn ($a) => ['quiz' => $a->quiz?->title, 'score' => $a->score, 'max' => $a->max_score, 'submitted_at' => $a->submitted_at]),
            'attendance' => \App\Models\AttendanceRecord::where('user_id', $user->id)->with('session:id,held_on,course_id')->get()->map(fn ($r) => ['date' => $r->session?->held_on, 'status' => $r->status]),
            'lessons_completed' => \Illuminate\Support\Facades\DB::table('lesson_completions')->join('lessons', 'lessons.id', '=', 'lesson_completions.lesson_id')->where('user_id', $user->id)->get(['lessons.title', 'lesson_completions.completed_at']),
            'discussion_posts' => \Illuminate\Support\Facades\DB::table('discussion_posts')->where('user_id', $user->id)->whereNull('deleted_at')->get(['body', 'created_at']),
            'board_comments' => \Illuminate\Support\Facades\DB::table('board_item_updates')->where('user_id', $user->id)->get(['body', 'file_name', 'created_at']),
            'ai_requests' => \App\Models\AiRequest::where('user_id', $user->id)->get(['feature', 'prompt', 'response', 'created_at']),
            'sign_in_history' => AuditLog::where('user_id', $user->id)->whereIn('action', ['login', 'logout', 'login.failed'])->latest('id')->limit(100)->get(['action', 'ip_address', 'created_at']),
        ];
        AuditLog::record('privacy.export', $user);

        return response()->json($data, 200, ['Content-Disposition' => 'attachment; filename="learnboard-my-data.json"'], JSON_PRETTY_PRINT);
    }

    public function avatar(User $user)
    {
        abort_unless($user->avatar_path && \App\Support\Uploads::disk()->exists($user->avatar_path), 404);

        return \App\Support\Uploads::disk()->response($user->avatar_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
