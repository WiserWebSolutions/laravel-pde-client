<?php

namespace WiserWebSolutions\PDEClient\Tests\FinancialData;

use Illuminate\Support\Facades\Http;
use WiserWebSolutions\PDEClient\Enums\DataAvailability;
use WiserWebSolutions\PDEClient\Exceptions\DataNotCollectedException;
use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Facades\PDE;
use WiserWebSolutions\PDEClient\FinancialData\Parsing\PerStudentParser;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\Tests\Support\BuildsFixtureWorkbook;
use WiserWebSolutions\PDEClient\Tests\Support\DocumentationFixtures;
use WiserWebSolutions\PDEClient\Tests\TestCase;

class PerStudentQueryTest extends TestCase
{
    use BuildsFixtureWorkbook;

    private const AUN = '124157203';

    private const PAGE = 'https://pde-client-tests.example/afr-summary';

    private const EARLIER = 'https://pde-client-tests.example/earlier.xlsx';

    private const LATEST = 'https://pde-client-tests.example/latest.xlsx';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_published_rates_and_total_aie_are_joined_by_aun_with_no_recalculation(): void
    {
        $this->fakeReports();
        $record = PDE::schoolDistrict(self::AUN)->year('2018-19')->financials()->perStudent()->sole();

        $this->assertSame(self::AUN, $record->aun);
        $this->assertSame('Example SD', $record->institutionName);
        $this->assertSame('Chester', $record->county);
        $this->assertSame('2018-2019', $record->fiscalYear);
        $this->assertSame(101.123, $record->adm);
        $this->assertSame(123.456, $record->wadm);
        $this->assertSame(11111.11, $record->currentExpenditurePerAdm);
        $this->assertSame(14000.12, $record->totalExpenditurePerAdm);
        $this->assertSame(1234567.89, $record->actualInstructionExpense);
        $this->assertSame(9000.99, $record->instructionExpensePerWadm);
        $this->assertSame(self::EARLIER, $record->sourcesFor('actualInstructionExpense')[0]->url);
        $this->assertSame(self::PAGE, $record->sourcesFor('totalExpenditurePerAdm')[0]->pageUrl);
        $this->assertSame(9000.99, $record->toArray()['instruction_expense_per_wadm']);
        Http::assertSentCount(2);
    }

    public function test_newest_year_preserves_blank_aie_and_omitted_weighted_column_without_looking_back(): void
    {
        $this->fakeReports();
        $record = PDE::institution(self::AUN)->financials()->perStudent()->sole();
        $this->assertSame('2024-2025', $record->fiscalYear);
        $this->assertSame(16000.0, $record->currentExpenditurePerAdm);
        $this->assertSame(18000.0, $record->totalExpenditurePerAdm);
        $this->assertNull($record->actualInstructionExpense);
        $this->assertSame(DataAvailability::NotReported, $record->availability('actualInstructionExpense'));
        $this->assertSame(DataAvailability::NotCollected, $record->availability('instructionExpensePerWadm'));
        $this->assertFalse($record->hasData('instructionExpensePerWadm'));
        Http::assertSentCount(2);

        $this->expectException(DataNotCollectedException::class);
        $record->instructionExpensePerWadm;
    }

    public function test_history_is_chronological_and_a_lazy_stream_keeps_its_original_filters(): void
    {
        $this->fakeReports();
        config(['pde-client.missing_data' => 'return_null']);
        $query = PDE::district()->allYears()->financials()->perStudent();
        $stream = $query->records();
        Http::assertNothingSent();
        $this->assertSame('2024-2025', $query->year(2024)->first()->fiscalYear);
        $this->assertSame(['2018-2019', '2024-2025'], $stream->pluck('fiscalYear')->all());
        $this->assertNull($query->sole()->toArray()['instruction_expense_per_wadm']);
        $this->assertNull($query->year(2014)->first());

        $this->expectException(DataSetNotFoundException::class);
        $query->years()->sole();
    }

    public function test_a_published_zero_suppression_and_blank_have_distinct_availability(): void
    {
        $this->fakeReports();
        $result = PDE::district('123456789')->year(2018)->financials()->perStudent()->sole();
        $this->assertSame(0.0, $result->currentExpenditurePerAdm);
        $this->assertTrue($result->hasData('currentExpenditurePerAdm'));
        $this->assertNull($result->totalExpenditurePerAdm);
        $this->assertSame(DataAvailability::Suppressed, $result->availability('totalExpenditurePerAdm'));
        $this->assertSame(DataAvailability::NotReported, $result->availability('actualInstructionExpense'));
        $this->assertSame(0.0, $result->instructionExpensePerWadm);
    }

    public function test_a_totals_only_institution_cannot_supply_a_district_record(): void
    {
        $this->fakeReports();
        $this->expectException(DataSetNotFoundException::class);
        PDE::institution('999999999')->year(2018)->financials()->perStudent()->sole();
    }

    public function test_conflicting_reports_for_the_requested_year_do_not_silently_pick_a_file(): void
    {
        Http::fake([self::PAGE => Http::response(
            '<a href="/a.xlsx">Expenditure Data 2024-25</a><a href="/b.xlsx">Expenditure Data 2024-2025</a>'
        )]);

        $this->expectException(DataSetNotFoundException::class);
        $this->expectExceptionMessage('found 2');
        PDE::district()->year(2024)->financials()->perStudent()->first();
    }

    public function test_rejects_an_incorrect_membership_year(): void
    {
        $path = $this->xlsxFixture(['Exp per ADM' => [
            ['AUN', '2022-23 Average Daily Membership', 'Current Exp per ADM', 'Total Exp per ADM'],
            [self::AUN, 500, 10000, 12000],
        ]]);
        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('Membership year');
        (new PerStudentParser)->parseYear($path, FiscalYear::parse(2024));
    }

    public function test_including_the_dataset_in_a_summary_preserves_the_specific_source(): void
    {
        DocumentationFixtures::register($this->app);
        $query = PDE::schoolDistrict(self::AUN)->year(2024)->financials()->actual()->expenses();
        $this->assertSame(DataAvailability::NotRequested, $query->sole()->availability('perStudent'));
        $summary = $query->withPerStudent()->sole();
        $this->assertSame($summary->fiscalYear, $summary->perStudent->fiscalYear);
        $this->assertSame(11000.0, $summary->toArray()['per_student']['current_expenditure_per_adm']);
        $this->assertSame(['https://fixtures.example/per-student.xlsx'], array_column($summary->sourcesFor('perStudent'), 'url'));
        $this->assertNull($query->withoutPerStudent()->sole()->perStudent);
    }

    private function fakeReports(): void
    {
        $earlier = $this->xlsxFixture([
            '2018-19 Exp per ADM' => [
                [null, 'AUN', 'School District', 'County', '2018-19 Average Daily Membership', '2018-19 Weighted Average Daily Membership',
                    "Total Exp\nper ADM", "Instruction\nper ADM", "Current Exp\nper ADM", "AIE\nper WADM"],
                [null, self::AUN, 'Example SD', 'Chester', 101.123, 123.456, 14000.12, 8876, 11111.11, 9000.99],
                [null, 123456789, 'Other SD', 'Adams', 100, 110, '*', 100, 0, 0],
            ],
            ' 2018-19 Expenditures' => [
                ['Cat', 'AUN', 'LEA Name', 'Total Expenditures', "Actual\nInstructional Expense (AIE)"],
                [4, 999999999, 'Other institution', 100, 1999],
                [1, 123456789, 'Other SD', 200, null],
                [1, self::AUN, 'Example SD', 300, 1234567.89],
            ],
        ]);
        $latest = $this->xlsxFixture([
            '2024-2025 Expenditures' => [['Ctg', 'AUN', 'Actual Instruction Expense'], [1, self::AUN, null]],
            'Exp per ADM' => [
                ['AUN', 'LEA Name', 'County', '2024-25 Average Daily Membership', '2024-25 Weighted Average Daily Membership',
                    'Instruction per ADM', 'Current Exp per ADM', 'Total Exp per ADM'],
                [self::AUN, 'Example SD', 'Chester', 123, 150, 11222, 16000, 18000],
            ],
        ]);
        Http::fake([
            self::PAGE => Http::response(
                '<a href="/earlier.xlsx">Expenditure Data 2018-2019</a>
                <a href="/revenues.xlsx">Revenue Data 2024-2025</a>
                <a href="/other.xlsx">2025-26 AFR Data</a>
                <a href="/latest.xlsx">Expenditure Data 2024-2025</a>'
            ),
            self::EARLIER => Http::response(file_get_contents($earlier)),
            self::LATEST => Http::response(file_get_contents($latest)),
        ]);
    }
}
