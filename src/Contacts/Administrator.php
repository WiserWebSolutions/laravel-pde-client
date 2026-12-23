<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class Administrator extends Data
{
    public function __construct(
        public readonly ?string $title,
        public readonly ?string $salutation,
        public readonly ?string $firstName,
        public readonly ?string $middleInitial,
        public readonly ?string $lastName,
        public readonly ?string $suffix,
        public readonly ?string $phone,
        public readonly ?string $phoneExtension,
    ) {}

    public function fullName(): ?string
    {
        $parts = array_filter([$this->firstName, $this->middleInitial, $this->lastName, $this->suffix]);

        return $parts === [] ? null : implode(' ', $parts);
    }
}
