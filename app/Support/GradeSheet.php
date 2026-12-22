<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The registrar's grade sheet (No. | Student ID | Name of students | Course & Year | Final grade | Remarks | Email,
 * grouped under Male and Female). Used both as the class list import format and as the grades export.
 */
class GradeSheet
{
    /** Header cell → field. Checked in order; the first pattern that matches a header cell wins. */
    private const HEADERS = [
        'student_number' => '/^student\s*(id|no\.?|number|#)$/',
        'last' => '/^(last\s*name|surname|family\s*name)$/',
        'first' => '/^(first\s*name|given\s*name)$/',
        'mi' => '/^(mi|m\.i\.?|middle\s*(initial|name))$/',
        'name' => '/^(name\s*of\s*students?|student\s*name|name|full\s*name)$/',
        'sex' => '/^(sex|gender)$/',
        'year_section' => '/^(course\s*(&|and)\s*year|year\s*(&|and)\s*section|course\s*year|block|section)$/',
        'grade' => '/^(final\s*grade|grade)$/',
        'remarks' => '/^remarks?$/',
        'email' => '/^(e-?mail|e-?mail\s*address)$/',
        'no' => '/^(no\.?|#)$/',
    ];

    /** Labels in the block above the table. */
    private const META = [
        'gradesheet_id' => '/^gradesheet\s*id$/',
        'code' => '/^course\s*no\.?$/',
        'title' => '/^descriptive\s*title$/',
        'class_block' => '/^course\s*and\s*year$/',
        'semester' => '/^semester$/',
        'academic_year' => '/^a\.?\s*y\.?$|^academic\s*year$|^school\s*year$/',
        'schedule' => '/^schedule$/',
    ];

    /**
     * Parse an uploaded .xlsx or .csv grade sheet / class list.
     *
     * @return array{meta: array<string,string>, rows: list<array<string,mixed>>, errors: list<string>}
     */
    public static function read(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        if ($extension === 'xlsx') {
            return self::parse(Xlsx::read($path));
        }
        if (in_array($extension, ['csv', 'txt'], true)) {
            $rows = [];
            $handle = fopen($path, 'r');
            while (($data = fgetcsv($handle, escape: '')) !== false) {
                $rows[] = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), $data);
            }
            fclose($handle);

            return self::parse($rows);
        }
        throw new RuntimeException('Upload an Excel (.xlsx) or CSV file. Older .xls files: open them in Excel and save as .xlsx.');
    }

    /** @param  array<int, array<int, string>>  $sheet */
    public static function parse(array $sheet): array
    {
        $sheet = array_values(array_map(fn ($r) => self::fill($r), $sheet));
        [$headerAt, $cols] = self::findHeader($sheet);
        if ($headerAt === null) {
            throw new RuntimeException('Could not find the table header. The sheet needs a row with “Student ID”, “Name of students” and “Email” (download the template to see the layout).');
        }

        $meta = self::meta(array_slice($sheet, 0, $headerAt));
        $rows = [];
        $errors = [];
        $sex = null;
        $seen = [];
        $nameEnd = self::nameEnd($cols);

        for ($i = $headerAt + 1; $i < count($sheet); $i++) {
            $row = $sheet[$i];
            $texts = array_values(array_filter($row, fn ($c) => $c !== ''));
            if ($texts === []) {
                continue;
            }
            $first = mb_strtolower($texts[0]);
            if (str_starts_with($first, 'prepared by') || str_starts_with($first, 'signature over')) {
                break;
            }
            // Section rows ("Male", "Female") and the "Last , First MI" sub-header
            if (count($texts) <= 2 && in_array($first, ['male', 'female', 'm', 'f', 'boys', 'girls'], true)) {
                $sex = in_array($first, ['male', 'm', 'boys'], true) ? 'male' : 'female';

                continue;
            }
            if (in_array('last', array_map('mb_strtolower', $texts), true) && in_array('first', array_map('mb_strtolower', $texts), true)) {
                continue;
            }

            $get = fn ($field) => isset($cols[$field]) ? trim($row[$cols[$field]] ?? '') : '';
            $email = mb_strtolower($get('email'));
            $studentNumber = $get('student_number');
            if ($email === '' && $studentNumber === '') {
                continue; // totals, notes and blank lines
            }

            [$last, $firstName, $mi] = isset($cols['last'])
                ? [$get('last'), $get('first'), $get('mi')]
                : self::splitName($row, $cols['name'] ?? null, $nameEnd);
            $line = $i + 1;
            $rowSex = self::sex($get('sex')) ?? $sex;
            $item = [
                'line' => $line,
                'no' => $get('no'),
                'student_number' => $studentNumber,
                'last_name' => self::nameCase($last),
                'first_name' => self::nameCase($firstName),
                'middle_initial' => self::initial($mi),
                'sex' => $rowSex,
                'year_section' => preg_replace('/\s*-\s*/', ' - ', $get('year_section')),
                'grade' => $get('grade'),
                'remarks' => $get('remarks'),
                'email' => $email,
                'error' => null,
            ];
            $item['name'] = self::displayName($item);

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $item['error'] = $email === '' ? 'No email address' : 'Email address is not valid';
            } elseif ($item['last_name'] === '' && $item['first_name'] === '') {
                $item['error'] = 'No name';
            } elseif (isset($seen[$email])) {
                $item['error'] = 'Same email as line '.$seen[$email];
            } elseif (mb_strlen($studentNumber) > 50) {
                $item['error'] = 'Student ID is too long';
            }
            $seen[$email] ??= $line;
            $rows[] = $item;
            if (count($rows) >= 2000) {
                $errors[] = 'Stopped after 2,000 students.';
                break;
            }
        }
        if ($rows === []) {
            $errors[] = 'No students were found under the header row.';
        }

        return ['meta' => $meta, 'rows' => $rows, 'errors' => $errors];
    }

    /** The data for one course's grade sheet. */
    public static function build(Course $course): array
    {
        $course->loadMissing(['instructor', 'term']);
        $enrollments = $course->enrollments()->with('user')->get()->filter(fn ($e) => $e->user && $e->user->role === 'student');
        $students = $enrollments->pluck('user');
        $book = collect(Grades::forCourse($course, $students)['rows'])->keyBy(fn ($r) => $r['student']->id);

        $rows = $students->map(function (User $u) use ($book) {
            [$last, $first, $mi] = $u->sheetName();
            $result = $book[$u->id] ?? null;

            return [
                'user' => $u,
                'student_number' => (string) $u->student_number,
                'last_name' => mb_strtoupper($last),
                'first_name' => mb_strtoupper($first),
                'middle_initial' => mb_strtoupper($mi),
                'sex' => $u->sex,
                'year_section' => (string) $u->year_section,
                'percent' => $result['percent'] ?? null,
                'grade' => ! $result || $result['grade'] === '–' ? '' : $result['grade'],
                'remarks' => $result['remarks'] ?? 'No Grade',
                'email' => $u->email,
            ];
        })->sortBy(fn ($r) => self::sortKey($r['last_name'].' '.$r['first_name']))->values();

        $groups = collect(['male' => 'Male', 'female' => 'Female', '' => 'Not specified'])
            ->map(fn ($label, $key) => ['label' => $label, 'rows' => $rows->filter(fn ($r) => (string) $r['sex'] === $key)->values()])
            ->filter(fn ($g) => $g['rows']->isNotEmpty() || $g['label'] !== 'Not specified');

        $blocks = $rows->pluck('year_section')->filter()->countBy()->sortDesc();

        return [
            'school' => self::school(),
            'gradesheet_id' => (string) $course->setting('gradesheet_id', ''),
            'generated' => now(),
            'code' => $course->code,
            'title' => $course->title,
            'class_block' => (string) ($course->setting('class_block') ?: $blocks->keys()->first() ?: ''),
            'semester' => (string) ($course->setting('semester') ?: ($course->term?->name ?? '')),
            'academic_year' => (string) ($course->setting('academic_year') ?: self::academicYear($course)),
            'schedule' => (string) $course->setting('schedule', ''),
            'counts' => [
                'students' => $rows->count(),
                'dropped' => $rows->where('remarks', 'Dropped')->count(),
                'conditional' => $rows->where('remarks', 'Conditional')->count(),
                'passed' => $rows->where('remarks', 'Passed')->count(),
                'failed' => $rows->where('remarks', 'Failed')->count(),
                'incomplete' => $rows->where('remarks', 'Incomplete')->count(),
            ],
            'groups' => $groups,
            'instructor' => mb_strtoupper((string) $course->instructor?->name),
            'locked' => (bool) $course->grades_locked_at,
        ];
    }

    /** The grade sheet as an .xlsx file, laid out like the registrar's. $data = null gives the blank template. */
    public static function toXlsx(?array $data = null): string
    {
        $template = $data === null;
        $data ??= [
            'school' => self::school(), 'gradesheet_id' => '', 'generated' => null, 'code' => '', 'title' => '', 'class_block' => '', 'semester' => '',
            'academic_year' => '', 'schedule' => '', 'counts' => null, 'instructor' => '',
            'groups' => collect([['label' => 'Male', 'rows' => collect()], ['label' => 'Female', 'rows' => collect()]]),
        ];
        $c = fn ($v, $s = 'plain') => ['v' => $v, 's' => $s];
        $rows = [];
        $merges = [];
        $r = 0;
        $center = function (string $text, string $style = 'title') use (&$rows, &$merges, &$r, $c) {
            $rows[$r] = [0 => $c($text, $style)];
            $merges[] = 'A'.($r + 1).':J'.($r + 1);
            $r++;
        };

        $center(mb_strtoupper($data['school']['name']));
        $center($data['school']['address'], 'center');
        $center(trim(($data['school']['website'] ? 'Website: '.$data['school']['website'] : '').($data['school']['email'] ? '   Email address: '.$data['school']['email'] : '')), 'smallCenter');
        $r++;
        // A value spanning columns $from..$to (0-based), styled across the whole range so borders show
        $span = function (int $row, int $from, int $to, $value, string $style = 'plain') use (&$rows, &$merges, $c) {
            for ($i = $from; $i <= $to; $i++) {
                $rows[$row][$i] = $c($i === $from ? $value : '', $style);
            }
            if ($to > $from) {
                $merges[] = Xlsx::col($from).($row + 1).':'.Xlsx::col($to).($row + 1);
            }
        };
        $span($r, 6, 7, 'Gradesheet ID:');
        $span($r++, 8, 9, $data['gradesheet_id'], 'bold');
        $span($r, 6, 7, 'Date Generated:');
        $span($r++, 8, 9, $data['generated']?->format('Y-m-d h:i A') ?? '');
        $center('GRADE SHEET');
        $r++;
        $counts = $data['counts'];
        $span($r, 0, 1, 'Course No.:');
        $span($r, 2, 3, $data['code'], 'underline');
        $span($r, 4, 4, 'Descriptive Title:');
        $span($r++, 5, 9, $data['title'], 'underline');
        $span($r, 0, 1, 'Course and Year:');
        $span($r, 2, 3, $data['class_block'], 'underline');
        $span($r, 4, 4, 'Semester:');
        $span($r, 5, 6, $data['semester'], 'underline');
        $span($r, 7, 7, 'A.Y.:');
        $span($r++, 8, 9, $data['academic_year'], 'underline');
        $span($r, 0, 1, 'No. of Students:');
        $span($r, 2, 3, $counts ? $counts['students'] : '', 'underline');
        $span($r, 4, 4, 'Schedule:');
        $span($r++, 5, 9, $data['schedule'], 'underline');
        $span($r, 0, 1, 'Dropped:');
        $span($r, 2, 2, $counts ? $counts['dropped'] : '', 'boxValue');
        $span($r, 4, 4, 'Conditional:');
        $span($r, 5, 5, $counts ? $counts['conditional'] : '', 'boxValue');
        $span($r, 6, 6, 'Passed:');
        $span($r, 7, 7, $counts ? $counts['passed'] : '', 'boxValue');
        $span($r, 8, 8, 'Failed:');
        $span($r++, 9, 9, $counts ? $counts['failed'] : '', 'boxValue');
        $r++;
        $head = ['No.', 'Student ID', 'NAME OF STUDENTS', '', '', '', 'COURSE & YEAR', 'FINAL GRADE', 'REMARKS', 'EMAIL'];
        $rows[$r] = array_map(fn ($h) => $c($h, 'head'), $head);
        $merges[] = 'C'.($r + 1).':F'.($r + 1);
        $r++;

        $no = 0;
        foreach ($data['groups'] as $group) {
            $rows[$r] = [0 => $c($group['label'], 'head')] + array_fill(1, 9, $c('', 'head'));
            $merges[] = 'A'.($r + 1).':J'.($r + 1);
            $r++;
            foreach ($group['rows'] as $s) {
                $rows[$r++] = [
                    $c(++$no, 'cellCenter'), $c($s['student_number'], 'cell'), $c($s['last_name'], 'cell'), $c(',', 'cellCenter'), $c($s['first_name'], 'cell'),
                    $c($s['middle_initial'], 'cellCenter'), $c($s['year_section'], 'cellCenter'), $c($s['grade'], 'cellCenter'), $c($s['remarks'], 'cellCenter'), $c($s['email'], 'cell'),
                ];
            }
            if ($template) {
                for ($k = 0; $k < 3; $k++) {
                    $rows[$r++] = array_map(fn ($i) => $c('', $i === 3 ? 'cellCenter' : 'cell'), range(0, 9));
                }
            }
        }
        $r += 2;
        $rows[$r++] = [0 => $c('Prepared by:')];
        $r++;
        $rows[$r] = [1 => $c($data['instructor'], 'underline'), 2 => $c('', 'underline'), 3 => $c('', 'underline'), 4 => $c('', 'underline')];
        $merges[] = 'B'.($r + 1).':E'.($r + 1);
        $r++;
        $rows[$r] = [1 => $c('Signature over printed name of Instructor', 'small')];
        $merges[] = 'B'.($r + 1).':E'.($r + 1);

        return Xlsx::write($rows, [
            'title' => $template ? 'Grade Sheet' : ($data['code'].' '.$data['class_block']),
            'widths' => [6, 13, 18, 2.5, 24, 6, 14, 10, 11, 34],
            'merges' => $merges,
        ]);
    }

    public static function school(): array
    {
        return [
            'name' => Setting::get('school.name', 'Agusan del Sur State University'),
            'address' => Setting::get('school.address', 'Bunawan, Agusan del Sur'),
            'website' => Setting::get('school.website', 'http://adssu.edu.ph'),
            'email' => Setting::get('school.email', 'op@adssu.edu.ph'),
        ];
    }

    /** "Lemuel Bryan H. Alfanta" from the parts. */
    public static function displayName(array $p): string
    {
        return trim(preg_replace('/\s+/', ' ', $p['first_name'].' '.($p['middle_initial'] ? $p['middle_initial'].' ' : '').$p['last_name']));
    }

    /** ALFANTA → Alfanta, DELA CRUZ → Dela Cruz, O'NEIL → O'Neil; keeps Ñ. */
    public static function nameCase(string $s): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        if ($s === '' || (mb_strtoupper($s) !== $s && mb_strtolower($s) !== $s)) {
            return $s; // already mixed case: leave as typed
        }
        $s = mb_convert_case(mb_strtolower($s), MB_CASE_TITLE);

        return preg_replace_callback('/\b(Ii|Iii|Iv|Vi)\b/u', fn ($m) => mb_strtoupper($m[1]), $s);
    }

    private static function initial(string $mi): string
    {
        $mi = trim($mi, " \t.");

        return $mi === '' ? '' : mb_strtoupper(mb_substr($mi, 0, 3)).'.';
    }

    private static function sex(string $v): ?string
    {
        $v = mb_strtolower(trim($v));

        return match (true) {
            in_array($v, ['m', 'male', 'boy'], true) => 'male',
            in_array($v, ['f', 'female', 'girl'], true) => 'female',
            default => null,
        };
    }

    /** @return array{0: ?int, 1: array<string,int>} */
    private static function findHeader(array $sheet): array
    {
        foreach (array_slice($sheet, 0, 60, true) as $i => $row) {
            $cols = [];
            foreach ($row as $col => $cell) {
                $h = mb_strtolower(trim(preg_replace('/\s+/', ' ', $cell), " :"));
                foreach (self::HEADERS as $field => $pattern) {
                    if (! isset($cols[$field]) && preg_match($pattern, $h)) {
                        $cols[$field] = $col;
                        break;
                    }
                }
            }
            $hasName = isset($cols['name']) || isset($cols['last']);
            if (isset($cols['email']) && $hasName) {
                return [$i, $cols];
            }
        }

        return [null, []];
    }

    /** The name may span several cells (Last | , | First | MI) up to the next known column. */
    private static function nameEnd(array $cols): ?int
    {
        if (! isset($cols['name'])) {
            return null;
        }
        $after = array_filter($cols, fn ($c) => $c > $cols['name']);

        return $after ? min($after) - 1 : $cols['name'] + 3;
    }

    private static function splitName(array $row, ?int $start, ?int $end): array
    {
        if ($start === null) {
            return ['', '', ''];
        }
        $parts = [];
        for ($c = $start; $c <= $end; $c++) {
            $v = trim($row[$c] ?? '');
            if ($v !== '' && $v !== ',') {
                $parts[] = $v;
            }
        }
        if (count($parts) === 1) {
            // "ALFANTA, LEMUEL BRYAN H." in one cell
            if (str_contains($parts[0], ',')) {
                [$last, $rest] = array_map('trim', explode(',', $parts[0], 2));
            } else {
                $words = preg_split('/\s+/', $parts[0]);
                $last = count($words) > 1 ? array_pop($words) : '';
                $rest = implode(' ', $words);
            }
            $mi = '';
            if (preg_match('/^(.*\S)\s+([A-ZÑ]{1,2})\.?$/u', $rest, $m)) {
                [$rest, $mi] = [$m[1], $m[2]];
            }

            return [$last, $rest, $mi];
        }
        [$last, $first, $mi] = $parts + ['', '', ''];
        if ($mi === '' && preg_match('/^(.*\S)\s+([A-ZÑ])\.$/u', $first, $m)) {
            [$first, $mi] = [$m[1], $m[2]];
        }

        return [$last, $first, $mi];
    }

    private static function meta(array $rows): array
    {
        $meta = [];
        foreach ($rows as $row) {
            $cells = array_values(array_filter($row, fn ($c) => trim($c) !== ''));
            foreach ($cells as $k => $cell) {
                $label = mb_strtolower(trim($cell, " :\t"));
                foreach (self::META as $field => $pattern) {
                    if (! isset($meta[$field]) && preg_match($pattern, $label)) {
                        $next = $cells[$k + 1] ?? '';
                        if ($next !== '' && ! self::isMetaLabel($next)) {
                            $meta[$field] = trim(preg_replace('/\s+/', ' ', $next));
                        }
                    }
                }
            }
        }

        return $meta;
    }

    private static function isMetaLabel(string $s): bool
    {
        $label = mb_strtolower(trim($s, " :\t"));
        foreach (self::META + ['x' => '/^(dropped|conditional|passed|failed|no\.\s*of\s*students|date\s*generated)$/'] as $pattern) {
            if (preg_match($pattern, $label)) {
                return true;
            }
        }

        return false;
    }

    /** Make a sparse row dense (keys 0..max) as strings. */
    private static function fill(array $row): array
    {
        if ($row === []) {
            return [];
        }
        $out = array_fill(0, max(array_keys($row)) + 1, '');
        foreach ($row as $k => $v) {
            $out[$k] = trim((string) $v);
        }

        return $out;
    }

    private static function sortKey(string $s): string
    {
        return strtr(mb_strtoupper($s), ['Ñ' => 'N~']);
    }

    private static function academicYear(Course $course): string
    {
        $start = $course->term?->starts_on;
        if (! $start) {
            return '';
        }
        $y = (int) $start->format('Y');
        $first = (int) $start->format('n') >= 6 ? $y : $y - 1;

        return $first.'-'.($first + 1);
    }

    /** Groups for a parsed upload, in sheet order. */
    public static function groupParsed(array $rows): Collection
    {
        return collect($rows)->groupBy(fn ($r) => $r['sex'] ?? '');
    }
}
