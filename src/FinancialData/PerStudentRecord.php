<?php

namespace WiserWebSolutions\PDEClient\FinancialData;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use WiserWebSolutions\PDEClient\Concerns\HasDataAvailability;
use WiserWebSolutions\PDEClient\Enums\DataAvailability;
use WiserWebSolutions\PDEClient\Support\AvailabilityMetadata;
use WiserWebSolutions\PDEClient\Support\DataProvenance;

/**
 * Published district spending for one fiscal year. Actual instruction expense
 * is a district total in USD. Its per-student counterpart uses weighted ADM.
 *
 * @property-read string|null $institutionName
 */
#[MapName(SnakeCaseMapper::class)]
final class PerStudentRecord extends Data
{
    use HasDataAvailability;

    public readonly string $aun;

    public readonly ?string $districtName;

    public readonly ?string $county;

    public readonly string $fiscalYear;

    public readonly ?float $adm;

    public readonly ?float $wadm;

    public readonly ?float $currentExpenditurePerAdm;

    public readonly ?float $totalExpenditurePerAdm;

    public readonly ?float $actualInstructionExpense;

    public readonly ?float $instructionExpensePerWadm;

    public function __construct(
        string $aun,
        ?string $districtName,
        ?string $county,
        string $fiscalYear,
        ?float $adm,
        ?float $wadm,
        ?float $currentExpenditurePerAdm,
        ?float $totalExpenditurePerAdm,
        ?float $actualInstructionExpense,
        ?float $instructionExpensePerWadm,
        ?AvailabilityMetadata $availability = null,
        ?DataProvenance $provenance = null,
    ) {
        $values = compact(
            'aun', 'districtName', 'county', 'fiscalYear', 'adm', 'wadm', 'currentExpenditurePerAdm',
            'totalExpenditurePerAdm', 'actualInstructionExpense', 'instructionExpensePerWadm',
        );
        $this->provenance = DataProvenance::forValues($values, $provenance ?? $availability?->provenance);
        $this->initializeData($values, $availability);
        $this->aun = $aun;
        $this->fiscalYear = $fiscalYear;
        unset($values['aun'], $values['fiscalYear']);
        foreach ($values as $field => $value) {
            if ($this->availability($field) === DataAvailability::NotCollected) {
                $this->markUnavailable($field);
            } else {
                $this->{$field} = $value;
            }
        }
    }
}
