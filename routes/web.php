<?php

use App\Http\Controllers\Admin\AcademicController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\PrivacyAdminController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardItemController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ClassRecordController;
use App\Http\Controllers\ClassRecordImportController;
use App\Http\Controllers\ClassListController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscussionController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GradebookController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LiveSessionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', \App\Http\Controllers\HomeController::class)->name('home');

// Scheduled jobs for hosts without an always-on scheduler (Vercel Cron sends "Authorization: Bearer <CRON_SECRET>")
Route::get('/internal/cron', function (\Illuminate\Http\Request $request) {
    $secret = (string) config('learnboard.cron_secret');
    abort_unless($secret !== '' && hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 404);
    $ran = [];
    foreach (['announcements:publish', 'automations:run', 'reminders:send'] as $command) {
        $ran[$command] = \Illuminate\Support\Facades\Artisan::call($command);
    }

    return response()->json(['ok' => true, 'ran' => $ran]);
})->middleware('throttle:10,1')->name('internal.cron');

// Attendance QR codes link here; the code is checked before sign-in so a slow login does not make it expire
Route::get('a/{session}/{token}', [AttendanceController::class, 'scan'])->whereNumber('session')->where('token', '[a-f0-9]{12}')->middleware('throttle:30,1')->name('attendance.scan');

// Data Privacy Act of 2012 (RA 10173): public privacy notice
Route::get('privacy', [PrivacyController::class, 'notice'])->name('privacy.notice');

// Accounts (#1, #2)
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::get('auth/google', [\App\Http\Controllers\Auth\GoogleController::class, 'redirect'])->middleware('throttle:login')->name('auth.google');
    Route::get('auth/google/callback', [\App\Http\Controllers\Auth\GoogleController::class, 'callback'])->middleware('throttle:login')->name('auth.google.callback');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:login');
    Route::get('forgot-password', [PasswordController::class, 'showForgot'])->name('password.request');
    Route::post('forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:login')->name('password.email');
    Route::get('reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:login')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('email/verify', [AuthController::class, 'verifyNotice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verify'])->middleware('signed')->name('verification.verify');
    Route::post('email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification.send');

    // Two-factor (#90)
    Route::get('two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor/challenge', [TwoFactorController::class, 'verifyChallenge'])->middleware('throttle:login')->name('two-factor.verify');
    Route::get('two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('two-factor/setup', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
});

Route::middleware(['auth', 'twofactor', 'verified', 'privacy'])->group(function () {
    // Privacy center: acknowledgment, consent, data subject requests (RA 10173 Sec. 16-18)
    Route::get('privacy/acknowledge', [PrivacyController::class, 'acknowledgeForm'])->name('privacy.acknowledge');
    Route::post('privacy/acknowledge', [PrivacyController::class, 'acknowledge'])->name('privacy.acknowledge.store');
    Route::get('privacy/center', [PrivacyController::class, 'center'])->name('privacy.center');
    Route::post('privacy/consent', [PrivacyController::class, 'consent'])->name('privacy.consent');
    Route::post('privacy/requests', [PrivacyController::class, 'storeRequest'])->middleware('throttle:uploads')->name('privacy.requests.store');
    Route::get('privacy/export', [ProfileController::class, 'export'])->name('privacy.export');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('search', [DashboardController::class, 'search'])->name('search');

    // Profile, sessions, notification preferences (#3, #66, #92)
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::put('profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::delete('profile/sessions', [ProfileController::class, 'logoutOthers'])->name('profile.sessions.destroy');
    Route::delete('profile/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
    Route::get('profile/export', [ProfileController::class, 'export'])->name('profile.export');
    Route::get('profile/avatar/{user}', [ProfileController::class, 'avatar'])->name('profile.avatar');

    // Notifications (#65)
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

    // Offline mode: saved courses, work kept on the device until it can be sent
    Route::get('downloads', [OfflineController::class, 'index'])->name('offline.index');
    Route::get('offline/courses/{course}', [OfflineController::class, 'course'])->middleware('throttle:30,1')->name('offline.course');
    Route::get('offline/ping', [OfflineController::class, 'ping'])->middleware('throttle:60,1')->name('offline.ping');

    Route::get('calendar', [CalendarController::class, 'index'])->name('calendar');
    Route::post('calendar/feed/reset', [CalendarController::class, 'resetFeed'])->middleware('throttle:10,1')->name('calendar.feed.reset');
    Route::get('calendar/feed/{token}.ics', [CalendarController::class, 'ics'])->withoutMiddleware(['auth', 'twofactor', 'verified', 'privacy'])->name('calendar.ics');
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::post('announcements/read-all', [AnnouncementController::class, 'readAll'])->name('announcements.read-all');
    Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
    Route::get('announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
    Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::patch('announcements/{announcement}/pin', [AnnouncementController::class, 'pin'])->name('announcements.pin');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    // Courses (#33–#40) and enrollment (#13)
    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/create', [CourseController::class, 'create'])->name('courses.create');
    Route::post('courses', [CourseController::class, 'store'])->name('courses.store');
    Route::post('courses/join', [EnrollmentController::class, 'join'])->name('courses.join');
    Route::get('courses/{course}', [CourseController::class, 'show'])->name('courses.show');
    // Board tab: the course planner (the semester built from the course's content) and the instructor's to-dos
    Route::get('courses/{course}/board', [\App\Http\Controllers\PlannerController::class, 'show'])->name('courses.board');
    Route::post('courses/{course}/board/todos', [\App\Http\Controllers\PlannerController::class, 'storeTodo'])->name('planner.todos.store');
    Route::patch('courses/{course}/board/todos/{item}', [\App\Http\Controllers\PlannerController::class, 'toggleTodo'])->name('planner.todos.toggle');
    Route::delete('courses/{course}/board/todos/{item}', [\App\Http\Controllers\PlannerController::class, 'destroyTodo'])->name('planner.todos.destroy');
    // Team (group project) boards
    Route::post('courses/{course}/assignments/{assignment}/teams', [\App\Http\Controllers\TeamBoardController::class, 'store'])->name('teams.store');
    Route::post('boards/{board}/members', [\App\Http\Controllers\TeamBoardController::class, 'addMember'])->name('teams.members.store');
    Route::delete('boards/{board}/members/{user}', [\App\Http\Controllers\TeamBoardController::class, 'removeMember'])->name('teams.members.destroy');
    Route::get('courses/{course}/edit', [CourseController::class, 'edit'])->name('courses.edit');
    Route::put('courses/{course}', [CourseController::class, 'update'])->name('courses.update');
    Route::post('courses/{course}/clone', [CourseController::class, 'clone'])->name('courses.clone');
    Route::post('courses/{course}/archive', [CourseController::class, 'archive'])->name('courses.archive');
    Route::delete('courses/{course}', [CourseController::class, 'destroy'])->name('courses.destroy');
    Route::post('courses/{course}/evaluation', [CourseController::class, 'evaluate'])->name('courses.evaluate');

    Route::get('courses/{course}/people', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::post('courses/{course}/people', [EnrollmentController::class, 'store'])->name('enrollments.store');
    Route::put('courses/{course}/people/{enrollment}', [EnrollmentController::class, 'update'])->name('enrollments.update');
    Route::delete('courses/{course}/people/{enrollment}', [EnrollmentController::class, 'destroy'])->name('enrollments.destroy');
    Route::post('courses/{course}/sections', [EnrollmentController::class, 'storeSection'])->name('sections.store');
    Route::delete('courses/{course}/sections/{section}', [EnrollmentController::class, 'destroySection'])->name('sections.destroy');

    // Modules & lessons (#34, #35, #37, #39)
    Route::post('courses/{course}/modules', [LessonController::class, 'storeModule'])->name('modules.store');
    Route::put('courses/{course}/modules/{module}', [LessonController::class, 'updateModule'])->name('modules.update');
    Route::delete('courses/{course}/modules/{module}', [LessonController::class, 'destroyModule'])->name('modules.destroy');
    Route::get('courses/{course}/lessons/create', [LessonController::class, 'create'])->name('lessons.create');
    Route::post('courses/{course}/lessons', [LessonController::class, 'store'])->middleware('throttle:uploads')->name('lessons.store');
    Route::get('courses/{course}/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::get('courses/{course}/lessons/{lesson}/edit', [LessonController::class, 'edit'])->name('lessons.edit');
    Route::put('courses/{course}/lessons/{lesson}', [LessonController::class, 'update'])->middleware('throttle:uploads')->name('lessons.update');
    Route::delete('courses/{course}/lessons/{lesson}', [LessonController::class, 'destroy'])->name('lessons.destroy');
    Route::post('courses/{course}/lessons/{lesson}/complete', [LessonController::class, 'complete'])->middleware('offline.sync')->name('lessons.complete');

    // Assignments (#41–#43, #52)
    Route::get('courses/{course}/assignments', [AssignmentController::class, 'index'])->name('assignments.index');
    Route::get('courses/{course}/assignments/create', [AssignmentController::class, 'create'])->name('assignments.create');
    Route::post('courses/{course}/assignments', [AssignmentController::class, 'store'])->middleware('throttle:uploads')->name('assignments.store');
    Route::get('courses/{course}/assignments/{assignment}', [AssignmentController::class, 'show'])->name('assignments.show');
    Route::get('courses/{course}/assignments/{assignment}/edit', [AssignmentController::class, 'edit'])->name('assignments.edit');
    Route::put('courses/{course}/assignments/{assignment}', [AssignmentController::class, 'update'])->middleware('throttle:uploads')->name('assignments.update');
    Route::delete('courses/{course}/assignments/{assignment}', [AssignmentController::class, 'destroy'])->name('assignments.destroy');
    Route::post('courses/{course}/assignments/{assignment}/submit', [AssignmentController::class, 'submit'])->middleware(['throttle:uploads', 'offline.sync'])->name('assignments.submit');
    Route::put('courses/{course}/assignments/{assignment}/submissions/{submission}', [AssignmentController::class, 'grade'])->name('submissions.grade');

    // Quizzes (#44–#46)
    Route::get('courses/{course}/quizzes', [QuizController::class, 'index'])->name('quizzes.index');
    Route::post('courses/{course}/quizzes', [QuizController::class, 'store'])->name('quizzes.store');
    Route::get('courses/{course}/quizzes/{quiz}', [QuizController::class, 'show'])->name('quizzes.show');
    Route::put('courses/{course}/quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
    Route::delete('courses/{course}/quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');
    Route::post('courses/{course}/quizzes/{quiz}/questions', [QuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
    Route::put('courses/{course}/quizzes/{quiz}/questions/{question}', [QuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
    Route::delete('courses/{course}/quizzes/{quiz}/questions/{question}', [QuizController::class, 'destroyQuestion'])->name('quizzes.questions.destroy');
    Route::get('courses/{course}/quizzes/{quiz}/preview', [QuizController::class, 'preview'])->name('quizzes.preview');
    Route::patch('courses/{course}/quizzes/{quiz}/attempts/{attempt}/answer', [QuizController::class, 'answer'])->middleware('throttle:240,1')->name('quizzes.answer');
    Route::post('courses/{course}/quizzes/{quiz}/start', [QuizController::class, 'start'])->name('quizzes.start');
    Route::get('courses/{course}/quizzes/{quiz}/attempts/{attempt}', [QuizController::class, 'attempt'])->name('quizzes.attempt');
    Route::post('courses/{course}/quizzes/{quiz}/attempts/{attempt}', [QuizController::class, 'submit'])->name('quizzes.submit');

    // Grading (#50–#54)
    Route::get('courses/{course}/gradebook', [GradebookController::class, 'show'])->name('gradebook.show');
    Route::get('courses/{course}/gradebook/export', [GradebookController::class, 'export'])->name('gradebook.export');
    Route::put('courses/{course}/gradebook/weights', [GradebookController::class, 'weights'])->name('gradebook.weights');
    Route::get('courses/{course}/class-record', [ClassRecordController::class, 'index'])->name('class-record.show');
    Route::put('courses/{course}/class-record/score', [ClassRecordController::class, 'score'])->middleware('throttle:600,1')->name('class-record.score');
    Route::post('courses/{course}/class-record/columns', [ClassRecordController::class, 'addColumn'])->name('class-record.column')->middleware('throttle:60,1');
    Route::delete('courses/{course}/class-record/columns/{assignment}', [ClassRecordController::class, 'removeColumn'])->name('class-record.column.remove');
    Route::get('courses/{course}/class-record/import', [ClassRecordImportController::class, 'create'])->name('class-record.import');
    Route::get('courses/{course}/class-record/template.xlsx', [ClassRecordImportController::class, 'template'])->name('class-record.template');
    Route::post('courses/{course}/class-record/import', [ClassRecordImportController::class, 'preview'])->middleware('throttle:20,1')->name('class-record.import.preview');
    Route::get('courses/{course}/class-record/import/{token}', [ClassRecordImportController::class, 'review'])->name('class-record.import.review');
    Route::post('courses/{course}/class-record/import/{token}', [ClassRecordImportController::class, 'confirm'])->name('class-record.import.confirm');
    Route::delete('courses/{course}/class-record/import/{token}', [ClassRecordImportController::class, 'discard'])->name('class-record.import.discard');
    Route::get('courses/{course}/class-record.xlsx', [ClassRecordController::class, 'export'])->name('class-record.export');
    Route::put('courses/{course}/gradebook/mark', [GradebookController::class, 'mark'])->name('gradebook.mark');
    Route::post('courses/{course}/gradebook/lock', [GradebookController::class, 'lock'])->name('gradebook.lock');


    // Class lists and grade sheets in the registrar's format
    Route::get('class-lists/template', [ClassListController::class, 'template'])->name('class-lists.template');
    Route::get('class-lists/import', [ClassListController::class, 'create'])->name('class-lists.create');
    Route::post('class-lists/import', [ClassListController::class, 'preview'])->middleware('throttle:20,1')->name('class-lists.preview');
    Route::get('class-lists/import/{token}', [ClassListController::class, 'review'])->name('class-lists.review');
    Route::post('class-lists/import/{token}', [ClassListController::class, 'confirm'])->name('class-lists.confirm');
    Route::delete('class-lists/import/{token}', [ClassListController::class, 'discard'])->name('class-lists.discard');
    Route::get('courses/{course}/grade-sheet', [ClassListController::class, 'show'])->name('grade-sheet.show');
    Route::get('courses/{course}/grade-sheet.xlsx', [ClassListController::class, 'export'])->name('grade-sheet.export');
    Route::put('courses/{course}/grade-sheet', [ClassListController::class, 'details'])->name('grade-sheet.details');

    // Attendance (#55)
    Route::get('courses/{course}/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('courses/{course}/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::get('courses/{course}/attendance/{session}', [AttendanceController::class, 'edit'])->name('attendance.edit');
    Route::put('courses/{course}/attendance/{session}', [AttendanceController::class, 'update'])->name('attendance.update');
    Route::delete('courses/{course}/attendance/{session}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
    Route::post('courses/{course}/attendance/{session}/check-in', [AttendanceController::class, 'openCheckin'])->name('attendance.open');
    Route::delete('courses/{course}/attendance/{session}/check-in', [AttendanceController::class, 'closeCheckin'])->name('attendance.close');
    Route::get('courses/{course}/attendance/{session}/live', [AttendanceController::class, 'live'])->middleware('throttle:120,1')->name('attendance.live');
    Route::post('courses/{course}/check-in', [AttendanceController::class, 'checkInWithCode'])->middleware('throttle:10,1')->name('attendance.code');
    Route::get('check-in/{session}', [AttendanceController::class, 'completeCheckin'])->whereNumber('session')->name('attendance.checkin');

    // Online classes (#56–#59)
    Route::post('courses/{course}/live', [LiveSessionController::class, 'store'])->name('live.store');
    Route::put('courses/{course}/live/{live}', [LiveSessionController::class, 'update'])->name('live.update');
    Route::delete('courses/{course}/live/{live}', [LiveSessionController::class, 'destroy'])->name('live.destroy');
    Route::get('courses/{course}/live/{live}/join', [LiveSessionController::class, 'join'])->name('live.join');

    // Discussion (#64)
    Route::get('courses/{course}/discussions', [DiscussionController::class, 'index'])->name('discussions.index');
    Route::post('courses/{course}/discussions', [DiscussionController::class, 'store'])->name('discussions.store');
    Route::get('courses/{course}/discussions/{thread}', [DiscussionController::class, 'show'])->name('discussions.show');
    Route::post('courses/{course}/discussions/{thread}/posts', [DiscussionController::class, 'reply'])->name('discussions.reply');
    Route::post('courses/{course}/discussions/{thread}/pin', [DiscussionController::class, 'pin'])->name('discussions.pin');
    Route::delete('courses/{course}/discussions/{thread}', [DiscussionController::class, 'destroy'])->name('discussions.destroy');

    // AI (#115, #120, #125)
    Route::get('courses/{course}/tutor', [AiController::class, 'tutor'])->name('ai.tutor');
    Route::post('courses/{course}/tutor', [AiController::class, 'ask'])->middleware('throttle:ai')->name('ai.ask');
    Route::delete('courses/{course}/tutor', [AiController::class, 'reset'])->name('ai.reset');
    Route::post('courses/{course}/quizzes/{quiz}/generate', [AiController::class, 'generateQuiz'])->middleware('throttle:ai')->name('ai.quiz');
    Route::post('ai/draft', [AiController::class, 'draft'])->middleware('throttle:ai')->name('ai.draft');

    // Boards (#16–#27)
    Route::get('boards', [BoardController::class, 'index'])->name('boards.index');
    Route::post('boards', [BoardController::class, 'store'])->name('boards.store');
    Route::get('boards/{board}', [BoardController::class, 'show'])->name('boards.show');
    Route::put('boards/{board}', [BoardController::class, 'update'])->name('boards.update');
    Route::delete('boards/{board}', [BoardController::class, 'destroy'])->name('boards.destroy');
    Route::post('boards/{board}/duplicate', [BoardController::class, 'duplicate'])->name('boards.duplicate');
    Route::post('boards/{board}/columns', [BoardController::class, 'storeColumn'])->name('boards.columns.store');
    Route::put('boards/{board}/columns/{column}', [BoardController::class, 'updateColumn'])->name('boards.columns.update');
    Route::delete('boards/{board}/columns/{column}', [BoardController::class, 'destroyColumn'])->name('boards.columns.destroy');
    Route::post('boards/{board}/groups', [BoardController::class, 'storeGroup'])->name('boards.groups.store');
    Route::put('boards/{board}/groups/{group}', [BoardController::class, 'updateGroup'])->name('boards.groups.update');
    Route::delete('boards/{board}/groups/{group}', [BoardController::class, 'destroyGroup'])->name('boards.groups.destroy');
    Route::post('boards/{board}/views', [BoardController::class, 'saveView'])->name('boards.views.store');
    Route::delete('boards/{board}/views/{view}', [BoardController::class, 'destroyView'])->name('boards.views.destroy');

    Route::post('boards/{board}/items', [BoardItemController::class, 'store'])->name('items.store');
    Route::post('boards/{board}/items/bulk', [BoardItemController::class, 'bulk'])->name('items.bulk');
    Route::put('boards/{board}/items/{item}', [BoardItemController::class, 'update'])->name('items.update');
    Route::patch('boards/{board}/items/{item}/value', [BoardItemController::class, 'value'])->name('items.value');
    Route::patch('boards/{board}/items/{item}/move', [BoardItemController::class, 'move'])->name('items.move');
    Route::delete('boards/{board}/items/{item}', [BoardItemController::class, 'destroy'])->name('items.destroy');
    Route::post('boards/{board}/items/{item}/restore', [BoardItemController::class, 'restore'])->withTrashed()->name('items.restore');
    Route::post('boards/{board}/items/{item}/updates', [BoardItemController::class, 'comment'])->middleware('throttle:uploads')->name('items.comment');

    // Automations (#28–#31)
    Route::get('boards/{board}/automations', [AutomationController::class, 'index'])->name('automations.index');
    Route::post('boards/{board}/automations', [AutomationController::class, 'store'])->name('automations.store');
    Route::post('boards/{board}/automations/recipe', [AutomationController::class, 'recipe'])->name('automations.recipe');
    Route::post('boards/{board}/automations/{automation}/toggle', [AutomationController::class, 'toggle'])->name('automations.toggle');
    Route::delete('boards/{board}/automations/{automation}', [AutomationController::class, 'destroy'])->name('automations.destroy');

    // Private file downloads (#95)
    Route::get('files/{type}/{id}', [FileController::class, 'download'])->name('files.download');
    Route::get('files/{type}/{id}/preview', [FileController::class, 'preview'])->middleware('throttle:60,1')->name('files.preview');

    // Reports (#74–#79)
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/student/{student}', [ReportController::class, 'student'])->name('reports.student');
    Route::get('reports/course/{course}', [ReportController::class, 'course'])->name('reports.course');
    Route::get('reports/attendance', [ReportController::class, 'attendance'])->name('reports.attendance');
    Route::get('reports/enrollment', [ReportController::class, 'enrollment'])->middleware('role:super_admin,admin')->name('reports.enrollment');

    // Administration
    Route::middleware('role:super_admin,admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::post('users/import', [UserController::class, 'import'])->name('users.import');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/status', [UserController::class, 'status'])->name('users.status');
        Route::post('users/{user}/children', [UserController::class, 'linkChild'])->name('users.children');
        Route::post('users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('academic', [AcademicController::class, 'index'])->name('academic');
        Route::post('academic/departments', [AcademicController::class, 'storeDepartment'])->name('departments.store');
        Route::delete('academic/departments/{department}', [AcademicController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('academic/programs', [AcademicController::class, 'storeProgram'])->name('programs.store');
        Route::delete('academic/programs/{program}', [AcademicController::class, 'destroyProgram'])->name('programs.destroy');
        Route::post('academic/terms', [AcademicController::class, 'storeTerm'])->name('terms.store');
        Route::post('academic/terms/{term}/current', [AcademicController::class, 'currentTerm'])->name('terms.current');
        Route::delete('academic/terms/{term}', [AcademicController::class, 'destroyTerm'])->name('terms.destroy');

        Route::get('audit', [AuditLogController::class, 'index'])->name('audit');
        Route::get('audit/export', [AuditLogController::class, 'export'])->name('audit.export');
        Route::get('ai-usage', [SettingsController::class, 'aiUsage'])->name('ai.usage');
        Route::get('trash', [SettingsController::class, 'trash'])->name('trash');

        // Data Protection Officer tools
        Route::get('privacy', [PrivacyAdminController::class, 'index'])->name('privacy');
        Route::get('privacy/ropa.csv', [PrivacyAdminController::class, 'ropa'])->name('privacy.ropa');
        Route::get('privacy/requests/{dsr}', [PrivacyAdminController::class, 'showRequest'])->name('privacy.requests.show');
        Route::put('privacy/requests/{dsr}', [PrivacyAdminController::class, 'updateRequest'])->name('privacy.requests.update');
        Route::post('privacy/incidents', [PrivacyAdminController::class, 'storeIncident'])->name('privacy.incidents.store');
        Route::get('privacy/incidents/{incident}', [PrivacyAdminController::class, 'showIncident'])->name('privacy.incidents.show');
        Route::put('privacy/incidents/{incident}', [PrivacyAdminController::class, 'updateIncident'])->name('privacy.incidents.update');
        Route::post('privacy/incidents/{incident}/notify', [PrivacyAdminController::class, 'notifyIncident'])->name('privacy.incidents.notify');
        Route::post('trash/{type}/{id}', [SettingsController::class, 'restore'])->name('trash.restore');
    });

    Route::middleware('role:super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
