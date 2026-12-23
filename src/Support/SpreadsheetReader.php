<?php

namespace WiserWebSolutions\PDEClient\Support;

use avadim\FastExcelReader\Excel;
use DateTimeImmutable;
use Generator;
use PhpOffice\PhpSpreadsheet\Reader\Xls as XlsReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;

/**
 * FastExcelReader streams the wide XLSX reports. PhpSpreadsheet loads the
 * smaller legacy XLS files. Both paths expose zero-based rows of cell values.
 */
class SpreadsheetReader
{
    /**
     * Loaded .xls workbooks, keyed by path - PhpSpreadsheet's Xls reader
     * loads the entire workbook per call, and several Parsers scan every
     * sheet name before knowing which one they want (see e.g.
     * PublicEnrollmentParser::locateHeader()); without this cache, each of
     * those lookups would re-parse the whole file from scratch and can
     * exhaust memory on a workbook with several sheets.
     *
     * @var array<string, Spreadsheet>
     */
    private array $xlsCache = [];

    /**
     * @return list<string>
     */
    public function sheetNames(string $path): array
    {
        return $this->isLegacyXls($path)
            ? $this->loadXls($path)->getSheetNames()
            : $this->xlsxSheetNames($path);
    }

    /**
     * Streams one sheet's rows as plain value arrays.
     *
     * @return Generator<int, list<mixed>>
     */
    public function rows(string $path, string $sheetName): Generator
    {
        yield from $this->isLegacyXls($path)
            ? $this->xlsRows($path, $sheetName)
            : $this->xlsxRows($path, $sheetName);
    }

    private function isLegacyXls(string $path): bool
    {
        if (! is_file($path)) {
            throw new PDEClientException("Spreadsheet not found at [{$path}].");
        }

        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xls';
    }

    /**
     * @return list<string>
     */
    private function xlsxSheetNames(string $path): array
    {
        $reader = Excel::openXlsx($path);

        try {
            return array_values($reader->getSheetNames());
        } finally {
            $reader->close();
        }
    }

    /** @return Generator<int, list<mixed>> */
    private function xlsxRows(string $path, string $sheetName): Generator
    {
        $reader = Excel::openXlsx($path);

        try {
            $sheet = $reader->sheet($sheetName);
            if ($sheet === null || $sheet->name() !== $sheetName) {
                throw new PDEClientException(
                    "Worksheet [{$sheetName}] not found in [{$path}]; available: ".implode(', ', $reader->getSheetNames())
                );
            }
            $reader->dateFormatter(static fn (int $timestamp) => new DateTimeImmutable('@'.$timestamp));

            // Numeric keys can be relative to the first populated cell. Keep
            // the actual Excel letters so a leading blank never shifts a field.
            $width = $sheet->dimensionArray()['max_col_num'] ?? 0;
            foreach ($sheet->nextRow([], Excel::KEYS_ORIGINAL, true) as $cells) {
                $values = [];
                $size = $width;
                foreach ($cells as $column => $cell) {
                    $number = Excel::colNum($column);
                    $size = max($size, $number);
                    $value = $this->cellValue($cell);
                    if ($value !== null && $value !== '') {
                        $values[$number - 1] = $value;
                    }
                }
                if ($values === []) {
                    continue;
                }
                if ($size > Excel::EXCEL_2007_MAX_COL) {
                    throw new PDEClientException("Worksheet [{$sheetName}] exceeds the Excel column limit.");
                }
                yield array_replace(array_fill(0, $size, null), $values);
            }
        } finally {
            $reader->close();
        }
    }

    /** FastExcelReader substitutes formula text when the workbook has no cached value. */
    private function cellValue(array $cell): mixed
    {
        if (isset($cell['f']) && ($cell['o'] === $cell['f'] || $cell['v'] === null)) {
            throw new PDEClientException('A spreadsheet formula has no cached result; recalculate the source workbook before importing it.');
        }

        return $cell['t'] === 'error' ? null : $cell['v'];
    }

    /**
     * @return Generator<int, list<mixed>>
     */
    private function xlsRows(string $path, string $sheetName): Generator
    {
        $spreadsheet = $this->loadXls($path);
        $sheet = $spreadsheet->getSheetByName($sheetName);

        if ($sheet === null) {
            throw new PDEClientException(
                "Worksheet [{$sheetName}] not found in [{$path}]; available: ".
                implode(', ', $spreadsheet->getSheetNames())
            );
        }

        $columnCount = $sheet->getHighestDataColumn();

        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            $cellIterator = $row->getCellIterator('A', $columnCount);
            $cellIterator->setIterateOnlyExistingCells(false);

            foreach ($cellIterator as $cell) {
                $cells[] = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
                if ($cell->isFormula() && end($cells) === null) {
                    throw new PDEClientException("Formula in [{$path}] [{$sheetName}] [{$cell->getCoordinate()}] has no cached result.");
                }
            }

            yield $cells;
        }
    }

    private function loadXls(string $path): Spreadsheet
    {
        $identity = WorkbookFingerprint::forPaths($path);
        if (! isset($this->xlsCache[$identity])) {
            foreach ($this->xlsCache as $old) {
                $old->disconnectWorksheets();
            }
            $this->xlsCache = [$identity => (new XlsReader)->load($path)];
        }

        return $this->xlsCache[$identity];
    }
}
