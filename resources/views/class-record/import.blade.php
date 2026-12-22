@use('App\Support\Ui')
<x-layouts.app :title="'Import class record · '.$course->code">
    @include('courses._nav')
    <div class="page-head"><div><h1>Import class record</h1><p class="muted">Bring scores in from a spreadsheet. You see what will change before anything is saved.</p></div>
        <a class="btn btn-ghost" href="{{ route('class-record.show', $course) }}">Back to class record</a></div>
    <div class="grid grid-main">
        <form class="card" method="post" action="{{ route('class-record.import.preview', $course) }}" enctype="multipart/form-data">@csrf
            @if ($locked)<p class="alert alert-warn">Grades for this course are locked, so scores can't be imported.</p>@endif
            <ol class="steps-list">
                <li><strong>Get the layout.</strong> Export the class record, or download the blank template with your students and columns already in it.
                    <div class="row" style="margin-top:.5rem">
                        <a class="btn btn-sm btn-secondary" href="{{ route('class-record.template', $course) }}">{!! Ui::icon('download') !!} Blank template (.xlsx)</a>
                        <a class="btn btn-sm btn-ghost" href="{{ route('class-record.export', $course) }}">Export current record</a>
                    </div></li>
                <li><strong>Fill in the scores</strong> in Excel. Add a new column by typing a new title (and its highest possible score under it). Leave a cell empty for no score.</li>
                <li><strong>Upload it.</strong>
                    <div class="field" style="margin-top:.5rem"><label for="file" class="sr-only">Class record file</label><input id="file" type="file" name="file" accept=".xlsx,.csv" required @disabled($locked)>
                        @error('file')<p class="error">{{ $message }}</p>@enderror</div></li>
            </ol>
            <button class="btn" @disabled($locked)>Check the file</button>
        </form>
        <div>
            <div class="card"><h3>How it is matched</h3>
                <p class="small"><strong>Students</strong> by Student ID or email if the sheet has those columns, otherwise by name (<code>LAST, First M.</code> or <code>First Last</code>).</p>
                <p class="small"><strong>Columns</strong> by title. A title that matches an assignment or quiz fills in its scores. A new title can become a new column in the record (students don't see it).</p>
                <p class="small"><strong>Ignored:</strong> Total, %, Grade, Remarks and the average rows. The grades are always worked out by LearnBoard.</p>
                <p class="small muted">Students who aren't in this course are listed, never added. Use <em>Import class list</em> for that.</p></div>
            <div class="card"><h3>{!! Ui::icon('lock') !!} Privacy</h3>
                <p class="small muted">The file is read once and kept only in your session until you apply or discard it. Every score it changes is written to the audit log.</p></div>
        </div>
    </div>
</x-layouts.app>
