<?php

namespace Tualo\Office\VoteManagerApplication;

use Closure;
use Exception;
use Generator;
use InvalidArgumentException;
use JsonException;
use mysqli;
use mysqli_result;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use stdClass;
use Tualo\Office\Basic\Route;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\DS\DSReadRoute;
use Tualo\Office\DS\Scopes\DSReadScope;
use Tualo\Office\Mail\PugMail;
use Tualo\Office\PUG\PUG2;
use Tualo\Office\PugTexts\Pug\Text;
use Tualo\Office\RemoteBrowser\RemotePDF;

class ApplicationEditor
{
    private const SUBMITTED = 1;
    private const DECISION_STATES = ['accept' => 2, 'reject' => 3];
    private const DECISION_TEXTS = 'vm/application/backoffice/decision/';

    /** Konfiguriert die Felder, Freigabe und Bearbeitungsregeln des jeweiligen Editors. */
    public function __construct(
        private readonly string $fieldTable,
        private readonly string $releaseColumn,
        private readonly string $writeScope,
        private readonly Closure $canEdit,
    ) {}

    /** Stellt die Entscheidungsdialoge nur für eingereichte Bewerbungen mit Schreibberechtigung bereit. */
    public function editorActions(array $record): array
    {
        return (int) $record['state'] === self::SUBMITTED
            && Route::canAccessByScope($this->writeScope)
            ? ['decisionDialogs' => self::decisionDialogs()] : [];
    }

    /** Liefert die Datenbankverbindung des aktuellen Mandanten oder meldet ihr Fehlen. */
    public static function db(): mysqli
    {
        return App::get('session')->getDB()?->mysqli
            ?? throw new RuntimeException('Mandantendatenbank nicht verfügbar.');
    }

    /** Führt eine parametrisierte Abfrage aus, die eine Ergebnismenge liefern muss. */
    public static function select(mysqli $db, string $sql, array $params = []): mysqli_result
    {
        $result = $db->execute_query($sql, $params);
        if (!$result instanceof mysqli_result) {
            throw new RuntimeException('Datenbankabfrage fehlgeschlagen: ' . $db->errno);
        }
        return $result;
    }

    /** Prüft, ob die Sitzung Hinweise auf passende Nachrichten im Posteingang sehen darf. */
    public static function canReadInbox(mysqli $db): bool
    {
        return self::canReadDataset($db, 'mail_inbox');
    }

    /** Prüft das DS-Leserecht anhand der Gruppen der aktuellen Sitzung; Scopes werden separat geprüft. */
    private static function canReadDataset(mysqli $db, string $table): bool
    {
        return self::select($db, "select 1 from ds_access d
            join view_session_groups g on g.`group` = d.role
            where d.table_name = ? and d.`read` = 1 limit 1", [$table])->fetch_row() !== null;
    }

    /** Liefert eine Seite freigegebener Datensätze samt Trefferzahl und Metadaten für die konfigurierten Grid-Spalten. */
    public function listRecords(mysqli $db, bool $canReadInbox, array $query): array
    {
        $start = filter_var($query['start'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($start === false) {
            throw new InvalidArgumentException('Ungültige Seitenparameter.');
        }
        $columns = $this->listColumns($db);
        [$select, $paths] = self::formProjection($columns);
        [$where, $params] = $this->recordsWhere($columns, $paths, $query);
        $total = self::select($db, 'select count(*) ' . $where, $params)->fetch_row();
        $inboxMatch = $canReadInbox
            ? 'exists (select 1 from mail_inbox m
                where m.from_address = convert(a.email using utf8mb4) collate utf8mb4_unicode_ci)'
            : '0';
        $data = self::select(
            $db,
            'select a.email, s.name as state, a.last_updated_by, a.updated_at, '
                . $inboxMatch . ' as has_inbox_mail' . $select . ' ' . $where . ' order by a.email limit 50 offset ?',
            [...$paths, ...$params, $start]
        )->fetch_all(MYSQLI_ASSOC);
        foreach ($data as &$row) {
            $values = new stdClass();
            foreach (array_values($columns) as $index => $column) {
                $key = 'form_value_' . $index;
                $values->{$column['dataIndex']} = $row[$key];
                unset($row[$key]);
            }
            $row['formValues'] = $values;
        }
        unset($row);
        return ['data' => $data, 'total' => (int) $total[0], 'metaData' => ['listColumns' => array_values($columns)]];
    }

    /**
     * Exportiert die vollständige gefilterte Trefferliste mit allen im Backoffice sichtbaren Formularfeldern.
     * Schreibt Werte ausdrücklich als Text, damit Excel weder Formeln interpretiert noch führende Nullen entfernt.
     */
    public function exportRecords(mysqli $db, array $query): string
    {
        $columns = $this->listColumns($db);
        [, $filterPaths] = self::formProjection($columns);
        [$where, $params] = $this->recordsWhere($columns, $filterPaths, $query);
        $fields = $this->fields($db);
        [$projection, $paths] = self::formProjection($fields);
        $rows = self::select($db, 'select a.email, a.state, a.created_at, a.updated_at, a.last_updated_by'
            . $projection . ' ' . $where . ' order by a.email', [...$paths, ...$params]);
        $baseHeaders = ['email', 'state', 'created_at', 'updated_at', 'last_updated_by'];
        $headers = [...$baseHeaders, ...array_column($fields, 'field_label')];
        if ($rows->num_rows > 1048575 || count($headers) > 16384) {
            throw new InvalidArgumentException('Die Auswahl ist zu groß für ein Excel-Arbeitsblatt.');
        }
        $labels = self::exportDropdownLabels($db, $rows, $fields, count($baseHeaders));

        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Die Excel-Datei konnte nicht angelegt werden.');
        }
        try {
            $workbook = new Spreadsheet();
            try {
                $sheet = $workbook->getActiveSheet();
                $row = $headers;
                $line = 1;
                do {
                    foreach ($row as $index => $value) {
                        if ($value !== null) {
                            $text = $line === 1 ? $value : ($labels[$index][(string) $value] ?? $value);
                            $sheet->setCellValueExplicit([$index + 1, $line], (string) $text, DataType::TYPE_STRING);
                        }
                    }
                    ++$line;
                } while (($row = $rows->fetch_row()) !== null);
                (new Xlsx($workbook))->save($file);
            } finally {
                $workbook->disconnectWorksheets();
            }
            if (!rewind($file) || ($content = stream_get_contents($file)) === false || $content === '') {
                throw new RuntimeException('Die Excel-Datei konnte nicht gelesen werden.');
            }
            return $content;
        } catch (SpreadsheetException $e) {
            throw new RuntimeException('Die Excel-Datei konnte nicht erstellt werden.', previous: $e);
        } finally {
            fclose($file);
        }
    }

    /**
     * Löst die im Export vorkommenden Auswahl-IDs gebündelt auf, soweit DS-Scope und Tabellenrechte dies erlauben.
     * Liefert Bezeichnungen nach XLSX-Spaltenindex und ID und setzt den Ergebniscursor für den Export zurück.
     */
    private static function exportDropdownLabels(mysqli $db, mysqli_result $rows, array $fields, int $offset): array
    {
        $dropdowns = [];
        foreach ($fields as $index => $field) {
            if (str_starts_with($field['field_type'], 'combobox_')) {
                $dropdowns[$offset + $index] = $field['field_type'];
            }
        }
        if ($dropdowns === [] || $rows->num_rows === 0 || !Route::canAccessByScope(DSReadScope::identifier())) {
            return [];
        }
        $ids = [];
        while (($row = $rows->fetch_row()) !== null) {
            foreach ($dropdowns as $index => $xtype) {
                if ($row[$index] !== null && $row[$index] !== '') {
                    $ids[$xtype][(string) $row[$index]] = true;
                }
            }
        }
        $rows->data_seek(0);

        $subScopes = Route::getUserSubScopes(DSReadScope::identifier());
        $labels = [];
        foreach ($ids as $xtype => $lookup) {
            $dropdown = self::select($db, "select table_name, lower(idfield) as idfield, lower(displayfield) as displayfield
                from view_ds_renderer where binary concat('combobox_', table_name, '_', lower(name)) = ?", [$xtype])->fetch_assoc();
            if (
                $dropdown === null || ($subScopes !== [] && !in_array($dropdown['table_name'], $subScopes, true))
                || !self::canReadDataset($db, $dropdown['table_name'])
            ) {
                continue;
            }
            foreach (array_chunk(array_map('strval', array_keys($lookup)), 250) as $batch) {
                $result = DSReadRoute::read(App::get('session')->getDB(), $dropdown['table_name'], [
                    'filter' => [['property' => $dropdown['idfield'], 'operator' => 'in', 'value' => $batch]],
                    'count' => 0,
                    'limit' => count($batch),
                ]);
                foreach ($result['data'] as $option) {
                    $id = $option[$dropdown['idfield']] ?? null;
                    $label = $option[$dropdown['displayfield']] ?? null;
                    if ((is_string($id) || is_int($id)) && isset($lookup[(string) $id])
                        && is_scalar($label) && (string) $label !== ''
                    ) {
                        $labels[$xtype][(string) $id] = (string) $label;
                    }
                }
            }
        }

        $result = [];
        foreach ($dropdowns as $index => $xtype) {
            if (isset($labels[$xtype])) {
                $result[$index] = $labels[$xtype];
            }
        }
        return $result;
    }

    /** Liefert den SELECT-Zusatz für einzelne Formularwerte und die zu bindenden JSON-Pfade in Spaltenreihenfolge. */
    private static function formProjection(array $fields, string $tableAlias = 'a'): array
    {
        $sql = '';
        $paths = [];
        foreach (array_values($fields) as $index => $field) {
            $sql .= ', json_value(' . $tableAlias . '.form, ?) as form_value_' . $index;
            $paths[] = '$.' . json_encode($field['field_name'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        return [$sql, $paths];
    }

    /** Erstellt das gemeinsame FROM-/WHERE-Fragment samt Parametern für Freigabe, E-Mail-Suche und Grid-Filter. */
    private function recordsWhere(array $columns, array $paths, array $query): array
    {
        $search = $query['search'] ?? '';
        if (!is_string($search) || strlen($search) > 1020) {
            throw new InvalidArgumentException('Ungültige Suchparameter.');
        }
        [$filterSql, $filterParams] = self::listFilters($columns, array_combine(array_keys($columns), $paths), $query['filter'] ?? '[]');
        return [
            'from vm_application a ' . $this->releasedJoin() . ' where locate(?, a.email) > 0' . $filterSql,
            [$search, ...$filterParams]
        ];
    }

    /** Leitet aus den sichtbaren Listenfeldern die Grid-Spalten sowie die passenden Filter- und DS-Renderer-Namen ab. */
    private function listColumns(mysqli $db): array
    {
        $rows = self::select($db, 'select field_name, field_label, field_type, field_list_filter
            from ' . $this->fieldTable . '
            where field_backend_visible = 1 and field_list_visible = 1
            order by sort_order, field_name')->fetch_all(MYSQLI_ASSOC);
        $columns = [];
        foreach ($rows as $row) {
            $key = 'form_' . $row['field_name'];
            $dropdown = str_starts_with($row['field_type'], 'combobox_')
                ? substr($row['field_type'], strlen('combobox_'))
                : null;
            $type = $dropdown === null ? 'string' : strtolower($dropdown) . '_searchlistfilter';
            $columns[$key] = [
                'dataIndex' => $key,
                'field_name' => $row['field_name'],
                'label' => $row['field_label'],
                'filterType' => $row['field_list_filter'] ? $type : null,
                'renderer' => $dropdown === null ? null : 'ds_' . $dropdown,
            ];
        }
        return $columns;
    }

    /** Validiert die konfigurierten Grid-Filter und erzeugt SQL mit Teilstringsuche für Text bzw. exaktem ID-Abgleich für Auswahlen. */
    private static function listFilters(array $columns, array $paths, mixed $encoded): array
    {
        if (!is_string($encoded) || strlen($encoded) > 32768) {
            throw new InvalidArgumentException('Ungültige Listenfilter.');
        }
        try {
            $filters = json_decode($encoded, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Ungültige Listenfilter.', previous: $e);
        }
        if (!is_array($filters)) {
            throw new InvalidArgumentException('Ungültige Listenfilter.');
        }
        $sql = '';
        $params = [];
        foreach ($filters as $filter) {
            $error = 'Ungültiger oder nicht freigegebener Listenfilter.';
            if (
                !$filter instanceof stdClass || !is_string($filter->property ?? null)
                || ($type = $columns[$filter->property]['filterType'] ?? null) === null
            ) {
                throw new InvalidArgumentException($error);
            }
            $path = $paths[$filter->property];
            $value = $filter->value ?? null;
            if ($type === 'string') {
                if (($filter->operator ?? 'like') !== 'like' || !is_string($value) || strlen($value) > 1020) {
                    throw new InvalidArgumentException($error);
                }
                $sql .= ' and locate(?, convert(json_value(a.form, ?) using utf8mb4) collate utf8mb4_unicode_ci) > 0';
                $params[] = $value;
                $params[] = $path;
                continue;
            }
            if (($filter->operator ?? null) !== 'in' || !is_array($value) || $value === []) {
                throw new InvalidArgumentException($error);
            }
            $params[] = $path;
            foreach ($value as $id) {
                if ((!is_string($id) && !is_int($id)) || $id === '' || strlen((string) $id) > 1020) {
                    throw new InvalidArgumentException($error);
                }
                $params[] = (string) $id;
            }
            $sql .= ' and binary json_value(a.form, ?) in (' . implode(', ', array_fill(0, count($value), '?')) . ')';
        }
        return [$sql, $params];
    }

    /** Prüft die E-Mail als Datensatzkennung auf Typ und Länge, nicht als Zustelladresse. */
    public static function email(mixed $value): string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 1020) {
            throw new InvalidArgumentException('Keine gültige Bewerbungskennung angegeben.');
        }
        return $value;
    }

    /** Erstellt den Join, der Datensätze auf die für den jeweiligen Editor freigegebenen Status beschränkt. */
    public function releasedJoin(): string
    {
        return 'join vm_application_states s on s.id = a.state and s.' . $this->releaseColumn . ' = 1';
    }

    /** Lädt einen aktuell freigegebenen Datensatz mit unverändertem Formular-JSON und optionaler Zeilensperre. */
    public function loadRecord(mysqli $db, string $email, bool $lock = false): ?array
    {
        return self::select($db, 'select a.email, a.state, cast(a.form as binary) as form '
            . 'from vm_application a ' . $this->releasedJoin() . ' where a.email = ?'
            . ($lock ? ' for update' : ''), [$email])->fetch_assoc();
    }

    /** Liest den aktuellen Stand oder die Systemhistorie absteigend; maßgeblich bleibt die Freigabe des aktuellen Datensatzes. */
    private function recordVersions(mysqli $db, string $email, array $fields, bool $currentOnly = false): mysqli_result
    {
        [$projection, $paths] = self::formProjection($fields, 'h');
        return self::select($db, 'select h.email, h.state, h.created_at, h.updated_at, h.last_updated_by,
                h.row_start as valid_from, h.row_end as valid_until, states.name as state_label' . $projection . '
            from vm_application' . ($currentOnly ? '' : ' for system_time all') . ' as h
            join vm_application a on a.email = h.email ' . $this->releasedJoin() . '
            left join vm_application_states states on states.id = h.state
            where h.email = ? order by h.row_start desc', [...$paths, $email]);
    }

    /** Liefert Paare aufeinanderfolgender Versionen und endet an einer Lücke in der Versionskette. */
    private static function versionPairs(mysqli_result $rows): Generator
    {
        $current = $rows->fetch_assoc();
        while ($current !== null) {
            $previous = $rows->fetch_assoc();
            // A gap separates a deleted record from a later reuse of the same address.
            if ($previous !== null && $previous['valid_until'] !== $current['valid_from']) {
                $previous = null;
            }
            yield [$current, $previous];
            $current = $previous;
        }
    }

    /** Liefert den Anfangsstand und folgende Änderungen an Stammdaten und sichtbaren Formularfeldern in chronologischer Reihenfolge. */
    public function recordHistory(mysqli $db, string $email): array
    {
        $fields = $this->fields($db);
        $rows = $this->recordVersions($db, $email, $fields);
        if ($rows->num_rows === 0) {
            throw new ApplicationEditorException('Dieser Datensatz ist nicht verfügbar.', 404);
        }
        $labels = [
            'email' => 'E-Mail',
            'state' => 'Status',
            'created_at' => 'Angelegt am',
            'updated_at' => 'Geändert am',
            'last_updated_by' => 'Zuletzt geändert von',
        ];
        $events = [];
        foreach (self::versionPairs($rows) as [$current, $previous]) {
            $changes = [];
            foreach ($labels as $key => $label) {
                $before = $previous[$key] ?? null;
                $after = $current[$key];
                if ($before !== $after) {
                    $changes[] = [
                        'label' => $label,
                        'before' => $key === 'state' ? self::historyState($previous) : $before,
                        'after' => $key === 'state' ? self::historyState($current) : $after,
                    ];
                }
            }
            foreach ($fields as $index => $field) {
                $key = 'form_value_' . $index;
                $before = $previous[$key] ?? null;
                $after = $current[$key];
                if ($before !== $after) {
                    $changes[] = ['label' => $field['field_label'], 'before' => $before, 'after' => $after];
                }
            }
            if ($changes !== []) {
                $events[] = [
                    'at' => $current['valid_from'],
                    'by' => $current['last_updated_by'],
                    'initial' => $previous === null,
                    'changes' => $changes,
                ];
            }
        }
        return ['events' => array_reverse($events)];
    }

    /**
     * Gruppiert die sichtbaren Formularwerte für das PDF nach Abschnitten.
     * Für das Einreichungs-PDF zählt der letzte Eintritt in den Status „Eingereicht“, nicht die letzte Bearbeitung darin.
     */
    public function recordPdfData(mysqli $db, string $email, bool $submitted): array
    {
        $fields = $this->fields($db);
        $rows = $this->recordVersions($db, $email, $fields, !$submitted);
        if ($rows->num_rows === 0) {
            throw new ApplicationEditorException('Dieser Datensatz ist nicht verfügbar.', 404);
        }
        $record = null;
        if ($submitted) {
            foreach (self::versionPairs($rows) as [$current, $previous]) {
                if ((int) $current['state'] === self::SUBMITTED && (int) ($previous['state'] ?? 0) !== self::SUBMITTED) {
                    $record = $current;
                    break;
                }
            }
        } else {
            $record = $rows->fetch_assoc();
        }
        if ($record === null) {
            throw new ApplicationEditorException('Für diesen Datensatz ist kein Einreichungsstand gespeichert.', 404);
        }

        $sections = [];
        foreach ($fields as $index => $field) {
            $value = $record['form_value_' . $index];
            if ($field['field_type'] === 'boolean') {
                $value = match ($value) {
                    '1', 'true' => 'Ja',
                    '0', 'false' => 'Nein',
                    default => $value,
                };
            }
            $section = $field['field_section'] ?? '';
            $sections[$section] ??= ['label' => $section, 'fields' => []];
            $sections[$section]['fields'][] = [
                'label' => $field['field_label'],
                'xtype' => $field['field_type'],
                'value' => $value === null || $value === '' ? '—' : $value,
            ];
        }
        return [
            'title' => $submitted ? 'Kandidatur – Stand der Einreichung' : 'Kandidatur – aktueller Stand',
            'email' => $record['email'],
            'status' => self::historyState($record),
            'stand' => $record['valid_from'],
            'sections' => array_values($sections),
        ];
    }

    /** Rendert die installierte Pug-Vorlage mit lokalem Chromium und gibt den PDF-Inhalt als Bytes zurück. */
    public static function renderRecordPdf(array $document): string
    {
        try {
            $html = (new PUG2(App::get('session')->getDB()))->render('vm-application-record-pdf', ['document' => $document]);
            return RemotePDF::browsershot(null)
                ->setHtml($html)
                ->setOption('preferCSSPageSize', true)
                ->pdf();
        } catch (Exception $e) {
            throw new RuntimeException('Das Kandidatur-PDF konnte nicht erstellt werden.', previous: $e);
        }
    }

    /** Formatiert den Status mit Bezeichnung und ID oder verwendet allein die ID, wenn die Bezeichnung fehlt. */
    private static function historyState(?array $row): ?string
    {
        if (($row['state'] ?? null) === null) {
            return null;
        }
        return $row['state_label'] === null ? (string) $row['state'] : $row['state_label'] . ' (' . $row['state'] . ')';
    }

    /** Lädt die im jeweiligen Backoffice sichtbaren Felddefinitionen in der konfigurierten Reihenfolge. */
    private function fields(mysqli $db): array
    {
        return self::select($db, 'select f.field_name, f.field_label, t.field_type, f.field_section,
                f.field_required = 1 as required, f.field_backend_editable = 1 as editable
            from ' . $this->fieldTable . ' f
            join vm_application_fields_types t on t.field_type = f.field_type
            where f.field_backend_visible = 1
            order by f.sort_order, f.field_name')->fetch_all(MYSQLI_ASSOC);
    }

    /** Dekodiert das gespeicherte Formular-JSON; ungültiges JSON und andere JSON-Typen als Objekte sind Datenfehler. */
    private static function decodeForm(string $json): stdClass
    {
        try {
            $form = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Ungültiges gespeichertes Bewerbungs-JSON.', previous: $e);
        }
        if (!$form instanceof stdClass) {
            throw new RuntimeException('Bewerbungs-JSON ist kein Objekt.');
        }
        return $form;
    }

    /** Baut die Feldwerte und Schreibberechtigung für den Editor auf und berechnet die Version zur Konflikterkennung. */
    public function editorData(mysqli $db, array $record): array
    {
        $form = self::decodeForm($record['form']);
        $fields = $this->fields($db);
        App::logger('VMApplication')->warning('editorData ' . __LINE__);
        foreach ($fields as &$field) {
            $value = $form->{$field['field_name']} ?? null;
            if ($value !== null && !is_scalar($value)) {
                App::logger('VMApplication')->warning('editorData ' . __LINE__);
                throw new RuntimeException('Ein sichtbares Bewerbungsfeld enthält keinen einfachen Wert.');
            }
            $field['value'] = $value;
            $field['editable'] = (bool) $field['editable'];
            $field['required'] = (bool) $field['required'];
        }
        unset($field);
        App::logger('VMApplication')->warning('editorData ' . __LINE__);
        return [
            'fields' => $fields,
            'canWrite' => ($this->canEdit)($record) && Route::canAccessByScope($this->writeScope),
            'version' => hash('sha256', json_encode([$record['email'], $record['state'], $fields], JSON_THROW_ON_ERROR)),
        ];
    }

    /** Stellt die konfigurierten Bestätigungstexte für Annahme und Ablehnung zusammen. */
    private static function decisionDialogs(): array
    {
        $cancel = self::decisionText('cancel');
        $dialogs = [];
        foreach (array_keys(self::DECISION_STATES) as $decision) {
            $dialogs[$decision] = [
                'title' => self::decisionText($decision . '/title'),
                'message' => self::decisionText($decision . '/message'),
                'confirm' => self::decisionText($decision . '/confirm'),
                'cancel' => $cancel,
            ];
        }
        return $dialogs;
    }

    /** Liest einen Entscheidungstext aus der Textkonfiguration und meldet fehlende oder leere Einträge. */
    private static function decisionText(string $key): string
    {
        $path = self::DECISION_TEXTS . $key;
        $text = Text::get($path);
        if (trim($text) === '' || $text === "$path not defined") {
            throw new RuntimeException('Ein Text für die Bewerbungsentscheidung fehlt.');
        }
        return $text;
    }

    /**
     * Nimmt eine eingereichte Bewerbung an oder lehnt sie ab, sofern der angezeigte Stand noch aktuell ist.
     * Der Statuswechsel wird erst nach erfolgreichem Mailversand festgeschrieben.
     */
    public function decideRecord(mysqli $db, stdClass $input, callable $sendMail): array
    {
        $decision = $input->decision ?? null;
        if (!is_string($decision) || !isset(self::DECISION_STATES[$decision])) {
            throw new InvalidArgumentException('Ungültige Bewerbungsentscheidung.');
        }

        $record = $this->loadRecord($db, self::email($input->email ?? null));
        if ($record === null) {
            throw new ApplicationEditorException('Diese Bewerbung ist nicht verfügbar.', 404);
        }
        if (
            (int) $record['state'] !== self::SUBMITTED
            || !hash_equals($this->editorData($db, $record)['version'], $input->version)
        ) {
            self::conflict();
        }
        if (!filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Die Bewerbung hat keine gültige E-Mail-Adresse.');
        }

        if (!$db->begin_transaction()) {
            throw new RuntimeException('Bewerbungsentscheidung konnte nicht gestartet werden.');
        }
        $committed = false;
        try {
            if ($db->execute_query(
                'update vm_application a
                    join vm_application_states s on s.id = a.state and s.use_in_form = 1
                    set a.state = ?, a.last_updated_by = getSessionUser()
                    where a.email = ? and a.state = ? and cast(a.form as binary) = cast(? as binary)',
                [self::DECISION_STATES[$decision], $record['email'], self::SUBMITTED, $record['form']]
            ) !== true) {
                throw new RuntimeException('Bewerbungsstatus konnte nicht gesetzt werden.');
            }
            if ($db->affected_rows !== 1) {
                self::conflict();
            }

            // Keep the row locked until the mail outcome is known so competing decisions cannot send twice.
            try {
                $sendMail($record['email'], $decision);
            } catch (Exception $e) {
                App::logger('VoteManagerApplication')->error('E-Mail zur Bewerbungsentscheidung fehlgeschlagen.', [
                    'errorType' => $e::class,
                    'code' => $e->getCode(),
                    'line' => $e->getLine(),
                ]);
                throw new ApplicationEditorException('Die E-Mail konnte nicht versendet werden. Der Bewerbungsstatus wurde nicht geändert.', 502);
            }
            if (!$db->commit()) {
                throw new RuntimeException('Bewerbungsentscheidung konnte nicht gespeichert werden.');
            }
            $committed = true;
            return [];
        } finally {
            if (!$committed && !$db->rollback()) {
                throw new RuntimeException('Bewerbungsentscheidung konnte nicht zurückgerollt werden.');
            }
        }
    }

    /** Wählt die Texte für die getroffene Entscheidung und verschickt die Nachricht an die gespeicherte Adresse. */
    public static function sendDecisionMail(string $email, string $decision): void
    {
        self::sendTemplateMail($email, self::decisionText('mail/' . $decision . '/subject'), 'vm-application-decision-mail', [
            'greeting' => self::decisionText('mail/greeting'),
            'message' => self::decisionText('mail/' . $decision . '/message'),
            'closing' => self::decisionText('mail/closing'),
        ]);
    }

    /** Rendert die Mailvorlage und versendet sie mit dem konfigurierten Absender. */
    public static function sendTemplateMail(string $email, string $subject, string $template, array $data): void
    {
        $db = App::get('session')->getDB();
        $from = App::configuration('mail', 'force_mail_from', null)
            ?? $db->singleValue("select smtp_user v from mail_config where id = 'default'", [], 'v');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Keine gültige Absenderadresse konfiguriert.');
        }
        $html = (new PUG2($db))->render($template, $data);
        if (trim($html) === '') {
            throw new RuntimeException('Die E-Mail-Vorlage ist leer.');
        }
        PugMail::send([
            'mailfrom' => $from,
            'mailto' => $email,
            'mailsubject' => $subject,
            'mailbody' => $html,
        ]);
    }

    /**
     * Validiert bearbeitbare Felder und Pflichtangaben und speichert nur tatsächlich geänderte Werte im Formular-JSON.
     * Ein erneuter Abgleich von Freigabe, Status und gespeichertem Formular verhindert verlorene Änderungen.
     */
    public function saveRecord(mysqli $db, stdClass $input): array
    {
        $record = $this->loadRecord($db, self::email($input->email ?? null));
        App::logger('VMApplication')->warning('saveRecord');

        if ($record === null) {
            throw new ApplicationEditorException('Diese Bewerbung ist nicht verfügbar.', 404);
        }
        if (!($this->canEdit)($record)) {
            self::conflict();
        }

        $data = $this->editorData($db, $record);
        App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
        if (!hash_equals($data['version'], $input->version)) {
            App::logger('VMApplication')->warning('conflict');

            self::conflict();
        }
        App::logger('VMApplication')->warning('saveRecord ' . __LINE__);

        $form = self::decodeForm($record['form']);
        App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
        $changes = new stdClass();
        $editable = array_column(array_filter($data['fields'], static fn($field) => $field['editable']), null, 'field_name');
        App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
        foreach ($input->changes as $name => $value) {
            if (!isset($editable[$name])) {
                App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
                throw new ApplicationEditorException('Die Anfrage enthält ein nicht bearbeitbares Feld.', 403);
            }
            App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
            $value = self::validateValue($db, $editable[$name], $value);
            App::logger('VMApplication')->warning('saveRecord ' . __LINE__);
            if (($form->$name ?? null) !== $value) {
                $changes->$name = $form->$name = $value;
            }
        }

        App::logger('VMApplication')->warning(__LINE__);

        foreach ($editable as $name => $field) {
            $value = $form->$name ?? null;
            if ($field['required'] && ($value === null || (is_string($value) && trim($value) === ''))) {
                throw new InvalidArgumentException('Pflichtfeld fehlt: ' . $field['field_label']);
            }
        }
        App::logger('VMApplication')->warning(__LINE__);
        if (get_object_vars($changes) === []) {
            return [];
        }
        App::logger('VMApplication')->warning(__LINE__);

        // Check the state and the exact snapshot again in the update to prevent lost writes.
        if ($db->execute_query(
            'update vm_application a ' . $this->releasedJoin() . '
                set 
                    a.form = json_merge_patch(a.form, convert(cast(? as binary) using utf8mb4)),
                    a.last_updated_by = getSessionUser()

                where a.email = ? and a.state = ? and cast(a.form as binary) = cast(? as binary)',
            [json_encode($changes, JSON_THROW_ON_ERROR), $record['email'], $record['state'], $record['form']]
        ) !== true) {
            throw new RuntimeException('Bewerbung konnte nicht gespeichert werden: ' . $db->errno);
        }
        if ($db->affected_rows !== 1) {
            self::conflict();
        }
        return [];
    }

    /** Prüft den Stringwert gegen den Feldtyp; ob ein leerer Wert zulässig ist, prüft die Pflichtfeldlogik separat. */
    private static function validateValue(mysqli $db, array $field, mixed $value): string
    {
        $valid = is_string($value) && ($value === '' || match ($field['field_type']) {
            'text', 'langtext' => true,
            'number' => is_numeric($value) && is_finite((float) $value),
            'date' => preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date) === 1
                && checkdate((int) $date[2], (int) $date[3], (int) $date[1]),
            'url' => (!str_contains($value, '://') || preg_match('~^https?://~i', $value))
                && filter_var(preg_match('~^https?://~i', $value) ? $value : 'https://' . $value, FILTER_VALIDATE_URL) !== false,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'boolean' => $value === '0' || $value === '1',
            default => str_starts_with($field['field_type'], 'combobox_')
                && self::hasDsComboboxValue($db, $field['field_type'], $value),
        });

        if (!$valid) {
            throw new InvalidArgumentException('Ungültiger Wert für: ' . $field['field_label']);
        }
        return $value;
    }

    /** Prüft die Auswahl anhand der registrierten DS-Combobox und vergleicht die zurückgegebene ID exakt. */
    private static function hasDsComboboxValue(mysqli $db, string $xtype, string $value): bool
    {
        $dropdown = self::select(
            $db,
            "select c.table_name, lower(d.idfield) as idfield
            from view_ds_combobox c
            join ds_dropdownfields d on d.table_name = c.table_name and d.name = c.name
            where binary concat('combobox_', c.table_name, '_', lower(c.name)) = ?",
            [$xtype]
        )->fetch_assoc();
        if ($dropdown === null) {
            return false;
        }

        $idField = $dropdown['idfield'];
        $result = DSReadRoute::read(App::get('session')->getDB(), $dropdown['table_name'], [
            'filter' => [['property' => $idField, 'operator' => '=', 'value' => $value]],
            'count' => 0,
            'limit' => 1,
        ]);
        $id = $result['data'][0][$idField] ?? null;
        return (is_string($id) || is_int($id)) && (string) $id === $value;
    }

    /** Meldet einen Konflikt mit HTTP 409, wenn Datenstand oder Freigabe nicht mehr passen. */
    private static function conflict(): never
    {
        throw new ApplicationEditorException('Die Bewerbung oder Freigabe wurde geändert. Bitte öffnen Sie die Bewerbung erneut.', 409);
    }
}
