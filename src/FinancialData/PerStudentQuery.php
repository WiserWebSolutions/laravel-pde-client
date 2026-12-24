<?php

namespace WiserWebSolutions\PDEClient\FinancialData;

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use IteratorAggregate;
use Traversable;
use WiserWebSolutions\PDEClient\Concerns\HasQueryContext;
use WiserWebSolutions\PDEClient\Contracts\AcceptsQueryContext;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;

/** @implements IteratorAggregate<int, PerStudentRecord> */
final class PerStudentQuery implements AcceptsQueryContext, IteratorAggregate
{
    use HasQueryContext;

    public function __construct(private readonly FinancialDataRepository $repository) {}

    /** @return Collection<int, PerStudentRecord> */
    public function get(): Collection
    {
        return $this->records()->collect();
    }

    /** @return LazyCollection<int, PerStudentRecord> */
    public function records(): LazyCollection
    {
        $query = clone $this;

        return LazyCollection::make(fn () => $query->iterateRecords());
    }

    /** @return \Generator<int, PerStudentRecord> */
    private function iterateRecords(): \Generator
    {
        $aun = $this->resolveAun();
        if ($this->expectedCategory !== null && $this->expectedCategory !== InstitutionCategory::SchoolDistrict) {
            throw DataSetNotFoundException::noneMatched("per-student expenditure for non-district AUN [{$aun}]");
        }
        $years = $this->selectYears($this->repository->availablePerStudentYears(...));
        $checked = $found = false;
        foreach ($years as $year) {
            try {
                $table = $this->repository->perStudent($year);
            } catch (DataSetNotFoundException $exception) {
                if ($exception->matches > 1) {
                    throw $exception;
                }

                continue;
            }

            $checked = true;
            $district = $table->districts[$aun] ?? null;
            if ($district === null) {
                continue;
            }
            $found = true;
            foreach ($table->rows[$aun] ?? [] as $index => $row) {
                yield new PerStudentRecord(
                    aun: $aun,
                    districtName: $district['name'] ?? null,
                    county: $district['county'] ?? null,
                    fiscalYear: $year->long(),
                    adm: $row['adm'],
                    wadm: $row['wadm'],
                    currentExpenditurePerAdm: $row['current_expenditure_per_adm'],
                    totalExpenditurePerAdm: $row['total_expenditure_per_adm'],
                    actualInstructionExpense: $row['actual_instruction_expense'],
                    instructionExpensePerWadm: $row['instruction_expense_per_wadm'],
                    availability: $table->availabilityFor($aun, $index, context: ['dataset' => 'PerStudentRecord', 'year' => $year->long()]),
                );
            }
        }

        if ($checked && ! $found) {
            throw DataSetNotFoundException::noneMatched("district AUN [{$aun}] in the requested per-student expenditure data");
        }
    }

    public function first(): ?PerStudentRecord
    {
        return $this->records()->first();
    }

    public function sole(): PerStudentRecord
    {
        $records = $this->get();
        $description = "per-student expenditure for district [{$this->aun}]".($this->year ? " in [{$this->year}]" : '');

        return match (true) {
            $records->isEmpty() => throw DataSetNotFoundException::noneMatched($description),
            $records->count() > 1 => throw DataSetNotFoundException::multipleMatched($description, $records->count()),
            default => $records->first(),
        };
    }

    public function getIterator(): Traversable
    {
        return $this->records()->getIterator();
    }
}
