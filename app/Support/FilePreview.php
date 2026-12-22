<?php

namespace App\Support;

use ZipArchive;

/**
 * Reads a stored file for the in-page previewer. Everything is done on this server: files never go
 * to an outside viewer (Google, Microsoft), so student work and class files stay private.
 *
 * PDF, images and audio are shown by the browser as they are. Office and OpenDocument files are
 * shown as their text (paragraphs, slides, sheet cells); formatting and pictures are not.
 */
class FilePreview
{
    /** Shown by the browser itself. */
    public const NATIVE = ['pdf' => 'pdf', 'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'gif' => 'image', 'webp' => 'image',
        'mp3' => 'audio', 'wav' => 'audio', 'm4a' => 'audio', 'ogg' => 'audio', 'oga' => 'audio'];

    /** Read here and shown as text, a table or slides. */
    public const READ = ['txt' => 'text', 'md' => 'text', 'csv' => 'table', 'docx' => 'doc', 'odt' => 'doc',
        'pptx' => 'slides', 'ppsx' => 'slides', 'odp' => 'slides', 'xlsx' => 'sheets', 'ods' => 'sheets', 'zip' => 'archive'];

    private const MAX_TEXT = 300_000;      // bytes of plain text shown
    private const MAX_XML = 25_000_000;    // largest XML part read from an Office file (guards against zip bombs)
    private const MAX_ROWS = 200;
    private const MAX_COLS = 30;
    private const MAX_SHEETS = 5;
    private const MAX_PARAGRAPHS = 1500;

    public static function ext(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function supports(?string $name): bool
    {
        $ext = self::ext((string) $name);

        return isset(self::NATIVE[$ext]) || isset(self::READ[$ext]);
    }

    /** Old binary Office formats can't be read without Office installed. */
    public static function hint(?string $name): ?string
    {
        return in_array(self::ext((string) $name), ['doc', 'ppt', 'pps', 'xls', 'rtf'], true)
            ? 'Older Office files (.doc, .ppt, .xls) can\'t be previewed. Save them as .docx, .pptx or .xlsx to preview them here.'
            : null;
    }

    /** @return array{mode: string, data: mixed, note?: string} */
    public static function read(string $absPath, string $name): array
    {
        $ext = self::ext($name);
        if (isset(self::NATIVE[$ext])) {
            return ['mode' => self::NATIVE[$ext], 'data' => null];
        }

        try {
            return match (self::READ[$ext] ?? null) {
                'text' => ['mode' => 'text', 'data' => self::text($absPath)],
                'table' => ['mode' => 'sheets', 'data' => [['name' => $name, 'rows' => self::csv($absPath)]]],
                'doc' => ['mode' => 'doc', 'data' => $ext === 'docx' ? self::docx($absPath) : self::odt($absPath)],
                'slides' => ['mode' => 'slides', 'data' => $ext === 'odp' ? self::odp($absPath) : self::pptx($absPath)],
                'sheets' => ['mode' => 'sheets', 'data' => $ext === 'ods' ? self::ods($absPath) : self::xlsx($absPath)],
                'archive' => ['mode' => 'archive', 'data' => self::zipList($absPath)],
                default => ['mode' => 'none', 'data' => null],
            };
        } catch (\Throwable $e) {
            report($e);

            return ['mode' => 'none', 'data' => null, 'note' => 'This file could not be read. It may be damaged or password-protected.'];
        }
    }

    private static function clean(string $s): string
    {
        $s = mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
    }

    private static function text(string $path): array
    {
        $raw = (string) file_get_contents($path, false, null, 0, self::MAX_TEXT + 1);

        return ['body' => self::clean(substr($raw, 0, self::MAX_TEXT)), 'cut' => strlen($raw) > self::MAX_TEXT];
    }

    private static function csv(string $path): array
    {
        $rows = [];
        $h = fopen($path, 'r');
        $first = (string) fgets($h);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        rewind($h);
        while (count($rows) < self::MAX_ROWS && ($r = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            $rows[] = array_map(fn ($c) => self::clean((string) $c), array_slice($r, 0, self::MAX_COLS));
        }
        fclose($h);

        return $rows;
    }

    private static function zip(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Not a readable Office file');
        }

        return $zip;
    }

    private static function part(ZipArchive $zip, string $name): ?\DOMDocument
    {
        $stat = $zip->statName($name);
        if (! $stat || $stat['size'] > self::MAX_XML) {
            return null;
        }
        $dom = new \DOMDocument;
        // LIBXML_NONET: never fetch anything; entities are not expanded (PHP 8 default)
        if (! @$dom->loadXML((string) $zip->getFromName($name), LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            return null;
        }

        return $dom;
    }

    private static function xp(\DOMDocument $dom): \DOMXPath
    {
        $x = new \DOMXPath($dom);
        foreach ([
            'w' => 'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
            'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
            's' => 'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
            'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
            'text' => 'urn:oasis:names:tc:opendocument:xmlns:text:1.0',
            'draw' => 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0',
            'table' => 'urn:oasis:names:tc:opendocument:xmlns:table:1.0',
            'office' => 'urn:oasis:names:tc:opendocument:xmlns:office:1.0',
        ] as $p => $ns) {
            $x->registerNamespace($p, $ns);
        }

        return $x;
    }

    /** Paragraphs of a Word file; headings and list items are marked. Tables come through row by row. */
    private static function docx(string $path): array
    {
        $zip = self::zip($path);
        $dom = self::part($zip, 'word/document.xml');
        $zip->close();
        if (! $dom) {
            return [];
        }
        $x = self::xp($dom);
        $out = [];
        foreach ($x->query('//w:body//w:p') as $p) {
            $text = '';
            foreach ($x->query('.//w:t|.//w:tab|.//w:br', $p) as $n) {
                $text .= $n->localName === 't' ? $n->textContent : ($n->localName === 'tab' ? "\t" : "\n");
            }
            $text = trim(self::clean($text));
            if ($text === '') {
                continue;
            }
            $style = strtolower((string) $x->evaluate('string(w:pPr/w:pStyle/@w:val)', $p));
            $kind = match (true) {
                str_contains($style, 'title') => 'h1',
                (bool) preg_match('/heading\s*1|^1$/', $style) => 'h2',
                str_contains($style, 'heading') => 'h3',
                $x->query('w:pPr/w:numPr', $p)->length > 0 || str_contains($style, 'list') => 'li',
                default => 'p',
            };
            $out[] = ['kind' => $kind, 'text' => $text];
            if (count($out) >= self::MAX_PARAGRAPHS) {
                break;
            }
        }

        return $out;
    }

    private static function odt(string $path): array
    {
        $zip = self::zip($path);
        $dom = self::part($zip, 'content.xml');
        $zip->close();
        if (! $dom) {
            return [];
        }
        $x = self::xp($dom);
        $out = [];
        foreach ($x->query('//office:text//text:h|//office:text//text:p') as $p) {
            $text = trim(self::clean($p->textContent));
            if ($text === '') {
                continue;
            }
            $inList = $x->query('ancestor::text:list-item', $p)->length > 0;
            $out[] = ['kind' => $p->localName === 'h' ? ((int) $p->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:text:1.0', 'outline-level') <= 1 ? 'h2' : 'h3') : ($inList ? 'li' : 'p'), 'text' => $text];
            if (count($out) >= self::MAX_PARAGRAPHS) {
                break;
            }
        }

        return $out;
    }

    /** Slides in order, each as its lines of text (the first line is usually the title), plus speaker notes. */
    private static function pptx(string $path): array
    {
        $zip = self::zip($path);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = (string) $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $n, $m)) {
                $files[(int) $m[1]] = $n;
            }
        }
        // Use the presentation's own slide order when it can be read
        $order = [];
        if (($pres = self::part($zip, 'ppt/presentation.xml')) && ($rels = self::part($zip, 'ppt/_rels/presentation.xml.rels'))) {
            $targets = [];
            foreach ($rels->getElementsByTagName('Relationship') as $r) {
                $targets[$r->getAttribute('Id')] = 'ppt/'.ltrim($r->getAttribute('Target'), '/');
            }
            foreach (self::xp($pres)->query('//*[local-name()="sldId"]') as $s) {
                $t = $targets[$s->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')] ?? null;
                if ($t && in_array($t, $files, true)) {
                    $order[] = $t;
                }
            }
        }
        if (! $order) {
            ksort($files);
            $order = array_values($files);
        }

        $slides = [];
        foreach (array_slice($order, 0, 300) as $file) {
            $dom = self::part($zip, $file);
            $lines = $dom ? self::drawingLines($dom) : [];
            $notes = [];
            $rel = self::part($zip, preg_replace('#slides/(slide\d+\.xml)$#', 'slides/_rels/$1.rels', $file));
            foreach ($rel ? $rel->getElementsByTagName('Relationship') : [] as $r) {
                if (str_ends_with($r->getAttribute('Type'), '/notesSlide')) {
                    $nd = self::part($zip, 'ppt/notesSlides/'.basename($r->getAttribute('Target')));
                    $notes = $nd ? array_values(array_filter(self::drawingLines($nd), fn ($l) => ! ctype_digit($l))) : [];
                }
            }
            $slides[] = ['title' => $lines[0] ?? '', 'lines' => array_slice($lines, 1), 'notes' => $notes];
        }
        $zip->close();

        return $slides;
    }

    private static function drawingLines(\DOMDocument $dom): array
    {
        $x = self::xp($dom);
        $lines = [];
        foreach ($x->query('//a:p') as $p) {
            $t = trim(self::clean(implode('', array_map(fn ($n) => $n->textContent, iterator_to_array($x->query('.//a:t', $p))))));
            if ($t !== '') {
                $lines[] = $t;
            }
        }

        return $lines;
    }

    private static function odp(string $path): array
    {
        $zip = self::zip($path);
        $dom = self::part($zip, 'content.xml');
        $zip->close();
        if (! $dom) {
            return [];
        }
        $x = self::xp($dom);
        $slides = [];
        foreach ($x->query('//draw:page') as $page) {
            $lines = [];
            foreach ($x->query('.//text:p[not(ancestor::*[local-name()="notes"])]', $page) as $p) {
                if (($t = trim(self::clean($p->textContent))) !== '') {
                    $lines[] = $t;
                }
            }
            $notes = [];
            foreach ($x->query('.//*[local-name()="notes"]//text:p', $page) as $p) {
                if (($t = trim(self::clean($p->textContent))) !== '') {
                    $notes[] = $t;
                }
            }
            $slides[] = ['title' => $lines[0] ?? '', 'lines' => array_slice($lines, 1), 'notes' => $notes];
        }

        return $slides;
    }

    /** First sheets of a workbook as grids of the values Excel last saved (formulas show their results). */
    private static function xlsx(string $path): array
    {
        $zip = self::zip($path);
        $strings = [];
        if ($ss = self::part($zip, 'xl/sharedStrings.xml')) {
            $x = self::xp($ss);
            foreach ($x->query('//s:si') as $si) {
                $strings[] = self::clean(implode('', array_map(fn ($n) => $n->textContent, iterator_to_array($x->query('.//s:t', $si)))));
            }
        }
        $sheets = [];
        $targets = [];
        if ($rels = self::part($zip, 'xl/_rels/workbook.xml.rels')) {
            foreach ($rels->getElementsByTagName('Relationship') as $r) {
                $t = $r->getAttribute('Target');
                $targets[$r->getAttribute('Id')] = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/'.$t;
            }
        }
        if ($wb = self::part($zip, 'xl/workbook.xml')) {
            $i = 0;
            foreach (self::xp($wb)->query('//s:sheets/s:sheet') as $s) {
                $i++;
                $file = $targets[$s->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')] ?? "xl/worksheets/sheet{$i}.xml";
                $sheets[] = ['name' => self::clean($s->getAttribute('name')), 'file' => $file];
            }
        }
        $out = [];
        foreach (array_slice($sheets, 0, self::MAX_SHEETS) as $sheet) {
            $dom = self::part($zip, $sheet['file']);
            if (! $dom) {
                continue;
            }
            $x = self::xp($dom);
            $grid = [];
            $maxCol = 0;
            foreach ($x->query('//s:sheetData/s:row') as $row) {
                $r = (int) $row->getAttribute('r') ?: count($grid) + 1;
                if ($r > self::MAX_ROWS) {
                    break;
                }
                $col = 0;
                foreach ($x->query('s:c', $row) as $c) {
                    $col = ($ref = $c->getAttribute('r')) ? self::colIndex($ref) : $col + 1;
                    if ($col > self::MAX_COLS) {
                        continue;
                    }
                    $type = $c->getAttribute('t');
                    $v = $x->evaluate('string(s:v)', $c);
                    $val = match ($type) {
                        's' => $strings[(int) $v] ?? '',
                        'inlineStr' => self::clean(implode('', array_map(fn ($n) => $n->textContent, iterator_to_array($x->query('.//s:t', $c))))),
                        'b' => $v === '1' ? 'TRUE' : 'FALSE',
                        default => is_numeric($v) ? self::num($v) : self::clean($v),
                    };
                    if ($val !== '') {
                        $grid[$r][$col] = $val;
                        $maxCol = max($maxCol, $col);
                    }
                }
            }
            $rows = [];
            if ($grid) {
                for ($r = 1, $last = max(array_keys($grid)); $r <= $last; $r++) {
                    $rows[] = array_map(fn ($c) => $grid[$r][$c] ?? '', range(1, max(1, $maxCol)));
                }
            }
            $out[] = ['name' => $sheet['name'], 'rows' => $rows];
        }
        $zip->close();

        return $out;
    }

    private static function colIndex(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref))) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }

    private static function num(string $v): string
    {
        $f = (float) $v;

        return floor($f) == $f && abs($f) < 1e15 ? (string) (int) $f : (string) round($f, 4);
    }

    private static function ods(string $path): array
    {
        $zip = self::zip($path);
        $dom = self::part($zip, 'content.xml');
        $zip->close();
        if (! $dom) {
            return [];
        }
        $x = self::xp($dom);
        $tn = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
        $out = [];
        foreach ($x->query('//table:table') as $i => $table) {
            if ($i >= self::MAX_SHEETS) {
                break;
            }
            $rows = [];
            foreach ($x->query('.//table:table-row', $table) as $row) {
                $cells = [];
                foreach ($x->query('table:table-cell|table:covered-table-cell', $row) as $c) {
                    $repeat = min(self::MAX_COLS, max(1, (int) $c->getAttributeNS($tn, 'number-columns-repeated')));
                    $val = trim(self::clean(implode("\n", array_map(fn ($p) => $p->textContent, iterator_to_array($x->query('text:p', $c))))));
                    for ($k = 0; $k < $repeat && count($cells) < self::MAX_COLS; $k++) {
                        $cells[] = $val;
                    }
                }
                while ($cells && end($cells) === '') {
                    array_pop($cells);
                }
                $repeatRows = min(self::MAX_ROWS, max(1, (int) $row->getAttributeNS($tn, 'number-rows-repeated')));
                for ($k = 0; $k < $repeatRows && count($rows) < self::MAX_ROWS; $k++) {
                    $rows[] = $cells;
                }
            }
            while ($rows && end($rows) === []) {
                array_pop($rows);
            }
            $w = $rows ? max(array_map('count', $rows)) : 0;
            $out[] = ['name' => self::clean($table->getAttributeNS($tn, 'name')), 'rows' => array_map(fn ($r) => array_pad($r, $w, ''), $rows)];
        }

        return $out;
    }

    private static function zipList(string $path): array
    {
        $zip = self::zip($path);
        $items = [];
        for ($i = 0; $i < min($zip->numFiles, 500); $i++) {
            $s = $zip->statIndex($i);
            if ($s && ! str_ends_with($s['name'], '/')) {
                $items[] = ['name' => self::clean($s['name']), 'size' => $s['size']];
            }
        }
        $total = $zip->numFiles;
        $zip->close();

        return ['items' => $items, 'total' => $total];
    }
}
