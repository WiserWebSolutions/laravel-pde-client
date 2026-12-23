<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class ContactAddress extends Data
{
    public function __construct(
        public readonly ?string $line1,
        public readonly ?string $line2,
        public readonly ?string $city,
        public readonly ?string $state,
        public readonly ?string $zipCode,
        public readonly ?string $zipCodeExtension,
    ) {}
}
