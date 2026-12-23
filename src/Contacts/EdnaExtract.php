<?php

namespace WiserWebSolutions\PDEClient\Contacts;

use WiserWebSolutions\PDEClient\RemoteFile;

/** EdNA uses the same name for the XLSX file and its worksheet. */
enum EdnaExtract: string
{
    case PublicSchools = 'ExtractPublicSchools';
    case EntitiesAdmin = 'ExtractEntitiesAdmin';

    public function file(): RemoteFile
    {
        [$label, $key] = match ($this) {
            self::PublicSchools => ['EdNA Public Schools (open)', 'public_schools_url'],
            self::EntitiesAdmin => ['EdNA Public Entities and Chief Administrators (open)', 'entities_admin_url'],
        };
        $url = config('pde-client.contacts.'.$key);

        return new RemoteFile($label, $url, $this->value, pageUrl: $url, filename: $this->value.'.xlsx');
    }
}
