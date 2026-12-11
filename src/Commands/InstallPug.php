<?php

namespace Tualo\Office\VoteManagerApplication\Commands;

use Garden\Cli\Cli;
use Garden\Cli\Args;
use RuntimeException;
use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\CommandLineInstallSQL;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\Basic\PostCheck;
use Tualo\Office\PugTexts\Commands\Install as InstallPugTexts;

/**
 * Installiert alle Pug-Templates aus src/Templates direkt in die Tabelle
 * ds_pug_templates der Mandanten-Datenbank (kein Build-Schritt nötig).
 *
 * Standard: insert ignore (vorhandene Templates bleiben unberührt).
 * Mit --force werden vorhandene Templates überschrieben (replace).
 */
class InstallPug implements ICommandline
{

    public static function getCommandName(): string
    {
        return 'install-pug-votemanager-application';
    }

    public static function getTemplatePath(): string
    {
        return dirname(__DIR__) . '/Templates';
    }

    public static function setup(Cli $cli)
    {
        $cli->command(self::getCommandName())
            ->description('installs application Pug templates and default texts')
            ->opt('client', 'only use this client', false, 'string')
            ->opt('force', 'overwrite existing templates', false, 'boolean');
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
            }
        }
    }

    public static function import(bool $force, mixed $db): void
    {
        $sql = file_get_contents(dirname(__DIR__) . '/sql/install/pug_texts.sql');
        if ($sql === false) {
            throw new RuntimeException('The application Pug text SQL file is missing.');
        }
        InstallPugTexts::install($db);
        foreach ($db->explode_by_delimiter($sql) as $statement) {
            if (trim($statement) !== '' && $db->execute($statement) !== true) {
                throw new RuntimeException('Could not install application Pug texts.');
            }
        }

        $files = glob(self::getTemplatePath() . '/*.pug');
        foreach ($files as $file) {
            $id = basename($file, '.pug');
            PostCheck::formatPrint(['yellow'], "\t" . ' importing ' . $id);
            $template = file_get_contents($file);
            // Kein "replace": das wäre DELETE+INSERT und scheitert am
            // Fremdschlüssel tualocms_page.pug_file -> ds_pug_templates.id.
            // Bei --force wird stattdessen in-place aktualisiert.
            $onDuplicate = $force
                ? ' on duplicate key update name = {name}, note = {note}, template = {template}'
                : '';
            $db->direct(($force ? 'insert' : 'insert ignore') . '
                into ds_pug_templates (
                    name,
                    id,
                    note,
                    template
                ) values (
                    {name},
                    {id},
                    {note},
                    {template}
                )' . $onDuplicate . '
            ', [
                'name' => $id,
                'id' => $id,
                'note' => $id,
                'template' => $template
            ]);
            PostCheck::formatPrintLn(['green'], "\t" . ' done');
        }
    }

    public static function run(Args $args)
    {
        $force = (bool)$args->getOpt('force', false);

        $install = function () use ($force) {
            self::import($force, App::get('clientDB'));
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
        self::setupClients('install pug templates ', $clientName, $install);
    }
}
