<?php

namespace App\Support;

use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\QuizManualScore;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/** Builds gradebook rows from assignments, quizzes, category weights and the grading scale. */
class Grades
{
    /** Grading system of the college (Sec. 84): grade, lowest percent, adjectival rating, transmutation range and its upper edge. */
    public const TABLE = [
        ["1.00", 98, "Excellent", "1.00 – 1.12", 1.12],
        ["1.25", 95, "Superior", "1.13 – 1.37", 1.37],
        ["1.50", 92, "Very Good", "1.38 – 1.62", 1.62],
        ["1.75", 89, "Good", "1.63 – 1.87", 1.87],
        ["2.00", 86, "Highly Satisfactory", "1.88 – 2.12", 2.12],
        ["2.25", 83, "Satisfactory", "2.13 – 2.37", 2.37],
        ["2.50", 80, "Better Than Average", "2.38 – 2.62", 2.62],
        ["2.75", 77, "Average", "2.63 – 2.87", 2.87],
        ["3.00", 75, "Passing", "2.88 – 3.12", 3.12],
        ["4.00", 73, "Conditional", "3.13 – 4.50", 4.50],
        ["5.00", 0, "Failure", "4.51 – 5.00", 5.00],
    ];

    /** Marks entered by the instructor or registrar instead of a grade (DRP comes from dropping the course). */
    public const MARKS = ["INC" => "Incomplete", "IP" => "In Progress", "DRP" => "Dropped"];

    public const DEFAULT_SCALE = self::PH_SCALE;

    public static function scale(): array
    {
        $scale = [];
        foreach (preg_split('/\r?\n/', Setting::get('grading.scale', self::DEFAULT_SCALE)) as $line) {
            if (str_contains($line, ':')) {
                [$letter, $min] = array_map('trim', explode(':', $line, 2));
                $scale[$letter] = (float) $min;
            }
        }
        arsort($scale);

        return $scale;
    }

    /** The college scale: 1.00 (highest) to 3.00 (passing), 4.00 conditional, 5.00 failure. */
    public const PH_SCALE = "1.00:98\n1.25:95\n1.50:92\n1.75:89\n2.00:86\n2.25:83\n2.50:80\n2.75:77\n3.00:75\n4.00:73\n5.00:0";

    /** Lowest percent that passes (Settings → Grading). */
    public static function passingPercent(): float
    {
        return (float) Setting::get('grading.passing_percent', '75');
    }

    /** Base grade (Sec. 85): a student who earns nothing starts at this percent, and full marks is still 100. 0 turns it off. */
    public static function basePercent(): float
    {
        return max(0.0, min(99.0, (float) Setting::get('grading.base_percent', '50')));
    }

    /** A raw score percent on the base grade: 50% raw becomes 75 with the 50% base. */
    public static function adjust(?float $raw): ?float
    {
        if ($raw === null) {
            return null;
        }
        $base = self::basePercent();

        return round($base + $raw * (100 - $base) / 100, 1);
    }

    /** The raw percent that reaches the passing mark once the base grade is applied (50 with a 50% base and 75 to pass). */
    public static function rawPassingPercent(): float
    {
        $base = self::basePercent();

        return round(max(0, (self::passingPercent() - $base) / (100 - $base) * 100), 1);
    }

    /** For a raw quiz or activity score. */
    public static function passesRaw(?float $raw): bool
    {
        return self::passes(self::adjust($raw));
    }

    /** True while the scale is the numeric 1.00–5.00 one (transmutation and the adjectival table apply only to it). */
    public static function numeric(): bool
    {
        $keys = array_keys(self::scale());

        return $keys !== [] && count(array_filter($keys, fn ($k) => ! is_numeric($k))) === 0;
    }

    /** A term average such as 1.87 (0.4 × midterm grade + 0.6 × final grade) becomes an official grade (transmutation table). */
    public static function transmute(float $average): string
    {
        $average = round($average, 2);
        foreach (self::TABLE as [$grade, , , , $upTo]) {
            if ($average <= $upTo) {
                return $grade;
            }
        }

        return "5.00";
    }

    /** Adjectival rating of a grade or mark ("Excellent", "Incomplete"…). */
    public static function rating(?string $grade): string
    {
        if ($grade !== null && isset(self::MARKS[$grade])) {
            return self::MARKS[$grade];
        }
        foreach (self::TABLE as [$g, , $rating]) {
            if ($grade !== null && is_numeric($grade) && is_numeric($g) && (float) $g === (float) $grade) {
                return $rating;
            }
        }

        return "";
    }

    /** Remarks for a grade or mark on the grade sheet. */
    public static function remarksOf(?string $grade): string
    {
        if ($grade === null || $grade === "" || $grade === "–") {
            return "No Grade";
        }
        if (isset(self::MARKS[$grade])) {
            return self::MARKS[$grade];
        }
        if (! is_numeric($grade)) {
            return "Passed";
        }

        return (float) $grade <= 3.0 ? "Passed" : ((float) $grade <= 4.0 ? "Conditional" : "Failed");
    }

    public static function passes(?float $percent): bool
    {
        return $percent === null || $percent >= self::passingPercent();
    }

    /** Grade sheet remarks for a percent. */
    public static function remarks(?float $percent): string
    {
        if ($percent === null) {
            return 'No Grade';
        }

        return self::numeric() ? self::remarksOf(self::letter($percent)) : (self::passes($percent) ? 'Passed' : 'Failed');
    }

    public static function letter(?float $percent): string
    {
        if ($percent === null) {
            return '–';
        }
        foreach (self::scale() as $letter => $min) {
            if ($percent >= $min) {
                return $letter;
            }
        }

        return 'F';
    }

    /** Gradebook for a course: columns plus one row per student. */
    public static function forCourse(Course $course, ?Collection $students = null): array
    {
        $students ??= $course->students()->get();
        $assignments = $course->assignments()->where(fn ($q) => $q->where('published', true)->orWhere('record_only', true))->orderBy('due_at')->orderBy('id')->get();
        $quizzes = $course->quizzes()->where('published', true)->with('questions')->orderBy('due_at')->get();
        $ids = $students->pluck('id');

        $submissions = Submission::whereIn('assignment_id', $assignments->pluck('id'))->whereIn('user_id', $ids)->get()->groupBy(fn ($s) => $s->assignment_id.'-'.$s->user_id);
        $attempts = QuizAttempt::whereIn('quiz_id', $quizzes->pluck('id'))->whereIn('user_id', $ids)->whereNotNull('submitted_at')->get()
            ->groupBy(fn ($a) => $a->quiz_id.'-'.$a->user_id)->map(fn ($g) => $g->sortByDesc('score')->first());
        // A score the teacher typed by hand in the class record replaces the attempt
        $manual = QuizManualScore::whereIn('quiz_id', $quizzes->pluck('id'))->whereIn('user_id', $ids)->get()->keyBy(fn ($m) => $m->quiz_id.'-'.$m->user_id);

        $columns = $assignments->map(fn ($a) => ['key' => 'a'.$a->id, 'title' => $a->title, 'category' => $a->category, 'grade_category' => $course->gradeCategoryOf($a->category), 'term' => $course->termOf($a->term, $a->due_at), 'points' => (float) $a->points, 'model' => $a])
            ->concat($quizzes->map(fn ($q) => ['key' => 'q'.$q->id, 'title' => $q->title, 'category' => $q->category ?: 'quiz', 'grade_category' => $course->gradeCategoryOf($q->category ?: 'quiz'), 'term' => $course->termOf($q->term, $q->due_at), 'points' => (float) $q->questions->sum('points'), 'model' => $q]));
        if ($course->usesTerms()) {
            $order = array_flip(array_keys(Course::TERMS));
            $columns = $columns->sortBy(fn ($c) => $order[$c['term']])->values();
        }

        $weights = $course->gradeWeights();
        $termWeights = $course->usesTerms() ? $course->termWeights() : null;
        $enrollments = $course->enrollments()->get()->keyBy('user_id');
        $rows = $students->map(function (User $student) use ($assignments, $quizzes, $submissions, $attempts, $manual, $weights, $columns, $termWeights, $enrollments) {
            $enrollment = $enrollments->get($student->id);
            $mark = $enrollment?->status === 'dropped' ? 'DRP' : (isset(self::MARKS[$enrollment?->grade_mark]) ? $enrollment->grade_mark : null);
            $scores = [];
            foreach ($assignments as $a) {
                $s = $submissions->get($a->id.'-'.$student->id)?->first();
                $scores['a'.$a->id] = $s?->graded_at ? $s->score : null;
            }
            foreach ($quizzes as $q) {
                $typed = $manual->get($q->id.'-'.$student->id);
                $scores['q'.$q->id] = $typed ? (float) $typed->score : $attempts->get($q->id.'-'.$student->id)?->score;
            }

            // "percent" is the grade in percent after the base grade; "raw" is the plain share of points earned
            if ($termWeights === null) {
                $raw = self::weighted($columns, $scores, $weights);
                $percent = self::adjust($raw);

                return ['student' => $student, 'scores' => $scores, 'raw' => $raw, 'percent' => $percent, 'terms' => null, 'mark' => $mark]
                    + self::official($percent === null ? null : self::letter($percent), $mark);
            }
            $rawTerms = [];
            foreach (array_keys(Course::TERMS) as $t) {
                $rawTerms[$t] = self::weighted($columns->where('term', $t), $scores, $weights);
            }
            $terms = array_map(fn ($p) => self::adjust($p), $rawTerms);
            $grade = self::termGrade($terms, $termWeights);

            return ['student' => $student, 'scores' => $scores, 'raw' => self::combine($rawTerms, $termWeights), 'percent' => self::combine($terms, $termWeights), 'terms' => $terms,
                'termGrades' => array_map(fn ($p) => $p === null ? null : self::letter($p), $terms), 'mark' => $mark] + self::official($grade, $mark);
        });

        return ['columns' => $columns, 'rows' => $rows, 'weights' => $weights, 'termWeights' => $termWeights];
    }

    /** The official grade of a student: a mark such as INC or DRP replaces it. */
    private static function official(?string $grade, ?string $mark): array
    {
        $grade = $mark ?? $grade;

        return ['grade' => $grade ?? '–', 'rating' => self::rating($grade), 'remarks' => $grade === null ? 'No Grade' : self::remarksOf($grade)];
    }

    /** Semestral grade: each term's percent becomes a grade, the grades are weighted (Midterm 40% + Final 60%), then transmuted. */
    public static function termGrade(array $terms, array $termWeights): ?string
    {
        if (! self::numeric()) {
            $percent = self::combine($terms, $termWeights);

            return $percent === null ? null : self::letter($percent);
        }
        $sum = 0.0;
        $total = 0.0;
        foreach ($terms as $t => $percent) {
            $w = (float) ($termWeights[$t] ?? 0);
            if ($percent !== null && $w > 0) {
                $sum += (float) self::letter($percent) * $w;
                $total += $w;
            }
        }

        return $total > 0 ? self::transmute($sum / $total) : null;
    }

    /** Semestral percent from term percents (e.g. Midterm 40% + Final 60%), over the terms that have grades so far. */
    public static function combine(array $terms, array $termWeights): ?float
    {
        $total = 0;
        $sum = 0;
        foreach ($terms as $t => $pct) {
            $w = (float) ($termWeights[$t] ?? 0);
            if ($pct !== null && $w > 0) {
                $total += $pct * $w;
                $sum += $w;
            }
        }

        return $sum > 0 ? round($total / $sum, 1) : null;
    }

    /** Weighted percent over graded work only; categories with nothing graded are left out and the rest re-normalised. */
    public static function weighted(Collection $columns, array $scores, array $weights): ?float
    {
        $byCategory = [];
        foreach ($columns as $col) {
            $score = $scores[$col['key']] ?? null;
            if ($score === null || $col['points'] <= 0) {
                continue;
            }
            $cat = $col['grade_category'] ?? $col['category'];
            $byCategory[$cat]['earned'] = ($byCategory[$cat]['earned'] ?? 0) + $score;
            $byCategory[$cat]['possible'] = ($byCategory[$cat]['possible'] ?? 0) + $col['points'];
        }
        $total = 0;
        $weightSum = 0;
        foreach ($byCategory as $category => $sum) {
            $w = (float) ($weights[$category] ?? 0);
            if ($w <= 0) {
                continue;
            }
            $total += $sum['earned'] / $sum['possible'] * 100 * $w;
            $weightSum += $w;
        }

        return $weightSum > 0 ? round($total / $weightSum, 1) : null;
    }
}
