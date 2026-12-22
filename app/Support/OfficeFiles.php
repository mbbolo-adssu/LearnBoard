<?php

namespace App\Support;

use ZipArchive;

/**
 * Writes small, valid Word, PowerPoint, Excel and PDF files from plain text, without Office installed.
 * Used for dummy class data (lesson handouts, rubrics, student submissions). Files open in Office,
 * LibreOffice, Keynote/Pages/Numbers, Quick Look and LearnBoard's own previewer.
 */
class OfficeFiles
{
    /**
     * @param array<int, array{0: string, 1: string}> $blocks [kind, text], kind: title | h1 | h2 | p | li
     */
    public static function docx(array $blocks, string $author = 'LearnBoard'): string
    {
        $body = '';
        foreach ($blocks as [$kind, $text]) {
            $style = ['title' => 'Title', 'h1' => 'Heading1', 'h2' => 'Heading2', 'li' => 'ListBullet'][$kind] ?? null;
            $pPr = $style ? '<w:pStyle w:val="'.$style.'"/>' : '';
            if ($kind === 'li') {
                $pPr .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>';
            }
            $body .= '<w:p>'.($pPr ? '<w:pPr>'.$pPr.'</w:pPr>' : '').'<w:r><w:t xml:space="preserve">'.self::x($text).'</w:t></w:r></w:p>';
        }
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $style = fn ($id, $name, $size, $bold = true, $color = '0B5D1E', $before = 240) => '<w:style w:type="paragraph" w:styleId="'.$id.'"><w:name w:val="'.$name.'"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/>'
            .'<w:pPr><w:keepNext/><w:spacing w:before="'.$before.'" w:after="120"/></w:pPr><w:rPr>'.($bold ? '<w:b/>' : '').'<w:color w:val="'.$color.'"/><w:sz w:val="'.$size.'"/></w:rPr></w:style>';

        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
                .'<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
                .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
            '_rels/.rels' => self::rels(['officeDocument' => 'word/document.xml', 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties' => 'docProps/core.xml']),
            'docProps/core.xml' => self::core($author),
            'word/_rels/document.xml.rels' => self::rels(['styles' => 'styles.xml', 'numbering' => 'numbering.xml']),
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document '.$w.'><w:body>'.$body
                .'<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>',
            'word/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles '.$w.'>'
                .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
                .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
                .$style('Title', 'Title', 44, true, '063D14', 0).$style('Heading1', 'heading 1', 30).$style('Heading2', 'heading 2', 25, true, '7A5A0E')
                .'<w:style w:type="paragraph" w:styleId="ListBullet"><w:name w:val="List Bullet"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="60"/><w:ind w:left="720" w:hanging="360"/></w:pPr></w:style></w:styles>',
            'word/numbering.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:numbering '.$w.'><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="singleLevel"/>'
                .'<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum>'
                .'<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>',
        ]);
    }

    /**
     * @param array<int, array{title: string, bullets?: string[], notes?: string}> $slides 16:9 title-and-bullets slides
     */
    public static function pptx(array $slides, string $author = 'LearnBoard'): string
    {
        $p = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
        $emptyTree = '<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld>';
        $box = fn (int $id, string $name, int $x, int $y, int $cx, int $cy, string $paras) => '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.'"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            .'<p:txBody><a:bodyPr wrap="square" lIns="0" rIns="0"><a:normAutofit/></a:bodyPr><a:lstStyle/>'.$paras.'</p:txBody></p:sp>';
        $run = fn (string $t, int $size, string $color, bool $bold = false) => '<a:r><a:rPr lang="en-US" sz="'.$size.'"'.($bold ? ' b="1"' : '').' dirty="0"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:latin typeface="Calibri"/></a:rPr><a:t>'.self::x($t).'</a:t></a:r>';

        $files = [];
        $ctSlides = '';
        $presRels = ['slideMaster' => 'slideMasters/slideMaster1.xml', 'theme' => 'theme/theme1.xml'];
        $ids = '';
        foreach (array_values($slides) as $i => $s) {
            $n = $i + 1;
            $first = $i === 0;
            $tree = '<p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="'.($first ? '0B5D1E' : 'FFFFFF').'"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/>';
            if (! $first) { // gold band on content slides
                $tree .= '<p:sp><p:nvSpPr><p:cNvPr id="4" name="Band"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="12192000" cy="120000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:solidFill><a:srgbClr val="C8961A"/></a:solidFill><a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
            }
            $tree .= $box(2, 'Title', 640000, $first ? 2300000 : 520000, 10900000, $first ? 1400000 : 1000000,
                '<a:p>'.$run($s['title'], $first ? 4400 : 3400, $first ? 'FFFFFF' : '063D14', true).'</a:p>');
            $paras = '';
            foreach ($s['bullets'] ?? [] as $b) {
                $paras .= $first
                    ? '<a:p>'.$run($b, 2000, 'E8C977').'</a:p>'
                    : '<a:p><a:pPr marL="342900" indent="-342900"><a:spcBef><a:spcPts val="900"/></a:spcBef><a:buClr><a:srgbClr val="C8961A"/></a:buClr><a:buFont typeface="Arial"/><a:buChar char="•"/></a:pPr>'.$run($b, 2200, '1F2A22').'</a:p>';
            }
            if ($paras !== '') {
                $tree .= $box(3, 'Body', 640000, $first ? 3800000 : 1700000, 10900000, $first ? 1600000 : 4600000, $paras);
            }
            $tree .= '</p:spTree></p:cSld>';
            $files["ppt/slides/slide{$n}.xml"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sld '.$p.'>'.$tree.'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
            $files["ppt/slides/_rels/slide{$n}.xml.rels"] = self::rels(['slideLayout' => '../slideLayouts/slideLayout1.xml']);
            $ctSlides .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
            $presRels['rIdS'.$n] = ['slide', "slides/slide{$n}.xml"];
            $ids .= '<p:sldId id="'.(255 + $n).'" r:id="rIdS'.$n.'"/>';
        }

        $theme = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="LearnBoard"><a:themeElements>'
            .'<a:clrScheme name="LearnBoard"><a:dk1><a:srgbClr val="1F2A22"/></a:dk1><a:lt1><a:srgbClr val="FFFFFF"/></a:lt1><a:dk2><a:srgbClr val="063D14"/></a:dk2><a:lt2><a:srgbClr val="F4F7F4"/></a:lt2>'
            .'<a:accent1><a:srgbClr val="0B5D1E"/></a:accent1><a:accent2><a:srgbClr val="C8961A"/></a:accent2><a:accent3><a:srgbClr val="3A8D4B"/></a:accent3><a:accent4><a:srgbClr val="E8C977"/></a:accent4><a:accent5><a:srgbClr val="2B66C9"/></a:accent5><a:accent6><a:srgbClr val="C0362C"/></a:accent6>'
            .'<a:hlink><a:srgbClr val="0B5D1E"/></a:hlink><a:folHlink><a:srgbClr val="7A5A0E"/></a:folHlink></a:clrScheme>'
            .'<a:fontScheme name="LearnBoard"><a:majorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont><a:minorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont></a:fontScheme>'
            .'<a:fmtScheme name="LearnBoard"><a:fillStyleLst>'.str_repeat('<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>', 3).'</a:fillStyleLst>'
            .'<a:lnStyleLst>'.str_repeat('<a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>', 3).'</a:lnStyleLst>'
            .'<a:effectStyleLst>'.str_repeat('<a:effectStyle><a:effectLst/></a:effectStyle>', 3).'</a:effectStyleLst>'
            .'<a:bgFillStyleLst>'.str_repeat('<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>', 3).'</a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>';

        return self::zip($files + [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
                .'<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
                .'<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
                .'<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
                .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$ctSlides.'</Types>',
            '_rels/.rels' => self::rels(['officeDocument' => 'ppt/presentation.xml', 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties' => 'docProps/core.xml']),
            'docProps/core.xml' => self::core($author),
            'ppt/presentation.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:presentation '.$p.' saveSubsetFonts="1">'
                .'<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:sldIdLst>'.$ids.'</p:sldIdLst>'
                .'<p:sldSz cx="12192000" cy="6858000"/><p:notesSz cx="6858000" cy="9144000"/></p:presentation>',
            'ppt/_rels/presentation.xml.rels' => self::rels($presRels),
            'ppt/slideMasters/slideMaster1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldMaster '.$p.'>'.$emptyTree
                .'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
                .'<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle/><p:bodyStyle/><p:otherStyle/></p:txStyles></p:sldMaster>',
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => self::rels(['slideLayout' => '../slideLayouts/slideLayout1.xml', 'theme' => '../theme/theme1.xml']),
            'ppt/slideLayouts/slideLayout1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldLayout '.$p.' type="blank" preserve="1">'
                .str_replace('<p:cSld>', '<p:cSld name="Blank">', $emptyTree).'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>',
            'ppt/slideLayouts/_rels/slideLayout1.xml.rels' => self::rels(['slideMaster' => '../slideMasters/slideMaster1.xml']),
            'ppt/theme/theme1.xml' => $theme,
        ]);
    }

    /**
     * @param array<string, array<int, array<int, string|int|float|null>>> $sheets name => rows; the first row is bold (a header)
     */
    public static function xlsx(array $sheets, string $author = 'LearnBoard'): string
    {
        $files = [];
        $ct = '';
        $rels = ['styles' => 'styles.xml'];
        $list = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $xml = '';
            $widths = [];
            foreach (array_values($rows) as $r => $row) {
                $xml .= '<row r="'.($r + 1).'">';
                foreach (array_values($row) as $c => $v) {
                    if ($v === null || $v === '') {
                        continue;
                    }
                    $ref = self::col($c).($r + 1);
                    $s = $r === 0 ? ' s="1"' : '';
                    $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen((string) $v) + 2));
                    $xml .= is_int($v) || is_float($v)
                        ? '<c r="'.$ref.'"'.$s.'><v>'.$v.'</v></c>'
                        : (str_starts_with((string) $v, '=')
                            ? '<c r="'.$ref.'"'.$s.'><f>'.self::x(substr($v, 1)).'</f></c>'
                            : '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::x((string) $v).'</t></is></c>');
                }
                $xml .= '</row>';
            }
            $cols = $widths ? '<cols>'.implode('', array_map(fn ($c, $w) => '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>', array_keys($widths), $widths)).'</cols>' : '';
            $files["xl/worksheets/sheet{$n}.xml"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheetViews><sheetView workbookViewId="0"'.($n === 1 ? ' tabSelected="1"' : '').'><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .$cols.'<sheetData>'.$xml.'</sheetData></worksheet>';
            $ct .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels['rIdW'.$n] = ['worksheet', "worksheets/sheet{$n}.xml"];
            $list .= '<sheet name="'.self::x(mb_substr(preg_replace('#[\\\\/?*\[\]:]#', ' ', $name), 0, 31)).'" sheetId="'.$n.'" r:id="rIdW'.$n.'"/>';
        }

        return self::zip($files + [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$ct.'</Types>',
            '_rels/.rels' => self::rels(['officeDocument' => 'xl/workbook.xml', 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties' => 'docProps/core.xml']),
            'docProps/core.xml' => self::core($author),
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$list.'</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
            'xl/_rels/workbook.xml.rels' => self::rels($rels),
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0B5D1E"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ]);
    }

    /**
     * A one- or two-page PDF (letter size, Helvetica) from headings and paragraphs, wrapped to the page.
     *
     * @param array<int, array{0: string, 1: string}> $blocks [kind, text], kind: title | h1 | p | li
     */
    public static function pdf(array $blocks, string $title = 'Document'): string
    {
        $pages = [[]];
        $y = 720;
        foreach ($blocks as [$kind, $text]) {
            [$size, $font, $gap, $indent] = match ($kind) { 'title' => [22, 'F2', 14, 0], 'h1' => [15, 'F2', 12, 0], 'li' => [11, 'F1', 4, 18], default => [11, 'F1', 8, 0] };
            $lines = explode("\n", wordwrap(($kind === 'li' ? '- ' : '').self::latin($text), (int) floor((468 - $indent) / ($size * 0.5)), "\n", true));
            if ($kind !== 'li') {
                $y -= $gap;
            }
            foreach ($lines as $line) {
                if ($y < 72) {
                    $pages[] = [];
                    $y = 720;
                }
                $pages[count($pages) - 1][] = sprintf('BT /%s %d Tf %d %d Td (%s) Tj ET', $font, $size, 72 + $indent, $y, self::pdfStr($line));
                $y -= (int) round($size * 1.45);
            }
            if ($kind === 'title') { // green rule under the title
                $pages[count($pages) - 1][] = sprintf('0.043 0.365 0.118 RG 2 w 72 %d m 540 %d l S', $y + 6, $y + 6);
                $y -= 10;
            }
        }
        $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => null, 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>', 5 => '<< /Title ('.self::pdfStr(self::latin($title)).') /Producer (LearnBoard) >>'];
        $kids = [];
        foreach ($pages as $ops) {
            $stream = implode("\n", $ops);
            $c = count($objs) + 1;
            $objs[$c] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $objs[$c + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.$c.' 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>';
            $kids[] = ($c + 1).' 0 R';
        }
        $objs[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($objs as $i => $o) {
            $off[$i] = strlen($out);
            $out .= "{$i} 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($off as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }

        return $out.'trailer << /Size '.(count($objs) + 1)." /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private static function zip(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lbo');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        // [Content_Types].xml first, as Office expects
        $zip->addFromString('[Content_Types].xml', $parts['[Content_Types].xml']);
        unset($parts['[Content_Types].xml']);
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @param array<string, string|array{0: string, 1: string}> $rels type (short or full URI) => target, or id => [type, target] */
    private static function rels(array $rels): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $i = 0;
        foreach ($rels as $key => $target) {
            [$id, $type, $to] = is_array($target) ? [$key, $target[0], $target[1]] : ['rId'.++$i, $key, $target];
            $uri = str_contains($type, '://') ? $type : 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.$type;
            $out .= '<Relationship Id="'.$id.'" Type="'.$uri.'" Target="'.$to.'"/>';
        }

        return $out.'</Relationships>';
    }

    private static function core(string $author): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>'.self::x($author).'</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:modified></cp:coreProperties>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function x(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** PDF base fonts use WinAnsi: map common Unicode punctuation and drop what can't be shown. */
    private static function latin(string $s): string
    {
        $s = strtr($s, ['–' => '-', '—' => '-', '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '…' => '...', '→' => '->', '•' => '-', '·' => '-', 'ñ' => 'n', 'Ñ' => 'N']);

        return (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    }

    private static function pdfStr(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
