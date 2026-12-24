# Releasing package versions

Choose a semantic version for the changes being released: additive compatible features use a minor version, fixes use a patch version, and breaking changes use a major version. The collection, aggregation, metric-map, and strict historical-data changes shipped in v5.0.0; see [the upgrade guide](upgrade.md).

1. Run `composer validate --strict`, `composer format:check`, `composer analyse`, `composer test`, and `composer audit`.
2. Require the PHP 8.2–8.5 / Laravel 10–13 workflow, including the lowest-dependency job, to pass. Resolve dependencies separately for each framework; a PHP 8.5 development lockfile does not establish PHP 8.2 compatibility.
3. Verify all documented dataset examples. Announce historical schema support only when backed by report fixtures or source evidence. Retain synthetic labels on sample values.
   Verify their field-level source citations through the integration suite, and recheck chart resource checksums against the cited accounting manual if those resources change.
4. Update CHANGELOG.md with the version and release date, commit and push the changes, then publish an annotated version tag after the required CI jobs pass.
5. Refresh consumers’ published configuration and follow the upgrade guide. Migration templates remain optional and require review in the consumer application.

No release is published and no consumer database is migrated automatically.

Upstream references: [Laravel Pint](https://laravel.com/docs/13.x/pint), [checkout](https://github.com/actions/checkout), [PHP setup](https://github.com/shivammathur/setup-php), and [PHPStan property extensions](https://phpstan.org/developing-extensions/always-read-written-properties).

Legacy framework compatibility jobs permit upstream advisory versions only in the isolated test environment, so minimum dependencies can be tested. The latest-dependency job keeps Composer blocking enabled and runs composer audit. This is not a recommendation to deploy old dependency sets. [Composer command policy](https://getcomposer.org/doc/03-cli.md#composer-no-security-blocking).

Formatting scripts use a single Pint process for consistent writes on Windows. Pint 1.30.4 is the minimum development tool version and supports PHP 8.2.
