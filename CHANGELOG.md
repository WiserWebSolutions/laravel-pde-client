# Changelog

## v5.6.0 — 2026-12-23

- Added `financials()->perStudent()` for district spending per ADM, Actual Instruction Expense and AIE per weighted ADM from PDE's summary-level AFR workbooks. Use `withPerStudent()` to include the record in financial summaries. The new `per_student` key defaults to null and `withAllDatasets()` includes it.

## v5.5.0 — 2026-12-23

- Identify PDE and EdNA requests with the package version and repository. Support a custom user agent and an optional public contact email.

## v5.4.0 — 2026-12-23

- Add `contacts()` for current EdNA public offices and school branches, including phones, public email, websites, addresses, and administrators.
- Support statewide imports and institution category filters. Keep each school's own AUN and branch number alongside the parent AUN.
- Use the public entities export for offices absent from the public schools file, including intermediate units. Cache both generated workbooks with field-level source references.
- Switch XLSX streaming to FastExcelReader after [OpenSpout's security advisory](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg). Keep PHP 8.2 support and refresh parsed caches.

## v5.3.0 — 2026-12-22

- Select institutions by AUN or named InstCat helper and retain compatibility with district queries. Financial records now include institution category, name access and provenance.
- Read statewide account detail, IU program budgets and full annual reports for intermediate unit general fund actuals. Refresh cached data to include categories.

## v5.2.0 — 2026-10-15

- Include public PDE listing and file citations on every parsed record and year summary, with per-field references through combined datasets, derived values, cache round trips, and JSON hydration.
- Add safe sourcesFor() inspection, sourced totals/amounts/variance, and discovery page URLs on RemoteFile.
- Preserve verified source manifests for raw downloads and parsed queries; refresh unverified cached files and version parsed caches.
- Cite the verified PDE accounting manual for bundled chart definitions; extend all 17 dataset examples and 13 optional migration templates with provenance.

## v5.1.0 — 2026-10-14

- Add the dataset catalog, district search, 17 dataset tools, and deterministic analysis tools.
- Add independently optional Laravel AI and local MCP adapters and a reference analyst.
- Preserve availability reasons, published units, and workbook provenance in agent results; version parsed caches.
- Add bounded pagination, source revision checks, adapter parity tests, and independent integration CI jobs.

- Add an explicit budgetAndActual() financial selector and tested documentation for comparing both measures in the same account object.

## v5.0.0 — 2026-10-14

- Throw DataNotCollectedException when recognized reports omit requested fields or demographics; allow return_null through published configuration.
- Preserve typed readonly property access and availability reasons through parsing, caches, DTO hydration, and Spatie exports.
- Add immutable MetricMap values, safe availability()/hasData() inspection, and complete-input derived totals.
- Return collections consistently from get(); provide flat records() imports and explicit financial/enrollment aggregation.
- Validate AUNs and fiscal years, scope workbook loading, avoid repeated account rollups, and index account relationships.
- Keep HTTP, parsing, and filesystem failures visible; add transient retries, checked streams, source-aware refreshes, and versioned caches.
- Document all 17 supported datasets with executable synthetic examples, plus configuration, year selection, and eight raw file accessors.
- Repair optional persistence templates and add Pint, PHPStan, and PHP/Laravel compatibility CI.

See [the upgrade guide](docs/upgrade.md) for breaking API changes and [the roadmap](docs/roadmap.md) for future package ideas.
