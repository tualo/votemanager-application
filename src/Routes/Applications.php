<?php

namespace Tualo\Office\VoteManagerApplication\Routes;

use InvalidArgumentException;
use JsonException;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;
use stdClass;
use Tualo\Office\Basic\Route;
use Tualo\Office\Basic\RouteWrapper;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\VoteManagerApplication\ApplicationEditor;
use Tualo\Office\VoteManagerApplication\ApplicationEditorException;
use Tualo\Office\VoteManagerApplication\Scopes\ApplicationReadScope;
use Tualo\Office\VoteManagerApplication\Scopes\ApplicationWriteScope;

class Applications extends RouteWrapper
{
    protected const PATH = '/votemanager-application';
    protected const RELEASE_COLUMN = 'use_in_form';
    protected const FIELD_TABLE = 'vm_application_fields';

    /** Liefert den Lesescope für den Bewerbungseditor. */
    public static function scope(): string
    {
        return ApplicationReadScope::identifier();
    }

    /** Registriert die Editor-Routen und den Endpunkt für Annahme oder Ablehnung. */
    public static function register()
    {
        self::registerEditorRoutes(dirname(__DIR__) . '/js/lazy/Editor.js');
        self::registerWriteRoute('/decision', static fn(mysqli $db, stdClass $input) =>
            static::editor()->decideRecord($db, $input, ApplicationEditor::sendDecisionMail(...)));
    }

    /** Liefert den Schreibscope für Änderungen und Entscheidungen im Bewerbungseditor. */
    protected static function writeScope(): string
    {
        return ApplicationWriteScope::identifier();
    }

    /** Die Bewerbungsroute schränkt die Bearbeitung freigegebener Datensätze nicht weiter ein. */
    protected static function canEdit(array $record): bool
    {
        return true;
    }

    /** Bindet den gemeinsamen Editor an die Konfiguration der jeweiligen Route. */
    protected static function editor(): ApplicationEditor
    {
        return new ApplicationEditor(static::FIELD_TABLE, static::RELEASE_COLUMN, static::writeScope(), static::canEdit(...));
    }

    /** Ergänzt die Grunddaten des Editors um die für diese Route verfügbaren Aktionen. */
    protected static function editorActions(array $record): array
    {
        return static::editor()->editorActions($record);
    }

    /** Registriert die gemeinsamen Editor-, Listen-, Verlaufs- und Download-Routen. */
    protected static function registerEditorRoutes(string $editorFile): void
    {
        Route::add(static::PATH . '/access', static function () {
            self::respond(static fn() => ['canRead' => Route::canAccessByScope(static::scope())]);
        }, ['get'], true);

        Route::add(static::PATH . '/Editor\.js', static function () use ($editorFile) {
            App::contenttype('application/javascript');
            App::etagFile($editorFile, true);
            Route::$finished = true;
        }, ['get'], true, [], static::scope());

        Route::add(static::PATH . '/records', static function () {
            self::respond(static function () {
                $db = ApplicationEditor::db();
                return static::editor()->listRecords($db, ApplicationEditor::canReadInbox($db), $_GET);
            });
        }, ['get'], true, [], static::scope());

        Route::add(static::PATH . '/export', static function () {
            self::respond(static function () {
                $file = static::editor()->exportRecords(ApplicationEditor::db(), $_GET);
                App::contenttype('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="' . basename(static::PATH) . '.xlsx"');
                App::body($file);
                Route::$finished = true;
                return [];
            });
        }, ['get'], true, [], static::scope());

        Route::add(static::PATH . '/history', static function () {
            self::respond(static fn() => static::editor()->recordHistory(
                ApplicationEditor::db(), ApplicationEditor::email($_GET['email'] ?? null)
            ));
        }, ['get'], true, [], static::scope());

        Route::add(static::PATH . '/pdf$', static function () {
            self::respond(static function () {
                $mode = $_GET['stand'] ?? null;
                if ($mode !== 'aktuell' && $mode !== 'einreichung') {
                    throw new InvalidArgumentException('Ungültiger Stand für das PDF.');
                }
                $document = static::editor()->recordPdfData(
                    ApplicationEditor::db(), ApplicationEditor::email($_GET['email'] ?? null), $mode === 'einreichung'
                );
                $pdf = ApplicationEditor::renderRecordPdf($document);
                App::contenttype('application/pdf');
                header('Content-Disposition: attachment; filename="Kandidatur-' . $mode . '.pdf"');
                App::body($pdf);
                Route::$finished = true;
                return [];
            });
        }, ['get'], true, [], static::scope());

        Route::add(static::PATH . '/record', static function () {
            self::respond(static function () {
                $db = ApplicationEditor::db();
                $editor = static::editor();
                $record = $editor->loadRecord($db, ApplicationEditor::email($_GET['email'] ?? null));
                if ($record === null) {
                    return self::failure(404, 'Diese Bewerbung ist nicht verfügbar.');
                }
                return $editor->editorData($db, $record) + static::editorActions($record);
            });
        }, ['get'], true, [], static::scope());

        self::registerWriteRoute('/record', static function (mysqli $db, stdClass $input) {
            if (!(($input->changes ?? null) instanceof stdClass)) {
                throw new InvalidArgumentException('Änderungen müssen angegeben werden.');
            }
            return static::editor()->saveRecord($db, $input);
        });
    }

    /** Registriert eine POST-Aktion mit Lese- und Schreibscope sowie versioniertem JSON-Body. */
    protected static function registerWriteRoute(string $path, callable $action): void
    {
        Route::add(static::PATH . $path, static function () use ($action) {
            self::respond(static function () use ($action) {
                if (!Route::canAccessByScope(static::scope())) {
                    return self::failure(403, 'Keine Berechtigung für Bewerbungen.');
                }
                return $action(ApplicationEditor::db(), self::requestBody());
            });
        }, ['post'], true, [], static::writeScope());
    }

    /** Liest höchstens 1 MiB JSON und erwartet ein Objekt mit einer als String angegebenen Version. */
    private static function requestBody(): stdClass
    {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new InvalidArgumentException('JSON-Anfrage erwartet.');
        }
        $body = file_get_contents('php://input', false, null, 0, 1048577);
        if ($body === false || strlen($body) > 1048576) {
            throw new InvalidArgumentException('Die Anfrage konnte nicht gelesen werden oder ist zu groß.');
        }
        try {
            $input = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Ungültiges Anfrage-JSON.', previous: $e);
        }
        if (!$input instanceof stdClass || !is_string($input->version ?? null)) {
            throw new InvalidArgumentException('Der Datenstand muss angegeben werden.');
        }
        return $input;
    }

    /** Meldet einen Konflikt mit HTTP 409, wenn Datenstand oder Freigabe nicht mehr passen. */
    protected static function conflict(): array
    {
        return self::failure(409, 'Die Bewerbung oder Freigabe wurde geändert. Bitte öffnen Sie die Bewerbung erneut.');
    }

    /** Setzt den HTTP-Fehlerstatus und liefert die Fehlerstruktur für das Backoffice. */
    protected static function failure(int $status, string $message): array
    {
        http_response_code($status);
        return ['success' => false, 'msg' => $message];
    }

    /** Setzt Cache-Control auf no-store und wandelt Eingabe- und Laufzeitfehler in JSON-Antworten um. */
    protected static function respond(callable $action): void
    {
        App::contenttype('application/json');
        header('Cache-Control: no-store');
        try {
            $data = $action() + ['success' => true];
        } catch (ApplicationEditorException $e) {
            $data = self::failure($e->getCode(), $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $data = self::failure(400, $e->getMessage());
        } catch (RuntimeException | JsonException $e) {
            App::logger('VoteManagerApplication')->error('Backoffice-Bewerbungszugriff fehlgeschlagen.', [
                'errorType' => $e::class,
                'code' => $e->getCode(),
                'line' => $e->getLine(),
                ...($e instanceof mysqli_sql_exception ? ['sqlState' => $e->getSqlState()] : []),
            ]);
            $data = self::failure(500, 'Der Bewerbungszugriff ist fehlgeschlagen.');
        }
        foreach ($data as $key => $value) {
            App::result($key, $value);
        }
    }
}
