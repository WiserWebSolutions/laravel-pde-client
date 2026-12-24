<?php

namespace WiserWebSolutions\PDEClient\FinancialData;

use WiserWebSolutions\PDEClient\Exceptions\DataSetNotFoundException;
use WiserWebSolutions\PDEClient\Exceptions\PDEClientException;
use WiserWebSolutions\PDEClient\FiscalYear;
use WiserWebSolutions\PDEClient\RemoteFile;
use WiserWebSolutions\PDEClient\Support\LocalWorkbookStore;

/**
 * Resolves the workbooks the financial query layer needs into local file
 * paths, downloading each one (via the existing finder/downloader machinery,
 * through LocalWorkbookStore) only when it isn't already sitting on the
 * configured disk.
 *
 * The AFR "detailed data" workbooks are keyed by kind rather than year -
 * PDE updates those files in place, adding a tab per year - while GFB
 * publishes one workbook per fiscal year.
 */
class DataFileLocator
{
    /**
     * Maps a detail-workbook kind to the label text that identifies it on
     * the AFR listing page.
     */
    public const AFR_DETAIL_KINDS = [
        'localrev' => 'Local Revenue',
        'staterev' => 'State Revenue',
        'federalrev' => 'Federal Revenue',
        'otherrev' => 'Other Revenue',
        'expdetail' => 'Expenditure Detail',
        'genfundbalance' => 'General Fund Balance',
        'soin' => 'Short- and Long-Term Debt',
    ];

    public function __construct(
        private readonly GfbFinancialData $gfb,
        private readonly AfrFinancialData $afr,
        private readonly LocalWorkbookStore $store,
        private readonly ?AfrSummaryFiles $afrSummary = null,
    ) {}

    /**
     * @return list<FiscalYear> fiscal years with a published GFB workbook, newest first
     */
    public function availableGfbYears(): array
    {
        $years = $this->gfb->get()
            ->map(fn (RemoteFile $file) => $file->period)
            ->filter()
            ->map(fn (string $period) => FiscalYear::parse($period))
            ->all();

        usort($years, fn (FiscalYear $a, FiscalYear $b) => $b->startYear <=> $a->startYear);

        return $years;
    }

    /** @return array<int,RemoteFile> */
    public function fullAfrFiles(): array
    {
        $files = [];
        foreach ($this->afr->get() as $file) {
            if (preg_match('/^(\d{4}-\d{2,4})\s+AFR\s+data\b/i', trim($file->label), $match)) {
                $start = FiscalYear::parse($match[1])->startYear;
                if (isset($files[$start])) {
                    throw new PDEClientException("Duplicate full AFR for $start.");
                }
                $files[$start] = $file;
            }
        }
        krsort($files);

        return $files;
    }

    public function fullAfrWorkbookPath(FiscalYear $year): string
    {
        $file = $this->fullAfrFiles()[$year->startYear]
            ?? throw DataSetNotFoundException::noneMatched('full AFR for '.$year->long());

        return $this->store->ensureLocal($file, config('pde-client.financial_data.afr.download_directory', 'pde-client/afr'));
    }

    /** @return array<int, RemoteFile> Annual expenditure summaries keyed by fiscal year start. */
    public function expenditureSummaryFiles(): array
    {
        $files = [];
        foreach (($this->afrSummary ?? app(AfrSummaryFiles::class))->get() as $file) {
            if (! preg_match('/^Expenditure\s+Data\s+(\d{4}-\d{2,4})\b/iu', $file->label, $match)) {
                continue;
            }
            $year = FiscalYear::parse($match[1]);
            if (isset($files[$year->startYear]) && $files[$year->startYear]->url !== $file->url) {
                throw DataSetNotFoundException::multipleMatched("AFR expenditure summaries for {$year}", 2);
            }
            $files[$year->startYear] = $file;
        }
        krsort($files);

        return $files;
    }

    public function expenditureSummaryPath(FiscalYear $year): string
    {
        $file = $this->expenditureSummaryFiles()[$year->startYear]
            ?? throw DataSetNotFoundException::noneMatched("AFR expenditure summary for {$year}");

        return $this->store->ensureLocal($file, config('pde-client.financial_data.afr_summary.download_directory', 'pde-client/afr-summary'));
    }

    public function gfbWorkbookPath(FiscalYear $year): string
    {
        $file = (clone $this->gfb)->schoolYear($year->short())->sole();
        $directory = config('pde-client.financial_data.gfb.download_directory', 'pde-client/gfb');

        return $this->store->ensureLocal($file, $directory);
    }

    /**
     * @param  bool  $refresh  force a re-download (used when a cached copy predates the requested year's tab)
     */
    public function afrDetailWorkbookPath(string $kind, bool $refresh = false): string
    {
        if (! isset(self::AFR_DETAIL_KINDS[$kind])) {
            throw new PDEClientException("Unknown AFR detail workbook kind [{$kind}].");
        }

        $file = (clone $this->afr)->matching(self::AFR_DETAIL_KINDS[$kind])->sole();
        $directory = config('pde-client.financial_data.afr.download_directory', 'pde-client/afr');

        return $this->store->ensureLocal($file, $directory, $refresh);
    }
}
