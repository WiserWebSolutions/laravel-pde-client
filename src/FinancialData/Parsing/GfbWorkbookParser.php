<?php

namespace WiserWebSolutions\PDEClient\FinancialData\Parsing;

use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Support\AmountAccumulator;
use WiserWebSolutions\PDEClient\Support\DataProvenance;
use WiserWebSolutions\PDEClient\Support\SpreadsheetReader;
use WiserWebSolutions\PDEClient\Support\WorkbookFingerprint;

/**
 * Parses a General Fund Budget workbook (one file = one fiscal year, one row
 * per LEA) into budget YearTables.
 *
 * Two sheets carry the account-level data (the sheet names have changed across
 * different PDE workbook template versions, the column layout is identical):
 * - Revenue: "Rev_BegFB", "Rev_BeginFundBal", or "Rev_BegFundBal" -
 *   columns are bare account codes (revenue codes 6111..9990 plus
 *   beginning-fund-balance codes 0810..0850).
 * - "Exp" / "ExpDetail": columns are "function-object" pairs like
 *   "1100-100". Actual (AFR) expenditure detail is only published at
 *   function level, so budgets are aggregated to the function here too -
 *   both measures then describe the same account code and can be merged
 *   side by side.
 */
class GfbWorkbookParser
{
    private const REVENUE_SHEETS = ['Rev_BegFB', 'Rev_BeginFundBal', 'Rev_BegFundBal', 'RevDetail_BegFB'];

    private const EXPENDITURE_SHEETS = ['Exp', 'ExpDetail', 'ExpByAcct'];

    public function __construct(private readonly SpreadsheetReader $reader) {}

    public function revenues(string $path): YearTable
    {
        return $this->parseSheet($path, self::REVENUE_SHEETS, function (string $header): ?string {
            return preg_match('/^\d{4}$/', $header) ? $header : null;
        });
    }

    public function expenditures(string $path): YearTable
    {
        // "1100-100" -> function code "1100"; amounts summed across objects.
        return $this->parseSheet($path, self::EXPENDITURE_SHEETS, function (string $header): ?string {
            return preg_match('/^(\d{4})-\d{3}$/', $header, $matches) ? $matches[1] : null;
        });
    }

    /**
     * @param  list<string>  $candidateSheets  known names for this sheet across workbook template generations
     * @param  callable(string): ?string  $headerToCode  maps a column header to an account code, or null to skip the column
     */
    private function parseSheet(string $path, array $candidateSheets, callable $headerToCode): YearTable
    {
        $available = $this->reader->sheetNames($path);
        $sheetName = null;

        foreach ($candidateSheets as $candidate) {
            if (in_array($candidate, $available, true)) {
                $sheetName = $candidate;
                break;
            }
        }

        if ($sheetName === null) {
            throw new PDEClientException(
                'None of the expected GFB sheets ['.implode(', ', $candidateSheets)."] exist in [{$path}]; ".
                'available: '.implode(', ', $available)
            );
        }

        $rows = $this->reader->rows($path, $sheetName);

        $header = null;
        $aunIndex = $nameIndex = $countyIndex = $categoryIndex = null;
        $codeByColumn = [];
        $districts = [];
        $amounts = [];
        $availability = [];

        foreach ($rows as $row) {
            if ($header === null) {
                $header = $row;

                foreach ($header as $index => $label) {
                    $label = trim((string) $label);

                    match ($label) {
                        'AUN' => $aunIndex = $index,
                        'InstCat' => $categoryIndex = $index,
                        'InstName' => $nameIndex = $index,
                        'CountyName' => $countyIndex = $index,
                        default => ($code = $headerToCode($label)) !== null
                            ? $codeByColumn[$index] = $code
                            : null,
                    };
                }

                if ($aunIndex === null || $codeByColumn === []) {
                    throw new PDEClientException(
                        "GFB sheet [{$sheetName}] in [{$path}] does not have the expected AUN/account-code columns."
                    );
                }

                continue;
            }

            $aun = trim((string) ($row[$aunIndex] ?? ''));

            if (! preg_match('/^\d{9}$/', $aun)) {
                continue;
            }

            $key = str_starts_with($aun, '0') ? $aun : (int) $aun;
            $districts[$key] = [
                'name' => $nameIndex !== null ? (trim((string) ($row[$nameIndex] ?? '')) ?: null) : null,
                'county' => $countyIndex !== null ? (trim((string) ($row[$countyIndex] ?? '')) ?: null) : null,
            ];

            if ($categoryIndex !== null) {
                $districts[$key]['institution_category'] = InstitutionCategory::code($row[$categoryIndex] ?? null);
            }

            foreach ($codeByColumn as $index => $code) {
                $value = $row[$index] ?? null;

                AmountAccumulator::add($amounts, $availability, $aun, (string) $code, $value, true, 2);
            }
        }

        if ($header === null) {
            throw new PDEClientException("GFB workbook [{$path}] has no required header row.");
        }

        if ($candidateSheets === self::REVENUE_SHEETS && in_array('IURev_Prog', $available, true)) {
            foreach ((new FinancialWorkbook($path, $this->reader))->intermediateUnitRevenues() as $aun => $codes) {
                if (($districts[$aun]['institution_category'] ?? null) !== InstitutionCategory::IntermediateUnit->value) {
                    throw new PDEClientException("IU $aun missing from GFB revenues.");
                }
                foreach ($codes as $code => $cents) {
                    $amounts[$aun][$code] = $cents / 100;
                    unset($availability[$aun][$code]);
                    $codeByColumn[] = (string) $code;
                }
            }
        }

        // GFB headers are bare codes with no human label; account names come
        // from the chart of accounts (or the AFR files) instead.
        $accountNames = array_fill_keys(array_values(array_unique($codeByColumn)), null);

        return new YearTable($districts, $amounts, $accountNames, $availability, WorkbookFingerprint::source($path), provenance: DataProvenance::forPath($path));
    }
}
