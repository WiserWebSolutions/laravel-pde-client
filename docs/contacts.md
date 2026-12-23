# EdNA office and school contacts

[Documentation index](index.md)

Use `contacts()` for the current directory of open Pennsylvania public education agencies and schools. The default result is the office for a single administrative unit number (AUN). All existing institution selectors work, including `district()` and the configured default AUN.

```php
use WiserWebSolutions\PDEClient\Facades\PDE;

$office = PDE::schoolDistrict('124157203')->contacts()->sole();
$phone = $office->phone;
$extension = $office->phoneExtension;
$email = $office->publicEmail;
$city = $office->locationAddress?->city;
$name = $office->administrator?->fullName();
$directPhone = $office->administrator?->phone;
$source = $office->sourcesFor('phone')[0];

$schools = PDE::institution('124157203')->contacts()->schools()->get();
$unit = PDE::intermediateUnit('124000000')->contacts()->first();
```

`get()` returns a collection. `first()` returns `null` when no contact matches. `sole()` throws `DataSetNotFoundException` on zero or multiple matches. A conflicting institution category raises `PDEClientException`. EdNA provides a current snapshot, so explicit years and `allYears()` raise an error before any network request.

## School identifiers

`schools()` returns each open school under the selected agency. Pass a branch number as a string to select one. The following example uses a branch where EdNA reports a different school AUN.

```php
$school = PDE::institution('126514007')->contacts()->schools('7090')->sole();
$school->aun;                // '126514007' for Philadelphia AVTS
$school->schoolAun;          // '126515001'
$school->schoolBranchNumber; // '7090'
$school->schoolName;         // 'Sch for Exceptional Adult AVTS'
```

Use `aun`, `schoolAun`, and `schoolBranchNumber` together when importing branches. Keep these values as strings to preserve leading zeros. Multiple charter periods can repeat the same contact. Identical entries collapse to one record and conflicting entries in a workbook raise an error.

## Statewide imports

```php
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;

$districts = PDE::query()->contacts()->statewide(InstitutionCategory::SchoolDistrict)->get();
$offices = PDE::query()->contacts()->statewide()->records();
$schools = PDE::query()->contacts()->statewide()->schools()->records();
```

`statewide()` clears the AUN selection, including the configured default. Its optional category filters the parent agency. `records()` returns a lazy collection that builds contacts as you iterate. Each underlying workbook is parsed and cached as a statewide table.

## Contact fields

`Contacts\ContactRecord` uses camelCase properties and snake_case JSON. Blank text and empty address or administrator groups become `null`. Phone numbers, extensions, and ZIP codes retain EdNA's formatting.

| Properties | Meaning |
| --- | --- |
| `aun`, `institutionName`, `institutionType`, `institutionCategory` | Parent agency identifier, name, published type, and corresponding two-digit category when known |
| `intermediateUnitNumber`, `intermediateUnitName` | Intermediate unit identified for the agency |
| `schoolAun`, `schoolBranchNumber`, `schoolName`, `schoolType` | School identity, populated on branch contacts |
| `county`, `website`, `publicEmail`, `phone`, `phoneExtension` | Details for the selected office or school |
| `mailingAddress`, `locationAddress` | Each has `line1`, `line2`, `city`, `state`, `zipCode`, and `zipCodeExtension` |
| `administrator` | `title`, `salutation`, `firstName`, `middleInitial`, `lastName`, `suffix`, `phone`, and `phoneExtension`. `fullName()` joins the published name parts. |
| `provenance` | [Source references](sources.md), workbook fingerprint, and retrieval time |

## Source coverage

The [EdNA Public Schools extract](https://www.edna.pa.gov/Screens/Extracts/wfExtractPublicSchools.aspx) supplies office and school details in separate columns. Public email is often blank. It belongs to the office or school. EdNA does not provide an administrator email or a separate school administrator phone in this extract. Missing school fields stay blank even if the parent has a value.

For offices absent from that workbook, the client uses [Educational Entities and Administrators](https://www.edna.pa.gov/Screens/Extracts/wfExtractEntitiesAdmin.aspx) with open public agencies and chief administrators selected. This also covers districts without open school rows, intermediate units, and special program jointures. This export has no public email column. An explicit intermediate unit lookup goes directly to this source.

The public forms generate downloads on demand. Both `url` and `pageUrl` in each source reference point to the generating form. The [normal cache settings](configuration.md) control refreshes. A failed download or unexpected layout raises an error so callers can distinguish a source failure from a missing contact.
