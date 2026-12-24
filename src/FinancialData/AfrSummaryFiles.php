<?php

namespace WiserWebSolutions\PDEClient\FinancialData;

use WiserWebSolutions\PDEClient\Contracts\FileDownloader;
use WiserWebSolutions\PDEClient\DataSource;
use WiserWebSolutions\PDEClient\FinancialData\Finders\AfrFileFinder;

/** Annual workbooks on PDE's summary-level AFR page. */
class AfrSummaryFiles extends DataSource
{
    public function __construct(AfrFileFinder $finder, FileDownloader $downloader)
    {
        parent::__construct($finder, $downloader);
    }

    protected function defaultDirectory(): string
    {
        return config('pde-client.financial_data.afr_summary.download_directory', 'pde-client/afr-summary');
    }
}
