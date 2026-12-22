<?php

namespace WiserWebSolutions\PDEClient\FinancialData\Parsing;

use WiserWebSolutions\PDEClient\Enums\FinancialCategory;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\Support\DataProvenance;
use WiserWebSolutions\PDEClient\Support\WorkbookFingerprint;

/** PDE-2056 IU entries in the full annual workbook, absent from the multi-year AFR files. */
final class FullAfrWorkbookParser
{
    /**
     * Keep each transaction once at each published level. Function and object
     * are independent views of the same spending. All amounts are integer cents.
     *
     * @return array<int, array{name:string, county:string, expenditures:array<int,int>, objects:array<int,int>, revenues:array<int,int>, balances:array<int,int>}>
     */
    public function intermediateUnits(string $path, FiscalYear $year): array
    {
        $book = new FinancialWorkbook($path);
        if (($book->rows('Snapshot')->current()['FiscalYear'] ?? '') !== $year->long()) {
            throw new PDEClientException('Unexpected fiscal year in full AFR.');
        }

        $units = [];
        foreach (['EXP', 'REV', 'Statements'] as $sheet) {
            foreach ($book->rows($sheet) as $row) {
                if (InstitutionCategory::code($row['InstCat'] ?? null) !== InstitutionCategory::IntermediateUnit->value
                    || ($row['FundCode'] ?? '') !== '10') {
                    continue;
                }
                $aun = $row['AUN'] ?? '';
                $code = $row['AccountCode'] ?? '';
                if ($sheet === 'Statements' && (($row['SubCategoryCode'] ?? '') !== 'NAG' || ! in_array($code, ['0830', '0840', '0850'], true))) {
                    continue;
                }
                if (! preg_match('/^[1-9]\d{8}$/D', $aun) || ! preg_match('/^\d{4}$/D', $code)
                    || ($row['InstName'] ?? '') === '' || ($row['CountyName'] ?? '') === '') {
                    throw new PDEClientException("Invalid IU identity or account in $sheet.");
                }
                $aun = (int) $aun;
                $units[$aun] ??= ['name' => $row['InstName'], 'county' => $row['CountyName'],
                    'expenditures' => [], 'objects' => [], 'revenues' => [], 'balances' => []];
                $amount = FinancialWorkbook::cents($row[$sheet === 'EXP' ? 'TotalAmount' : 'Amount1'] ?? '');
                if ($sheet === 'Statements') {
                    $units[$aun]['balances'][(int) $code] = $amount;

                    continue;
                }

                $kind = $sheet === 'EXP' ? 'expenditures' : 'revenues';
                $levels = [$code, $row['Rollup1AccountCode'] ?? '', $row['Rollup2AccountCode'] ?? '', $row['Rollup3AccountCode'] ?? ''];
                foreach (array_unique($levels) as $level) {
                    if ($level !== '') {
                        self::add($units[$aun][$kind], $level, $amount, 4);
                    }
                }
                if ($sheet === 'EXP') {
                    $object = ($row['Rollup1ObjectCode'] ?? '') ?: ($row['ObjectCode'] ?? '');
                    self::add($units[$aun]['objects'], $object, $amount, 3);
                }
            }
        }

        foreach ($units as $aun => $unit) {
            $total = array_sum(array_intersect_key($unit['expenditures'], array_flip([1000, 2000, 3000, 4000, 5000])));
            if ($unit['revenues'] === [] || $unit['objects'] === [] || $total !== array_sum($unit['objects'])) {
                throw new PDEClientException("Incomplete or inconsistent general fund reporting for IU $aun.");
            }
        }
        if ($units === []) {
            throw new PDEClientException('No general fund IU entries in full AFR.');
        }

        return $units;
    }

    /** @param array<int, int> $amounts */
    private static function add(array &$amounts, string $code, int $amount, int $length): void
    {
        if (strlen($code) !== $length || ! ctype_digit($code)) {
            throw new PDEClientException("Invalid full AFR code [$code].");
        }
        $amounts[(int) $code] = ($amounts[(int) $code] ?? 0) + $amount;
    }

    public function table(string $path, array $units, FinancialCategory $category): YearTable
    {
        $institutions = $amounts = $names = [];
        foreach ($units as $aun => $unit) {
            $institutions[$aun] = ['name' => $unit['name'], 'county' => $unit['county'], 'institution_category' => InstitutionCategory::IntermediateUnit->value];
            foreach ($unit[$category === FinancialCategory::Expenditure ? 'expenditures' : 'revenues'] as $code => $cents) {
                $amounts[$aun][$code] = $cents / 100;
                $names[$code] = null;
            }
        }

        return new YearTable($institutions, $amounts, $names, source: WorkbookFingerprint::source($path), provenance: DataProvenance::forPath($path));
    }
}
