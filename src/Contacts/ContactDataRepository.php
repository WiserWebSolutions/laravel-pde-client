<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use WiserWebSolutions\PDEClient\Contacts\Parsing\EdnaParser;
use WiserWebSolutions\PDEClient\Support\LocalWorkbookStore;
use WiserWebSolutions\PDEClient\Support\RemembersParsedRowTables;
use WiserWebSolutions\PDEClient\Support\RowTable;

class ContactDataRepository
{
    use RemembersParsedRowTables;

    private readonly LocalWorkbookStore $store;

    public function __construct(
        EdnaDownloader $downloader,
        FilesystemFactory $filesystem,
        private readonly EdnaParser $parser,
        private readonly Cache $cache,
    ) {
        $this->store = new LocalWorkbookStore($downloader, $filesystem);
    }

    public function table(EdnaExtract $extract): RowTable
    {
        $path = $this->store->ensureLocal($extract->file(), config('pde-client.contacts.download_directory'));

        return $this->rememberRowTable('edna:'.$extract->value, fn () => $this->parser->parse($path, $extract), $path);
    }
}
