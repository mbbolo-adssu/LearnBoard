<?php

use App\Models\Assignment;
use App\Models\Quiz;
use App\Services\AutomationEngine;
use App\Support\Notify;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// #29 recurring and date-based automations
Artisan::command('automations:run', function (AutomationEngine $engine) {
    $this->info('Ran '.$engine->runScheduled().' automation(s).');
})->purpose('Run date-based and recurring board automations');

// #69 reminders: nudge students about work due in the next 24 hours that they have not submitted
Artisan::command('reminders:send', function () {
    $sent = 0;
    $window = [now(), now()->addDay()];
    foreach (Assignment::where('published', true)->whereBetween('due_at', $window)->with('course.students')->get() as $a) {
        $done = $a->submissions()->whereNotNull('submitted_at')->pluck('user_id');
        $todo = $a->course->students->whereNotIn('id', $done);
        Notify::send($todo, 'Due soon: '.$a->title, $a->course->code.' · due '.$a->due_at->format('M j, g:i A'), route('assignments.show', [$a->course, $a]), 'due', skipSelf: false);
        $sent += $todo->count();
    }
    foreach (Quiz::where('published', true)->whereBetween('due_at', $window)->with('course.students')->get() as $q) {
        $done = $q->attempts()->whereNotNull('submitted_at')->pluck('user_id');
        $todo = $q->course->students->whereNotIn('id', $done);
        Notify::send($todo, 'Quiz due soon: '.$q->title, $q->course->code.' · due '.$q->due_at->format('M j, g:i A'), route('quizzes.show', [$q->course, $q]), 'due', skipSelf: false);
        $sent += $todo->count();
    }
    $this->info("Sent {$sent} reminder(s).");
})->purpose('Remind students about work due within 24 hours');

// Scheduled announcements: notify people when their time comes
Artisan::command('announcements:publish', function () {
    $this->info('Published '.\App\Models\Announcement::publishDue().' scheduled announcement(s).');
})->purpose('Notify people about scheduled announcements that are now due');

Schedule::command('announcements:publish')->everyMinute();
Schedule::command('automations:run')->hourly();
Schedule::command('reminders:send')->dailyAt('07:00');
Schedule::command('model:prune')->daily();
Schedule::command('privacy:prune')->dailyAt('02:30');

// RA 10173 Sec. 11(e): keep personal data only as long as needed, using the retention periods in Settings
Artisan::command('privacy:prune', function (\App\Services\Privacy\Anonymizer $anonymizer) {
    $get = fn (string $key, string $default) => (int) \App\Models\Setting::get('privacy.'.$key, $default);
    $redacted = \App\Models\AiRequest::where('created_at', '<', now()->subDays($get('retention_ai_days', '180')))->where('prompt', '!=', '[redacted]')
        ->update(['prompt' => '[redacted]', 'response' => null]);
    $notifications = \Illuminate\Support\Facades\DB::table('notifications')->where('created_at', '<', now()->subDays($get('retention_notification_days', '180')))->delete();
    $audit = \App\Models\AuditLog::where('created_at', '<', now()->subYears($get('retention_audit_years', '5')))->delete();
    $tokens = \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('created_at', '<', now()->subDay())->delete();
    $erased = 0;
    if (($years = $get('retention_inactive_years', '0')) > 0) {
        \App\Models\User::whereNull('anonymized_at')->whereNotIn('role', ['super_admin'])
            ->where(fn ($q) => $q->where('last_login_at', '<', now()->subYears($years))->orWhere(fn ($q) => $q->whereNull('last_login_at')->where('created_at', '<', now()->subYears($years))))
            ->each(function (\App\Models\User $u) use ($anonymizer, &$erased) { $anonymizer->anonymize($u, 'Retention period for inactive accounts'); $erased++; });
    }
    $this->info("Redacted {$redacted} AI log(s), deleted {$notifications} notification(s), {$audit} audit entr(ies), {$tokens} reset token(s); erased {$erased} inactive account(s).");
})->purpose('Apply data retention periods (Data Privacy Act of 2012)');
