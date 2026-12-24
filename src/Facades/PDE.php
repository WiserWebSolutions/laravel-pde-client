<?php

namespace WiserWebSolutions\PDEClient\Facades;

use Illuminate\Support\Facades\Facade;
use WiserWebSolutions\PDEClient\PDEClientManager;

/**
 * @method static \WiserWebSolutions\PDEClient\FinancialData\GfbFinancialData gfb()
 * @method static \WiserWebSolutions\PDEClient\FinancialData\AfrFinancialData afr()
 * @method static \WiserWebSolutions\PDEClient\FinancialData\AfrSummaryFiles afrSummaryFiles()
 * @method static \WiserWebSolutions\PDEClient\Enrollment\EnrollmentFiles enrollmentFiles()
 * @method static \WiserWebSolutions\PDEClient\Assessment\AssessmentFiles assessmentFiles()
 * @method static \WiserWebSolutions\PDEClient\Graduation\GraduationFiles graduationFiles()
 * @method static \WiserWebSolutions\PDEClient\Personnel\PersonnelFiles personnelFiles()
 * @method static \WiserWebSolutions\PDEClient\AgentData\DatasetCatalog catalog()
 * @method static \WiserWebSolutions\PDEClient\PendingQuery query()
 * @method static \WiserWebSolutions\PDEClient\PendingQuery institution(?string $aun = null, ?\WiserWebSolutions\PDEClient\Enums\InstitutionCategory $category = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery schoolDistrict(?string $aun = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery intermediateUnit(?string $aun = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery careerAndTechnicalCenter(?string $aun = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery charterSchool(?string $aun = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery specialProgramJointure(?string $aun = null)
 * @method static \WiserWebSolutions\PDEClient\PendingQuery district(?string $aun = null)
 *
 * @see PDEClientManager
 */
class PDE extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'pde-client';
    }
}
