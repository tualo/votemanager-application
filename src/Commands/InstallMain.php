<?php

namespace Tualo\Office\VoteManagerApplication\Commands;

use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\CommandLineInstallSQL;

class InstallMain extends CommandLineInstallSQL implements ICommandline
{

    public static function getDir(): string
    {
        return dirname(__DIR__, 1);
    }
    public static $shortName  = 'votemanager-application';
    public static $files = [
        'install/ddl' => 'setup votemanager-application tables',
        'install/vm_application_fields' => 'setup application field definitions',
        'ds/vm_application_fields_types.ds' => 'setup application field types',
        'ds/vm_application_fields.ds' => 'setup application fields',
        'ds/vm_application_states.ds' => 'setup vm application states',
        'ds/vm_application.ds' => 'setup vm application',
        'ds/vm_application_beschaeftigte.ds' => 'setup vm application beschaeftigte',
        'ds/vm_application_bezirke.ds' => 'setup vm application bezirke',
        'ds/vm_application_funktionen.ds' => 'setup vm application funktionen',
        'ds/vm_application_unterwahlgruppen.ds' => 'setup vm application unterwahlgruppen',
        'ds/vm_application_wahlgruppen.ds' => 'setup vm application wahlgruppen',

    ];
}
