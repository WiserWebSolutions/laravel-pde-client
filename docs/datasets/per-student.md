# District spending per student

[Documentation index](../index.md) · [PDE annual expenditure workbooks](https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/afr-data-summary-level) · [PDE expenditure glossary](https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/glossary-of-expenditures)

## Access

```php
use WiserWebSolutions\PDEClient\Facades\PDE;

$query = PDE::schoolDistrict('124157203')->year('2024-2025')->financials()->perStudent();
$result = $query->sole();
$workbook = $result->sourcesFor('currentExpenditurePerAdm')[0]->url;
```

Use the nine-digit district AUN. Omitting `year()` selects the newest annual expenditure workbook, even if some fields are missing. Use `allYears()->get()` for chronological history or `records()` to stream it. Each record covers one district and fiscal year. To include the same record alongside a year's accounts, call `financials()->withPerStudent()->sole()->perStudent`. The summary uses the account year, which may be newer than the latest AFR.

## Display the amounts

PDE uses average daily membership (ADM) for current and total spending. For Actual Instruction Expense (AIE), PDE publishes district dollars and a separate rate per **weighted** average daily membership (WADM). WADM gives different weights to grade levels. All four amounts come directly from the same workbook.

```php
$money = static fn (string $field) => $result->hasData($field)
    ? '$'.number_format($result->{$field}, 2)
    : 'Unavailable';

$perStudent = [
    'Current expenditures per ADM' => $money('currentExpenditurePerAdm'),
    'Total expenditures per ADM' => $money('totalExpenditurePerAdm'),
    'AIE per weighted ADM' => $result->hasData('actualInstructionExpense')
        ? $money('instructionExpensePerWadm')
        : 'Unavailable',
];

$districtAie = $money('actualInstructionExpense');
```

In PDE's 2024–25 workbook, the AIE column is blank and the AIE per WADM column is absent. In 2023–24, a few districts have a zero rate with a blank AIE total. The example above hides that rate when the total is missing. The record preserves any reported zero. Use `availability()` to inspect the reason and `hasData()` before reading a field. A blank cell returns `null`. An absent column throws by default on access or full serialization. See [missing data](../missing-data.md) for projections and nullable exports.

## Fields

| PHP property | JSON key | Meaning |
| --- | --- | --- |
| `aun` | `aun` | Nine-digit district identifier |
| `districtName` | `district_name` | School district name |
| `county` | `county` | County reported by PDE |
| `fiscalYear` | `fiscal_year` | Fiscal year in YYYY-YYYY format |
| `adm` | `adm` | Average daily membership |
| `wadm` | `wadm` | Weighted average daily membership |
| `currentExpenditurePerAdm` | `current_expenditure_per_adm` | Operating spending per ADM, excluding facilities construction and debt service |
| `totalExpenditurePerAdm` | `total_expenditure_per_adm` | Total spending per ADM, including facilities and financing costs such as debt service |
| `actualInstructionExpense` | `actual_instruction_expense` | District-wide AIE in dollars after PDE's statutory deductions, including exclusions for transportation, health services, debt service and capital outlay |
| `instructionExpensePerWadm` | `instruction_expense_per_wadm` | Published AIE in dollars per weighted ADM |

The per-ADM sheet determines which districts appear. The parser matches district AIE on the expenditures sheet by AUN. The separate “Instruction per ADM” column describes a different measure. The package never substitutes it for AIE or calculates a missing rate. [Selected data](selected-data.md) provides rankings for years covered by that separate report.

## Example data

The following values are synthetic fixtures for testing the API. They do not describe the named district or the coverage of the actual 2024–25 workbook.

```json
{
    "aun": "124157203",
    "district_name": "Fixture District",
    "county": "Fixture County",
    "fiscal_year": "2024-2025",
    "adm": 100,
    "wadm": 105,
    "current_expenditure_per_adm": 11000,
    "total_expenditure_per_adm": 12000,
    "actual_instruction_expense": 945000,
    "instruction_expense_per_wadm": 9000,
    "provenance": {
        "sources": [
            {
                "id": "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584",
                "label": "Synthetic per-student workbook",
                "url": "https://fixtures.example/per-student.xlsx",
                "page_url": "https://fixtures.example/reports/per-student",
                "period": "2024-2025",
                "sha256": null,
                "downloaded_at": null
            }
        ],
        "field_sources": {
            "aun": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "district_name": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "county": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "fiscal_year": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "adm": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "wadm": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "current_expenditure_per_adm": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "total_expenditure_per_adm": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "actual_instruction_expense": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ],
            "instruction_expense_per_wadm": [
                "a992bdc27171e048be70c6bab02f782ba2351f5e246f435b02e7ce3b5bbba584"
            ]
        }
    }
}
```
