<?php

namespace WiserWebSolutions\PDEClient\FinancialData\Parsing;

use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\Support\ReportAvailability;
use WiserWebSolutions\PDEClient\Support\RowTable;
use WiserWebSolutions\PDEClient\Support\SpreadsheetReader;

/** Join PDE's district rates to the same workbook's district-wide AIE by AUN. */
final class PerStudentParser
{
    public function __construct(private readonly SpreadsheetReader $reader = new SpreadsheetReader) {}

    public function parseYear(string $path, FiscalYear $year): RowTable
    {
        $availability = new ReportAvailability($path);
        $districts = $rows = $expenses = [];
        $availability->define(['actual_instruction_expense' => null]);

        foreach ($this->reader->sheetNames($path) as $sheet) {
            $columns = $this->columns($path, $sheet, $year);
            if (isset($columns['current_expenditure_per_adm'], $columns['total_expenditure_per_adm'])) {
                if ($districts !== []) {
                    throw new PDEClientException("Multiple per-ADM sheets in [{$path}].");
                }
                $columns += ['district_name' => null, 'county' => null, 'adm' => null, 'wadm' => null, 'instruction_expense_per_wadm' => null];
                $availability->define($columns);
                foreach ($this->districtRows($path, $sheet, $columns['aun']) as $aun => $row) {
                    $availability->observe($aun, 0, $row, $columns);
                    $values = array_map(static fn (?int $index) => $index === null ? null : ($row[$index] ?? null), $columns);
                    $districts[$aun] = [
                        'name' => trim((string) $values['district_name']) ?: null,
                        'county' => trim((string) $values['county']) ?: null,
                    ];
                    unset($values['aun'], $values['district_name'], $values['county']);
                    $rows[$aun][] = array_map($this->numeric(...), $values);
                }
            } elseif (isset($columns['actual_instruction_expense'])) {
                if ($expenses !== []) {
                    throw new PDEClientException("Multiple AIE sheets in [{$path}].");
                }
                $aie = ['actual_instruction_expense' => $columns['actual_instruction_expense']];
                $availability->define($aie);
                foreach ($this->districtRows($path, $sheet, $columns['aun']) as $aun => $row) {
                    $availability->observe($aun, 0, $row, $aie);
                    $expenses[$aun] = $this->numeric($row[$columns['actual_instruction_expense']] ?? null);
                }
            }
        }

        // The expenditure sheet also includes non-district LEAs. Only the per-ADM sheet defines this population.
        if ($districts === []) {
            throw new PDEClientException("No district rows with current and total expenditure per ADM columns in [{$path}].");
        }
        foreach ($districts as $aun => $_) {
            $rows[$aun][0]['actual_instruction_expense'] = $expenses[$aun] ?? null;
        }

        return $availability->table($districts, $rows);
    }

    /** @return array<string, int> */
    private function columns(string $path, string $sheet, FiscalYear $year): array
    {
        foreach ($this->reader->rows($path, $sheet) as $index => $row) {
            if ($index > 10) {
                break;
            }
            $columns = [];
            foreach ($row as $i => $label) {
                $key = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) $label));
                $field = match ($key) {
                    'AUN' => 'aun',
                    'LEANAME', 'SCHOOLDISTRICT' => 'district_name',
                    'COUNTY' => 'county',
                    'ADM', 'AVERAGEDAILYMEMBERSHIP' => 'adm',
                    'WADM', 'WEIGHTEDAVERAGEDAILYMEMBERSHIP' => 'wadm',
                    'CURRENTEXPPERADM', 'CURRENTEXPENDITURESPERADM' => 'current_expenditure_per_adm',
                    'TOTALEXPPERADM', 'TOTALEXPENDITURESPERADM' => 'total_expenditure_per_adm',
                    'AIEPERWADM', 'ACTUALINSTRUCTIONEXPENSEPERWADM' => 'instruction_expense_per_wadm',
                    'AIE', 'ACTUALINSTRUCTIONEXPENSE', 'ACTUALINSTRUCTIONEXPENSEAIE',
                    'ACTUALINSTRUCTIONALEXPENSE', 'ACTUALINSTRUCTIONALEXPENSEAIE' => 'actual_instruction_expense',
                    default => null,
                };
                if ($field === null) {
                    continue;
                }
                if (in_array($field, ['adm', 'wadm'], true) && preg_match('/\d{4}-\d{2,4}/', (string) $label, $match)
                    && ! FiscalYear::parse($match[0])->equals($year)) {
                    throw new PDEClientException("Membership year [{$match[0]}] differs from the requested fiscal year [{$year}].");
                }
                if (isset($columns[$field])) {
                    throw new PDEClientException("Duplicate [{$field}] column on sheet [{$sheet}] in [{$path}].");
                }
                $columns[$field] = $i;
            }
            if (isset($columns['aun'])) {
                return $columns;
            }
        }

        return [];
    }

    /** @return \Generator<string, list<mixed>> */
    private function districtRows(string $path, string $sheet, int $aunIndex): \Generator
    {
        $seen = [];
        foreach ($this->reader->rows($path, $sheet) as $row) {
            $aun = trim((string) ($row[$aunIndex] ?? ''));
            if (! preg_match('/^\d{9}$/', $aun)) {
                continue;
            }
            if (isset($seen[$aun])) {
                throw new PDEClientException("Duplicate AUN [{$aun}] on sheet [{$sheet}] in [{$path}].");
            }
            $seen[$aun] = true;

            yield $aun => $row;
        }
    }

    private function numeric(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
