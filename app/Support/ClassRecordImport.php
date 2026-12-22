<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizManualScore;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads a class record spreadsheet (the file the class record exports, or any sheet laid out the same way:
 * a header row with "Student" and one column per activity), matches students and columns to the course,
 * and writes the scores. Nothing is written until the teacher has seen the preview and confirmed.
 */
class ClassRecordImport
{
    /** Cell texts that simply mean "no score". */
    private const BLANKS = ['', '-', '–', '—', 'abs', 'absent', 'n/a', 'na', 'nil', 'ns'];

    /** Header texts that are results, not activities. */
    private const IGNORE = '/^(#|no\.?|total|%|grade|rating|remarks?|mark|average|final %|semestral %|midterm %|final grade|midterm grade|semestral grade|course (and|&) year|section|sex|gender|year)$/i';

    public static function norm(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9%]+/', ' ', mb_strtolower(Str::ascii($s))));
    }

    /** @return array<int, array<int, string>> rows of trimmed, non-empty cells */
    public static function read(string $path, string $ext): array
    {
        if (strtolower($ext) !== 'xlsx') {
            $text = (string) file_get_contents($path);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
            $rows = [];
            foreach (preg_split('/\r\n|\r|\n/', $text) as $r => $line) {
                foreach (str_getcsv($line) as $c => $v) {
                    if (trim((string) $v) !== '') {
                        $rows[$r][$c] = trim((string) $v);
                    }
                }
            }

            return $rows;
        }

        return Xlsx::read($path);
    }

    /** Find the header row and pull out the columns and student rows. */
    public static function parse(array $rows): array
    {
        $nameCol = $titleRow = null;
        foreach (array_slice($rows, 0, 30, true) as $r => $cells) {
            foreach ($cells as $c => $v) {
                if (preg_match('/^(student|students|name|student name|name of students?|learner)$/i', $v)) {
                    [$nameCol, $titleRow] = [$c, $r];
                    break 2;
                }
            }
        }
        if ($nameCol === null) {
            throw new RuntimeException('I could not find the student column. The sheet needs a header row with "Student" (or "Name") above the student names. Download the template to see the layout.');
        }

        $title = $rows[$titleRow];
        $idCol = $emailCol = null;
        foreach ($title as $c => $v) {
            if (preg_match('/^(student (id|no\.?|number)|id (no\.?|number)|id no)$/i', $v)) {
                $idCol = $c;
            } elseif (preg_match('/^e-?mail( address)?$/i', $v)) {
                $emailCol = $c;
            }
        }

        // The row under the titles with the highest possible scores
        $hps = [];
        $dataStart = $titleRow + 1;
        foreach ([$titleRow + 1, $titleRow + 2] as $r) {
            if (isset($rows[$r]) && collect($rows[$r])->contains(fn ($v) => preg_match('/highest possible|^hps$/i', $v))) {
                foreach ($rows[$r] as $c => $v) {
                    if (is_numeric($v) && (float) $v > 0) {
                        $hps[$c] = (float) $v;
                    }
                }
                $dataStart = $r + 1;
                break;
            }
        }

        // The row above the titles names the component and term ("Midterm · Quizzes 20%"); it is written once per group
        $groupRow = $rows[$titleRow - 1] ?? [];
        $carry = '';
        $columns = [];
        $max = max(array_merge([0], array_keys($title), array_keys($groupRow)));
        for ($c = 0; $c <= $max; $c++) {
            if (isset($groupRow[$c])) {
                $carry = $groupRow[$c];
            }
            $t = $title[$c] ?? '';
            if ($t === '' || $c === $nameCol || $c === $idCol || $c === $emailCol || preg_match(self::IGNORE, $t) || str_ends_with($t, '%')) {
                continue;
            }
            $low = mb_strtolower($carry);
            $columns[$c] = [
                'title' => $t,
                'points' => $hps[$c] ?? null,
                'term' => str_starts_with($low, 'midterm') ? 'midterm' : (str_starts_with($low, 'final') ? 'final' : null),
                'cat' => match (true) {
                    str_contains($low, 'quiz') => 'quiz',
                    str_contains($low, 'performance') => 'performance_task',
                    str_contains($low, 'project'), str_contains($low, 'requirement') => 'project',
                    str_contains($low, 'exam') => 'exam',
                    str_contains($low, 'assignment') => 'assignment',
                    default => null,
                },
            ];
        }
        if ($columns === []) {
            throw new RuntimeException('I found the student column but no activity columns next to it.');
        }

        $students = [];
        $last = max(array_keys($rows));
        for ($r = $dataStart; $r <= $last; $r++) {
            $name = $rows[$r][$nameCol] ?? '';
            if ($name === '' || preg_match('/^(class average|average|total|highest|male|female|summary|scores recorded)/i', $name)) {
                continue;
            }
            $cells = [];
            foreach ($columns as $c => $_) {
                if (isset($rows[$r][$c])) {
                    $cells[$c] = $rows[$r][$c];
                }
            }
            $students[] = ['row' => $r + 1, 'name' => $name, 'email' => mb_strtolower($rows[$r][$emailCol] ?? ''), 'number' => $rows[$r][$idCol] ?? '', 'cells' => $cells];
        }
        if ($students === []) {
            throw new RuntimeException('I found the headers but no student rows under them.');
        }

        return ['columns' => $columns, 'students' => $students];
    }

    /** "SANTOS, Juan Miguel R." or "Juan Miguel Santos" → [last, given]; keys are lower-case letters only. */
    private static function nameKeys(string $last, string $given): array
    {
        $given = preg_replace('/\s+[A-Za-z]\.?$/u', '', trim($given));
        $l = self::norm($last);
        $g = self::norm($given);

        return [$l.'|'.$g, $l.'|'.(explode(' ', $g)[0] ?? '')];
    }

    private static function parseName(string $name): array
    {
        if (str_contains($name, ',')) {
            [$last, $given] = array_map('trim', explode(',', $name, 2));

            return [$last, $given];
        }
        $parts = preg_split('/\s+/', trim($name));
        $last = count($parts) > 1 ? array_pop($parts) : '';

        return [$last, implode(' ', $parts)];
    }

    /** Parse one cell: null for blank, [value] for a number, [null, message] for something else. */
    private static function cell(string $raw): ?array
    {
        $t = trim($raw);
        if (in_array(mb_strtolower($t), self::BLANKS, true)) {
            return null;
        }
        $n = str_contains($t, '.') ? $t : str_replace(',', '.', $t);
        if (! is_numeric($n)) {
            return [null, '"'.Str::limit($t, 20).'" is not a number'];
        }
        $v = (float) $n;

        return $v < 0 ? [null, 'a score cannot be negative'] : [round($v, 2)];
    }

    /** What importing would do, without doing it. */
    public static function plan(Course $course, array $parsed): array
    {
        $book = Grades::forCourse($course);
        $byTitle = [];
        foreach ($book['columns'] as $col) {
            $byTitle[self::norm($col['title'])][] = $col;
        }
        $current = $book['rows']->mapWithKeys(fn ($r) => [$r['student']->id => $r['scores']]);

        $students = $book['rows']->pluck('student');
        $idx = ['email' => [], 'number' => [], 'full' => [], 'first' => []];
        foreach ($students as $s) {
            $idx['email'][mb_strtolower($s->email)][] = $s;
            if ($s->student_number) {
                $idx['number'][$s->student_number][] = $s;
            }
            [$full, $first] = self::nameKeys($s->sheetName()[0], $s->sheetName()[1]);
            $idx['full'][$full][] = $s;
            $idx['first'][$first][] = $s;
        }

        $columns = [];
        foreach ($parsed['columns'] as $c => $def) {
            $key = self::norm($def['title']);
            $match = isset($byTitle[$key]) ? array_shift($byTitle[$key]) : null;
            if (isset($byTitle[$key]) && $byTitle[$key] === []) {
                unset($byTitle[$key]);
            }
            $columns[$c] = $def + ['match' => $match, 'count' => 0];
        }

        $rows = [];
        $counts = ['students' => 0, 'unmatched' => 0, 'add' => 0, 'change' => 0, 'same' => 0, 'problems' => 0, 'new_columns' => collect($columns)->whereNull('match')->count()];
        $seen = [];
        foreach ($parsed['students'] as $row) {
            [$last, $given] = self::parseName($row['name']);
            [$full, $first] = self::nameKeys($last, $given);
            $user = null;
            $reason = null;
            foreach ([['email', $row['email']], ['number', $row['number']], ['full', $full], ['first', $first]] as [$kind, $needle]) {
                $hits = $needle === '' ? [] : ($idx[$kind][$needle] ?? []);
                if (count($hits) === 1) {
                    $user = $hits[0];
                    break;
                }
                if (count($hits) > 1) {
                    $reason = 'More than one student matches this name. Add a Student ID or Email column.';
                    break;
                }
            }
            $cells = [];
            foreach ($row['cells'] as $c => $raw) {
                $p = self::cell($raw);
                if ($p === null) {
                    continue;
                }
                $columns[$c]['count']++;
                $cells[$c] = ['raw' => $raw, 'value' => $p[0], 'problem' => $p[1] ?? null, 'current' => null, 'status' => 'new'];
            }
            if (! $user) {
                if ($cells !== []) {
                    $counts['unmatched']++;
                    $rows[] = ['row' => $row['row'], 'name' => $row['name'], 'user' => null, 'reason' => $reason ?? 'No student in this course has this name.', 'cells' => $cells];
                }

                continue;
            }
            if (isset($seen[$user->id])) {
                $rows[] = ['row' => $row['row'], 'name' => $row['name'], 'user' => null, 'reason' => 'This student is already on row '.$seen[$user->id].'.', 'cells' => $cells];
                $counts['unmatched']++;

                continue;
            }
            $seen[$user->id] = $row['row'];
            $counts['students']++;
            foreach ($cells as $c => &$cell) {
                $match = $columns[$c]['match'];
                if ($cell['problem']) {
                    $counts['problems']++;

                    continue;
                }
                if ($match) {
                    $max = (float) $match['points'];
                    if ($cell['value'] > $max) {
                        $cell['problem'] = 'is above the highest possible ('.ClassRecord::number($max).')';
                        $counts['problems']++;

                        continue;
                    }
                    $cell['current'] = $current[$user->id][$match['key']] ?? null;
                    $cell['status'] = $cell['current'] === null ? 'new' : (abs($cell['current'] - $cell['value']) < 0.005 ? 'same' : 'change');
                    $counts[['new' => 'add', 'change' => 'change', 'same' => 'same'][$cell['status']]]++;
                }
            }
            unset($cell);
            $rows[] = ['row' => $row['row'], 'name' => $row['name'], 'user' => $user, 'reason' => null, 'cells' => $cells];
        }

        return ['columns' => $columns, 'rows' => $rows, 'counts' => $counts];
    }

    /**
     * Write the scores. $opts: mode (overwrite|fill), create[c], cat[c], term[c], points[c].
     *
     * @return array{written:int, skipped:int, created:int}
     */
    public static function apply(Course $course, array $plan, array $opts, User $actor): array
    {
        $fill = ($opts['mode'] ?? 'overwrite') === 'fill';
        $usesTerms = $course->usesTerms();

        return DB::transaction(function () use ($course, $plan, $opts, $actor, $fill, $usesTerms) {
            $targets = []; // column index => [kind, model, max]
            $created = 0;
            foreach ($plan['columns'] as $c => $col) {
                if ($col['match']) {
                    $m = $col['match']['model'];
                    $targets[$c] = $m instanceof Quiz ? ['quiz', $m, (float) $m->questions->sum('points')] : ['assignment', $m, (float) $m->points];

                    continue;
                }
                if (empty($opts['create'][$c]) || $col['count'] === 0) {
                    continue;
                }
                $cat = $opts['cat'][$c] ?? $col['cat'] ?? 'assignment';
                $term = $usesTerms ? ($opts['term'][$c] ?? $col['term'] ?? 'final') : null;
                $points = (int) round((float) ($opts['points'][$c] ?? $col['points'] ?? 0));
                if (! isset(Assignment::CATEGORIES[$cat]) || ($usesTerms && ! isset(Course::TERMS[$term])) || $points < 1 || $points > 1000) {
                    continue;
                }
                $a = $course->assignments()->create(['title' => Str::limit($col['title'], 120, ''), 'category' => $cat, 'term' => $term, 'points' => $points,
                    'published' => false, 'record_only' => true, 'allow_late' => true, 'late_penalty_percent' => 0]);
                AuditLog::record('classrecord.column_added', $a, ['title' => $a->title, 'category' => $cat, 'via' => 'import']);
                $targets[$c] = ['assignment', $a, (float) $points];
                $created++;
            }

            $written = $skipped = 0;
            foreach ($plan['rows'] as $row) {
                if (! $row['user']) {
                    continue;
                }
                foreach ($row['cells'] as $c => $cell) {
                    if (! isset($targets[$c]) || $cell['problem'] || $cell['value'] === null || $cell['value'] > $targets[$c][2]) {
                        $skipped += isset($targets[$c]) ? 1 : 0;

                        continue;
                    }
                    if ($cell['status'] === 'same' || ($fill && $cell['current'] !== null)) {
                        continue;
                    }
                    [$kind, $model] = $targets[$c];
                    if ($kind === 'quiz') {
                        QuizManualScore::updateOrCreate(['quiz_id' => $model->id, 'user_id' => $row['user']->id], ['score' => $cell['value'], 'entered_by' => $actor->id]);
                    } else {
                        $sub = Submission::firstOrNew(['assignment_id' => $model->id, 'user_id' => $row['user']->id]);
                        $sub->fill(['score' => $cell['value'], 'graded_at' => now(), 'graded_by' => $actor->id])->save();
                    }
                    AuditLog::record('grade.changed', $model, ['student_id' => $row['user']->id, 'item' => $model->title, 'old' => $cell['current'], 'new' => $cell['value'], 'via' => 'class record import']);
                    $written++;
                }
            }

            return ['written' => $written, 'skipped' => $skipped, 'created' => $created];
        });
    }
}
