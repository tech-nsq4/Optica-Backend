<?php

namespace App\Support\Spreadsheet;

use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Reads the first sheet of an uploaded CSV or XLSX file into plain string rows, without a spreadsheet library.
 */
class SpreadsheetReader
{
    private const MAX_XML_BYTES = 30 * 1024 * 1024;

    private const RELATIONSHIPS_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Non-empty rows with their sheet row number; cells are trimmed strings.
     *
     * @return list<array{row: int, cells: list<string>}>
     *
     * @throws ValidationException
     */
    public function rows(UploadedFile $file, int $maxRows, string $errorKey = 'file'): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([$errorKey => ['Unable to read uploaded file.']]);
        }

        $rows = strtolower($file->getClientOriginalExtension()) === 'xlsx'
            ? $this->xlsxRows($path, $maxRows, $errorKey)
            : $this->csvRows($path, $maxRows, $errorKey);

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function csvRows(string $path, int $maxRows, string $errorKey): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8') && function_exists('iconv')) {
            $converted = iconv('WINDOWS-1256', 'UTF-8//IGNORE', $content);
            $content = $converted !== false ? $converted : $content;
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])
            ->sortByDesc(fn (string $candidate): int => substr_count($firstLine, $candidate))
            ->first();

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw ValidationException::withMessages([$errorKey => ['Unable to open uploaded file.']]);
        }

        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        $rowNumber = 0;

        while (($raw = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $rowNumber++;
            $cells = array_map(fn (mixed $cell): string => trim((string) $cell), $raw);
            $this->push($rows, $rowNumber, $cells, $maxRows, $errorKey);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<array{row: int, cells: list<string>}>
     */
    private function xlsxRows(string $path, int $maxRows, string $errorKey): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages([
                $errorKey => ['Excel files are not supported on this server yet; save the sheet as CSV UTF-8 and upload it.'],
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([$errorKey => ['The Excel file could not be opened.']]);
        }

        try {
            $sharedStrings = $this->sharedStrings($zip, $errorKey);
            $sheet = $this->loadXml($zip, $this->firstSheetPath($zip, $errorKey), $errorKey);

            if ($sheet === null) {
                throw ValidationException::withMessages([$errorKey => ['The Excel file has no worksheet.']]);
            }

            $rows = [];
            $fallbackRow = 0;

            foreach ($sheet->getElementsByTagNameNS('*', 'row') as $rowElement) {
                /** @var DOMElement $rowElement */
                $fallbackRow++;
                $rowNumber = (int) ($rowElement->getAttribute('r') ?: $fallbackRow);
                $fallbackRow = $rowNumber;
                $cells = [];
                $nextColumn = 0;

                foreach ($rowElement->childNodes as $cell) {
                    if (! $cell instanceof DOMElement || $cell->localName !== 'c') {
                        continue;
                    }

                    $column = $cell->getAttribute('r') !== '' ? $this->columnIndex($cell->getAttribute('r')) : $nextColumn;
                    $cells[$column] = $this->cellValue($cell, $sharedStrings);
                    $nextColumn = $column + 1;
                }

                $filled = $cells === [] ? [] : array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
                $this->push($rows, $rowNumber, array_values($filled), $maxRows, $errorKey);
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  list<array{row: int, cells: list<string>}>  $rows
     * @param  list<string>  $cells
     */
    private function push(array &$rows, int $rowNumber, array $cells, int $maxRows, string $errorKey): void
    {
        if (implode('', $cells) === '') {
            return;
        }

        if (count($rows) >= $maxRows) {
            throw ValidationException::withMessages([$errorKey => ['Maximum '.($maxRows - 1).' data rows allowed.']]);
        }

        $rows[] = ['row' => $rowNumber, 'cells' => $cells];
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function cellValue(DOMElement $cell, array $sharedStrings): string
    {
        $type = $cell->getAttribute('t');
        $value = '';

        foreach ($cell->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'v') {
                $value = $child->textContent;
            }
        }

        return trim(match ($type) {
            's' => $sharedStrings[(int) $value] ?? '',
            'inlineStr' => $this->textOf($cell),
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            'str', 'e' => $value,
            default => $this->normalizeNumber($value),
        });
    }

    private function normalizeNumber(string $value): string
    {
        if ($value === '' || ! is_numeric($value) || ctype_digit($value)) {
            return $value;
        }

        return rtrim(rtrim(sprintf('%.6F', (float) $value), '0'), '.');
    }

    private function columnIndex(string $reference): int
    {
        $letters = strtoupper((string) preg_replace('/\d+/', '', $reference));
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip, string $errorKey): array
    {
        $document = $this->loadXml($zip, 'xl/sharedStrings.xml', $errorKey);

        if ($document === null) {
            return [];
        }

        $strings = [];
        foreach ($document->getElementsByTagNameNS('*', 'si') as $item) {
            /** @var DOMElement $item */
            $strings[] = $this->textOf($item);
        }

        return $strings;
    }

    /**
     * Joins the text runs of a string item, skipping phonetic hints.
     */
    private function textOf(DOMElement $element): string
    {
        $text = '';

        foreach ($element->getElementsByTagNameNS('*', 't') as $run) {
            if ($run->parentNode instanceof DOMElement && $run->parentNode->localName === 'rPh') {
                continue;
            }

            $text .= $run->textContent;
        }

        return $text;
    }

    private function firstSheetPath(ZipArchive $zip, string $errorKey): string
    {
        $workbook = $this->loadXml($zip, 'xl/workbook.xml', $errorKey);
        $relations = $this->loadXml($zip, 'xl/_rels/workbook.xml.rels', $errorKey);
        $firstSheet = $workbook?->getElementsByTagNameNS('*', 'sheet')->item(0);

        if ($firstSheet instanceof DOMElement && $relations !== null) {
            $relationId = $firstSheet->getAttributeNS(self::RELATIONSHIPS_NS, 'id');

            foreach ($relations->getElementsByTagNameNS('*', 'Relationship') as $relation) {
                /** @var DOMElement $relation */
                if ($relation->getAttribute('Id') === $relationId) {
                    $target = $relation->getAttribute('Target');

                    return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function loadXml(ZipArchive $zip, string $name, string $errorKey): ?DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ((int) $stat['size'] > self::MAX_XML_BYTES) {
            throw ValidationException::withMessages([$errorKey => ['The Excel file is too large.']]);
        }

        $xml = $zip->getFromName($name);
        $document = new DOMDocument;

        if ($xml === false || ! @$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw ValidationException::withMessages([$errorKey => ['The Excel file could not be read.']]);
        }

        return $document;
    }
}
