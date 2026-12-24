<?php

namespace WiserWebSolutions\PDEClient\FinancialData;

use ArrayIterator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use IteratorAggregate;
use Traversable;
use WiserWebSolutions\PDEClient\Concerns\HasQueryContext;
use WiserWebSolutions\PDEClient\Contracts\AcceptsQueryContext;
use WiserWebSolutions\PDEClient\Enums\DataAvailability;
use WiserWebSolutions\PDEClient\Enums\FinancialCategory;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Enums\Measure;
use WiserWebSolutions\PDEClient\Enums\MissingDataBehavior;
use WiserWebSolutions\PDEClient\Exceptions\DataNotCollectedException;
use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\FinancialData\ChartOfAccounts\ChartOfAccounts;
use WiserWebSolutions\PDEClient\FinancialData\Parsing\YearTable;
use WiserWebSolutions\PDEClient\FinancialDataElements\ActOneIndexQuery;
use WiserWebSolutions\PDEClient\FinancialDataElements\ActOneIndexRecord;
use WiserWebSolutions\PDEClient\FinancialDataElements\ActOneIndexRepository;
use WiserWebSolutions\PDEClient\FinancialDataElements\FinancialDataElementsRepository;
use WiserWebSolutions\PDEClient\FinancialDataElements\RealEstateTaxRateQuery;
use WiserWebSolutions\PDEClient\FinancialDataElements\RealEstateTaxRateRecord;
use WiserWebSolutions\PDEClient\FinancialDataElements\SelectedDataQuery;
use WiserWebSolutions\PDEClient\FinancialDataElements\SelectedDataRecord;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\Support\AvailabilityMetadata;
use WiserWebSolutions\PDEClient\Support\DataProvenance;
use WiserWebSolutions\PDEClient\Support\MetricAggregation;
use WiserWebSolutions\PDEClient\Support\SourcedValue;

/**
 * Fluent query over one institution's PDE financial data - budget numbers from
 * the GFB, actual numbers from the AFR, or both merged per account code. This
 * is the hub of the "financials" category: fundBalance(), indebtedness(),
 * realEstateTaxRates()/taxRates(), selectedData(), perStudent(), and actOneIndex() branch
 * into the category's other datasets, carrying over whatever institution()/
 * year() is already set.
 *
 *     PDE::institution('101260303')->financials()->get();                          // most recent year
 *     PDE::institution('101260303')->year('2024-2025')->financials()->get();       // one year
 *     PDE::institution('101260303')->year('2024-2025')->financials()->actual()->revenues()->get();
 *     PDE::institution('101260303')->year('2019-2020')->financials()->budget()->expenses()->get();
 *     PDE::institution('101260303')->year('2019-2020')->financials()->budgetAndActual()->expenses()->sole();
 *     PDE::institution('101260303')->financials()->fundBalance()->get();
 *     PDE::institution('101260303')->financials()->indebtedness()->get();
 *     PDE::institution('101260303')->financials()->realEstateTaxRates()->get();
 *     PDE::institution('101260303')->financials()->selectedData()->get();
 *     PDE::schoolDistrict('101260303')->year('2023-24')->financials()->perStudent()->sole();
 *     PDE::institution('101260303')->financials()->actOneIndex()->get();
 *     PDE::institution('101260303')->financials()->withFundBalance()->withActOneIndex()->get();  // nested into the summary below
 *     PDE::institution('101260303')->financials()->withAllDatasets()->get();                      // every sibling dataset nested in
 *
 * Filters accumulate until a terminal call (get/first/sole/sum/total), the
 * same shape as Laravel's query builders; iterating the query directly is
 * equivalent to iterating get(). Only the workbooks the active filters need
 * are downloaded and parsed - a ->budget()->expenses() query never touches
 * the AFR files, and a sibling dataset is only fetched when its withX() was
 * called.
 *
 * get()/first()/sole() don't return flat FinancialRecords directly - they
 * fold every account-code record into one FinancialYearSummary per fiscal
 * year, with that year's underlying FinancialRecords nested in `accounts` for
 * drill-down, and - with withFundBalance()/withIndebtedness()/
 * withRealEstateTaxRates()/withSelectedData()/withPerStudent()/withActOneIndex()/
 * withAllDatasets() - that year's sibling dataset(s) attached alongside. get()
 * always returns a Collection<int, FinancialYearSummary>, including for a
 * single year; first() returns the first summary or null, and sole() requires
 * exactly one summary. See FinancialYearSummary for its
 * shape, and total() for the flat, un-summarized grand total.
 *
 * Omitting year() returns just the most recent year available for whatever
 * measure(s) are selected - the same convention as every other dataset query
 * (see HasQueryContext). Call allYears()/years()/year('all') for every year
 * available instead. A year missing one measure (e.g. AFR actuals lagging
 * the current GFB budget by a year) simply produces records with that
 * measure null rather than being excluded; a year with neither measure
 * present for the requested district contributes nothing. parent()/
 * children() only ever resolve against records from the *same* fiscal year,
 * even when a query spans many.
 *
 * @implements IteratorAggregate<int, FinancialYearSummary>
 */
class FinancialQuery implements AcceptsQueryContext, IteratorAggregate
{
    use HasQueryContext;

    /** @var list<Measure>|null null = both */
    private ?array $measures = null;

    /** @var list<FinancialCategory>|null null = all categories */
    private ?array $categories = null;

    /** @var list<string>|null null = all account codes */
    private ?array $accountCodes = null;

    private bool $withFundBalance = false;

    private bool $withIndebtedness = false;

    private bool $withRealEstateTaxRates = false;

    private bool $withSelectedData = false;

    private bool $withPerStudent = false;

    private bool $withActOneIndex = false;

    public function __construct(
        private readonly FinancialDataRepository $repository,
        private readonly ChartOfAccounts $chartOfAccounts,
        private readonly FinancialDataElementsRepository $financialDataElementsRepository,
        private readonly ActOneIndexRepository $actOneIndexRepository,
    ) {}

    /** Year-end general fund balance - a sibling dataset in the financials category. */
    public function fundBalance(): FundBalanceQuery
    {
        return $this->seedSibling((new FundBalanceQuery($this->repository)));
    }

    /** Statement of Indebtedness - a sibling dataset in the financials category. */
    public function indebtedness(): IndebtednessQuery
    {
        return $this->seedSibling((new IndebtednessQuery($this->repository)));
    }

    /** Real estate (millage) tax rates - a sibling dataset in the financials category. */
    public function realEstateTaxRates(): RealEstateTaxRateQuery
    {
        return $this->seedSibling((new RealEstateTaxRateQuery($this->financialDataElementsRepository)));
    }

    /** Alias for realEstateTaxRates(). */
    public function taxRates(): RealEstateTaxRateQuery
    {
        return $this->realEstateTaxRates();
    }

    /** "Selected Data" (aid ratio, per-pupil expenditure, ...) - a sibling dataset in the financials category. */
    public function selectedData(): SelectedDataQuery
    {
        return $this->seedSibling((new SelectedDataQuery($this->financialDataElementsRepository)));
    }

    /** Published district spending and AIE from the summary-level AFR. */
    public function perStudent(): PerStudentQuery
    {
        return $this->seedSibling(new PerStudentQuery($this->repository));
    }

    /** Act 1 adjusted index (max property tax increase without exception/referendum) - a sibling dataset in the financials category. */
    public function actOneIndex(): ActOneIndexQuery
    {
        return $this->seedSibling((new ActOneIndexQuery($this->actOneIndexRepository)));
    }

    /** Nests each year's FundBalanceRecord into that year's FinancialYearSummary. */
    public function withFundBalance(): static
    {
        $this->withFundBalance = true;

        return $this;
    }

    /** Undoes withFundBalance()/withAllDatasets() for this dataset. */
    public function withoutFundBalance(): static
    {
        $this->withFundBalance = false;

        return $this;
    }

    /** Nests each year's IndebtednessRecords into that year's FinancialYearSummary. */
    public function withIndebtedness(): static
    {
        $this->withIndebtedness = true;

        return $this;
    }

    /** Undoes withIndebtedness()/withAllDatasets() for this dataset. */
    public function withoutIndebtedness(): static
    {
        $this->withIndebtedness = false;

        return $this;
    }

    /** Nests each year's RealEstateTaxRateRecords into that year's FinancialYearSummary. */
    public function withRealEstateTaxRates(): static
    {
        $this->withRealEstateTaxRates = true;

        return $this;
    }

    /** Undoes withRealEstateTaxRates()/withAllDatasets() for this dataset. */
    public function withoutRealEstateTaxRates(): static
    {
        $this->withRealEstateTaxRates = false;

        return $this;
    }

    /** Alias for withRealEstateTaxRates(). */
    public function withTaxRates(): static
    {
        return $this->withRealEstateTaxRates();
    }

    /** Alias for withoutRealEstateTaxRates(). */
    public function withoutTaxRates(): static
    {
        return $this->withoutRealEstateTaxRates();
    }

    /** Nests each year's SelectedDataRecord into that year's FinancialYearSummary. */
    public function withSelectedData(): static
    {
        $this->withSelectedData = true;

        return $this;
    }

    /** Undoes withSelectedData()/withAllDatasets() for this dataset. */
    public function withoutSelectedData(): static
    {
        $this->withSelectedData = false;

        return $this;
    }

    public function withPerStudent(): static
    {
        $this->withPerStudent = true;

        return $this;
    }

    public function withoutPerStudent(): static
    {
        $this->withPerStudent = false;

        return $this;
    }

    /** Nests each year's ActOneIndexRecord into that year's FinancialYearSummary. */
    public function withActOneIndex(): static
    {
        $this->withActOneIndex = true;

        return $this;
    }

    /** Undoes withActOneIndex()/withAllDatasets() for this dataset. */
    public function withoutActOneIndex(): static
    {
        $this->withActOneIndex = false;

        return $this;
    }

    /**
     * Nests every sibling dataset this query knows how to blend into one
     * FinancialYearSummary per year - same as calling withFundBalance(),
     * withIndebtedness(), withRealEstateTaxRates(), withSelectedData(), withPerStudent(), and
     * withActOneIndex() individually.
     */
    public function withAllDatasets(): static
    {
        $this->withFundBalance = true;
        $this->withIndebtedness = true;
        $this->withRealEstateTaxRates = true;
        $this->withSelectedData = true;
        $this->withPerStudent = true;
        $this->withActOneIndex = true;

        return $this;
    }

    /** Only budgeted amounts (GFB); AFR files are not touched. */
    public function budget(): static
    {
        $this->measures = [Measure::Budget];

        return $this;
    }

    /** Only actual amounts (AFR); GFB files are not touched. */
    public function actual(): static
    {
        $this->measures = [Measure::Actual];

        return $this;
    }

    /**
     * Merge GFB budgets and AFR actuals into each account record, retaining
     * both measures even after budget() or actual() selected just one.
     * This is also the default when no measure selector is called.
     */
    public function budgetAndActual(): static
    {
        $this->measures = [Measure::Budget, Measure::Actual];

        return $this;
    }

    /** Revenue accounts (6000-9999, incl. other financing sources). */
    public function revenues(): static
    {
        $this->categories = [FinancialCategory::Revenue];

        return $this;
    }

    /** Expenditure accounts (function codes 1000-5999). */
    public function expenditures(): static
    {
        $this->categories = [FinancialCategory::Expenditure];

        return $this;
    }

    /** Alias for expenditures(). */
    public function expenses(): static
    {
        return $this->expenditures();
    }

    /** Fund balance accounts (0810-0850; GFB budget data only). */
    public function fundBalances(): static
    {
        $this->categories = [FinancialCategory::FundBalance];

        return $this;
    }

    /**
     * Restrict to specific account code(s), e.g. account('6111') or
     * account('6111', '7110'). Codes are chart-of-accounts dimension codes;
     * expenditures are keyed by 4-digit function code.
     */
    public function account(string ...$codes): static
    {
        $this->accountCodes = array_values(array_map('trim', $codes));

        return $this;
    }

    /** @return Collection<int, FinancialYearSummary> */
    public function get(): Collection
    {
        return $this->summaries();
    }

    /**
     * Builds every requested account-code record for a single fiscal year,
     * rolling budget and actual up through the chart of accounts
     * independently. $districtSeen/$anyTableChecked are passed by reference
     * so a multi-year query can accumulate them across every year visited
     * without get() re-deriving them from the merged result afterward.
     *
     * @param  list<Measure>  $measures
     * @return Collection<int, FinancialRecord>
     */
    private function recordsForYear(string $aun, FiscalYear $year, array $measures, bool &$districtSeen, bool &$anyTableChecked): Collection
    {
        $wantedCategories = $this->categories ?? [
            FinancialCategory::Revenue,
            FinancialCategory::Expenditure,
            FinancialCategory::FundBalance,
        ];

        // raw[category][measure][code] = amount, as reported by the source -
        // rolled up into effective (parent-aware) amounts below.
        $raw = [];
        $rawStates = [];
        $sources = [];
        $names = [];
        $rawSources = $nameSources = $districtSources = $identitySources = [];
        $district = ['name' => null, 'county' => null, 'institution_category' => null];

        foreach ($measures as $measure) {
            foreach ($this->tablesFor($measure, $year, $district['institution_category']) as $tableTag => $table) {
                $anyTableChecked = true;
                if ($table->source !== null) {
                    $sources[] = $table->source;
                }

                if (isset($table->institutions[$aun])) {
                    $code = $table->institutions[$aun]['institution_category'] ?? null;
                    if ($code !== null && (($this->expectedCategory !== null && $code !== $this->expectedCategory->value)
                        || ($district['institution_category'] !== null && $code !== $district['institution_category']))) {
                        throw new PDEClientException("Unexpected institution category $code for AUN $aun.");
                    }
                    $districtSeen = true;
                    if ($identitySources === []) {
                        $identitySources = $table->sourcesForDistrict($aun);
                    }
                    foreach (['name' => 'districtName', 'county' => 'county', 'institution_category' => 'institutionCategory'] as $key => $field) {
                        if (($districtSources[$field] ?? []) === []) {
                            $districtSources[$field] = $table->sourcesForDistrict($aun);
                        }
                        if ($district[$key] === null && ($table->institutions[$aun][$key] ?? null) !== null) {
                            $district[$key] = $table->institutions[$aun][$key];
                            $districtSources[$field] = $table->sourcesForDistrict($aun);
                        }
                    }
                }

                foreach ($table->amounts[$aun] ?? [] as $code => $amount) {
                    // The GFB revenue sheet mixes revenue and fund-balance
                    // codes in one table; split them here so each rolls up
                    // against its own (very different) hierarchy below.
                    $category = $tableTag === 'gfb_revenue_sheet'
                        ? $this->classifyRevenueSheetCode($code)
                        : FinancialCategory::from($tableTag);

                    $raw[$category->value][$measure->value][$code] = $amount;
                    $rawSources[$category->value][$measure->value][$code] = $table->sourcesForAmount($aun, (string) $code);
                    $rawStates[$category->value][$measure->value][$code] = $table->availability[$aun][$code] ?? DataAvailability::forValue($amount)->value;
                    if (! isset($names[$category->value][$code]) && isset($table->accountNames[$code])) {
                        $nameSources[$category->value][$code] = $table->sourcesForName((string) $code);
                    }
                    $names[$category->value][$code] ??= $table->accountNames[$code] ?? null;
                }
            }
        }

        $rows = [];

        foreach ($wantedCategories as $category) {
            if (! isset($raw[$category->value])) {
                continue;
            }

            $tree = $this->chartOfAccounts->treeFor($category);
            $effective = [];
            $effectiveStates = [];
            $effectiveSources = [];

            foreach ($measures as $measure) {
                [$effective[$measure->value], $effectiveStates[$measure->value], $effectiveSources[$measure->value]] = app(FinancialRollup::class)->calculateWithSources(
                    $raw[$category->value][$measure->value] ?? [], $tree, $rawStates[$category->value][$measure->value] ?? [],
                    $rawSources[$category->value][$measure->value] ?? [],
                );
            }

            $codes = array_unique(array_merge(...array_values(array_map('array_keys', $effective))));

            foreach ($codes as $code) {
                $chartReferences = $tree->sourcesFor((string) $code);
                $chartIds = array_column($chartReferences, 'id');
                $references = [...($effectiveSources['budget'][$code] ?? []), ...($effectiveSources['actual'][$code] ?? [])];
                $workbookReferences = array_values(array_filter($references, fn ($source) => ! in_array($source->id, $chartIds, true)));
                $provenance = DataProvenance::forFields($references, ['category', 'accountCode'])
                    ->withField('fiscalYear', $workbookReferences)
                    ->withField('aun', $identitySources)
                    ->withField('institutionName', $districtSources['districtName'] ?? [])
                    ->withField('districtName', $districtSources['districtName'] ?? [])
                    ->withField('institutionCategory', $district['institution_category'] !== null ? $districtSources['institutionCategory'] : [])
                    ->withField('county', $districtSources['county'] ?? [])
                    ->withField('accountName', isset($names[$category->value][$code]) ? ($nameSources[$category->value][$code] ?? []) : $chartReferences)
                    ->withField('parentCode', $chartReferences)
                    ->withField('budget', $effectiveSources['budget'][$code] ?? [])
                    ->withField('actual', $effectiveSources['actual'][$code] ?? []);
                $rows["{$category->value}|{$code}"] = [
                    'provenance' => $provenance,
                    'category' => $category,
                    'code' => (string) $code,
                    'name' => $names[$category->value][$code] ?? $tree->nameOf($code),
                    'parentCode' => $tree->exists($code) ? $tree->parentOf($code) : null,
                    'budget' => $effective[Measure::Budget->value][$code] ?? null,
                    'actual' => $effective[Measure::Actual->value][$code] ?? null,
                    'states' => [
                        'budget' => in_array(Measure::Budget, $measures, true) ? ($effectiveStates['budget'][$code] ?? DataAvailability::forValue($effective['budget'][$code] ?? null)) : DataAvailability::NotRequested,
                        'actual' => in_array(Measure::Actual, $measures, true) ? ($effectiveStates['actual'][$code] ?? DataAvailability::forValue($effective['actual'][$code] ?? null)) : DataAvailability::NotRequested,
                    ],
                ];
            }
        }

        $records = collect($rows)
            ->map(fn (array $row) => new FinancialRecord(
                aun: $aun,
                districtName: $district['name'],
                institutionCategory: $district['institution_category'],
                county: $district['county'],
                fiscalYear: $year->long(),
                category: $row['category'],
                accountCode: $row['code'],
                accountName: $row['name'],
                parentCode: $row['parentCode'],
                budget: $row['budget'],
                actual: $row['actual'],
                availability: new AvailabilityMetadata($row['states'], context: ['dataset' => 'financials', 'district' => $aun, 'year' => $year->long(), 'source' => implode(', ', array_unique($sources))], provenance: $row['provenance']),
            ))
            ->sortBy(fn (FinancialRecord $record) => [$record->category->value, $record->accountCode])
            ->values();

        // Every record can see every other record from this same district/
        // year/measure/category selection, regardless of the account() filter
        // in get() - so ->account('6111')->sole()->parent() still resolves
        // even though 6110 itself was filtered out of the returned
        // collection. Scoped to this year's own records only - siblings
        // never cross a fiscal year boundary, even when get() spans many.
        $index = new FinancialRecordIndex($records);
        $records->each(fn (FinancialRecord $record) => $record->attachIndex($index));

        return $records;
    }

    public function first(): ?FinancialYearSummary
    {
        return $this->summaryRecords()->first();
    }

    /**
     * Exactly one year's summary or a loud failure - for "this district's
     * 2024-25 financials", not "whichever year happened to sort first". Use
     * account() first if you want "the 6111 line" itself - sole()->accounts
     * ->sole() reaches that FinancialRecord.
     */
    public function sole(): FinancialYearSummary
    {
        $summaries = $this->summaries();

        return match (true) {
            $summaries->isEmpty() => throw DataSetNotFoundException::noneMatched($this->filterDescription()),
            $summaries->count() > 1 => throw DataSetNotFoundException::multipleMatched($this->filterDescription(), $summaries->count()),
            default => $summaries->first(),
        };
    }

    /** Sum of amount() across the matched account-code records - flat, un-summarized, regardless of fiscal year. */
    public function total(Measure $measure, FinancialCategory $category): ?float
    {
        return $this->totalWithSources($measure, $category)->value;
    }

    public function totalWithSources(Measure $measure, FinancialCategory $category): SourcedValue
    {
        $query = clone $this;
        $query->measures = [$measure];
        $query->categories = [$category];
        $records = $query->records()->collect();
        $selected = $records->keyBy(fn (FinancialRecord $r) => $r->fiscalYear.'|'.$r->category->value.'|'.$r->accountCode);
        $roots = $records->filter(function (FinancialRecord $record) use ($selected) {
            $parent = $record->parent();
            while ($parent !== null) {
                if ($selected->has($record->fiscalYear.'|'.$record->category->value.'|'.$parent->accountCode)) {
                    return false;
                }
                $parent = $parent->parent();
            }

            return true;
        });
        [$value, $state] = MetricAggregation::sum($roots, $measure->value);
        if ($state === DataAvailability::NotCollected && MissingDataBehavior::configured() === MissingDataBehavior::ThrowException) {
            throw new DataNotCollectedException($measure->value, ['dataset' => 'financials', 'district' => $this->resolveAun()]);
        }

        return new SourcedValue($value === null ? null : round($value, 2), DataProvenance::forRecordField($roots, $measure->value));
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->summaries()->all());
    }

    /**
     * One FinancialYearSummary per fiscal year matched by accountRecords(),
     * nesting that year's account-code records in `accounts` and - per
     * withX() called - that year's sibling dataset(s) alongside. Always a
     * Collection, even for a single year.
     *
     * @return Collection<int, FinancialYearSummary>
     */
    private function summaries(): Collection
    {
        return $this->summaryRecords()->collect()->values();
    }

    private function buildSummary(string $fiscalYear, Collection $records): FinancialYearSummary
    {
        /** @var FinancialRecord $first */
        $first = $records->first();
        $year = FiscalYear::parse($fiscalYear);

        return new FinancialYearSummary(
            aun: $first->aun,
            districtName: $first->institutionName,
            institutionCategory: $first->institutionCategory,
            county: $first->county,
            fiscalYear: $fiscalYear,
            fundBalance: $this->fundBalanceFor($first->aun, $year),
            indebtedness: $this->indebtednessFor($first->aun, $year),
            realEstateTaxRates: $this->realEstateTaxRatesFor($first->aun, $year),
            selectedData: $this->selectedDataFor($first->aun, $year),
            perStudent: $this->perStudentFor($year),
            actOneIndex: $this->actOneIndexFor($first->aun, $year),
            accounts: $records->values(),
            availability: new AvailabilityMetadata(array_combine(
                ['fundBalance', 'indebtedness', 'realEstateTaxRates', 'selectedData', 'perStudent', 'actOneIndex'],
                array_map(fn ($requested) => $requested ? DataAvailability::Available : DataAvailability::NotRequested, [
                    $this->withFundBalance, $this->withIndebtedness, $this->withRealEstateTaxRates, $this->withSelectedData, $this->withPerStudent, $this->withActOneIndex,
                ]),
            )),
        );
    }

    private function fundBalanceFor(string $aun, FiscalYear $year): ?FundBalanceRecord
    {
        if (! $this->withFundBalance) {
            return null;
        }
        try {
            return (new FundBalanceQuery($this->repository))->institution($aun)->year($year)->first();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return null;
        }
    }

    /**
     * @return Collection<int, IndebtednessRecord>|null null unless withIndebtedness() was called
     */
    private function indebtednessFor(string $aun, FiscalYear $year): ?Collection
    {
        if (! $this->withIndebtedness) {
            return null;
        }
        try {
            return (new IndebtednessQuery($this->repository))->institution($aun)->year($year)->get();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return collect();
        }
    }

    /**
     * @return Collection<int, RealEstateTaxRateRecord>|null null unless withRealEstateTaxRates()/withTaxRates() was called
     */
    private function realEstateTaxRatesFor(string $aun, FiscalYear $year): ?Collection
    {
        if (! $this->withRealEstateTaxRates) {
            return null;
        }
        try {
            return (new RealEstateTaxRateQuery($this->financialDataElementsRepository))->institution($aun)->year($year)->get();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return collect();
        }
    }

    private function perStudentFor(FiscalYear $year): ?PerStudentRecord
    {
        if (! $this->withPerStudent) {
            return null;
        }
        try {
            return $this->perStudent()->year($year)->first();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return null;
        }
    }

    private function selectedDataFor(string $aun, FiscalYear $year): ?SelectedDataRecord
    {
        if (! $this->withSelectedData) {
            return null;
        }
        try {
            return (new SelectedDataQuery($this->financialDataElementsRepository))->institution($aun)->year($year)->first();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return null;
        }
    }

    private function actOneIndexFor(string $aun, FiscalYear $year): ?ActOneIndexRecord
    {
        if (! $this->withActOneIndex) {
            return null;
        }
        try {
            return (new ActOneIndexQuery($this->actOneIndexRepository))->institution($aun)->year($year)->first();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }

            return null;
        }
    }

    /**
     * The flat, account-code records every FinancialYearSummary's `accounts`
     * is built from - one row per (fiscal year, category, account code) this
     * query matched, across every year selected.
     *
     * @return LazyCollection<int, FinancialRecord>
     */
    public function records(): LazyCollection
    {
        $query = clone $this;

        return LazyCollection::make(fn () => $query->iterateRecords());
    }

    private function iterateRecords(): \Generator
    {
        foreach ($this->iterateYearRecords() as $records) {
            yield from $records;
        }
    }

    private function summaryRecords(): LazyCollection
    {
        $query = clone $this;

        return LazyCollection::make(function () use ($query) {
            foreach ($query->iterateYearRecords() as $records) {
                yield $query->buildSummary($records->first()->fiscalYear, $records);
            }
        });
    }

    private function iterateYearRecords(): \Generator
    {
        $aun = $this->resolveAun();
        $years = $this->resolveYears();
        $measures = $this->measures ?? [Measure::Budget, Measure::Actual];

        $anyTableChecked = false;
        $districtSeen = false;

        foreach ($years as $year) {
            $yearRecords = $this->recordsForYear($aun, $year, $measures, $districtSeen, $anyTableChecked);
            if ($this->accountCodes !== null) {
                $yearRecords = $yearRecords->filter(fn (FinancialRecord $record) => in_array($record->accountCode, $this->accountCodes, true));
            }
            if ($yearRecords->isNotEmpty()) {
                yield $yearRecords->values();
            }
        }

        if (! $anyTableChecked) {
            throw DataSetNotFoundException::noneMatched('any fiscal year published for the requested measures');
        }

        if (! $districtSeen) {
            throw DataSetNotFoundException::noneMatched(
                "institution AUN [{$aun}] in the ".implode('/', array_map(fn (Measure $m) => $m->value, $measures)).' data'
            );
        }

    }

    /**
     * Every published year for the requested measures, newest first - the
     * union of budget years and actual years when both measures are in
     * play, since a year missing one measure still legitimately has data
     * for the other (see recordsForYear()).
     *
     * @return list<FiscalYear>
     */
    private function resolveYears(): array
    {
        if ($this->yearMode === 'explicit') {
            return [$this->year];
        }
        $measures = $this->measures ?? [Measure::Budget, Measure::Actual];

        $budgetYears = in_array(Measure::Budget, $measures, true)
            ? $this->repository->availableBudgetYears()
            : [];
        $actualYears = in_array(Measure::Actual, $measures, true)
            ? ($this->expectedCategory === InstitutionCategory::IntermediateUnit
                ? $this->repository->availableIntermediateUnitYears()
                : $this->repository->availableActualYears(count($this->categories ?? []) === 1 ? $this->categories[0] : null))
            : [];

        $years = $this->selectYears([...$budgetYears, ...$actualYears]);

        if ($years === []) {
            throw DataSetNotFoundException::noneMatched('any fiscal year published for the requested measures');
        }

        return $years;
    }

    /**
     * @return array<string, YearTable> keyed by category tag
     */
    private function tablesFor(Measure $measure, FiscalYear $year, ?string $categoryCode): array
    {
        $wants = fn (FinancialCategory $category) => $this->categories === null
            || in_array($category, $this->categories, true);

        $tables = [];

        if ($measure === Measure::Budget) {
            // The GFB revenue sheet carries fund-balance codes alongside
            // revenue codes, so its rows are classified per code later.
            if ($wants(FinancialCategory::Revenue) || $wants(FinancialCategory::FundBalance)) {
                $this->addTable($tables, 'gfb_revenue_sheet', fn () => $this->repository->budgetRevenues($year));
            }

            if ($wants(FinancialCategory::Expenditure)) {
                $this->addTable($tables, FinancialCategory::Expenditure->value, fn () => $this->repository->budgetExpenditures($year));
            }
        } elseif ($this->expectedCategory === InstitutionCategory::IntermediateUnit || $categoryCode === InstitutionCategory::IntermediateUnit->value) {
            foreach ([FinancialCategory::Revenue, FinancialCategory::Expenditure] as $category) {
                if ($wants($category)) {
                    $this->addTable($tables, $category->value, fn () => $this->repository->intermediateUnitActuals($year, $category));
                }
            }
        } else {
            if ($wants(FinancialCategory::Revenue)) {
                $this->addTable($tables, FinancialCategory::Revenue->value, fn () => $this->repository->actualRevenues($year));
            }

            if ($wants(FinancialCategory::Expenditure)) {
                $this->addTable($tables, FinancialCategory::Expenditure->value, fn () => $this->repository->actualExpenditures($year));
            }
        }

        if ($measure === Measure::Actual && $categoryCode === null && $this->expectedCategory === null && $tables !== []) {
            $aun = $this->resolveAun();
            if (! array_filter($tables, static fn (YearTable $table): bool => isset($table->institutions[$aun]))
                && in_array($year->startYear, array_column($this->repository->availableIntermediateUnitYears(), 'startYear'), true)) {
                foreach (array_keys($tables) as $key) {
                    $this->addTable($tables, $key, fn () => $this->repository->intermediateUnitActuals($year, FinancialCategory::from($key)));
                }
            }
        }

        return $tables;
    }

    /**
     * A requested year might simply not exist for one measure (e.g. AFR
     * actuals haven't been published yet for the current GFB budget year,
     * or vice versa for an old year past the AFR's own history) - not an
     * error for a query spanning multiple years, just nothing to add for
     * that measure/year/category combination.
     *
     * @param  array<string, YearTable>  $tables
     * @param  callable(): YearTable  $load
     */
    private function addTable(array &$tables, string $key, callable $load): void
    {
        try {
            $tables[$key] = $load();
        } catch (DataSetNotFoundException $exception) {
            if ($exception->matches > 1) {
                throw $exception;
            }
            // nothing published for this measure/year/category - skip it
        }
    }

    private function classifyRevenueSheetCode(string $code): FinancialCategory
    {
        return str_starts_with($code, '0')
            ? FinancialCategory::FundBalance
            : FinancialCategory::Revenue;
    }

    private function filterDescription(): string
    {
        $parts = array_filter([
            "institution [{$this->aun}]",
            $this->year !== null ? "year [{$this->year->short()}]" : null,
            $this->measures !== null ? implode('+', array_map(fn (Measure $m) => $m->value, $this->measures)) : null,
            $this->categories !== null ? implode('+', array_map(fn (FinancialCategory $c) => $c->value, $this->categories)) : null,
            $this->accountCodes !== null ? 'account(s) ['.implode(', ', $this->accountCodes).']' : null,
        ]);

        return implode(', ', $parts);
    }
}
