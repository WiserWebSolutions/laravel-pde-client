<?php

return [

    'agent' => [
        'max_districts' => 5,
        'max_years' => 10,
        'page_size' => 100,
    ],

    'missing_data' => env('PDE_CLIENT_MISSING_DATA', 'throw'),
    'http' => [
        'user_agent' => env('PDE_CLIENT_USER_AGENT'),
        'contact_email' => env('PDE_CLIENT_CONTACT_EMAIL'),
        'timeout' => 60,
        'connect_timeout' => 10,
        'attempts' => 3,
        'retry_delay' => 200,
    ],
    'download_cache_ttl' => env('PDE_CLIENT_DOWNLOAD_CACHE_TTL', 604800),

    // EdNA generates these current directories in response to form submissions.
    'contacts' => [
        'public_schools_url' => env('PDE_EDNA_PUBLIC_SCHOOLS_URL', 'https://www.edna.pa.gov/Screens/Extracts/wfExtractPublicSchools.aspx'),
        'entities_admin_url' => env('PDE_EDNA_ENTITIES_ADMIN_URL', 'https://www.edna.pa.gov/Screens/Extracts/wfExtractEntitiesAdmin.aspx'),
        'download_directory' => 'pde-client/edna',
    ],

    /*
    |--------------------------------------------------------------------------
    | Financial data (GFB budgets, AFR actuals)
    |--------------------------------------------------------------------------
    |
    | Grouped under its own key so future PDE data modules (enrollment,
    | assessments, staffing, ...) can sit alongside it without reshuffling
    | this config.
    |
    */
    'financial_data' => [
        'gfb' => [
            'page_url' => env(
                'PDE_GFB_PAGE_URL',
                'https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/general-fund-budget-gfb-data'
            ),
            'download_directory' => 'pde-client/gfb',
        ],

        'afr' => [
            'page_url' => env(
                'PDE_AFR_PAGE_URL',
                'https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/afr-data-detailed'
            ),
            'download_directory' => 'pde-client/afr',
        ],

        'afr_summary' => [
            'page_url' => env(
                'PDE_AFR_SUMMARY_PAGE_URL',
                'https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/summary-of-annual-financial-report-data/afr-data-summary-level'
            ),
            'download_directory' => 'pde-client/afr-summary',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Enrollment data (public enrollment, projections, English learners)
    |--------------------------------------------------------------------------
    */
    'enrollment' => [
        'page_url' => env(
            'PDE_ENROLLMENT_PAGE_URL',
            'https://www.pa.gov/agencies/education/data-and-reporting/enrollment'
        ),
        'download_directory' => 'pde-client/enrollment',
    ],

    /*
    |--------------------------------------------------------------------------
    | Assessment data (PSSA, Keystone)
    |--------------------------------------------------------------------------
    */
    'assessment' => [
        'page_url' => env(
            'PDE_ASSESSMENT_PAGE_URL',
            'https://www.pa.gov/agencies/education/data-and-reporting/assessment-reporting'
        ),
        'download_directory' => 'pde-client/assessment',
    ],

    /*
    |--------------------------------------------------------------------------
    | Graduation data (cohort graduation rates, dropouts)
    |--------------------------------------------------------------------------
    */
    'graduation' => [
        'page_url' => env(
            'PDE_GRADUATION_PAGE_URL',
            'https://www.pa.gov/agencies/education/data-and-reporting/high-school-graduation'
        ),
        'download_directory' => 'pde-client/graduation',
    ],

    /*
    |--------------------------------------------------------------------------
    | Personnel data (professional staff summaries)
    |--------------------------------------------------------------------------
    */
    'personnel' => [
        'page_url' => env(
            'PDE_PERSONNEL_PAGE_URL',
            'https://www.pa.gov/agencies/education/data-and-reporting/school-staff/professional-and-support-personnel'
        ),
        'download_directory' => 'pde-client/personnel',
    ],

    /*
    |--------------------------------------------------------------------------
    | Financial data elements (Average Daily Membership, Real Estate Tax
    | Rates - plus aid ratios, personal income, and selected data, discoverable
    | but not otherwise modeled yet)
    |--------------------------------------------------------------------------
    */
    'financial_data_elements' => [
        'page_url' => env(
            'PDE_FINANCIAL_DATA_ELEMENTS_PAGE_URL',
            'https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/school-finances/financial-data/financial-data-elements'
        ),
        'download_directory' => 'pde-client/financial-data-elements',
    ],

    /*
    |--------------------------------------------------------------------------
    | Act 1 Index (adjusted index history - max property tax increase per
    | district without PDE exception or voter approval)
    |--------------------------------------------------------------------------
    */
    'act_one_index' => [
        'page_url' => env(
            'PDE_ACT_ONE_INDEX_PAGE_URL',
            'https://www.pa.gov/agencies/education/programs-and-services/schools/grants-and-funding/property-tax-relief/act-1-index'
        ),
        'download_directory' => 'pde-client/act-one-index',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default download disk
    |--------------------------------------------------------------------------
    |
    | Any Laravel filesystem disk (local, s3, ...) configured in your app's
    | config/filesystems.php. Can be overridden per call: ->download(disk: '...').
    |
    */
    'disk' => env('PDE_CLIENT_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Listing page cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | How long a Finder's parsed results are cached before re-fetching the
    | listing page. PDE posts new data a few times a year, so there's no need
    | to scrape on every call.
    |
    */
    'cache_ttl' => env('PDE_CLIENT_CACHE_TTL', 604800),

    /*
    |--------------------------------------------------------------------------
    | Parsed workbook cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | Once a downloaded GFB/AFR workbook has been parsed, the extracted
    | year-table is cached so repeated queries don't re-read the spreadsheet.
    | Set to 0 to disable and re-parse on every request.
    |
    */
    'parsed_cache_ttl' => env('PDE_CLIENT_PARSED_CACHE_TTL', 604800),

    /*
    |--------------------------------------------------------------------------
    | Default school district (AUN)
    |--------------------------------------------------------------------------
    |
    | The 9-digit Administrative Unit Number used by financial queries when
    | ->district() is called without an argument (or not called at all).
    |
    */
    'default_institution' => null,
    'default_district' => env('PDE_CLIENT_DEFAULT_AUN'),

];
