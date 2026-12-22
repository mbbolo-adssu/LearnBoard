@use('App\Support\Ui')
@use('App\Support\Grades')
<x-layouts.app :title="'Grade sheet · '.$course->code">
    @php($s = $sheet)
    <style>@media print { @page { size: A4 landscape; margin: 10mm; } }</style>
    <div class="page-head no-print">
        <div><a class="small" href="{{ route('gradebook.show', $course) }}">← Gradebook</a><h1>Grade sheet</h1>
            <p class="muted">{{ $course->code }} · {{ $course->title }} — in the registrar's format, with each student's final grade from the gradebook.</p></div>
        <div class="row">
            <a class="btn btn-secondary" href="{{ route('grade-sheet.export', $course) }}">{!! Ui::icon('download') !!} Excel (.xlsx)</a>
            <button type="button" class="btn" onclick="window.print()">Print / PDF</button>
        </div>
    </div>
    @unless ($s['locked'])
        <div class="flash flash-warn no-print">Grades are not locked yet, so this sheet can still change. Lock them in the gradebook before you submit it to the registrar.</div>
    @endunless

    <div class="gs-paper">
        <header class="gs-head">
            <div class="gs-school">
                <strong>{{ mb_strtoupper($s['school']['name']) }}</strong>
                <span>{{ $s['school']['address'] }}</span>
                <span class="gs-small">@if ($s['school']['website'])Website: {{ $s['school']['website'] }}@endif @if ($s['school']['email']) &nbsp; Email address: {{ $s['school']['email'] }}@endif</span>
            </div>
            <dl class="gs-id"><dt>Gradesheet ID:</dt><dd>{{ $s['gradesheet_id'] ?: '—' }}</dd><dt>Date Generated:</dt><dd>{{ $s['generated']->format('Y-m-d h:i A') }}</dd></dl>
        </header>
        <h2 class="gs-title">GRADE SHEET</h2>
        <div class="gs-meta">
            <div><span>Course No.:</span><b>{{ $s['code'] }}</b></div>
            <div class="gs-wide"><span>Descriptive Title:</span><b>{{ $s['title'] }}</b></div>
            <div><span>Course and Year:</span><b>{{ $s['class_block'] }}</b></div>
            <div><span>Semester:</span><b>{{ $s['semester'] }}</b></div>
            <div><span>A.Y.:</span><b>{{ $s['academic_year'] }}</b></div>
            <div><span>No. of Students:</span><b>{{ $s['counts']['students'] }}</b></div>
            <div class="gs-wide"><span>Schedule:</span><b class="gs-pre">{{ $s['schedule'] }}</b></div>
        </div>
        <div class="gs-counts">
            @foreach (['dropped' => 'Dropped', 'conditional' => 'Conditional', 'passed' => 'Passed', 'failed' => 'Failed'] as $k => $label)
                <div><span>{{ $label }}:</span><b>{{ $s['counts'][$k] }}</b></div>
            @endforeach
        </div>
        <table class="gs-table">
            <thead><tr><th>No.</th><th>Student ID</th><th colspan="4">NAME OF STUDENTS</th><th>COURSE &amp; YEAR</th><th>FINAL GRADE</th><th>REMARKS</th><th>EMAIL</th></tr></thead>
            @php($no = 0)
            @foreach ($s['groups'] as $g)
                <tbody>
                    <tr class="gs-group"><th colspan="10">{{ $g['label'] }}</th></tr>
                    @forelse ($g['rows'] as $r)
                        <tr @class(['gs-fail' => $r['remarks'] === 'Failed'])>
                            <td class="c">{{ ++$no }}</td><td>{{ $r['student_number'] }}</td>
                            <td>{{ $r['last_name'] }}</td><td class="c gs-comma">,</td><td>{{ $r['first_name'] }}</td><td class="c">{{ $r['middle_initial'] }}</td>
                            <td class="c">{{ $r['year_section'] }}</td><td class="c"><b>{{ $r['grade'] }}</b></td><td class="c">{{ $r['remarks'] }}</td><td>{{ $r['email'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="c gs-small">None</td></tr>
                    @endforelse
                </tbody>
            @endforeach
        </table>
        <footer class="gs-sign">
            <span>Prepared by:</span>
            <div><b>{{ $s['instructor'] }}</b><span>Signature over printed name of Instructor</span></div>
        </footer>
    </div>

    <div class="grid grid-2 no-print" style="margin-top:1rem">
        <form class="card" method="post" action="{{ route('grade-sheet.details', $course) }}">@csrf @method('put')
            <h3>Sheet details</h3>
            <p class="small muted">Filled in from the registrar's sheet when you import a class list. Leave blank to use the course's term.</p>
            <div class="form-row">
                <div class="field"><label for="gradesheet_id">Gradesheet ID</label><input type="text" id="gradesheet_id" name="gradesheet_id" value="{{ $course->setting('gradesheet_id') }}" maxlength="40"></div>
                <div class="field"><label for="class_block">Course and year</label><input type="text" id="class_block" name="class_block" value="{{ $course->setting('class_block') }}" maxlength="60" placeholder="BSIT - 1A"></div>
            </div>
            <div class="form-row">
                <div class="field"><label for="semester">Semester</label><input type="text" id="semester" name="semester" value="{{ $course->setting('semester') }}" maxlength="60" placeholder="First Semester"></div>
                <div class="field"><label for="academic_year">A.Y.</label><input type="text" id="academic_year" name="academic_year" value="{{ $course->setting('academic_year') }}" maxlength="20" placeholder="2026-2027"></div>
            </div>
            <div class="field"><label for="schedule">Schedule</label><textarea id="schedule" name="schedule" rows="2" maxlength="300" placeholder="LAB - T 08:00 AM - 11:00 AM (Computer Lab 3)">{{ $course->setting('schedule') }}</textarea></div>
            <button class="btn btn-secondary">Save details</button>
        </form>
        <div class="card"><h3>How grades are filled in</h3>
            <p class="small">The final grade is the gradebook result on the college's grading system: each term's percent (after the {{ rtrim(rtrim(number_format(Grades::basePercent(), 1), '0'), '.') }}% base grade) becomes a grade, Midterm 40% + Final term 60%, then the transmutation table gives the official grade. 3.00 or better is <b>Passed</b>, 4.00 is <b>Conditional</b>, 5.00 is <b>Failed</b>; INC and IP are marked by the instructor; students with nothing graded show <b>No Grade</b>; dropped students show <b>Dropped</b>.</p>
            <p class="small muted">Administrators set the scale and the passing mark in Settings → Grading scale.</p></div>
    </div>
</x-layouts.app>
