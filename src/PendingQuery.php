<?php

namespace WiserWebSolutions\PDEClient;

use Illuminate\Contracts\Container\Container;
use WiserWebSolutions\PDEClient\Assessment\AssessmentQuery;
use WiserWebSolutions\PDEClient\Community\CommunityQuery;
use WiserWebSolutions\PDEClient\Concerns\HasQueryContext;
use WiserWebSolutions\PDEClient\Contacts\ContactQuery;
use WiserWebSolutions\PDEClient\Contracts\AcceptsQueryContext;
use WiserWebSolutions\PDEClient\Enrollment\EnrollmentQuery;
use WiserWebSolutions\PDEClient\FinancialData\FinancialQuery;
use WiserWebSolutions\PDEClient\Personnel\PersonnelQuery;

/**
 * Shared institution/year context ahead of picking a category - PDE::institution()
 * and PDE::query() both start here. ->financials(), ->enrollments(),
 * ->assessments(), ->personnel(), ->contacts(), and ->community() branch into the
 * dataset categories, each seeded with whatever institution/year was already
 * set. Every category beyond its primary dataset is reached through a
 * sub-method on that category's query (e.g. financials()->fundBalance()) -
 * see each category's own docblock for its full list.
 *
 *     PDE::institution('101260303')->year('2024-2025')->financials()->budget()->revenues();
 *     PDE::institution('101260303')->enrollments()->withProjections();
 *     PDE::institution('101260303')->assessments()->pssa()->allStudents();
 *     PDE::institution('101260303')->enrollments()->averageDailyMembership()->sole();
 *     PDE::institution('101260303')->financials()->fundBalance()->get();
 *     PDE::institution('101260303')->assessments()->graduation()->get();
 *     PDE::schoolDistrict('101260303')->contacts()->sole();
 *
 * institution()/year() also exist directly on every dataset query (they all
 * implement AcceptsQueryContext), so picking the category first works too:
 * PDE::query()->financials()->institution('101260303')->year('2024-25').
 */
class PendingQuery
{
    use HasQueryContext;

    public function __construct(private readonly Container $container) {}

    public function financials(): FinancialQuery
    {
        return $this->makeSibling($this->container, FinancialQuery::class);
    }

    public function enrollments(): EnrollmentQuery
    {
        return $this->makeSibling($this->container, EnrollmentQuery::class);
    }

    public function assessments(): AssessmentQuery
    {
        return $this->makeSibling($this->container, AssessmentQuery::class);
    }

    public function personnel(): PersonnelQuery
    {
        return $this->makeSibling($this->container, PersonnelQuery::class);
    }

    /** Current EdNA public office or school contacts. */
    public function contacts(): ContactQuery
    {
        return $this->makeSibling($this->container, ContactQuery::class);
    }

    /** Placeholder category - no dataset wired up yet, see CommunityQuery. */
    public function community(): CommunityQuery
    {
        return $this->makeSibling($this->container, CommunityQuery::class);
    }
}
