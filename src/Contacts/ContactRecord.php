<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use WiserWebSolutions\PDEClient\Concerns\HasDataAvailability;
use WiserWebSolutions\PDEClient\Support\DataProvenance;

/** The AUN and institution fields always identify the LEA, including on school rows. */
#[MapName(SnakeCaseMapper::class)]
final class ContactRecord extends Data
{
    use HasDataAvailability;

    public function __construct(
        public readonly string $aun,
        public readonly string $institutionName,
        public readonly string $institutionType,
        public readonly ?string $institutionCategory,
        public readonly ?string $intermediateUnitNumber,
        public readonly ?string $intermediateUnitName,
        public readonly ?string $county,
        public readonly ?string $phone,
        public readonly ?string $phoneExtension,
        public readonly ?string $website,
        public readonly ?string $publicEmail,
        public readonly ?ContactAddress $mailingAddress,
        public readonly ?ContactAddress $locationAddress,
        public readonly ?Administrator $administrator,
        public readonly ?string $schoolAun = null,
        public readonly ?string $schoolBranchNumber = null,
        public readonly ?string $schoolName = null,
        public readonly ?string $schoolType = null,
        ?DataProvenance $provenance = null,
    ) {
        $values = compact(
            'aun', 'institutionName', 'institutionType', 'institutionCategory',
            'intermediateUnitNumber', 'intermediateUnitName', 'county', 'phone',
            'phoneExtension', 'website', 'publicEmail', 'mailingAddress', 'locationAddress',
            'administrator', 'schoolAun', 'schoolBranchNumber', 'schoolName', 'schoolType',
        );
        $this->initializeData($values);
        $this->provenance = DataProvenance::forValues($values, $provenance);
    }
}
