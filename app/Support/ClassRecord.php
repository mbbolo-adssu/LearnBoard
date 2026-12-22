<?php

namespace App\Support;

use App\Models\Course;

/**
 * The class record: every student's scores by term and component (quizzes, performance tasks, projects, exam),
 * with component totals, term grades and the semestral grade, ready to show as a sheet or export.
 * All numbers come from Grades, so the record always agrees with the gradebook and the grade sheet.
 */
class ClassRecord
{
    /** Order of components in the record. */
    private const ORDER = ['quiz', 'performance_task', 'project', 'assignment', 'exam'];

    public static function label(Course $course, string $cat): string
    {
        if ($course->gradeProfile() === 'non_lab' && $cat === 'quiz') {
            return 'Quizzes / assignments / performance tasks';
        }

        return Course::GRADE_CATEGORIES[$cat] ?? ucfirst(str_replace('_', ' ', $cat));
    }

    public static function number(?float $n): string
    {
        return $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private static function pct(?float $n): string
    {
        return $n === null ? '–' : rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.').'%';
    }

    /**
     * @return array{terms: array, views: array, rows: \Illuminate\Support\Collection, stats: array, weights: array, termWeights: ?array, editable: bool, locked: bool, columns: \Illuminate\Support\Collection}
     */
    public static function build(Course $course): array
    {
        $book = Grades::forCourse($course);
        $columns = $book['columns'];
        $weights = $book['weights'];
        $termWeights = $book['termWeights'];
        $locked = (bool) $course->grades_locked_at;
        $terms = $termWeights ? array_keys(Course::TERMS) : ['all'];

        $cats = array_values(array_filter(self::ORDER, fn ($c) => ($weights[$c] ?? 0) > 0
            || $columns->contains(fn ($x) => ($x['grade_category'] ?? $x['category']) === $c)));

        // The sections of the sheet: one per term (Midterm, Final term) or a single one, each with its components and items
        $views = [];
        foreach ($terms as $t) {
            $groups = [];
            foreach ($cats as $cat) {
                $items = $columns->filter(fn ($x) => ($t === 'all' || $x['term'] === $t) && ($x['grade_category'] ?? $x['category']) === $cat)->values()
                    ->map(fn ($x) => ['key' => $x['key'], 'title' => $x['title'], 'points' => (float) $x['points'], 'editable' => ! $locked, 'manual' => (bool) ($x['model']->record_only ?? false), 'id' => $x['model']->id,
                        'kind' => str_starts_with($x['key'], 'a') ? 'activity' : 'quiz', 'due' => $x['model']->due_at,
                        'url' => str_starts_with($x['key'], 'a') ? route('assignments.show', [$course, $x['model']]) : route('quizzes.show', [$course, $x['model']])]);
                if ($items->isEmpty() && ($weights[$cat] ?? 0) <= 0) {
                    continue;
                }
                $groups[] = ['cat' => $cat, 'label' => self::label($course, $cat), 'weight' => (float) ($weights[$cat] ?? 0), 'items' => $items, 'hps' => (float) $items->sum('points')];
            }
            $views[$t] = ['term' => $t, 'label' => $t === 'all' ? 'Scores' : Course::TERMS[$t], 'weight' => $termWeights[$t] ?? null, 'groups' => $groups,
                'count' => collect($groups)->sum(fn ($g) => $g['items']->count())];
        }

        $rows = $book['rows']->map(function ($r) use ($views, $terms, $columns) {
            $v = [];
            $missing = 0;
            foreach ($columns as $col) {
                $s = $r['scores'][$col['key']] ?? null;
                $v['i.'.$col['key']] = self::number($s);
                $missing += $s === null ? 1 : 0;
            }
            foreach ($views as $t => $view) {
                foreach ($view['groups'] as $g) {
                    $earned = 0.0;
                    $possible = 0.0;
                    foreach ($g['items'] as $it) {
                        $s = $r['scores'][$it['key']] ?? null;
                        if ($s !== null && $it['points'] > 0) {
                            $earned += $s;
                            $possible += $it['points'];
                        }
                    }
                    $v["c.$t.{$g['cat']}.t"] = $possible > 0 ? self::number($earned) : '–';
                    $v["c.$t.{$g['cat']}.p"] = $possible > 0 ? self::pct(round($earned / $possible * 100, 1)) : '–';
                }
                if ($t !== 'all') {
                    $v["t.$t.pct"] = self::pct($r['terms'][$t] ?? null);
                    $v["t.$t.g"] = $r['termGrades'][$t] ?? '–';
                }
            }
            $v['s.pct'] = self::pct($r['percent']);
            $v['s.g'] = $r['grade'];
            $v['s.rating'] = $r['rating'];
            $v['s.remarks'] = $r['remarks'];

            $state = in_array($r['remarks'], ['Failed'], true) ? 'fail' : ($r['remarks'] === 'Conditional' ? 'cond' : ($r['mark'] ? 'mark' : 'ok'));

            return $r + ['v' => $v, 'state' => $state, 'missing' => $missing];
        })->sortBy(fn ($r) => mb_strtolower(implode(' ', array_slice($r['student']->sheetName(), 0, 2))))->values();

        return ['terms' => $terms, 'views' => $views, 'rows' => $rows, 'stats' => self::stats($rows, $views, $columns), 'weights' => $weights, 'termWeights' => $termWeights,
            'editable' => ! $locked, 'locked' => $locked, 'columns' => $columns, 'course' => $course];
    }

    /** Class averages for the foot of the sheet. */
    private static function stats($rows, array $views, $columns): array
    {
        $avg = function (array $values): string {
            $values = array_values(array_filter($values, fn ($x) => $x !== null));

            return $values === [] ? '–' : self::number(round(array_sum($values) / count($values), 1));
        };
        $stats = [];
        foreach ($columns as $col) {
            $scores = $rows->map(fn ($r) => $r['scores'][$col['key']] ?? null)->all();
            $stats['avg.'.$col['key']] = $avg($scores);
            $stats['n.'.$col['key']] = count(array_filter($scores, fn ($x) => $x !== null)).'/'.$rows->count();
        }
        $parse = fn ($text) => $text === '–' ? null : (float) rtrim($text, '%');
        foreach ($views as $t => $view) {
            foreach ($view['groups'] as $g) {
                $stats["avg.c.$t.{$g['cat']}.p"] = $avg($rows->map(fn ($r) => $parse($r['v']["c.$t.{$g['cat']}.p"]))->all()).'%';
            }
            if ($t !== 'all') {
                $stats["avg.t.$t.pct"] = $avg($rows->map(fn ($r) => $parse($r['v']["t.$t.pct"]))->all()).'%';
            }
        }
        $stats['avg.s.pct'] = $avg($rows->map(fn ($r) => $parse($r['v']['s.pct']))->all()).'%';
        $stats['passed'] = (string) $rows->where('remarks', 'Passed')->count();
        $stats['attention'] = (string) $rows->whereIn('state', ['fail', 'cond', 'mark'])->count();

        return array_map(fn ($s) => $s === '–%' ? '–' : $s, $stats);
    }

    /** What the page needs to refresh after one change: the student's row and the class figures. */
    public static function payload(Course $course, int $userId): array
    {
        $data = self::build($course);
        $row = $data['rows']->first(fn ($r) => $r['student']->id === $userId);

        return ['ok' => true, 'v' => $row['v'] ?? [], 'state' => $row['state'] ?? 'ok', 'missing' => $row['missing'] ?? 0, 'stats' => $data['stats']];
    }

    /** The whole record as an .xlsx file. */
    public static function toXlsx(Course $course, bool $blank = false): string
    {
        $data = self::build($course);
        $school = GradeSheet::school();
        $c = fn ($v, $s = 'plain') => ['v' => $v, 's' => $s];
        $num = fn (string $text) => $text === '' || $text === '–' ? null : (is_numeric(rtrim($text, '%')) ? (float) rtrim($text, '%') : $text);
        $rows = [];
        $rows[0] = [0 => $c(mb_strtoupper($school['name']), 'bold')];
        $rows[1] = [0 => $c('CLASS RECORD', 'bold')];
        $rows[2] = [0 => $c($course->code.' · '.$course->title.($course->setting('class_block') ? ' · '.$course->setting('class_block') : ''), 'plain')];
        $rows[3] = [0 => $c(trim(($course->term?->name ?? '').'   Instructor: '.($course->instructor?->name ?? '')), 'small')];
        $rows[4] = [0 => $c($blank ? 'Template: type the scores under each activity, then upload this file in the class record (Import). Keep the headers as they are.' : 'Grading: '.(Course::GRADE_PROFILES[$course->gradeProfile()]['label'] ?? 'Custom weights').'  ·  '.Grades::basePercent().'% base grade  ·  generated '.now()->format('M j, Y g:i A'), 'small')];

        $names = $c('#', 'head');
        $h1 = [0 => $c('', 'head'), 1 => $c('', 'head')];
        $h2 = [0 => $c('#', 'head'), 1 => $c('Student', 'head')];
        $h3 = [0 => $c('', 'head'), 1 => $c('Highest possible score', 'small')];
        $cols = []; // [kind, key]
        $i = 2;
        foreach ($data['views'] as $t => $view) {
            foreach ($view['groups'] as $g) {
                $h1[$i] = $c(($t === 'all' ? '' : $view['label'].' · ').$g['label'].' '.rtrim(rtrim(number_format($g['weight'], 1), '0'), '.').'%', 'head');
                foreach ($g['items'] as $it) {
                    $h2[$i] = $c($it['title'], 'head');
                    $h3[$i] = $c($it['points'], 'cellCenter');
                    $cols[$i++] = ['v', 'i.'.$it['key'], true];
                    $h1[$i - 1] ??= $c('', 'head');
                }
                $h2[$i] = $c('Total', 'head');
                $h3[$i] = $c($g['hps'], 'cellCenter');
                $cols[$i++] = ['v', "c.$t.{$g['cat']}.t", true];
                $h2[$i] = $c('%', 'head');
                $h3[$i] = $c('', 'cellCenter');
                $cols[$i++] = ['v', "c.$t.{$g['cat']}.p", true];
            }
            if ($t !== 'all') {
                $h1[$i] = $c($view['label'].' result', 'head');
                $h2[$i] = $c('%', 'head');
                $cols[$i++] = ['v', "t.$t.pct", true];
                $h2[$i] = $c('Grade', 'head');
                $cols[$i++] = ['v', "t.$t.g", false];
            }
        }
        foreach ([['s.pct', $data['termWeights'] ? 'Semestral %' : 'Final %', true], ['s.g', 'Grade', false], ['s.rating', 'Rating', false], ['s.remarks', 'Remarks', false]] as [$k, $label, $numeric]) {
            $h2[$i] = $c($label, 'head');
            $cols[$i++] = ['v', $k, $numeric];
        }
        $rows[6] = $h1;
        $rows[7] = $h2;
        $rows[8] = $h3;

        $r = 9;
        foreach ($data['rows'] as $n => $row) {
            [$last, $first, $mi] = $row['student']->sheetName();
            $cells = [0 => $c($n + 1, 'cellCenter'), 1 => $c(mb_strtoupper($last).', '.$first.($mi ? ' '.$mi : ''), 'cell')];
            foreach ($cols as $col => [, $key, $numeric]) {
                $text = $blank ? '' : (string) ($row['v'][$key] ?? '');
                $cells[$col] = $c($numeric ? $num($text) : ($text === '–' ? '' : $text), 'cellCenter');
            }
            $rows[$r++] = $cells;
        }
        $rows[$r] = $blank ? [] : [1 => $c('Class average', 'bold')] + collect($cols)->mapWithKeys(fn ($def, $col) => [$col => $c(($data['stats']['avg.'.str_replace('i.', '', $def[1])] ?? '') !== '' ? $num((string) ($data['stats']['avg.'.str_replace('i.', '', $def[1])] ?? '')) : '', 'cellCenter')])->all();

        $widths = [0 => 4.5, 1 => 30] + collect($cols)->mapWithKeys(fn ($def, $col) => [$col => in_array($def[1], ['s.rating'], true) ? 20 : 11])->all();

        return Xlsx::write($rows, ['widths' => $widths, 'title' => 'Class record', 'landscape' => true]);
    }
}
