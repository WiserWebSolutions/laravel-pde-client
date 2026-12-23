<?php

namespace WiserWebSolutions\PDEClient\Tests\Contacts;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use WiserWebSolutions\PDEClient\Contacts\ContactRecord;
use WiserWebSolutions\PDEClient\Contacts\EdnaExtract;
use WiserWebSolutions\PDEClient\Contacts\Parsing\EdnaParser;
use WiserWebSolutions\PDEClient\Enums\DataAvailability;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;
use WiserWebSolutions\PDEClient\Exceptions\DownloadFailedException;
use WiserWebSolutions\PDEClient\Exceptions\PageFetchException;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Facades\PDE;
use WiserWebSolutions\PDEClient\RemoteFile;
use WiserWebSolutions\PDEClient\Tests\Support\BuildsFixtureWorkbook;
use WiserWebSolutions\PDEClient\Tests\TestCase;

class ContactQueryTest extends TestCase
{
    use BuildsFixtureWorkbook;

    private const PUBLIC_URL = 'https://fixtures.example/PublicSchools.aspx';

    private const ADMIN_URL = 'https://fixtures.example/EntitiesAdmin.aspx';

    private const SCHOOL = [
        'LEAInstName' => 'Example SD', 'LEAAUNumber' => '124157203', 'LEACategory' => 'School District  ',
        'LEAStatus' => 'Open', 'LEACountyName' => 'Chester', 'LEAIUNumber' => 24, 'LEAIU' => 'Example IU',
        'LEAPhoneNumber' => '(610) 555-0100', 'LEAPhoneNumberExtn' => '0',
        'LEAWebAddress' => 'https://district.example', 'LEAPublicEmailAddress' => ' office@district.example ',
        'LEAMailingAddressLine1' => 'PO Box 9', 'LEAMailingZipCode' => '19000', 'LEAMailingZipCodeExtn' => '0005',
        'LEALocationAddressLine1' => '1 Main St', 'LEALocationCity' => 'Example', 'LEALocationState' => 'PA',
        'LEAAdminTitle' => 'Superintendent', 'LEAAdminSalutation' => 'Dr', 'LEAAdminFirstName' => 'Alex',
        'LEAAdminMiddleInitial' => 'J', 'LEAAdminLastName' => 'Example', 'LEAAdminSuffix' => 'Jr',
        'LEAAdminPhone' => '(610) 555-0101', 'LEAAdminPhoneExtn' => '321',
        'SchoolAUNNum' => '124157203', 'SchoolBranchNum' => '0001', 'SchoolName' => 'Example ES',
        'SchoolInstCtgyDesc' => 'Regular School', 'SchoolStatus' => 'Open', 'SchoolCountyName' => 'Chester',
        'SchoolPhone' => '(610) 555-0102', 'SchoolPhoneExtn' => '123', 'SchoolPublicEmailAddress' => '  ',
        'SchoolWebAddress' => 'https://school.example', 'SchoolMailingAddressLine1' => '2 Main St',
        'SchoolLocationAddressLine2' => 'Suite 5', 'SchoolLocationZipCodeExtn' => '    ',
        'SchoolAdminTitle' => 'Principal', 'SchoolAdminFirstName' => 'Jordan', 'SchoolAdminLastName' => 'Example',
        'CharterEffectiveDate' => '2020',
    ];

    private const ENTITY = [
        'AUNumber' => '124000000', 'InstName' => 'Example IU', 'Category' => 'Intermediate Unit',
        'StatusDescription' => 'Open', 'PhoneNumber' => '(610) 555-0110', 'PhoneNumberExtn' => '5',
        'WebAddress' => 'https://iu.example', 'LocationAddressLine1' => '3 Main St',
        'Title' => 'Executive Director', 'FirstName' => 'Sam', 'LastName' => 'Example',
        'AdminPhoneNumber' => '(610) 555-0111', 'AdminPhoneNumberExtn' => '6',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'pde-client.contacts.public_schools_url' => self::PUBLIC_URL,
            'pde-client.contacts.entities_admin_url' => self::ADMIN_URL,
            'pde-client.parsed_cache_ttl' => 3600,
        ]);
    }

    public function test_edna_form_and_export_requests_use_the_configured_identity(): void
    {
        config([
            'pde-client.http.user_agent' => 'Example/1.0',
            'pde-client.http.contact_email' => 'data@example.com',
        ]);
        $this->fakeDirectory();
        PDE::schoolDistrict('124157203')->contacts()->sole();

        $this->assertSame(['GET', 'POST'], Http::recorded()->map(fn ($pair) => $pair[0]->method())->unique()->values()->all());
        foreach (Http::recorded() as [$request]) {
            $this->assertSame(['Example/1.0'], $request->header('User-Agent'));
            $this->assertSame(['data@example.com'], $request->header('From'));
        }
    }

    public function test_office_is_distinct_from_its_schools_and_survives_cache_and_json_round_trips(): void
    {
        $bytes = $this->fakeDirectory();
        $office = PDE::schoolDistrict('124157203')->contacts()->sole();
        $this->assertSame('Example SD', $office->institutionName);
        $this->assertSame('01', $office->institutionCategory);
        $this->assertSame('24', $office->intermediateUnitNumber);
        $this->assertNull($office->schoolName);
        $this->assertSame('(610) 555-0100', $office->phone);
        $this->assertSame('0', $office->phoneExtension);
        $this->assertSame('office@district.example', $office->publicEmail);
        $this->assertSame('https://district.example', $office->website);
        $this->assertSame('PO Box 9', $office->mailingAddress->line1);
        $this->assertSame('0005', $office->mailingAddress->zipCodeExtension);
        $this->assertSame('1 Main St', $office->locationAddress->line1);
        $this->assertSame('Superintendent', $office->administrator->title);
        $this->assertSame('Alex J Example Jr', $office->administrator->fullName());
        $this->assertSame('(610) 555-0101', $office->administrator->phone);
        $this->assertSame('321', $office->administrator->phoneExtension);

        $source = $office->sourcesFor('public_email')[0];
        $this->assertSame(self::PUBLIC_URL, $source->pageUrl);
        $this->assertSame(hash('sha256', $bytes), $source->sha256);
        $this->assertNotNull($source->downloadedAt);
        $this->assertSame($office->toArray(), ContactRecord::from($office->toJson())->toArray());
        $this->assertSame($office->toArray(), PDE::query()->contacts()->first()->toArray());
        $file = EdnaExtract::PublicSchools->file();
        $this->assertSame('ExtractPublicSchools.xlsx', RemoteFile::fromArray($file->toArray())->filename());
        Storage::disk('local')->assertExists('pde-client/edna/ExtractPublicSchools.xlsx.pde-source.json');
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            $fields = $request->data();

            return $request->method() === 'POST' && $request->url() === self::PUBLIC_URL
                && $request->hasHeader('Cookie', 'session=fixture')
                && $fields['__VIEWSTATE'] === 'one&two' && $fields['__EVENTVALIDATION'] === 'abc+123'
                && $fields['ctl00$MainContent$chkAllPublicEntities'] === 'on'
                && $fields['ctl00$MainContent$chkAllPublicSchools'] === 'on'
                && $fields['ctl00$MainContent$chkStatusList$0'] === '1'
                && ! isset($fields['ctl00$MainContent$chkStatusList$1'])
                && $fields['ctl00$MainContent$ddlIU'] === '-1'
                && $fields['ctl00$MainContent$ddlCountyList'] === '-1'
                && $fields['ctl00$MainContent$cmdExport'] === 'Export';
        });
    }

    public function test_branch_contacts_keep_their_own_aun_and_do_not_inherit_the_office_email_or_phone(): void
    {
        $this->fakeDirectory();
        $query = PDE::district('124157203')->contacts()->schools();
        $records = $query->records();
        Http::assertNothingSent();
        $branch = $query->schools('7090')->sole();
        $this->assertSame('124157203', $branch->aun);
        $this->assertSame('126515001', $branch->schoolAun);
        $this->assertSame('Example HS', $branch->schoolName);
        $this->assertSame('school@hs.example', $branch->publicEmail);
        $this->assertSame(['0001', '7090'], $records->pluck('schoolBranchNumber')->all());

        $school = PDE::query()->contacts()->schoolDistrict()->schools('0001')->sole();
        $this->assertSame('(610) 555-0102', $school->phone);
        $this->assertSame('123', $school->phoneExtension);
        $this->assertSame('https://school.example', $school->website);
        $this->assertSame('2 Main St', $school->mailingAddress->line1);
        $this->assertSame('Suite 5', $school->locationAddress->line2);
        $this->assertNull($school->locationAddress->zipCodeExtension);
        $this->assertNull($school->publicEmail);
        $this->assertSame(DataAvailability::NotReported, $school->availability('publicEmail'));
        $this->assertSame('Principal', $school->administrator->title);
        $this->assertNull($school->administrator->phone);
        $this->assertNull($query->schools('8888')->first());
        Http::assertSentCount(2);

        $this->expectException(DataSetNotFoundException::class);
        $query->schools()->sole();
    }

    public function test_intermediate_units_use_the_public_entities_form_and_chief_administrator(): void
    {
        $this->fakeDirectory();
        $unit = PDE::intermediateUnit('124000000')->contacts()->sole();
        $this->assertSame('02', $unit->institutionCategory);
        $this->assertSame('Example IU', $unit->institutionName);
        $this->assertSame('3 Main St', $unit->locationAddress->line1);
        $this->assertNull($unit->mailingAddress);
        $this->assertNull($unit->publicEmail);
        $this->assertSame('Executive Director', $unit->administrator->title);
        $this->assertSame('(610) 555-0111', $unit->administrator->phone);
        $this->assertSame('6', $unit->administrator->phoneExtension);
        $this->assertSame(self::ADMIN_URL, $unit->sourcesFor('administrator')[0]->url);
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            $fields = $request->data();

            return $request->method() === 'POST' && $request->url() === self::ADMIN_URL
                && $fields['ctl00$MainContent$chkPublicEntityCategoryList$2'] === '2'
                && $fields['ctl00$MainContent$chkPublicEntityCategoryList$3'] === '1'
                && $fields['ctl00$MainContent$rbAdminTypeList'] === '1'
                && ! isset($fields['ctl00$MainContent$chkAllCategories']);
        });
    }

    public function test_statewide_results_merge_offices_once_and_keep_organizations_without_schools(): void
    {
        $this->fakeDirectory();
        config(['pde-client.default_district' => null]);
        $offices = PDE::query()->contacts()->statewide()->get();
        $this->assertSame(['124157203', '124150002', '124000000', '123460504'], $offices->pluck('aun')->all());
        $this->assertSame('office@district.example', $offices->first()->publicEmail);
        $this->assertSame('04', PDE::charterSchool('124150002')->contacts()->sole()->institutionCategory);
        $this->assertCount(2, PDE::query()->contacts()->statewide(InstitutionCategory::SchoolDistrict)->get());
        $this->assertSame('Office Only SD', PDE::institution('123460504')->contacts()->sole()->institutionName);
        $this->assertNull(PDE::institution('123460504')->contacts()->schools()->first());
        $this->assertNull(PDE::institution('999999999')->contacts()->first());
        Http::assertSentCount(4);

        $this->expectException(DataSetNotFoundException::class);
        PDE::institution('999999999')->contacts()->sole();
    }

    public function test_category_mismatches_are_rejected(): void
    {
        $this->fakeDirectory();
        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('Unexpected institution category');
        PDE::charterSchool('124157203')->contacts()->get();
    }

    public function test_historical_years_are_rejected_before_downloading(): void
    {
        foreach ([PDE::query()->year(2024)->contacts(), PDE::query()->contacts()->allYears()] as $query) {
            try {
                $query->get();
                $this->fail('A historical query cannot return current contacts.');
            } catch (PDEClientException $exception) {
                $this->assertStringContainsString('current directory', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_a_failed_export_is_not_stored_as_a_workbook(): void
    {
        Http::fake([self::PUBLIC_URL => Http::sequence()->push($this->form())->push('<html>Try again</html>')]);
        try {
            PDE::district()->contacts()->first();
            $this->fail('Expected an invalid export to fail.');
        } catch (DownloadFailedException $exception) {
            $this->assertStringContainsString('XLSX', $exception->getMessage());
        }
        Storage::disk('local')->assertMissing('pde-client/edna/ExtractPublicSchools.xlsx');
    }

    public function test_missing_web_forms_state_does_not_become_an_empty_directory(): void
    {
        Http::fake([self::PUBLIC_URL => Http::response('<form></form>')]);
        $this->expectException(PageFetchException::class);
        PDE::district()->contacts()->first();
    }

    public function test_parser_rejects_conflicting_office_details_in_repeated_school_rows(): void
    {
        $path = $this->workbook(EdnaExtract::PublicSchools, [self::SCHOOL, ['LEAPhoneNumber' => 'different']]);
        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('Conflicting EdNA office contacts');
        app(EdnaParser::class)->parse($path, EdnaExtract::PublicSchools);
    }

    public function test_parser_rejects_unrecognized_workbook_columns(): void
    {
        $path = $this->xlsxFixture(['ExtractPublicSchools' => [['Name', 'City']]]);
        $this->expectException(PDEClientException::class);
        $this->expectExceptionMessage('missing columns');
        app(EdnaParser::class)->parse($path, EdnaExtract::PublicSchools);
    }

    private function fakeDirectory(): string
    {
        $public = file_get_contents($this->workbook(EdnaExtract::PublicSchools, [
            self::SCHOOL,
            ['CharterEffectiveDate' => '2025'],
            ['SchoolName' => 'Example HS', 'SchoolBranchNum' => '7090', 'SchoolAUNNum' => '126515001', 'SchoolPublicEmailAddress' => 'school@hs.example'],
            ['SchoolStatus' => 'Closed', 'SchoolBranchNum' => '8888'],
            ['LEAAUNumber' => '124150002', 'LEACategory' => 'Charter School  ', 'LEAInstName' => 'Example CS', 'SchoolAUNNum' => '124150002'],
        ]));
        $admin = file_get_contents($this->workbook(EdnaExtract::EntitiesAdmin, [
            self::ENTITY,
            ['AUNumber' => '124157203', 'InstName' => 'Example SD', 'Category' => 'School District'],
            ['AUNumber' => '123460504', 'InstName' => 'Office Only SD', 'Category' => 'School District'],
            ['AUNumber' => '999999999', 'StatusDescription' => 'Closed'],
        ]));
        Http::fake([
            self::PUBLIC_URL => Http::sequence()->push($this->form(), 200, ['Set-Cookie' => 'session=fixture; Path=/'])->push($public),
            self::ADMIN_URL => Http::sequence()->push($this->form(true))->push($admin),
        ]);

        return $public;
    }

    private function workbook(EdnaExtract $extract, array $rows): string
    {
        $base = $rows[0];
        $data = array_map(fn ($row) => array_values(array_replace($base, $row)), $rows);

        return $this->xlsxFixture([$extract->value => [array_keys($base), ...$data]]);
    }

    private function form(bool $admin = false): string
    {
        $controls = $admin ? <<<'HTML'
            <input type="checkbox" name="ctl00$MainContent$chkAllCategories" checked>
            <input type="checkbox" name="ctl00$MainContent$chkPublicEntityCategoryList$2" value="2">
            <input type="checkbox" name="ctl00$MainContent$chkPublicEntityCategoryList$3" value="1">
            <input type="radio" name="ctl00$MainContent$rbAdminTypeList" value="1">
            HTML : <<<'HTML'
            <input type="checkbox" name="ctl00$MainContent$chkAllPublicEntities">
            <input type="checkbox" name="ctl00$MainContent$chkAllPublicSchools">
            HTML;

        return '<form>'.$controls.<<<'HTML'
            <input type="hidden" name="__VIEWSTATE" value="one&amp;two">
            <input type="hidden" name="__EVENTVALIDATION" value="abc+123">
            <input type="checkbox" name="ctl00$MainContent$chkStatusList$0" value="1">
            <input type="checkbox" name="ctl00$MainContent$chkStatusList$1" value="2">
            <select name="ctl00$MainContent$ddlIU"></select>
            <select name="ctl00$MainContent$ddlCountyList"></select>
            <input type="submit" name="ctl00$MainContent$cmdExport" value="Export">
            </form>
            HTML;
    }
}
