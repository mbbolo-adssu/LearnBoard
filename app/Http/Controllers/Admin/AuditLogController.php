<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Csv;
use Illuminate\Http\Request;

/** #79 audit log report, #93 audit logging. */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.audit', [
            'logs' => $this->query($request)->paginate(50)->withQueryString(),
            'actions' => AuditLog::select('action')->distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    public function export(Request $request)
    {
        return Csv::download('audit-log-'.now()->format('Ymd').'.csv', ['When', 'User', 'Action', 'Subject', 'Details', 'IP'],
            $this->query($request)->limit(50000)->get()->map(fn ($l) => [$l->created_at, $l->user?->email, $l->action, $l->subject_type ? class_basename($l->subject_type).' #'.$l->subject_id : '', json_encode($l->details), $l->ip_address]));
    }

    private function query(Request $request)
    {
        return AuditLog::with('user:id,name,email')
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', $a))
            ->when($request->query('user'), fn ($q, $u) => $q->whereHas('user', fn ($w) => $w->where('email', 'like', '%'.addcslashes($u, '%_\\').'%')))
            ->when($request->date('from'), fn ($q, $d) => $q->where('created_at', '>=', $d->startOfDay()))
            ->when($request->date('to'), fn ($q, $d) => $q->where('created_at', '<=', $d->endOfDay()))
            ->latest('created_at');
    }
}
