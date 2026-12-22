# Changelog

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
