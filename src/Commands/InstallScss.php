<?php

namespace Tualo\Office\VoteManagerApplication\Commands;

use Garden\Cli\Cli;
use Garden\Cli\Args;
use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\CommandLineInstallSQL;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\Basic\PostCheck;
use Tualo\Office\Sass\Import as SassImport;

/**
 * Installiert die scss-Dateien aus src/scss in die Tabelle `scss`
 * der Mandanten-Datenbank (Mechanismus des Pakets tualo/sass).
 *
 * Standard: insert ignore (vorhandene Dateien bleiben unberührt).
 * Mit --force werden vorhandene Dateien überschrieben (replace).
 */
class InstallScss implements ICommandline
{

    public static function getCommandName(): string
    {
        return 'install-scss-votemanager-application';
    }

    public static function getScssPath(): string
    {
        return dirname(__DIR__) . '/scss';
    }

    public static function setup(Cli $cli)
    {
        $cli->command(self::getCommandName())
            ->description('installs scss files for votemanager-application module into the scss table')
            ->opt('client', 'only use this client', false, 'string')
            ->opt('force', 'overwrite existing scss files', false, 'boolean');
    }

    public static function setupClients(string $msg, string $clientName, callable $callback)
    {
        $_SERVER['REQUEST_URI'] = '';
        $_SERVER['REQUEST_METHOD'] = 'none';
        App::run();

        $session = App::get('session');
        $sessiondb = $session->db;
        $dbs = $sessiondb->direct('select username db_user, password db_pass, id db_name, host db_host, port db_port from macc_clients ');
        foreach ($dbs as $db) {
            if (($clientName != '') && ($clientName != $db['db_name'])) {
                continue;
            } else {
                App::set('clientDB', $session->newDBByRow($db));
                PostCheck::formatPrint(['blue'], $msg . '(' . $db['db_name'] . '):  ');
                $callback();
                PostCheck::formatPrintLn(['green'], "\t" . ' done');
            }
        }
    }

    public static function run(Args $args)
    {
        $force = (bool)$args->getOpt('force', false);

        $install = function () use ($force) {
            SassImport::import($force, App::get('clientDB'), self::getScssPath(), '');
        };

        $clientName = $args->getOpt('client');
        if (is_null($clientName)) {
            $clientName = '';
            if (CommandLineInstallSQL::defaultClient()) {
                $clientName = CommandLineInstallSQL::defaultClient();
            }
        }
        if ($clientName == '') {
            PostCheck::formatPrintLn(['red'], "\t" . ' --client is required when multiple clients exist');
            exit();
        }
        self::setupClients('install scss files ', $clientName, $install);
    }
}
