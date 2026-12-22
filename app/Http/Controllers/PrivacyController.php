<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Support\Notify;
use App\Support\Privacy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Data subject side of RA 10173: notice (Sec. 16(a)), consent (Sec. 12(a)), rights requests (Sec. 16–18). */
class PrivacyController extends Controller
{
    public function notice()
    {
        return view('privacy.notice', ['dpo' => Privacy::dpo(), 'version' => Privacy::noticeVersion(), 'activities' => config('privacy.activities')]);
    }

    public function acknowledgeForm(Request $request)
    {
        if (! Privacy::needsAcknowledgement($request->user())) {
            return redirect()->route('dashboard');
        }

        return view('privacy.acknowledge', ['dpo' => Privacy::dpo(), 'version' => Privacy::noticeVersion(), 'activities' => config('privacy.activities'), 'updated' => $request->user()->privacy_ack_version !== null]);
    }

    public function acknowledge(Request $request)
    {
        $request->validate(['acknowledge' => ['accepted']], ['acknowledge.accepted' => 'Tick the box to confirm you have read the privacy notice.']);
        $user = $request->user();
        Privacy::acknowledge($user);
        if ($request->boolean('ai_consent') && ! $user->is_minor) {
            Privacy::record($user, 'ai', true);
        }

        return redirect()->intended(route('dashboard'))->with('status', 'Thanks. You can change your choices any time in the Privacy center.');
    }

    public function center(Request $request)
    {
        $user = $request->user();
        $people = collect([$user])->merge($user->children()->where('is_minor', true)->get());

        return view('privacy.center', [
            'user' => $user,
            'people' => $people->map(fn (User $p) => [
                'user' => $p,
                'consents' => collect(Privacy::PURPOSES)->map(fn ($label, $purpose) => [
                    'label' => $label,
                    'granted' => Privacy::hasConsent($p, $purpose),
                    'latest' => Privacy::latest($p, $purpose),
                    'canDecide' => Privacy::canDecide($user, $p) && ! ($p->is_minor && $p->id === $user->id),
                ]),
            ]),
            'history' => \App\Models\ConsentRecord::where('user_id', $user->id)->with('giver:id,name')->latest('id')->limit(20)->get(),
            'requests' => PrivacyRequest::where('user_id', $user->id)->latest()->get(),
            'types' => config('privacy.request_types'),
            'dpo' => Privacy::dpo(),
            'version' => Privacy::noticeVersion(),
        ]);
    }

    public function consent(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'purpose' => ['required', Rule::in(array_keys(Privacy::PURPOSES))],
            'granted' => ['required', 'boolean'],
        ]);
        $subject = User::findOrFail($data['user_id']);
        abort_unless(Privacy::canDecide($request->user(), $subject) && ! ($subject->is_minor && $subject->id === $request->user()->id), 403, 'A parent or guardian decides this for students under 18.');
        Privacy::record($subject, $data['purpose'], (bool) $data['granted'], $request->user());
        AuditLog::record('privacy.consent_'.($data['granted'] ? 'granted' : 'withdrawn'), $subject, ['purpose' => $data['purpose'], 'by' => $request->user()->id]);

        return back()->with('status', $data['granted'] ? 'Consent given.' : 'Consent withdrawn. This takes effect right away.');
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('privacy.request_types')))],
            'details' => ['required', 'string', 'max:5000'],
        ]);
        $days = (int) Privacy::setting('response_days', '15');
        $pr = PrivacyRequest::create($data + ['user_id' => $request->user()->id, 'status' => 'open', 'due_at' => now()->addWeekdays($days)]);
        AuditLog::record('privacy.request_filed', $pr, ['type' => $pr->type]);
        Notify::send(User::whereIn('role', ['super_admin', 'admin'])->where('status', 'active')->get(), 'New data privacy request '.$pr->reference, ucfirst($pr->type).' request from '.$request->user()->name, route('admin.privacy.requests.show', $pr), 'message');

        return back()->with('status', 'Request '.$pr->reference.' sent to the Data Protection Officer. Expect a reply by '.$pr->due_at->format('M j, Y').'.');
    }
}
