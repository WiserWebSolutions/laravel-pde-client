<?php

namespace WiserWebSolutions\PDEClient\Enums;

/** PDE InstCat codes, also published as numbers in the AFR detail workbooks. */
enum InstitutionCategory: string
{
    case SchoolDistrict = '01';
    case IntermediateUnit = '02';
    case CareerAndTechnicalCenter = '03';
    case CharterSchool = '04';
    case SpecialProgramJointure = '06';

    public function label(): string
    {
        return match ($this) {
            self::SchoolDistrict => 'School district',
            self::IntermediateUnit => 'Intermediate unit',
            self::CareerAndTechnicalCenter => 'Career and technical center',
            self::CharterSchool => 'Charter school',
            self::SpecialProgramJointure => 'Special program jointure',
        };
    }

    /** Keep newly published codes distinct even before a named helper exists. */
    public static function code(mixed $value): ?string
    {
        $code = trim((string) $value);

        return preg_match('/^\d{1,2}$/D', $code) ? str_pad($code, 2, '0', STR_PAD_LEFT) : null;
    }
}
