@use('App\Support\Ui')
<x-layouts.app :title="$assignment->title">
    @include('courses._nav')
    <div class="grid grid-main">
        <div>
            <div class="card">
                <div class="card-head"><h2>{{ $assignment->title }} @unless ($assignment->published)<span class="badge badge-gray">Draft</span>@endunless</h2>
                    @if ($manage)<div class="actions"><a class="btn btn-sm btn-secondary" href="{{ route('assignments.edit', [$course, $assignment]) }}">Edit</a>
                        <form method="post" action="{{ route('assignments.destroy', [$course, $assignment]) }}" data-confirm="Move this assignment to the trash?">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete</button></form></div>@endif</div>
                <div class="row small muted" style="margin-bottom:.8rem"><span>{{ \App\Models\Assignment::CATEGORIES[$assignment->category] }}</span><span>· {{ $assignment->points }} points</span>
                    <span>· {{ $assignment->due_at ? 'Due '.$assignment->due_at->format('D, M j, g:i A') : 'No due date' }}</span>
                    <span>· {{ $assignment->allow_late ? 'Late work accepted'.($assignment->late_penalty_percent ? ' (−'.$assignment->late_penalty_percent.'%)' : '') : 'No late work' }}</span></div>
                @if ($assignment->instructions)<div>{{ Ui::text($assignment->instructions) }}</div>@endif
                @include('partials.attachments-list', ['attachments' => $assignment->attachments])
            </div>

            @if ($manage)
                <div class="card">
                    <h2>Submissions</h2>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>Student</th><th>Status</th><th>Submitted</th><th class="num">Score</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($roster as $r)
                            @php($s = $r['submission'])
                            <tr><td>{{ $r['student']->name }}</td>
                                <td>{{ Ui::status($s?->submitted_at ? $s->status() : ($assignment->isPastDue() ? 'late' : 'not_started')) }}</td>
                                <td class="small">{{ $s?->submitted_at?->format('M j, g:i A') ?? '–' }}</td>
                                <td class="num">{{ $s?->graded_at ? Ui::score($s->score) : '–' }}</td>
                                <td class="right">@if ($s)<a class="btn btn-sm btn-secondary" href="{{ route('assignments.show', [$course, $assignment, 'submission' => $s->id]) }}#grade">{{ $s->graded_at ? 'Review' : 'Grade' }}</a>@endif</td></tr>
                        @endforeach
                        </tbody></table></div>
                </div>
            @else
                <div class="card">
                    <h2>Your work</h2>
                    @if ($submission?->graded_at)
                        <p>{{ Ui::status('done') }} <strong style="font-size:1.2rem">{{ Ui::score($submission->score) }} / {{ $assignment->points }}</strong></p>
                        @if ($submission->feedback)<h3>Feedback</h3><div class="card" style="background:var(--cloud);box-shadow:none">{{ Ui::text($submission->feedback) }}</div>@endif
                    @elseif ($submission?->submitted_at)
                        <p>{{ Ui::status($submission->is_late ? 'late' : 'review') }} Submitted {{ $submission->submitted_at->format('M j, g:i A') }}{{ $submission->is_late ? ' (late)' : '' }}.@if ($submission->offline_saved_at) Written offline {{ $submission->offline_saved_at->format('M j, g:i A') }}.@endif You can update it until it is graded.</p>
                    @endif
                    @if ($submission?->submitted_at)
                        <div class="small" style="margin-bottom:1rem">
                            @if ($submission->body)<div class="card pre" style="background:var(--cloud);box-shadow:none">{{ $submission->body }}</div>@endif
                            @if ($submission->link)<p>Link: <a href="{{ $submission->link }}" target="_blank" rel="noopener noreferrer">{{ $submission->link }}</a></p>@endif
                            @if ($submission->file_path)<p class="row" style="gap:.5rem">File: <a href="{{ route('files.download', ['submission', $submission->id]) }}">{{ $submission->file_name }}</a> @include('partials.preview-button', ['type' => 'submission', 'id' => $submission->id, 'name' => $submission->file_name])</p>@endif
                        </div>
                    @endif
                    @if (! $submission?->graded_at && auth()->user()->isStudent() && ! $course->grades_locked_at && ($assignment->allow_late || ! $assignment->isPastDue()))
                        <form method="post" action="{{ route('assignments.submit', [$course, $assignment]) }}" enctype="multipart/form-data">@csrf<input type="hidden" name="_offline_label" value="{{ $course->code }}: {{ $assignment->title }}">
                            <div class="field"><label for="body">Text answer</label><textarea id="body" name="body" rows="7" data-draft>{{ old('body', $submission?->body) }}</textarea></div>
                            <div class="form-row">
                                <div class="field"><label for="link">Link (optional)</label><input id="link" type="url" name="link" value="{{ old('link', $submission?->link) }}" placeholder="https://"></div>
                                <div class="field"><label for="file">File (optional)</label><input id="file" type="file" name="file"></div>
                            </div>
                            <button class="btn">{{ $submission?->submitted_at ? 'Update submission' : 'Submit' }}</button>
                            @if ($assignment->isPastDue())<span class="small muted">This will be marked late.</span>@endif
                        </form>
                    @elseif (! $submission?->submitted_at && $assignment->isPastDue() && ! $assignment->allow_late)
                        <p class="muted">The due date has passed and late work is not accepted.</p>
                    @endif
                </div>
            @endif
        </div>

        <div>
            @if ($manage && $selected)
                <div class="card" id="grade">
                    <h2>{{ $selected->user->name }}</h2>
                    <p class="small muted">Submitted {{ $selected->submitted_at?->format('M j, g:i A') }} @if ($selected->is_late)<span class="badge badge-red">Late</span>@endif</p>
                    @if ($selected->offline_saved_at)<p class="lb-offline-note small">{{ Ui::icon('download') }} Written offline on the student's device {{ $selected->offline_saved_at->format('M j, g:i A') }}, sent when they were back online. The device clock can be changed, so treat this as a guide.</p>@endif
                    @if ($selected->body)<div class="card pre small" style="background:var(--cloud);box-shadow:none;max-height:320px;overflow:auto">{{ $selected->body }}</div>@endif
                    @if ($selected->link)<p class="small">Link: <a href="{{ $selected->link }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($selected->link, 50) }}</a></p>@endif
                    @if ($selected->file_path)<div class="sub-file"><span class="file-ico sm" aria-hidden="true">{{ strtoupper(\Illuminate\Support\Str::limit(pathinfo($selected->file_name, PATHINFO_EXTENSION), 4, '')) ?: 'FILE' }}</span><a class="grow" href="{{ route('files.download', ['submission', $selected->id]) }}">{{ $selected->file_name }}</a>@include('partials.preview-button', ['type' => 'submission', 'id' => $selected->id, 'name' => $selected->file_name, 'class' => 'btn btn-sm'])</div>@endif
                    @if ($course->grades_locked_at)
                        <p class="flash flash-err">Grades are locked for this course.</p>
                    @else
                        <form method="post" action="{{ route('submissions.grade', [$course, $assignment, $selected]) }}">@csrf @method('put')
                            <div class="field"><label for="score">Score (out of {{ $assignment->points }})</label><input id="score" type="number" step="0.01" min="0" max="{{ $assignment->points }}" name="score" value="{{ old('score', $selected->score) }}">
                                @if ($selected->is_late && $assignment->late_penalty_percent)<div class="hint">Late penalty for this assignment: −{{ $assignment->late_penalty_percent }}%. Apply it in the score.</div>@endif</div>
                            <div class="field"><label for="feedback">Feedback</label><textarea id="feedback" name="feedback" rows="6">{{ old('feedback', $selected->feedback) }}</textarea></div>
                            <button class="btn">Save grade and notify</button>
                        </form>
                        @if ($selected->graded_at)
                            <form method="post" action="{{ route('submissions.grade', [$course, $assignment, $selected]) }}" style="margin-top:.6rem">@csrf @method('put')<input type="hidden" name="reopen" value="1"><button class="btn btn-sm btn-ghost">Reopen for resubmission</button></form>
                        @endif
                    @endif
                </div>
            @elseif ($manage)
                <div class="card"><h3>Grading</h3><p class="small muted">Pick a submission to read it and enter a score. Students are notified when you save.</p></div>
            @else
                <div class="card"><h3>At a glance</h3>
                    <dl class="kv small" style="margin:0">
                        <dt class="muted">Due</dt><dd style="margin:0">{{ Ui::due($assignment->due_at, (bool) $submission?->submitted_at) }}</dd>
                        <dt class="muted">Status</dt><dd style="margin:0">@if ($submission?->graded_at){{ Ui::status('done') }}@elseif ($submission?->submitted_at){{ Ui::status($submission->is_late ? 'late' : 'review') }}@elseif ($assignment->isPastDue()){{ Ui::status('late') }}@else{{ Ui::status('not_started') }}@endif</dd>
                        <dt class="muted">Worth</dt><dd style="margin:0">{{ $assignment->points }} points · {{ \App\Models\Assignment::CATEGORIES[$assignment->category] }}</dd>
                        <dt class="muted">Late work</dt><dd style="margin:0">{{ $assignment->allow_late ? 'Accepted'.($assignment->late_penalty_percent ? ', −'.$assignment->late_penalty_percent.'%' : '') : 'Not accepted' }}</dd>
                    </dl>
                    @if (app(\App\Services\Ai\AiService::class)->allowedFor(auth()->user(), $course))<p class="small" style="margin:.8rem 0 0">Stuck? <a href="{{ route('ai.tutor', $course) }}">Ask the course tutor</a> for hints.</p>@endif
                </div>
            @endif
            @include('assignments._teams')
        </div>
    </div>
</x-layouts.app>
