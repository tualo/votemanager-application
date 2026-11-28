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
        'install/ddl' => 'setup votemanager-application tables'
    ];
}
