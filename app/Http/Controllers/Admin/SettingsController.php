<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\Setting;
use App\Models\User;
use App\Support\Grades;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #103 system settings, #108–#111 AI settings, usage and audit, #100 trash and restore. */
class SettingsController extends Controller
{
    private const TRASH = ['course' => Course::class, 'board' => Board::class, 'assignment' => Assignment::class, 'quiz' => Quiz::class];

    public function edit()
    {
        return view('admin.settings', [
            'values' => [
                'school_name' => Setting::get('school.name', 'Agusan del Sur State University'),
                'school_address' => Setting::get('school.address', 'Bunawan, Agusan del Sur'),
                'school_website' => Setting::get('school.website', 'http://adssu.edu.ph'),
                'school_email' => Setting::get('school.email', 'op@adssu.edu.ph'),
                'passing_percent' => Setting::get('grading.passing_percent', '75'),
                'base_percent' => Setting::get('grading.base_percent', '50'),
                'allow_registration' => Setting::get('auth.allow_registration', '1'),
                'scale' => Setting::get('grading.scale', Grades::DEFAULT_SCALE),
                'ai_enabled' => Setting::get('ai.enabled', '0'),
                'ai_has_key' => (bool) (Setting::get('ai.api_key') ?: config('learnboard.ai.api_key')),
                'ai_model' => Setting::get('ai.model', config('learnboard.ai.model')),
                'ai_roles' => explode(',', Setting::get('ai.roles', 'super_admin,admin,instructor,student')),
                'ai_daily' => Setting::get('ai.daily_user_limit', '50'),
                'ai_budget' => Setting::get('ai.monthly_budget_usd', '0'),
                'dpo_name' => Setting::get('privacy.dpo_name', 'Data Protection Officer'),
                'dpo_email' => Setting::get('privacy.dpo_email', ''),
                'dpo_phone' => Setting::get('privacy.dpo_phone', ''),
                'pic_address' => Setting::get('privacy.pic_address', ''),
                'notice_extra' => Setting::get('privacy.notice_extra', ''),
                'notice_version' => \App\Support\Privacy::noticeVersion(),
                'ret_ai' => Setting::get('privacy.retention_ai_days', '180'),
                'ret_notifications' => Setting::get('privacy.retention_notification_days', '180'),
                'ret_audit' => Setting::get('privacy.retention_audit_years', '5'),
                'ret_inactive' => Setting::get('privacy.retention_inactive_years', '0'),
                'response_days' => Setting::get('privacy.response_days', '15'),
                'tfa_roles' => User::twoFactorRoles(),
            ],
            'tfaCounts' => User::query()->where('status', 'active')->selectRaw('role, count(*) as total, sum(case when two_factor_confirmed_at is not null then 1 else 0 end) as on_count')->groupBy('role')->get()->keyBy('role'),
            'models' => ['claude-opus-5-5' => 'Claude Opus 5.5 (default, most capable)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (faster, lower cost)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (fastest, lowest cost)'],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:150'],
            'school_address' => ['nullable', 'string', 'max:200'],
            'school_website' => ['nullable', 'string', 'max:150'],
            'school_email' => ['nullable', 'email', 'max:150'],
            'passing_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'base_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'scale' => ['required', 'string', 'max:500', 'regex:/^([^:\r\n]+:\s*\d+(\.\d+)?\s*(\r?\n|$))+$/'],
            'ai_api_key' => ['nullable', 'string', 'max:300'],
            'ai_model' => ['required', Rule::in(['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'])],
            'ai_roles' => ['nullable', 'array'],
            'ai_roles.*' => [Rule::in(array_keys(User::ROLES))],
            'ai_daily' => ['required', 'integer', 'min:0', 'max:10000'],
            'ai_budget' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'dpo_name' => ['required', 'string', 'max:150'],
            'dpo_email' => ['nullable', 'email', 'max:190'],
            'dpo_phone' => ['nullable', 'string', 'max:50'],
            'pic_address' => ['nullable', 'string', 'max:300'],
            'notice_extra' => ['nullable', 'string', 'max:5000'],
            'ret_ai' => ['required', 'integer', 'min:1', 'max:3650'],
            'ret_notifications' => ['required', 'integer', 'min:7', 'max:3650'],
            'ret_audit' => ['required', 'integer', 'min:1', 'max:50'],
            'ret_inactive' => ['required', 'integer', 'min:0', 'max:50'],
            'response_days' => ['required', 'integer', 'min:1', 'max:90'],
            'tfa_roles' => ['nullable', 'array'],
            'tfa_roles.*' => [Rule::in(array_keys(User::ROLES))],
        ], ['scale.regex' => 'Write one grade per line, like “A:93” or “1.00:97”.']);

        Setting::put('school.name', $data['school_name']);
        $tfaBefore = User::twoFactorRoles();
        $tfaAfter = array_values(array_intersect(array_keys(User::ROLES), $data['tfa_roles'] ?? []));
        if ($tfaAfter !== $tfaBefore) {
            Setting::put('security.2fa_roles', implode(',', $tfaAfter));
            AuditLog::record('security.2fa_policy_changed', null, ['from' => $tfaBefore, 'to' => $tfaAfter]);
        }
        Setting::put('auth.allow_registration', $request->boolean('allow_registration') ? '1' : '0');
        Setting::put('grading.scale', trim($data['scale']));
        Setting::put('grading.passing_percent', (string) (float) $data['passing_percent']);
        Setting::put('grading.base_percent', (string) (float) $data['base_percent']);
        foreach (['address', 'website', 'email'] as $k) {
            Setting::put('school.'.$k, (string) ($data['school_'.$k] ?? ''));
        }
        Setting::put('ai.enabled', $request->boolean('ai_enabled') ? '1' : '0');
        Setting::put('ai.model', $data['ai_model']);
        Setting::put('ai.roles', implode(',', $data['ai_roles'] ?? []));
        Setting::put('ai.daily_user_limit', (string) $data['ai_daily']);
        Setting::put('ai.monthly_budget_usd', (string) $data['ai_budget']);
        foreach (['dpo_name' => 'dpo_name', 'dpo_email' => 'dpo_email', 'dpo_phone' => 'dpo_phone', 'pic_address' => 'pic_address', 'notice_extra' => 'notice_extra',
            'ret_ai' => 'retention_ai_days', 'ret_notifications' => 'retention_notification_days', 'ret_audit' => 'retention_audit_years', 'ret_inactive' => 'retention_inactive_years', 'response_days' => 'response_days'] as $field => $key) {
            Setting::put('privacy.'.$key, (string) ($data[$field] ?? ''));
        }
        if ($request->boolean('notice_publish')) {
            $version = now()->format('Y-m-d.Hi');
            Setting::put('privacy.notice_version', $version);
            AuditLog::record('privacy.notice_published', null, ['version' => $version]);
        }
        if ($request->filled('ai_api_key')) {
            Setting::put('ai.api_key', trim($data['ai_api_key']));
        }
        if ($request->boolean('ai_clear_key')) {
            Setting::put('ai.api_key', null);
        }
        AuditLog::record('settings.updated', null, ['ai_enabled' => $request->boolean('ai_enabled'), 'ai_model' => $data['ai_model'], 'key_changed' => $request->filled('ai_api_key') || $request->boolean('ai_clear_key')]);

        return back()->with('status', 'Settings saved.');
    }

    public function aiUsage(Request $request)
    {
        $since = $request->date('from') ?? now()->startOfMonth();
        $base = AiRequest::where('created_at', '>=', $since);

        return view('admin.ai-usage', [
            'since' => $since,
            'totals' => (clone $base)->selectRaw('count(*) requests, sum(input_tokens) input_tokens, sum(output_tokens) output_tokens, sum(cost_usd) cost')->first(),
            'byFeature' => (clone $base)->selectRaw('feature, count(*) n, sum(cost_usd) cost')->groupBy('feature')->get(),
            'byUser' => (clone $base)->selectRaw('user_id, count(*) n, sum(cost_usd) cost')->groupBy('user_id')->orderByDesc('cost')->with('user:id,name,role')->limit(15)->get(),
            'byCourse' => (clone $base)->whereNotNull('course_id')->selectRaw('course_id, count(*) n, sum(cost_usd) cost')->groupBy('course_id')->orderByDesc('cost')->with('course:id,code')->limit(15)->get(),
            'log' => AiRequest::with('user:id,name', 'course:id,code')->latest()->paginate(25)->withQueryString(),
        ]);
    }

    public function trash()
    {
        $items = collect(self::TRASH)->map(fn ($class) => $class::onlyTrashed()->latest('deleted_at')->limit(50)->get());
        $items['user'] = User::onlyTrashed()->latest('deleted_at')->limit(50)->get();

        return view('admin.trash', ['items' => $items]);
    }

    public function restore(string $type, int $id)
    {
        $class = $type === 'user' ? User::class : (self::TRASH[$type] ?? abort(404));
        $model = $class::onlyTrashed()->findOrFail($id);
        $model->restore();
        AuditLog::record($type.'.restored', $model);

        return back()->with('status', 'Restored.');
    }
}
