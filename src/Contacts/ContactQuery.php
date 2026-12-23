<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use IteratorAggregate;
use Traversable;
use WiserWebSolutions\PDEClient\Concerns\HasQueryContext;
use WiserWebSolutions\PDEClient\Contracts\AcceptsQueryContext;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Support\DataProvenance;

/** @implements IteratorAggregate<int, ContactRecord> */
class ContactQuery implements AcceptsQueryContext, IteratorAggregate
{
    use HasQueryContext;

    private bool $statewide = false;

    private bool $schools = false;

    private ?string $branchNumber = null;

    public function __construct(private readonly ContactDataRepository $repository) {}

    /** Opt out of the configured AUN and optionally limit the directory to one LEA type. */
    public function statewide(?InstitutionCategory $category = null): static
    {
        $this->statewide = true;
        $this->aun = null;
        $this->expectedCategory = $category;

        return $this;
    }

    /** Select individual school contacts instead of their parent office. */
    public function schools(?string $branchNumber = null): static
    {
        $this->schools = true;
        $this->branchNumber = $branchNumber;

        return $this;
    }

    /** @return Collection<int, ContactRecord> */
    public function get(): Collection
    {
        return $this->records()->collect();
    }

    public function first(): ?ContactRecord
    {
        return $this->records()->first();
    }

    public function sole(): ContactRecord
    {
        $records = $this->get();
        $description = ($this->schools ? 'EdNA schools' : 'EdNA offices')
            .($this->aun === null ? '' : " for AUN [{$this->aun}]");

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

    /** @return LazyCollection<int, ContactRecord> */
    public function records(): LazyCollection
    {
        $query = clone $this;

        return LazyCollection::make(fn () => $query->iterateRecords());
    }

    private function iterateRecords(): Generator
    {
        if ($this->yearMode !== 'recent') {
            throw new PDEClientException('EdNA contacts are a current directory. Omit year() and allYears().');
        }
        $aun = $this->statewide ? $this->aun : $this->resolveAun();
        $seen = [];

        // Prefer the public schools extract for its public email fields. Some open
        // agencies (including IUs) have no school row and need the second extract.
        $extracts = match (true) {
            $this->schools => [EdnaExtract::PublicSchools],
            $this->expectedCategory === InstitutionCategory::IntermediateUnit => [EdnaExtract::EntitiesAdmin],
            default => [EdnaExtract::PublicSchools, EdnaExtract::EntitiesAdmin],
        };
        foreach ($extracts as $extract) {
            $table = $this->repository->table($extract);
            if ($aun !== null && ! isset($table->districts[$aun])) {
                continue;
            }
            $offices = $aun === null ? $table->districts : [$table->districts[$aun]];
            foreach ($offices as $office) {
                $id = $office['aun'];
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                if ($this->expectedCategory !== null && $office['institutionCategory'] !== $this->expectedCategory->value) {
                    if ($aun !== null) {
                        throw new PDEClientException("Unexpected institution category [{$office['institutionType']}] for AUN [{$id}].");
                    }

                    continue;
                }

                $rows = $this->schools ? ($table->rows[$id] ?? []) : [$office];
                foreach ($rows as $row) {
                    if ($this->branchNumber === null || $row['schoolBranchNumber'] === $this->branchNumber) {
                        yield $this->record($row, $table->provenance);
                    }
                }
            }
            if ($aun !== null) {
                return;
            }
        }
    }

    private function record(array $row, ?DataProvenance $provenance): ContactRecord
    {
        foreach (['mailingAddress', 'locationAddress'] as $address) {
            if ($row[$address] !== null) {
                $row[$address] = new ContactAddress(...$row[$address]);
            }
        }
        if ($row['administrator'] !== null) {
            $row['administrator'] = new Administrator(...$row['administrator']);
        }

        $row['provenance'] = $provenance;

        return new ContactRecord(...$row);
    }
}
