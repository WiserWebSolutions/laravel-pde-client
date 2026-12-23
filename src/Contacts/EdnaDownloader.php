<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use avadim\FastExcelReader\Excel;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use WiserWebSolutions\PDEClient\Downloaders\FilesystemDownloader;
use WiserWebSolutions\PDEClient\Exceptions\DownloadFailedException;
use WiserWebSolutions\PDEClient\Exceptions\PageFetchException;
use WiserWebSolutions\PDEClient\RemoteFile;
use WiserWebSolutions\PDEClient\Support\HtmlDocument;

final class EdnaDownloader extends FilesystemDownloader
{
    protected function fetch(PendingRequest $request, RemoteFile $file, string $tempPath): Response
    {
        // The hidden Web Forms state belongs to the session that requested the page.
        $request->withOptions(['cookies' => new CookieJar]);
        try {
            $page = $request->get($file->url);
            if (! $page->successful()) {
                throw PageFetchException::requestFailed($file->url, $page->status());
            }

            $fields = $this->formFields(new HtmlDocument($page->body(), $file->url), EdnaExtract::from($file->category));
            $response = $request->asForm()->withHeaders(['Referer' => $file->url])
                ->withOptions(['sink' => $tempPath])->post($file->url, $fields);
        } catch (ConnectionException $exception) {
            throw PageFetchException::connectionError($file->url, $exception->getMessage());
        }

        if (! $response->successful()) {
            throw DownloadFailedException::forFile($file, $response->status());
        }
        // A rejected submission can return the form again with HTTP 200.
        if (! Excel::isXlsx($tempPath)) {
            throw new DownloadFailedException("EdNA did not return an XLSX workbook for [{$file->label}].");
        }

        return $response;
    }

    /** @return array<string, string> */
    private function formFields(HtmlDocument $page, EdnaExtract $extract): array
    {
        $fields = [];
        foreach ($page->query('//form//input[@type="hidden" and @name]') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        $prefix = 'ctl00$MainContent$';
        $controls = ['cmdExport' => 'Export', 'chkStatusList$0' => '1', 'ddlCountyList' => '-1', 'ddlIU' => '-1'];
        if ($extract === EdnaExtract::PublicSchools) {
            $controls += ['chkAllPublicEntities' => 'on', 'chkAllPublicSchools' => 'on'];
        } else {
            // "All Categories" also includes nonpublic entities, libraries and municipalities.
            $categories = $page->query('//form//input[starts-with(@name, "ctl00$MainContent$chkPublicEntityCategoryList$")]');
            if ($categories === []) {
                throw new PageFetchException('EdNA did not list any public entity categories.');
            }
            foreach ($categories as $category) {
                $fields[$category->getAttribute('name')] = $category->getAttribute('value');
            }
            $controls['rbAdminTypeList'] = '1'; // Chief administrator only.
        }

        if (empty($fields['__VIEWSTATE'])) {
            throw new PageFetchException('EdNA export form is missing its view state.');
        }
        foreach ($controls as $key => $value) {
            $name = $prefix.$key;
            if ($page->query("//form//*[@name='{$name}']") === []) {
                throw new PageFetchException("EdNA export form is missing [{$key}].");
            }
            $fields[$name] = $value;
        }

        return $fields;
    }
}
