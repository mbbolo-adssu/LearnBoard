<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Minimal .xlsx reader and writer (no Composer packages are available on this server).
 * Reads the first worksheet as rows of strings; writes one styled worksheet.
 */
class Xlsx
{
    /** @return array<int, array<int, string>> rows (0-based) of cells keyed by 0-based column index */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sst = self::xml($xml);
            foreach ($sst->si as $si) {
                $shared[] = self::text($si);
            }
        }
        $sheetPath = self::firstSheetPath($zip);
        $xml = $zip->getFromName($sheetPath);
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('The workbook has no worksheet.');
        }

        $rows = [];
        foreach (self::xml($xml)->sheetData->row as $row) {
            $r = (int) $row['r'] - 1;
            foreach ($row->c as $c) {
                [$col] = self::ref((string) $c['r']);
                $type = (string) $c['t'];
                $value = match ($type) {
                    's' => $shared[(int) $c->v] ?? '',
                    'inlineStr' => self::text($c->is),
                    'b' => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                    default => (string) $c->v,
                };
                if ($value !== '') {
                    $rows[$r][$col] = trim($value);
                }
            }
        }
        ksort($rows);

        return $rows;
    }

    /**
     * Build a workbook.
     *
     * @param  array<int, array<int, string|int|float|null|array{v: mixed, s?: string}>>  $rows  cells as values or ['v' => value, 's' => style]
     * @param  array{widths?: array<int, float>, merges?: string[], title?: string, landscape?: bool, rowHeights?: array<int, float>}  $opt
     */
    public static function write(array $rows, array $opt = []): string
    {
        $styles = self::styleIndex();
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        if (! empty($opt['widths'])) {
            $sheet .= '<cols>';
            foreach ($opt['widths'] as $i => $w) {
                $sheet .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
            }
            $sheet .= '</cols>';
        }
        $sheet .= '<sheetData>';
        // Write every row, blank ones too: some readers (Quick Look, older viewers) stop at the first gap.
        $rows = $rows === [] ? [] : array_replace(array_fill(0, max(array_keys($rows)) + 1, []), $rows);
        foreach ($rows as $r => $cells) {
            ksort($cells);
            $cells += [0 => ['v' => null, 's' => 'blank']]; // every row starts at column A (Quick Look stops at rows without it)
            ksort($cells);
            $height = $opt['rowHeights'][$r] ?? null;
            $sheet .= '<row r="'.($r + 1).'"'.($height ? ' ht="'.$height.'" customHeight="1"' : '').'>';
            foreach ($cells as $c => $cell) {
                $value = is_array($cell) ? ($cell['v'] ?? null) : $cell;
                $named = is_array($cell) ? ($cell['s'] ?? 'plain') : 'plain';
                $style = $styles[$named] ?? 0;
                $ref = self::col($c).($r + 1);
                if ($value === null || $value === '') {
                    $sheet .= $style || $named === 'blank' ? '<c r="'.$ref.'" s="'.$style.'"/>' : '';
                } elseif (is_int($value) || is_float($value)) {
                    $sheet .= '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
                } else {
                    $sheet .= '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) $value).'</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData>';
        if (! empty($opt['merges'])) {
            $sheet .= '<mergeCells count="'.count($opt['merges']).'">';
            foreach ($opt['merges'] as $m) {
                $sheet .= '<mergeCell ref="'.$m.'"/>';
            }
            $sheet .= '</mergeCells>';
        }
        $sheet .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>';
        $sheet .= '<pageSetup paperSize="9" orientation="'.(($opt['landscape'] ?? true) ? 'landscape' : 'portrait').'" fitToWidth="1" fitToHeight="0"/>';
        $sheet .= '</worksheet>';

        $title = self::esc(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $opt['title'] ?? 'Sheet1'), 0, 31));
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$title.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => self::stylesXml(),
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $data = file_get_contents($tmp);
        @unlink($tmp);

        return $data;
    }

    /** 0-based column index to letters (0 → A). */
    public static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    /** Named cell styles → index in styles.xml (order must match stylesXml). */
    private static function styleIndex(): array
    {
        return ['plain' => 0, 'bold' => 1, 'title' => 2, 'head' => 3, 'cell' => 4, 'cellCenter' => 5, 'underline' => 6, 'small' => 7, 'boxLabel' => 8, 'boxValue' => 9, 'center' => 10, 'smallCenter' => 11];
    }

    private static function stylesXml(): string
    {
        // fonts: 0 normal, 1 bold, 2 bold 12, 3 small
        // fills: 0 none, 1 gray125 (required), 2 green header (as on the ADSSU grade sheet)
        // borders: 0 none, 1 thin all, 2 bottom only
        $xf = fn ($font, $fill, $border, $h = null, $wrap = false) => '<xf numFmtId="0" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"'.($h ? ' horizontal="'.$h.'"' : '').($wrap ? ' wrapText="1"' : '').'/></xf>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4"><font><sz val="10"/><name val="Times New Roman"/></font><font><b/><sz val="10"/><name val="Times New Roman"/></font><font><b/><sz val="12"/><name val="Times New Roman"/></font><font><sz val="9"/><name val="Times New Roman"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF92D592"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right><top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color auto="1"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="12">'
            .$xf(0, 0, 0)                      // plain
            .$xf(1, 0, 0)                      // bold
            .$xf(2, 0, 0, 'center')            // title
            .$xf(0, 2, 1, 'center', true)      // head (green, bordered)
            .$xf(0, 0, 1)                      // cell
            .$xf(0, 0, 1, 'center')            // cellCenter
            .$xf(1, 0, 2)                      // underline (bold value with bottom border)
            .$xf(3, 0, 0)                      // small
            .$xf(0, 0, 1)                      // boxLabel
            .$xf(0, 0, 1, 'center')            // boxValue
            .$xf(0, 0, 0, 'center')            // center
            .$xf(3, 0, 0, 'center')            // smallCenter
            .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb && $rels) {
            $wbx = self::xml($wb);
            $first = $wbx->sheets->sheet[0] ?? null;
            if ($first) {
                $rid = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach (self::xml($rels)->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** "C12" → [2, 11] */
    private static function ref(string $ref): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
        $col = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $col = $col * 26 + (ord($ch) - 64);
        }

        return [$col - 1, (int) ($m[2] ?? 1) - 1];
    }

    private static function text(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    private static function xml(string $xml): \SimpleXMLElement
    {
        $el = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        if ($el === false) {
            throw new RuntimeException('The workbook could not be read.');
        }

        return $el;
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
