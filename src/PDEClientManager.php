<?php

namespace WiserWebSolutions\PDEClient;

use Illuminate\Contracts\Container\Container;
use WiserWebSolutions\PDEClient\AgentData\DatasetCatalog;
use WiserWebSolutions\PDEClient\Assessment\AssessmentFiles;
use WiserWebSolutions\PDEClient\Enrollment\EnrollmentFiles;
use WiserWebSolutions\PDEClient\Enums\InstitutionCategory;
use WiserWebSolutions\PDEClient\FinancialData\AfrFinancialData;
use WiserWebSolutions\PDEClient\FinancialData\AfrSummaryFiles;
use WiserWebSolutions\PDEClient\FinancialData\GfbFinancialData;
use WiserWebSolutions\PDEClient\FinancialDataElements\ActOneIndexFiles;
use WiserWebSolutions\PDEClient\FinancialDataElements\FinancialDataElementsFiles;
use WiserWebSolutions\PDEClient\Graduation\GraduationFiles;
use WiserWebSolutions\PDEClient\Personnel\PersonnelFiles;

/**
 * Backs the PDE facade. Each call resolves a fresh source/query instance
 * from the container (like Model::query() returning a fresh builder) since
 * filter state accumulates per chain and must not leak between unrelated
 * calls.
 *
 * The *Files() accessors are raw file discovery+download, one per PDE
 * listing page, independent of any dataset. query()/institution() start a
 * PendingQuery, which branches into a parsed dataset query via
 * ->financials(), ->enrollments(), ->assessments(), ->personnel(), ->contacts(), or
 * ->community().
 */
class PDEClientManager
{
    public function __construct(private readonly Container $container) {}

    /** File discovery/downloads for GFB budget workbooks. */
    public function gfb(): GfbFinancialData
    {
        return $this->container->make(GfbFinancialData::class);
    }

    /** File discovery/downloads for AFR actuals workbooks. */
    public function afr(): AfrFinancialData
    {
        return $this->container->make(AfrFinancialData::class);
    }

    public function afrSummaryFiles(): AfrSummaryFiles
    {
        return $this->container->make(AfrSummaryFiles::class);
    }

    /** File discovery/downloads for public enrollment, projections, and English learner workbooks. */
    public function enrollmentFiles(): EnrollmentFiles
    {
        return $this->container->make(EnrollmentFiles::class);
    }

    /** File discovery/downloads for PSSA and Keystone results workbooks. */
    public function assessmentFiles(): AssessmentFiles
    {
        return $this->container->make(AssessmentFiles::class);
    }

    /** File discovery/downloads for cohort graduation rate and dropout workbooks. */
    public function graduationFiles(): GraduationFiles
    {
        return $this->container->make(GraduationFiles::class);
    }

    /** File discovery/downloads for staff summary, individual staff, and vacancy workbooks. */
    public function personnelFiles(): PersonnelFiles
    {
        return $this->container->make(PersonnelFiles::class);
    }

    /** File discovery/downloads for ADM, real estate tax rate, aid ratio, personal income, and selected data workbooks. */
    public function financialDataElementsFiles(): FinancialDataElementsFiles
    {
        return $this->container->make(FinancialDataElementsFiles::class);
    }

    /** File discovery/downloads for the Act 1 adjusted index history workbook. */
    public function actOneIndexFiles(): ActOneIndexFiles
    {
        return $this->container->make(ActOneIndexFiles::class);
    }

    public function catalog(): DatasetCatalog
    {
        return $this->container->make(DatasetCatalog::class);
    }

    /** A fresh institution/year context with no dataset chosen yet. */
    public function query(): PendingQuery
    {
        return $this->container->make(PendingQuery::class);
    }

    public function institution(?string $aun = null, ?InstitutionCategory $category = null): PendingQuery
    {
        return $this->query()->institution($aun, $category);
    }

    public function schoolDistrict(?string $aun = null): PendingQuery
    {
        return $this->query()->schoolDistrict($aun);
    }

    public function intermediateUnit(?string $aun = null): PendingQuery
    {
        return $this->query()->intermediateUnit($aun);
    }

    public function careerAndTechnicalCenter(?string $aun = null): PendingQuery
    {
        return $this->query()->careerAndTechnicalCenter($aun);
    }

    public function charterSchool(?string $aun = null): PendingQuery
    {
        return $this->query()->charterSchool($aun);
    }

    public function specialProgramJointure(?string $aun = null): PendingQuery
    {
        return $this->query()->specialProgramJointure($aun);
    }

    /** Backwards-compatible alias for institution(). */
    public function district(?string $aun = null): PendingQuery
    {
        return $this->query()->district($aun);
    }
}
