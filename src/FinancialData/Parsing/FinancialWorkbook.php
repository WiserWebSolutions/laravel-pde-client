<?php

namespace WiserWebSolutions\PDEClient\FinancialData\Parsing;

use Generator;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Support\SpreadsheetReader;

/** Streaming access for statewide imports that need unaggregated function/object pairs. */
final class FinancialWorkbook
{
    /** @var list<string> */
    private readonly array $sheets;

    public function __construct(
        private readonly string $path,
        private readonly SpreadsheetReader $reader = new SpreadsheetReader,
    ) {
        $this->sheets = $this->reader->sheetNames($path);
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->sheets, true);
    }

    /** @return Generator<int, array<array-key, string>> */
    public function rows(string ...$names): Generator
    {
        $matches = array_intersect($names, $this->sheets);
        if (count($matches) !== 1) {
            throw new PDEClientException('Expected one worksheet for '.implode(', ', $names).'.');
        }
        $sheet = reset($matches);
        $headers = null;
        foreach ($this->reader->rows($this->path, $sheet) as $row) {
            if ($headers === null) {
                $headers = array_filter(array_map(static fn ($v): string => trim((string) $v), $row), static fn (string $v): bool => $v !== '');
                if ($headers === [] || count(array_unique($headers)) !== count($headers)) {
                    throw new PDEClientException("Invalid column headings in $sheet.");
                }

                continue;
            }
            $fields = [];
            foreach ($headers as $i => $key) {
                $fields[$key] = trim((string) ($row[$i] ?? ''));
            }
            if (count(array_filter($fields, static fn (string $v): bool => $v !== '')) > 0) {
                yield $fields;
            }
        }
    }

    /**
     * The 2023–24 certification sheet has a numeric heading for InstCat.
     *
     * @return Generator<int, array<array-key, string>>
     */
    public function institutions(string ...$names): Generator
    {
        $seen = [];
        foreach ($this->rows(...$names) as $row) {
            $aun = $row['AUN'] ?? '';
            $code = InstitutionCategory::code($row['InstCat'] ?? $row[4] ?? null);
            if ($code === null || ! preg_match('/^[1-9]\d{8}$/D', $aun) || isset($seen[$aun])
                || ($row['InstName'] ?? '') === '' || ($row['CountyName'] ?? '') === '') {
                throw new PDEClientException('Invalid or duplicate institution in '.$names[0].'.');
            }
            $row['InstCat'] = $code;
            $seen[$aun] = true;
            yield (int) $aun => $row;
        }
    }

    /** @return array<int, array<int, int>> Revenue by account, in cents. */
    public function intermediateUnitRevenues(): array
    {
        return $this->programAmounts('IURev_Prog', '/^([6-9]\\d{3})-\\d+$/D');
    }

    /** @return array<int, array<string, int>> Expenditures by function and object, in cents. */
    public function intermediateUnitExpenditures(): array
    {
        return $this->programAmounts('IUExp_Prog', '/^([1-5]\\d{3}-[1-9]00)-\\d+$/D');
    }

    private function programAmounts(string $sheet, string $pattern): array
    {
        $amounts = [];
        foreach ($this->institutions($sheet) as $aun => $row) {
            if ($row['InstCat'] !== InstitutionCategory::IntermediateUnit->value) {
                throw new PDEClientException("Unexpected IU category for $aun.");
            }
            unset($row['InstCat'], $row['AUN'], $row['InstName'], $row['CountyName']);
            foreach ($row as $heading => $amount) {
                if (! preg_match($pattern, (string) $heading, $match)) {
                    throw new PDEClientException("Invalid IU program heading $heading.");
                }
                $code = $match[1];
                $amounts[$aun][$code] = ($amounts[$aun][$code] ?? 0) + ($amount === '' ? 0 : self::cents($amount));
            }
        }

        return $amounts;
    }

    public static function cents(string $value): int
    {
        if (! is_numeric($value) || abs((float) $value) >= 1e12) {
            throw new PDEClientException("Invalid financial amount [$value].");
        }
        $cents = (float) $value * 100;
        if (abs(round($cents) - $cents) > 0.001) {
            throw new PDEClientException('Unsupported fractional cents.');
        }

        return (int) round($cents);
    }
}
