# wiserwebsolutions/laravel-pde-client

A Laravel client for discovering, downloading, and querying Pennsylvania Department of Education data. Look up current public institution contacts or query financials, enrollment, assessments, graduation, and professional personnel.

## Installation

```sh
composer require wiserwebsolutions/laravel-pde-client
php artisan vendor:publish --tag=pde-client-config
```

Laravel discovers the provider and PDE facade. PHP 8.2+ and Laravel 10–13 APIs are supported; resolve dependencies for the target PHP/Laravel version.

## Request identification

PDE requests, including both steps of EdNA exports, send a `User-Agent` such as
`Laravel-PDE-Client/5.6.0 (+https://github.com/WiserWebSolutions/laravel-pde-client)`.
The version comes from Composer and falls back to `dev` for untagged builds.
To identify your application, set either or both optional values in `.env`.

```dotenv
PDE_CLIENT_USER_AGENT="MyApp/1.0 (+https://example.com)"
PDE_CLIENT_CONTACT_EMAIL=data@example.com
```

The user agent replaces the default. Only a valid, explicitly configured email is sent
as `From`. Use a public contact address suitable for the receiving sites and their logs.
If you published the configuration, merge the new `user_agent` and `contact_email` entries under `pde-client.http`.

## Query data

```php
use WiserWebSolutions\PDEClient\Facades\PDE;

$summaries = PDE::institution('124157203')->year('2024-2025')
    ->financials()->budget()->revenues()->get();

$enrollment = PDE::institution('124157203')->year('2024-2025')
    ->enrollments()->sole();

$results = PDE::institution('124157203')->year('2024-2025')
    ->assessments()->pssa()->allStudents()->get();
```

get() always returns a collection. first()/sole() select one DTO; financial and enrollment DTOs are year summaries. records() streams flat account/grade records for imports. Omitting a year selects the most recent available year; allYears() opts into history. Select/configure a nine-digit AUN.

Historical fields known to be omitted from a report throw on access by default. Set PDE_CLIENT_MISSING_DATA=return_null to opt into nulls. Suppressed, blank, and unrequested values remain nullable. Availability helpers explain the reason; serialization follows the same policy.

Every record and year summary includes public PDE source citations in `provenance`. Use `$record->sourcesFor('budget')`, for example, to find the listing page and exact workbook supporting that field. Combined results distinguish their input datasets. Numeric methods also have sourced variants such as `totalWithSources()` and `varianceWithSources()`. See [public source citations](docs/sources.md).

## Institutions

Use `PDE::institution($aun)` with a nine-digit administrative unit number. The financial records and year summary expose `institutionName` and the two-digit `institutionCategory` from the report. The legacy `district()` selector and `district_name` serialization remain supported.

| InstCat | Selector |
| --- | --- |
| 01 | `PDE::schoolDistrict($aun)` |
| 02 | `PDE::intermediateUnit($aun)` |
| 03 | `PDE::careerAndTechnicalCenter($aun)` |
| 04 | `PDE::charterSchool($aun)`, including cyber charters |
| 06 | `PDE::specialProgramJointure($aun)` |

Financial queries reject conflicting published categories. Unrecognized two-digit codes remain available through `institution()`. For statewide imports, `FinancialWorkbook::institutions()` streams each raw budget sheet by AUN and `YearTable::institutions($category)` filters parsed accounts by institution type.

Use `PDE::intermediateUnit('124000000')->year(2024)->financials()->actual()->get()` for IU general fund actuals. The full annual files on [PDE’s AFR page](https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/afr-data-detailed) cover fewer years than the multi-year reports. IU budget revenue comes from the program worksheet when available. IU actuals include Fund 10 only and exclude special revenue and other funds.

## Current contacts

```php
use WiserWebSolutions\PDEClient\Facades\PDE;

$office = PDE::schoolDistrict('124157203')->contacts()->sole();
$phone = $office->phone;
$email = $office->publicEmail;
$superintendent = $office->administrator?->fullName();

$schools = PDE::institution('124157203')->contacts()->schools()->get();
$iu = PDE::intermediateUnit('124000000')->contacts()->sole();
```

EdNA provides office and school phones, websites, public emails when listed, mailing and physical addresses, and administrator details. Use `contacts()` without a year for open public entities. See [EdNA contacts](docs/contacts.md) for school identifiers, statewide imports, and source coverage.

## District spending per student

```php
$costs = PDE::schoolDistrict('124157203')->year('2023-24')->financials()->perStudent()->sole();

$current = $costs->currentExpenditurePerAdm;
$total = $costs->totalExpenditurePerAdm;
$districtAie = $costs->actualInstructionExpense;
$aiePerWadm = $costs->hasData('instructionExpensePerWadm') ? $costs->instructionExpensePerWadm : null;
```

PDE publishes these amounts in the [annual expenditure workbooks](https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/afr-data-summary-level). Current and total spending use average daily membership (ADM). Actual Instruction Expense (AIE) is a district total with a separate rate per weighted ADM. The 2024–25 report omits the weighted rate and leaves AIE blank. See [district spending per student](docs/datasets/per-student.md) for availability checks, source links and display examples.

## Compare budgets and actuals

```php
$financials = PDE::institution('124157203')->year('2019-2020')->financials()
    ->budgetAndActual()->revenues()->account('6111')->sole();

$account = $financials->accounts->sole();
$budget = $account->budget;
$actual = $account->actual;
$variance = $account->variance(); // actual minus budget, or null if either is missing
```

Both amounts share one account object when published for that district and fiscal year. This is also the default without budget()/actual(). See [combined financial data](docs/financial-comparisons.md) for serialized examples, year selection, and availability checks.

## Optional AI integrations

Expose the 18 annual datasets through Laravel AI tools, a reference PDE analyst, or a local MCP server. Integrations are installed independently and share source-backed discovery, safe availability results, and deterministic analysis. See [AI and MCP setup](docs/ai.md).

## Documentation

The [documentation index](docs/index.md) covers the contact directory and 18 annual datasets, including access chains, field definitions, synthetic examples, and historical limitations.

- [Configuration](docs/configuration.md)
- [Queries and explicit totals](docs/queries.md)
- [Combined budgets and actuals](docs/financial-comparisons.md)
- [Historical and missing data](docs/missing-data.md)
- [Public PDE source citations](docs/sources.md)
- [Raw file accessors](docs/files.md)
- [Next-major upgrade guide](docs/upgrade.md)
- [Release checks](docs/release.md)
- [Feature roadmap](docs/roadmap.md)

community() is an unsupported placeholder and throws when queried.

## Development

```sh
composer test
composer format:check
composer analyse
composer audit
```

The test suite uses synthetic fixture workbooks and validates every documented endpoint example. The compatibility workflow covers supported PHP/Laravel combinations and minimum dependencies. [Migration templates](migrations/README.md) and [storage guidance](STORING_PDE_DATA.md) are optional consumer references; no consumer database is migrated automatically.

MIT licensed.
