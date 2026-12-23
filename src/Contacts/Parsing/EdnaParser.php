<?php

namespace WiserWebSolutions\PDEClient\Contacts\Parsing;

use Generator;
use WiserWebSolutions\PDEClient\Contacts\EdnaExtract;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\Support\ReportAvailability;
use WiserWebSolutions\PDEClient\Support\RowTable;
use WiserWebSolutions\PDEClient\Support\SpreadsheetReader;

final class EdnaParser
{
    public function __construct(private readonly SpreadsheetReader $reader) {}

    /** Offices are keyed by LEA AUN. School branches have their own contact columns. */
    public function parse(string $path, EdnaExtract $extract): RowTable
    {
        $public = $extract === EdnaExtract::PublicSchools;
        $prefix = $public ? 'LEA' : '';
        $offices = $schools = [];
        foreach ($this->rows($path, $extract) as $index => $row) {
            if (($row[$public ? 'LEAStatus' : 'StatusDescription'] ?? null) !== 'Open') {
                continue;
            }

            $aun = $row[$prefix.'AUNumber'] ?? '';
            $name = $row[$prefix.'InstName'] ?? null;
            $type = $row[$prefix.'Category'] ?? null;
            if (! preg_match('/^\d{9}$/D', $aun) || $name === null || $type === null) {
                throw new PDEClientException('Invalid EdNA institution on row '.($index + 1).'.');
            }
            $identity = [
                'aun' => $aun,
                'institutionName' => $name,
                'institutionType' => $type,
                'institutionCategory' => $this->category($type),
                'intermediateUnitNumber' => $row[$prefix.'IUNumber'] ?? null,
                'intermediateUnitName' => $row[$prefix.'IU'] ?? null,
            ];
            $office = $identity + $this->contact($row, $prefix);
            if (isset($offices[$aun]) && $offices[$aun] !== $office) {
                throw new PDEClientException("Conflicting EdNA office contacts for AUN [{$aun}].");
            }
            $offices[$aun] = $office;

            if (! $public || ($row['SchoolStatus'] ?? null) !== 'Open') {
                continue;
            }
            $schoolAun = $row['SchoolAUNNum'] ?? '';
            $branch = $row['SchoolBranchNum'] ?? '';
            if (! preg_match('/^\d{9}$/D', $schoolAun) || $branch === '' || ! isset($row['SchoolName'])) {
                throw new PDEClientException('Invalid EdNA school on row '.($index + 1).'.');
            }

            // Charter periods can repeat the same branch. The school's AUN can differ from the LEA's.
            $key = $schoolAun.'-'.$branch;
            $school = $identity + [
                'schoolAun' => $schoolAun,
                'schoolBranchNumber' => $branch,
                'schoolName' => $row['SchoolName'],
                'schoolType' => $row['SchoolInstCtgyDesc'] ?? null,
            ] + $this->contact($row, 'School');
            if (isset($schools[$aun][$key]) && $schools[$aun][$key] !== $school) {
                throw new PDEClientException("Conflicting EdNA school contacts for [{$key}].");
            }
            $schools[$aun][$key] = $school;
        }

        if ($offices === []) {
            throw new PDEClientException("EdNA {$extract->value} contained no open public entities.");
        }

        return (new ReportAvailability($path))->table($offices, array_map('array_values', $schools));
    }

    /** @return Generator<int, array<string, string>> */
    private function rows(string $path, EdnaExtract $extract): Generator
    {
        $required = $extract === EdnaExtract::PublicSchools
            ? ['LEAAUNumber', 'LEAInstName', 'LEACategory', 'LEAStatus', 'LEAPhoneNumber',
                'SchoolAUNNum', 'SchoolBranchNum', 'SchoolName', 'SchoolStatus', 'SchoolPhone']
            : ['AUNumber', 'InstName', 'Category', 'StatusDescription', 'PhoneNumber'];
        $headers = null;
        foreach ($this->reader->rows($path, $extract->value) as $index => $cells) {
            if ($headers === null) {
                $headers = array_map(static fn ($cell) => trim((string) $cell), $cells);
                if ($missing = array_diff($required, $headers)) {
                    throw new PDEClientException("EdNA {$extract->value} is missing columns [".implode(', ', $missing).'].');
                }

                continue;
            }

            $row = [];
            foreach ($headers as $position => $name) {
                $cell = $cells[$position] ?? null;
                $value = is_scalar($cell) ? trim((string) $cell) : '';
                if ($name !== '' && $value !== '') {
                    $row[$name] = $value;
                }
            }
            yield $index => $row;
        }
    }

    private function category(string $type): ?string
    {
        return match (strtolower($type)) {
            'school district' => InstitutionCategory::SchoolDistrict->value,
            'intermediate unit' => InstitutionCategory::IntermediateUnit->value,
            'career and technical center' => InstitutionCategory::CareerAndTechnicalCenter->value,
            'charter school' => InstitutionCategory::CharterSchool->value,
            'special program jointure' => InstitutionCategory::SpecialProgramJointure->value,
            'state juvenile correctional inst' => '07',
            default => InstitutionCategory::code($type),
        };
    }

    private function contact(array $row, string $prefix): array
    {
        $phone = $prefix === 'School' ? 'SchoolPhone' : $prefix.'PhoneNumber';
        $admin = $prefix === '' ? '' : $prefix.'Admin';
        $adminPhone = $prefix === '' ? 'AdminPhoneNumber' : $admin.'Phone';

        return [
            'county' => $row[$prefix.'CountyName'] ?? null,
            'phone' => $row[$phone] ?? null,
            'phoneExtension' => $row[$phone.'Extn'] ?? null,
            'website' => $row[$prefix.'WebAddress'] ?? null,
            'publicEmail' => $row[$prefix.'PublicEmailAddress'] ?? null,
            'mailingAddress' => $this->address($row, $prefix.'Mailing'),
            'locationAddress' => $this->address($row, $prefix.'Location'),
            'administrator' => $this->optional([
                'title' => $row[$admin.'Title'] ?? null,
                'salutation' => $row[$admin.'Salutation'] ?? null,
                'firstName' => $row[$admin.'FirstName'] ?? null,
                'middleInitial' => $row[$admin.'MiddleInitial'] ?? null,
                'lastName' => $row[$admin.'LastName'] ?? null,
                'suffix' => $row[$admin.'Suffix'] ?? null,
                'phone' => $row[$adminPhone] ?? null,
                'phoneExtension' => $row[$adminPhone.'Extn'] ?? null,
            ]),
        ];
    }

    private function address(array $row, string $prefix): ?array
    {
        return $this->optional([
            'line1' => $row[$prefix.'AddressLine1'] ?? null,
            'line2' => $row[$prefix.'AddressLine2'] ?? null,
            'city' => $row[$prefix.'City'] ?? null,
            'state' => $row[$prefix.'State'] ?? null,
            'zipCode' => $row[$prefix.'ZipCode'] ?? null,
            'zipCodeExtension' => $row[$prefix.'ZipCodeExtn'] ?? null,
        ]);
    }

    private function optional(array $details): ?array
    {
        return array_filter($details, static fn ($value) => $value !== null) === [] ? null : $details;
    }
}
