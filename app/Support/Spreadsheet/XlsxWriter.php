<?php

namespace App\Support\Spreadsheet;

use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Minimal streaming Excel (.xlsx) writer: one or more sheets, bold frozen header with filters,
 * typed cells (numbers, dates, text) and column widths. No dependency (ZipArchive).
 *
 * Cell values: int|float → number, DateTimeInterface → date, Text → forced text (phones, SKUs…),
 * numeric strings (« 1080.00 ») → number with 2 decimals, anything else → text.
 *
 * Rows go to the current sheet; addSheet() starts the next one.
 */
class XlsxWriter
{
    private const STYLE_HEADER = 1;

    private const STYLE_DATE = 2;

    private const STYLE_MONEY = 3;

    private const STYLE_TEXT = 4;

    private const MAX_WIDTH = 60;

    /** @var list<array{name: string, file: string, handle: resource, rows: int, cols: int, widths: array<int, int>}> */
    private array $sheets = [];

    private int $current = -1;

    public function __construct(private string $path, string $sheetName = 'Feuille1')
    {
        $this->addSheet($sheetName);
    }

    /** Start a new sheet: the next rows go there. */
    public function addSheet(string $name): void
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $taken = array_map(fn ($s) => mb_strtolower($s['name']), $this->sheets);
        $name = mb_substr(trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name)) ?: 'Feuille', 0, 31);
        for ($base = mb_substr($name, 0, 28), $n = 2; in_array(mb_strtolower($name), $taken, true); $n++) {
            $name = $base.' '.$n;
        }

        $this->sheets[] = ['name' => $name, 'file' => $file, 'handle' => fopen($file, 'w'), 'rows' => 0, 'cols' => 0, 'widths' => []];
        $this->current = count($this->sheets) - 1;
    }

    /** @param  list<string>  $header */
    public function header(array $header): void
    {
        $this->row($header, self::STYLE_HEADER);
    }

    /** @param  list<mixed>  $values */
    public function row(array $values, ?int $forceStyle = null): void
    {
        $sheet = &$this->sheets[$this->current];
        $r = ++$sheet['rows'];
        $sheet['cols'] = max($sheet['cols'], count($values));

        $xml = '<row r="'.$r.'">';
        foreach (array_values($values) as $i => $value) {
            [$cell, $length] = $this->cell(self::column($i).$r, $value, $forceStyle);
            $xml .= $cell;
            $sheet['widths'][$i] = max($sheet['widths'][$i] ?? 0, $length);
        }
        fwrite($sheet['handle'], $xml.'</row>');
    }

    public function close(): void
    {
        $zip = new ZipArchive;
        if ($zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le fichier Excel.');
        }

        $overrides = $sheetsXml = $rels = '';
        foreach ($this->sheets as $i => $sheet) {
            $n = $i + 1;
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetsXml .= '<sheet name="'.self::escape($sheet['name']).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
        }
        $stylesId = 'rId'.(count($this->sheets) + 1);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$overrides.'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheetsXml.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'<Relationship Id="'.$stylesId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());

        $temp = [];
        foreach ($this->sheets as $i => $sheet) {
            $temp[] = $file = $this->sheetFile($sheet, $i === 0);
            $zip->addFile($file, 'xl/worksheets/sheet'.($i + 1).'.xml');
        }
        $zip->close();

        foreach ($temp as $file) {
            @unlink($file);
        }
        foreach ($this->sheets as $sheet) {
            @unlink($sheet['file']);
        }
    }

    /** Sheet XML = <cols> (known only now) + rows streamed to a temp file + filter. */
    private function sheetFile(array $data, bool $selected): string
    {
        fclose($data['handle']);
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $sheet = fopen($file, 'w');
        fwrite($sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">');
        fwrite($sheet, '<sheetViews><sheetView'.($selected ? ' tabSelected="1"' : '').' workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        if ($data['widths']) {
            fwrite($sheet, '<cols>');
            foreach ($data['widths'] as $i => $length) {
                $width = min(self::MAX_WIDTH, max(8, $length + 2));
                fwrite($sheet, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>');
            }
            fwrite($sheet, '</cols>');
        }
        fwrite($sheet, '<sheetData>');
        $rows = fopen($data['file'], 'r');
        stream_copy_to_stream($rows, $sheet);
        fclose($rows);
        fwrite($sheet, '</sheetData>');
        if ($data['rows'] > 0 && $data['cols'] > 0) {
            fwrite($sheet, '<autoFilter ref="A1:'.self::column($data['cols'] - 1).$data['rows'].'"/>');
        }
        fwrite($sheet, '</worksheet>');
        fclose($sheet);

        return $file;
    }

    /** @return array{0: string, 1: int} cell XML and displayed length */
    private function cell(string $ref, mixed $value, ?int $forceStyle): array
    {
        if ($value === null || $value === '') {
            return ['', 0];
        }

        if ($forceStyle === self::STYLE_HEADER) {
            $text = (string) $value;

            return ['<c r="'.$ref.'" s="'.self::STYLE_HEADER.'" t="inlineStr"><is><t>'.self::escape($text).'</t></is></c>', mb_strlen($text) + 2];
        }

        if ($value instanceof DateTimeInterface) {
            // Excel serial date, in the application's local time.
            $serial = ($value->getTimestamp() + $value->getOffset()) / 86400 + 25569;

            return ['<c r="'.$ref.'" s="'.self::STYLE_DATE.'"><v>'.round($serial, 6).'</v></c>', 16];
        }

        if ($value instanceof Text) {
            return ['<c r="'.$ref.'" s="'.self::STYLE_TEXT.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value->value).'</t></is></c>', mb_strlen($value->value)];
        }

        if (is_bool($value)) {
            $value = $value ? 'oui' : 'non';
        }

        if (is_int($value) || is_float($value)) {
            return ['<c r="'.$ref.'"><v>'.$value.'</v></c>', strlen((string) $value)];
        }

        $text = (string) $value;
        if (preg_match('/^-?\d{1,12}\.\d{2}$/', $text)) { // money « 1080.00 »
            return ['<c r="'.$ref.'" s="'.self::STYLE_MONEY.'"><v>'.$text.'</v></c>', strlen($text) + 2];
        }

        $text = self::clean($text);
        $longest = max(array_map('mb_strlen', explode("\n", $text)) ?: [0]);

        return ['<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>', $longest];
    }

    /** A, B, … Z, AA, AB… */
    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** Remove characters XML 1.0 does not allow. */
    private static function clean(string $text): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars(self::clean($text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF1F1F1"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
