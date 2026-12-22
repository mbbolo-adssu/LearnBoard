<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Support\ClassRecord;
use App\Support\ClassRecordImport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/** Upload a class record spreadsheet, review what it would change, then apply it. */
class ClassRecordImportController extends Controller
{
    public function create(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);

        return view('class-record.import', ['course' => $course, 'locked' => (bool) $course->grades_locked_at]);
    }

    public function template(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);

        return response(ClassRecord::toXlsx($course, true), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($course->code.' class record template').'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function preview(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades for this course are locked.');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt']], ['file.extensions' => 'Upload the class record as .xlsx or .csv.']);
        $file = $request->file('file');
        try {
            $parsed = ClassRecordImport::parse(ClassRecordImport::read($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $token = Str::random(20);
        // Held in the session only, never written to disk, until it is applied or the session ends
        $request->session()->put('classrecord.'.$token, ['course' => $course->id, 'file' => Str::limit($file->getClientOriginalName(), 120), 'parsed' => $parsed]);

        return redirect()->route('class-record.import.review', [$course, $token]);
    }

    public function review(Request $request, Course $course, string $token)
    {
        $upload = $this->upload($request, $course, $token);

        return view('class-record.import-review', ['course' => $course, 'token' => $token, 'upload' => $upload, 'plan' => ClassRecordImport::plan($course, $upload['parsed']),
            'termMode' => $course->usesTerms(), 'categories' => Assignment::CATEGORIES]);
    }

    public function confirm(Request $request, Course $course, string $token)
    {
        $upload = $this->upload($request, $course, $token);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades for this course are locked.');
        $opts = $request->validate([
            'mode' => ['required', 'in:overwrite,fill'],
            'create' => ['nullable', 'array'], 'cat' => ['nullable', 'array'], 'term' => ['nullable', 'array'], 'points' => ['nullable', 'array'],
        ]);
        $plan = ClassRecordImport::plan($course, $upload['parsed']);
        $result = ClassRecordImport::apply($course, $plan, $opts, $request->user());
        $request->session()->forget('classrecord.'.$token);
        AuditLog::record('classrecord.imported', $course, ['file' => $upload['file']] + $result);

        $msg = $result['written'].' '.Str::plural('score', $result['written']).' saved'.($result['created'] ? ', '.$result['created'].' new '.Str::plural('column', $result['created']) : '').'.'
            .($result['skipped'] ? ' '.$result['skipped'].' skipped because they were above the highest possible score.' : '');

        return redirect()->route('class-record.show', $course)->with('status', $msg);
    }

    public function discard(Request $request, Course $course, string $token)
    {
        $this->authorize('manage-course', $course);
        $request->session()->forget('classrecord.'.$token);

        return redirect()->route('class-record.import', $course)->with('status', 'Upload discarded.');
    }

    private function upload(Request $request, Course $course, string $token): array
    {
        $this->authorize('manage-course', $course);
        $upload = $request->session()->get('classrecord.'.$token);
        if (! $upload || (int) $upload['course'] !== $course->id) {
            abort(redirect()->route('class-record.import', $course)->withErrors(['file' => 'That upload has expired. Upload the file again.']));
        }

        return $upload;
    }
}
