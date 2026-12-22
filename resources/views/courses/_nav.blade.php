@use('App\Support\Ui')
@php($manageNav = auth()->user()->can('manage-course', $course))
@php($week = $course->semesterWeek())
@php($weeks = \App\Models\Course::SEMESTER_WEEKS)
<header class="course-hero">
    <div class="course-hero-main">
        <div class="course-hero-tags">
            <span class="hero-chip strong">{{ $course->code }}</span>
            @if ($course->term)<span class="hero-chip">{{ $course->term->name }}</span>@endif
            @if ($course->setting('class_block'))<span class="hero-chip">{{ $course->setting('class_block') }}</span>@endif
            @if ($course->status === 'archived')<span class="hero-chip warn">Archived</span>@endif
        </div>
        <h1>{{ $course->title }}</h1>
        <div class="course-hero-meta">
            @if ($course->instructor)<span class="row" style="gap:.45rem">{{ Ui::avatar($course->instructor) }}{{ $course->instructor->name }}</span>@endif
            <span>{{ $course->students()->count() }} students</span>
            @if ($course->usesTerms())<span>Midterm {{ $course->termWeights()['midterm'] }}% · Final {{ $course->termWeights()['final'] }}%</span>@endif
        </div>
    </div>
    <div class="course-hero-side">
        @isset($actions)<div class="actions">{{ $actions }}</div>@endisset
        <button type="button" class="btn btn-sm lb-save-btn" data-save-offline="{{ route('offline.course', $course) }}" data-course-id="{{ $course->id }}" hidden>{{ Ui::icon('download') }}<span class="lb-save-label">Save for offline</span></button>
        @if ($week !== null)
            <div class="sem-progress" role="img" aria-label="{{ $week === 0 ? 'Semester not started' : ($week > $weeks ? 'Semester ended' : "Week {$week} of {$weeks}") }}">
                <div class="sem-label"><strong>{{ $week === 0 ? 'Starts '.$course->weekStart(1)->format('M j') : ($week > $weeks ? 'Semester ended' : "Week {$week} of {$weeks}") }}</strong>
                    <span>{{ $course->weekStart(1)->format('M j') }} – {{ $course->weekEnd($weeks)->format('M j, Y') }}</span></div>
                <div class="sem-track">
                    <span class="sem-fill" style="width:{{ round(min($week, $weeks) / $weeks * 100) }}%"></span>
                    <i class="sem-mark" style="left:{{ round((\App\Models\Course::MIDTERM_EXAM_WEEK - .5) / $weeks * 100, 1) }}%" title="Midterm exam · week {{ \App\Models\Course::MIDTERM_EXAM_WEEK }}"></i>
                    <i class="sem-mark" style="left:{{ round(($weeks - .5) / $weeks * 100, 1) }}%" title="Final exam · week {{ $weeks }}"></i>
                </div>
                <div class="sem-legend"><span>Midterm · wk {{ \App\Models\Course::MIDTERM_EXAM_WEEK }}</span><span>Final · wk {{ $weeks }}</span></div>
            </div>
        @endif
    </div>
</header>
<nav class="tabs" aria-label="Course sections">
    <a href="{{ route('courses.show', $course) }}" @class(['active' => request()->routeIs('courses.show', 'lessons.*')])>Overview</a>
    <a href="{{ route('courses.board', $course) }}" @class(['active' => request()->routeIs('courses.board', 'boards.*', 'automations.*')])>Board</a>
    <a href="{{ route('assignments.index', $course) }}" @class(['active' => request()->routeIs('assignments.*')])>Assignments</a>
    <a href="{{ route('quizzes.index', $course) }}" @class(['active' => request()->routeIs('quizzes.*')])>Quizzes</a>
    <a href="{{ route('discussions.index', $course) }}" @class(['active' => request()->routeIs('discussions.*')])>Discussion</a>
    <a href="{{ route('gradebook.show', $course) }}" @class(['active' => request()->routeIs('gradebook.*', 'grade-sheet.*')])>Grades</a>
    @if ($manageNav)<a href="{{ route('class-record.show', $course) }}" @class(['active' => request()->routeIs('class-record.*')])>Class record</a>@endif
    <a href="{{ route('attendance.index', $course) }}" @class(['active' => request()->routeIs('attendance.*')])>Attendance</a>
    <a href="{{ route('enrollments.index', $course) }}" @class(['active' => request()->routeIs('enrollments.*', 'class-lists.*')])>People</a>
    @if (! auth()->user()->isParent())<a href="{{ route('ai.tutor', $course) }}" @class(['active' => request()->routeIs('ai.*')])>✦ Tutor</a>@endif
    @if ($manageNav)<a href="{{ route('reports.course', $course) }}">Analytics</a>@endif
</nav>
