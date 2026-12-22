<?php

namespace WiserWebSolutions\PDEClient\Tests\FinancialData;

use Illuminate\Support\Facades\Http;
use WiserWebSolutions\PDEClient\Enums\DataAvailability;
use WiserWebSolutions\PDEClient\Enums\Measure;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Facades\PDE;
use WiserWebSolutions\PDEClient\FinancialData\FinancialRecord;
use WiserWebSolutions\PDEClient\FinancialData\Parsing\FinancialWorkbook;
use WiserWebSolutions\PDEClient\FinancialData\Parsing\FullAfrWorkbookParser;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\Tests\Support\BuildsFixtureWorkbook;
use WiserWebSolutions\PDEClient\Tests\TestCase;

/**
 * Proves the real GFB pipeline - Finder scrapes the listing page, DataSource/
 * Locator pick the right file, FilesystemDownloader downloads it, the
 * repository parses it - actually wires together end to end, same pattern
 * as EnrollmentIntegrationTest.
 */
class FinancialDataIntegrationTest extends TestCase
{
    use BuildsFixtureWorkbook;

    public function test_financials_budget_revenues_downloads_and_parses_the_real_gfb_pipeline(): void
    {
        $workbook = $this->xlsxFixture([
            'Rev_BegFB' => [
                ['AUN', 'InstName', 'CountyName', 6111, 6112],
                [124157203, 'Phoenixville Area SD', 'Chester', 1000, 500],
            ],
        ]);

        Http::fake([
            'pde-client-tests.example/gfb' => Http::response($this->listingPageHtml()),
            'pde-client-tests.example/files/*' => Http::response(file_get_contents($workbook)),
        ]);

        $summary = PDE::district('124157203')->year('2024-2025')->financials()->budget()->revenues()->get()->sole();

        $this->assertNotEmpty($summary->accounts);

        $account6111 = $summary->accounts->firstWhere('accountCode', '6111');
        $this->assertInstanceOf(FinancialRecord::class, $account6111);
        $this->assertSame(1000.0, $account6111->amount(Measure::Budget));
    }

    public function test_combined_financials_match_gfb_and_afr_workbooks_for_the_same_historical_year(): void
    {
        Http::preventStrayRequests();
        $gfb = $this->xlsxFixture([
            'Rev_BegFB' => [
                ['AUN', 'InstName', 'CountyName', 6111],
                [124157203, 'Fixture District', 'Fixture County', 1000],
                [999999999, 'Other District', 'Other County', 5000],
            ],
            'Exp' => [
                ['AUN', 'InstName', 'CountyName', '1110-100', '1110-200'],
                [124157203, 'Fixture District', 'Fixture County', 1500, 500],
            ],
        ]);
        $responses = [
            'pde-client-tests.example/gfb' => Http::response('<a href="https://pde-client-tests.example/files/2019-2020-gfb-data.xlsx">GFB Data 2019-20</a>'),
            'pde-client-tests.example/files/2019-2020-gfb-data.xlsx' => Http::response(file_get_contents($gfb)),
        ];
        $links = [];
        foreach ([
            'localrev' => ['Local Revenue', '6111', 1100],
            'staterev' => ['State Revenue', '7110', 100],
            'federalrev' => ['Federal Revenue', '8110', 100],
            'otherrev' => ['Other Revenue', '9110', 100],
            'expdetail' => ['Expenditure Detail', '1110', 1900],
        ] as $kind => [$label, $code, $amount]) {
            $url = 'https://pde-client-tests.example/details/'.$kind.'.xlsx';
            $links[] = '<a href="'.$url.'">'.$label.': 2019-20 through 2020-21</a>';
            $afr = $this->xlsxFixture([
                '2019-20' => [
                    ['AUN', 'LEA Name', 'County', 'Fixture '.$code],
                    [124157203, 'Fixture District', 'Fixture County', $amount],
                    [999999999, 'Other District', 'Other County', 9999],
                ],
                '2020-21' => [
                    ['AUN', 'LEA Name', 'County', 'Fixture '.$code],
                    [124157203, 'Fixture District', 'Fixture County', $amount + 500],
                ],
            ]);
            $responses[$url] = Http::response(file_get_contents($afr));
        }
        $responses['pde-client-tests.example/afr'] = Http::response(implode('', $links));
        Http::fake($responses);

        $summary = PDE::district('124157203')->year('2019-2020')->financials()
            ->budgetAndActual()->account('6111', '1110')->sole();
        $this->assertCount(2, $summary->accounts);
        $revenue = $summary->accounts->firstWhere('accountCode', '6111');
        $this->assertSame(1000.0, $revenue->budget);
        $this->assertSame(1100.0, $revenue->actual);
        $this->assertSame(100.0, $revenue->variance());
        $expenditure = $summary->accounts->firstWhere('accountCode', '1110');
        $this->assertSame(2000.0, $expenditure->budget);
        $this->assertSame(1900.0, $expenditure->actual);
        $this->assertSame(-100.0, $expenditure->variance());
        $this->assertSame(DataAvailability::Available, $expenditure->availability('budget'));
        $this->assertSame(DataAvailability::Available, $expenditure->availability('actual'));
        $json = json_decode($summary->toJson(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('2019-2020', $json['fiscal_year']);
        $this->assertSame(2000, $json['accounts'][0]['budget']);
        $this->assertSame(1900, $json['accounts'][0]['actual']);
        Http::assertSentCount(8); // Two listings, one GFB, and five AFR files.
    }

    public function test_institution_helpers_validate_reported_categories_and_keep_the_district_alias(): void
    {
        $rows = [['InstCat', 'AUN', 'InstName', 'CountyName', '1100-100']];
        $cases = ['01' => 'schoolDistrict', '02' => 'intermediateUnit', '03' => 'careerAndTechnicalCenter', '04' => 'charterSchool', '06' => 'specialProgramJointure', '07' => 'institution'];
        foreach ($cases as $code => $method) {
            $rows[] = [(int) $code, '1241500'.$code, 'Example '.$code, 'Chester', 100];
        }
        $book = $this->xlsxFixture(['Exp' => $rows]);
        Http::fake([
            'pde-client-tests.example/gfb' => Http::response($this->listingPageHtml()),
            'pde-client-tests.example/files/*' => Http::response(file_get_contents($book)),
        ]);

        foreach ($cases as $code => $method) {
            $summary = PDE::{$method}('1241500'.$code)->year(2024)->financials()->budget()->expenditures()->sole();
            $this->assertSame('Example '.$code, $summary->institutionName);
            $this->assertSame($code, $summary->institutionCategory);
            $this->assertSame($code, $summary->accounts->first()->institutionCategory);
            $this->assertNotEmpty($summary->sourcesFor('institutionCategory'));
            $this->assertSame($summary->institutionName, $summary->districtName);
            $this->assertSame($summary->institutionName, $summary->toArray()['institution_name']);
        }
        $this->assertSame('04', PDE::district('124150004')->year(2024)->financials()->budget()->expenditures()->sole()->institutionCategory);
        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('Unexpected institution category');
        PDE::schoolDistrict('124150004')->year(2024)->financials()->budget()->expenditures()->get();
    }

    public function test_intermediate_units_use_program_revenue_and_general_fund_entries_only(): void
    {
        $aun = '124000000';
        $meta = ['InstCat', 'AUN', 'InstName', 'CountyName'];
        $unit = ['02', $aun, 'Example IU', 'Chester'];
        $gfb = $this->xlsxFixture([
            'Rev_BegFB' => [[...$meta, '6948', '0850'], [...$unit, 1, 100]],
            'IURev_Prog' => [[...$meta, '6948-1 ', '6948-12'], [...$unit, 80.25, 19.75]],
            'Exp' => [[...$meta, '1100-100'], [...$unit, 100]],
            'IUExp_Prog' => [[...$meta, '1100-100-1 ', '1100-100-12'], [...$unit, 75, 25]],
        ]);
        $accounts = [...$meta, 'FundCode', 'AccountCode', 'Rollup1AccountCode', 'Rollup2AccountCode'];
        $full = $this->xlsxFixture([
            'Snapshot' => [['FiscalYear'], ['2024-2025']],
            'EXP' => [[...$accounts, 'Rollup1ObjectCode', 'TotalAmount'],
                [...$unit, '10', '1110', '1000', '1100', '100', 30.15],
                [...$unit, '10', '1110', '1000', '1100', '200', 60.35],
                [...$unit, '23', '1110', '1000', '1100', '200', 900]],
            'REV' => [[...$accounts, 'Amount1', 'TotalAmount'], [...$unit, '10', '6948', '6000', '6900', 120, null]],
            'Statements' => [[...$meta, 'FundCode', 'SubCategoryCode', 'AccountCode', 'Amount1'], [...$unit, '10', 'NAG', '0850', 22]],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'pde-client-tests.example/gfb' => Http::response($this->listingPageHtml()),
            'pde-client-tests.example/files/*' => Http::response(file_get_contents($gfb)),
            'pde-client-tests.example/afr' => Http::response('<a href="https://pde-client-tests.example/afr.xlsx">2024-25 AFR data</a>'),
            'pde-client-tests.example/afr.xlsx' => Http::response(file_get_contents($full)),
        ]);

        $summary = PDE::institution($aun)->year(2024)->financials()->budgetAndActual()->account('1100', '6948')->sole();
        $this->assertSame(100.0, $summary->accounts->firstWhere('accountCode', '6948')->budget);
        $this->assertSame(120.0, $summary->accounts->firstWhere('accountCode', '6948')->actual);
        $this->assertSame(90.5, $summary->accounts->firstWhere('accountCode', '1100')->actual);
        $this->assertSame(90.5, PDE::intermediateUnit($aun)->financials()->actual()->account('1100')->sole()->accounts->sole()->actual);
        $this->assertSame(10000, (new FinancialWorkbook($gfb))->intermediateUnitExpenditures()[$aun]['1100-100']);

        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('Unexpected fiscal year');
        (new FullAfrWorkbookParser)->intermediateUnits($full, FiscalYear::parse(2023));
    }

    private function listingPageHtml(): string
    {
        $href = 'https://pde-client-tests.example/files/2024-2025-gfb-data.xlsx';

        return <<<HTML
            <html>
                <body>
                    <main>
                        <a href="{$href}">GFB Data 2024-25</a>
                    </main>
                </body>
            </html>
            HTML;
    }
}
