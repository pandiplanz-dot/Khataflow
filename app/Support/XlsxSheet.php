<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the cell values of the first sheet of an Excel workbook (.xlsx).
 *
 * The content is checked, not the file name: accounting software often saves this format
 * with an .xls ending. The old binary .xls format is not supported.
 */
class XlsxSheet
{
    /** Unpacked size limit per part, so a small zip cannot expand and fill the memory. */
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    /** @return array<int, array<string, string>> row number => [column letters => value], blank cells left out */
    public static function read(string $path): array
    {
        $start = (string) file_get_contents($path, length: 4);
        if ($start === "\xD0\xCF\x11\xE0") {
            throw new RuntimeException('This is the old Excel 97-2003 format. Open it in Excel, choose Save As, pick "Excel Workbook (.xlsx)" and upload that file.');
        }

        $zip = new ZipArchive;
        if (! str_starts_with($start, 'PK') || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This is not an Excel file that can be read. Save it as .xlsx and try again.');
        }

        try {
            $strings = self::sharedStrings($zip);
            $sheet = self::part($zip, self::firstSheetPath($zip))
                ?? throw new RuntimeException('No sheet was found in this Excel file.');

            $rows = [];
            foreach ($sheet->sheetData->row as $row) {
                foreach ($row->c as $cell) {
                    if (! preg_match('/^([A-Z]{1,3})(\d+)$/', (string) $cell['r'], $ref)) {
                        continue;
                    }
                    $value = match ((string) $cell['t']) {
                        's' => $strings[(int) $cell->v] ?? '',
                        'inlineStr' => self::text($cell->is),
                        'e' => '', // a formula error such as #REF!
                        default => (string) $cell->v,
                    };
                    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
                    if ($value !== '') {
                        $rows[(int) $ref[2]][$ref[1]] = $value;
                    }
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /** Sheets can be stored under any name, so follow the workbook's own link to its first sheet. */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = self::part($zip, 'xl/workbook.xml');
        $links = self::part($zip, 'xl/_rels/workbook.xml.rels');
        $id = $workbook ? (string) ($workbook->sheets->sheet[0]?->attributes('r', true)['id'] ?? '') : '';

        foreach ($links->Relationship ?? [] as $link) {
            if ($id !== '' && (string) $link['Id'] === $id) {
                $target = (string) $link['Target'];

                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $strings = [];
        foreach (self::part($zip, 'xl/sharedStrings.xml')->si ?? [] as $si) {
            $strings[] = self::text($si);
        }

        return $strings;
    }

    /** Text is either one <t>, or several formatted runs each with their own <t>. */
    private static function text(SimpleXMLElement $node): string
    {
        $text = (string) $node->t;
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private static function part(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new RuntimeException('This Excel file is too large to read.');
        }

        $xml = @simplexml_load_string((string) $zip->getFromName($name), SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('This Excel file is damaged. Open it in Excel, save it again and retry.');
        }

        return $xml;
    }
}
