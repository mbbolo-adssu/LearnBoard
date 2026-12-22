<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BreachIncident;
use App\Models\ConsentRecord;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\Privacy\Anonymizer;
use App\Support\Csv;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Data Protection Officer tools: requests, breach register, records of processing, consent overview. */
class PrivacyAdminController extends Controller
{
    public function index()
    {
        return view('admin.privacy.index', [
            'requests' => PrivacyRequest::with('user:id,name,email')->orderByRaw("status in ('completed','denied')")->orderBy('due_at')->limit(50)->get(),
            'incidents' => BreachIncident::latest('discovered_at')->get(),
            'consents' => [
                'notice' => User::whereNotNull('privacy_ack_version')->where('privacy_ack_version', \App\Support\Privacy::noticeVersion())->count(),
                'users' => User::where('status', 'active')->count(),
                'ai' => ConsentRecord::where('purpose', 'ai')->whereIn('id', ConsentRecord::selectRaw('max(id)')->where('purpose', 'ai')->groupBy('user_id'))->where('granted', true)->count(),
                'minors' => User::where('is_minor', true)->count(),
            ],
            'activities' => config('privacy.activities'),
            'types' => config('privacy.request_types'),
        ]);
    }

    public function showRequest(PrivacyRequest $dsr)
    {
        return view('admin.privacy.request', ['pr' => $dsr->load('user', 'handler'), 'types' => config('privacy.request_types')]);
    }

    public function updateRequest(Request $http, PrivacyRequest $dsr, Anonymizer $anonymizer)
    {
        $request = $dsr;
        $data = $http->validate([
            'status' => ['required', Rule::in(array_keys(PrivacyRequest::STATUSES))],
            'response' => ['nullable', 'string', 'max:5000'],
            'action' => ['nullable', Rule::in(['anonymize', 'block'])],
        ]);
        $subject = $request->user;
        if (($data['action'] ?? null) && $subject && ! $subject->anonymized_at) {
            abort_if($subject->isSuperAdmin() || $subject->id === $http->user()->id, 422, 'This account cannot be erased from here.');
            if ($data['action'] === 'anonymize') {
                $anonymizer->anonymize($subject, 'Request '.$request->reference);
            } else {
                $subject->update(['status' => 'inactive']);
                AuditLog::record('privacy.blocked', $subject, ['request' => $request->reference]);
            }
        }
        $done = in_array($data['status'], ['completed', 'denied'], true);
        $request->update($data + ['handled_by' => $http->user()->id, 'resolved_at' => $done ? ($request->resolved_at ?? now()) : null]);
        AuditLog::record('privacy.request_'.$data['status'], $request);
        if ($done && $subject && ! $subject->fresh()?->anonymized_at && $subject->status === 'active') {
            Notify::send($subject, 'Your privacy request '.$request->reference.' is '.$data['status'], (string) $data['response'], route('privacy.center'), 'message');
        }

        return back()->with('status', 'Request updated.');
    }

    public function storeIncident(Request $request)
    {
        $incident = BreachIncident::create($this->validatedIncident($request) + ['reported_by' => $request->user()->id, 'status' => 'open']);
        AuditLog::record('privacy.breach_logged', $incident);

        return redirect()->route('admin.privacy.incidents.show', $incident)->with('status', 'Incident logged. The 72-hour notification clock started at the time of discovery.');
    }

    public function showIncident(BreachIncident $incident)
    {
        return view('admin.privacy.incident', ['incident' => $incident->load('reporter')]);
    }

    public function updateIncident(Request $request, BreachIncident $incident)
    {
        $data = $this->validatedIncident($request) + $request->validate([
            'status' => ['required', Rule::in(array_keys(BreachIncident::STATUSES))],
            'npc_notified_at' => ['nullable', 'date'],
        ]);
        $incident->update($data);
        AuditLog::record('privacy.breach_updated', $incident, ['status' => $incident->status]);

        return back()->with('status', 'Incident saved.');
    }

    /** Notify affected data subjects in-app and by email (Circular 16-03). */
    public function notifyIncident(Request $request, BreachIncident $incident)
    {
        $data = $request->validate([
            'emails' => ['required', 'string', 'max:50000'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        $emails = collect(preg_split('/[\s,;]+/', strtolower($data['emails'])))->filter()->unique();
        $users = $emails->contains('all') ? User::where('status', 'active')->get() : User::whereIn('email', $emails)->get();
        Notify::send($users, 'Important notice about your personal data', $data['message'], route('privacy.notice'), 'announcement', skipSelf: false);
        $incident->update(['subjects_notified_at' => $incident->subjects_notified_at ?? now()]);
        AuditLog::record('privacy.breach_subjects_notified', $incident, ['count' => $users->count()]);

        return back()->with('status', 'Notified '.$users->count().' person(s).');
    }

    public function ropa()
    {
        return Csv::download('record-of-processing-activities.csv', ['Activity', 'Purpose', 'Data subjects', 'Personal data', 'Sensitive', 'Legal basis', 'Recipients', 'Retention'],
            collect(config('privacy.activities'))->map(fn ($a) => [$a['name'], $a['purpose'], $a['subjects'], $a['data'], $a['sensitive'] ? 'Yes' : 'No', $a['basis'], $a['recipients'], $a['retention']]));
    }

    private function validatedIncident(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'],
            'discovered_at' => ['required', 'date'],
            'occurred_at' => ['nullable', 'date'],
            'data_involved' => ['nullable', 'string', 'max:2000'],
            'affected_count' => ['nullable', 'integer', 'min:0'],
            'cause' => ['nullable', 'string', 'max:5000'],
            'measures' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['involves_sensitive'] = $request->boolean('involves_sensitive');
        $data['affected_count'] = (int) ($data['affected_count'] ?? 0);

        return $data;
    }
}
