<?php

namespace App\Support\Spreadsheet;

use Generator;
use League\Csv\Reader;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Reads an imported CSV or Excel (.xlsx) file as rows of [header => value].
 * CSV: UTF-8 or Windows-1252 (Excel « CSV »), comma, semicolon or tab separated.
 * Values come back as trimmed strings; Excel « text » markers (="0612…", '=…) are removed.
 */
class SheetReader
{
    /** Uncompressed size of the sheet inside an .xlsx (protects against zip bombs). */
    private const MAX_XML_BYTES = 80 * 1024 * 1024;

    /**
     * @param  string|null  $sheet  Excel: name of the sheet to read (case ignored), null = the first one.
     *                              A named sheet that is not there gives no rows; a CSV has no sheets.
     * @return Generator<int, array<string, string>>
     */
    public static function rows(string $path, int $maxRows, ?string $sheet = null): Generator
    {
        if (self::isXlsx($path)) {
            $rows = self::xlsxRows($path, $sheet);
        } elseif ($sheet === null) {
            $rows = self::csvRows($path);
        } else {
            return;
        }

        $header = null;
        $count = 0;
        foreach ($rows as $cells) {
            if ($header === null) {
                $header = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/^\x{FEFF}/u', '', (string) $h))), $cells);

                continue;
            }
            if (++$count > $maxRows) {
                break;
            }

            $row = [];
            foreach ($header as $i => $name) {
                if ($name !== '') {
                    $row[$name] = self::value($cells[$i] ?? '');
                }
            }
            if (implode('', $row) !== '') {
                yield $row;
            }
        }
    }

    public static function isXlsx(string $path): bool
    {
        $handle = fopen($path, 'r');
        $magic = $handle ? fread($handle, 4) : '';
        if ($handle) {
            fclose($handle);
        }

        return $magic === "PK\x03\x04";
    }

    private static function value(mixed $value): string
    {
        $value = trim((string) $value);

        // ="0612345678" (text forced for Excel) and '=… (formula neutralised by our exports).
        if (preg_match('/^="(.*)"$/s', $value, $m)) {
            return trim(str_replace('""', '"', $m[1]));
        }
        if (preg_match("/^'[=+\\-@]/", $value)) {
            return substr($value, 1);
        }

        return $value;
    }

    /** @return Generator<int, list<string>> */
    private static function csvRows(string $path): Generator
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiters = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($delimiters);

        $reader = Reader::fromString($content);
        $reader->setDelimiter((string) array_key_first($delimiters));

        foreach ($reader->getRecords() as $record) {
            yield array_values($record);
        }
    }

    /** @return Generator<int, list<string>> */
    private static function xlsxRows(string $path, ?string $sheet): Generator
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Fichier Excel illisible.');
        }

        $sheets = self::sheets($zip);
        if ($sheet === null) {
            $sheetPath = reset($sheets) ?: 'xl/worksheets/sheet1.xml';
        } else {
            $sheetPath = $sheets[mb_strtolower(trim($sheet))] ?? null;
            if ($sheetPath === null) {
                $zip->close();

                return;
            }
        }
        $stat = $zip->statName($sheetPath);
        if (! $stat || $stat['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('Feuille Excel introuvable ou trop volumineuse.');
        }

        $strings = self::sharedStrings($zip);
        $xml = $zip->getFromName($sheetPath);
        $zip->close();

        $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $row = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $row = [];
                if ($reader->isEmptyElement) {
                    yield [];
                    $row = null;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row' && $row !== null) {
                $max = $row ? max(array_keys($row)) : -1;
                $cells = [];
                for ($i = 0; $i <= $max; $i++) {
                    $cells[] = $row[$i] ?? '';
                }
                yield $cells;
                $row = null;
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'c' && $row !== null) {
                $index = self::columnIndex((string) $reader->getAttribute('r'), count($row) ? max(array_keys($row)) + 1 : 0);
                $type = (string) $reader->getAttribute('t');
                $node = $reader->readOuterXml();
                $cell = simplexml_load_string($node, null, LIBXML_NONET);
                $cell?->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

                $value = match ($type) {
                    's' => $strings[(int) $cell?->v] ?? '',
                    'inlineStr' => implode('', array_map('strval', $cell?->xpath('.//m:t') ?: [])),
                    'b' => ((string) $cell?->v) === '1' ? 'true' : 'false',
                    default => (string) ($cell?->v ?? ''),
                };
                $row[$index] = $value;
            }
        }
        $reader->close();
    }

    /** Names of the sheets of an Excel file, in order (empty for a CSV). */
    public static function sheetNames(string $path): array
    {
        if (! self::isXlsx($path)) {
            return [];
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return [];
        }
        $names = array_keys(self::sheets($zip, false));
        $zip->close();

        return $names;
    }

    /** @return array<string, string> sheet name => path in the zip, in workbook order */
    private static function sheets(ZipArchive $zip, bool $lowercase = true): array
    {
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');

        $targets = [];
        preg_match_all('/<Relationship\b[^>]*>/', $rels, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/\bId="([^"]+)"/', $tag, $id) && preg_match('/Target="([^"]+)"/', $tag, $target)) {
                $file = ltrim($target[1], '/');
                $targets[$id[1]] = str_starts_with($file, 'xl/') ? $file : 'xl/'.$file;
            }
        }

        $sheets = [];
        preg_match_all('/<sheet\b[^>]*>/', $workbook, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/\bname="([^"]*)"/', $tag, $name) && preg_match('/\br:id="([^"]+)"/', $tag, $id) && isset($targets[$id[1]])) {
                $name = html_entity_decode($name[1], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheets[$lowercase ? mb_strtolower(trim($name)) : $name] ??= $targets[$id[1]];
            }
        }

        return $sheets;
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $stat = $zip->statName('xl/sharedStrings.xml');
        if (! $stat || $stat['size'] > self::MAX_XML_BYTES) {
            return [];
        }

        $reader = XMLReader::XML((string) $zip->getFromName('xl/sharedStrings.xml'), null, LIBXML_NONET | LIBXML_COMPACT);
        $strings = [];
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $si = simplexml_load_string($reader->readOuterXml(), null, LIBXML_NONET);
                $si?->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                // Plain <t> and rich-text runs <r><t>, but not phonetic hints <rPh>.
                $strings[] = implode('', array_map('strval', $si?->xpath('./m:t | ./m:r/m:t') ?: []));
                $reader->next();
            }
        }
        $reader->close();

        return $strings;
    }

    /** « C12 » → 2 */
    private static function columnIndex(string $ref, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)\d+$/', $ref, $m)) {
            return $fallback;
        }
        $index = 0;
        foreach (str_split($m[1]) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return $index - 1;
    }

    /** Excel serial date (45632.5) or text date → « Y-m-d H:i:s », null when not a date. */
    public static function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            $seconds = (int) round(((float) $value - 25569) * 86400);

            return gmdate('Y-m-d H:i:s', $seconds);
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }
}
