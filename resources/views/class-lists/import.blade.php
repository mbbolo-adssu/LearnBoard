@use('App\Support\Ui')
<x-layouts.app title="Import class list">
    <div class="page-head"><div><h1>Import class list</h1><p class="muted">Add students from the registrar's grade sheet and enroll them in a course.</p></div></div>
    <div class="grid grid-main">
        <form class="card" method="post" action="{{ route('class-lists.preview') }}" enctype="multipart/form-data">@csrf
            <ol class="steps-list">
                <li><strong>Get the sheet.</strong> Use the grade sheet the registrar gives you (save it as <code>.xlsx</code>), or fill in the template.
                    <div class="row" style="margin-top:.5rem">
                        <a class="btn btn-sm btn-secondary" href="{{ route('class-lists.template') }}">{!! Ui::icon('download') !!} Grade sheet template (.xlsx)</a>
                        <a class="btn btn-sm btn-ghost" href="{{ route('class-lists.template', ['format' => 'csv']) }}">Simple CSV template</a>
                    </div></li>
                <li><strong>Choose the course.</strong>
                    <div class="field" style="margin-top:.5rem"><label for="course_id" class="sr-only">Course</label>
                        <select id="course_id" name="course_id" required>
                            <option value="" disabled @selected(! $selected && ! old('course_id'))>Choose a course…</option>
                            @foreach ($courses as $c)<option value="{{ $c->id }}" @selected((string) old('course_id', $selected) === (string) $c->id)>{{ $c->code }} · {{ $c->title }}@if ($c->setting('class_block')) ({{ $c->setting('class_block') }})@endif</option>@endforeach
                            <option value="new" @selected(old('course_id') === 'new')>New course from the sheet's Course No. and title</option>
                            @if (auth()->user()->isAdmin())<option value="" @selected(old('course_id') === '')>No course: create student accounts only</option>@endif
                        </select></div></li>
                <li><strong>Upload it.</strong> You'll see every row and what will happen to it before anything is saved.
                    <div class="field" style="margin-top:.5rem"><label for="file" class="sr-only">Grade sheet file</label><input id="file" type="file" name="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required></div></li>
            </ol>
            <button class="btn">Check the file</button>
        </form>
        <div>
            <div class="card"><h3>What the file needs</h3>
                <p class="small">A header row with <strong>Student ID</strong>, <strong>Name of students</strong> (Last, First, MI) and <strong>Email</strong>. <strong>Course &amp; Year</strong> and the <strong>Male</strong> / <strong>Female</strong> section rows are read too.</p>
                <p class="small">The block above the table (Course No., Descriptive Title, Course and Year, Semester, A.Y., Schedule) can fill in the course details.</p>
                <p class="small muted">A CSV works too, with the columns <code>Student ID, Last name, First name, MI, Sex, Course &amp; Year, Email</code>.</p></div>
            <div class="card"><h3>{!! Ui::icon('lock') !!} Privacy</h3>
                <p class="small muted">The file is read and then thrown away; it is not stored on the server. Only the names, Student IDs, emails, sex and course &amp; year are kept, on the students' accounts (RA 10173: only what the course needs). Grades in the file are not imported.</p></div>
        </div>
    </div>
</x-layouts.app>
