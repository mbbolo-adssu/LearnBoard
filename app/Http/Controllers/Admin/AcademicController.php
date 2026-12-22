<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Program;
use App\Models\Term;
use Illuminate\Http\Request;

/** #10 departments and programs, #11 terms. */
class AcademicController extends Controller
{
    public function index()
    {
        return view('admin.academic', [
            'departments' => Department::withCount('programs')->orderBy('code')->get(),
            'programs' => Program::with('department')->withCount('courses')->orderBy('code')->get(),
            'terms' => Term::withCount('courses')->orderByDesc('starts_on')->get(),
        ]);
    }

    public function storeDepartment(Request $request)
    {
        Department::create($request->validate(['code' => ['required', 'string', 'max:20', 'unique:departments'], 'name' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'Department added.');
    }

    public function destroyDepartment(Department $department)
    {
        if ($department->programs()->exists()) {
            return back()->withErrors(['department' => 'Move or remove its programs first.']);
        }
        $department->delete();

        return back()->with('status', 'Department removed.');
    }

    public function storeProgram(Request $request)
    {
        Program::create($request->validate(['department_id' => ['required', 'exists:departments,id'], 'code' => ['required', 'string', 'max:20', 'unique:programs'], 'name' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'Program added.');
    }

    public function destroyProgram(Program $program)
    {
        $program->delete();

        return back()->with('status', 'Program removed. Its courses are kept.');
    }

    public function storeTerm(Request $request)
    {
        $term = Term::create($request->validate(['name' => ['required', 'string', 'max:100'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on']]));
        AuditLog::record('term.created', $term);

        return back()->with('status', 'Term added.');
    }

    public function currentTerm(Term $term)
    {
        Term::query()->update(['is_current' => false]);
        $term->update(['is_current' => true]);

        return back()->with('status', $term->name.' is now the current term.');
    }

    public function destroyTerm(Term $term)
    {
        if ($term->courses()->exists()) {
            return back()->withErrors(['term' => 'This term has courses. Archive them instead.']);
        }
        $term->delete();

        return back()->with('status', 'Term removed.');
    }
}
