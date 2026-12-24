<?php

namespace Tualo\Office\Basic {
    class Route
    {
        public static array $routes = [];
        public static array $dsSubScopes = [];
        public static bool $dsRead = false;

        public static function add(string $path, callable $handler, array $methods, bool $session, array $inputs = [], string $scope = 'basic'): void
        {
            self::$routes[$methods[0] . ' ' . $path] = [$session, $scope];
        }

        public static function canAccessByScope(string $scope): bool
        {
            return $scope === 'ds.read' && self::$dsRead;
        }

        public static function getUserSubScopes(string $scope): array
        {
            return self::$dsSubScopes;
        }
    }

    abstract class Scope
    {
        public static function identifier(): string
        {
            return static::$identifier;
        }
    }

    class RouteWrapper {}

    class TualoApplication
    {
        public static \mysqli $db;

        public static function logger(string $name): object
        {
            return new class {
                public function warning(mixed ...$args): void {}
                public function error(mixed ...$args): void {}
            };
        }

        public static function get(string $key): object
        {
            return new class {
                public function getDB(): \mysqli
                {
                    return TualoApplication::$db;
                }
            };
        }
    }
}

namespace Tualo\Office\DS {
    class DSReadRoute
    {
        public static function read(\mysqli $db, string $table, array $request): array
        {
            [$filter] = $request['filter'];
            \expect($table === 'stimmzettel' && $filter['property'] === 'id',
                'Combobox metadata must select the configured dataset and ID field');
            if ($filter['operator'] === 'in') {
                \expect($filter['value'] === ['007'] && $request['limit'] === 1,
                    'Excel loads each selected ID only once and keeps leading zeros');
                return ['data' => [['id' => '007', 'name' => '=Industrie']]];
            }
            \expect($filter['operator'] === '=', 'Combobox validation uses exact ID equality');
            return ['data' => $db->execute_query('select id from available_ballots where id = ?', [$filter['value']])
                ->fetch_all(MYSQLI_ASSOC)];
        }
    }
}

namespace {
    use Tualo\Office\Basic\Route;
    use Tualo\Office\Basic\TualoApplication;
    use Tualo\Office\VoteManagerApplication\ApplicationEditorException;
    use Tualo\Office\VoteManagerApplication\Routes\Applications;

    require __DIR__ . '/../src/Scopes/ApplicationReadScope.php';
    require __DIR__ . '/../src/Scopes/ApplicationWriteScope.php';
    require __DIR__ . '/../../ds/src/Scopes/DSReadScope.php';
    require __DIR__ . '/../src/ApplicationEditorException.php';
    require __DIR__ . '/../src/ApplicationEditor.php';
    require __DIR__ . '/../src/Routes/Applications.php';

    function expect(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $port = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
    if (!$port) {
        throw new RuntimeException('Usage: php tests/application-editor.php <disposable MariaDB port>');
    }
    $db = new mysqli('127.0.0.1', 'root', '', 'vm_editor_test', $port);
    $db->set_charset('utf8mb4');
    TualoApplication::$db = $db;
    $db->query('create temporary table ds_dropdownfields (table_name varchar(128), name varchar(100), idfield varchar(100))');
    $db->query('create temporary table view_ds_combobox (table_name varchar(128), name varchar(100))');
    $db->query('create temporary table available_ballots (id int primary key)');
    $db->query("insert into ds_dropdownfields values ('stimmzettel', 'id', 'id'), ('unregistered', 'id', 'id')");
    $db->query("insert into view_ds_combobox values ('stimmzettel', 'id')");
    $db->query('insert into available_ballots values (7)');
    $db->query('create temporary table vm_application_states (id int primary key, name varchar(100), use_in_form int not null default 0)');
    $db->query('create temporary table vm_application (
        email varchar(255) primary key, state int, form json not null,
        last_updated_by varchar(255), created_at timestamp default current_timestamp(),
        updated_at timestamp default current_timestamp() on update current_timestamp()
    ) engine=InnoDB');
    $db->query('create temporary table vm_application_fields_types (field_type varchar(255) primary key)');
    $db->query('create temporary table vm_application_fields (
        field_name varchar(255) primary key, field_label varchar(255), field_type varchar(255),
        field_section varchar(255), field_required int, field_backend_visible int, field_backend_editable int, sort_order int,
        field_list_visible boolean not null default 0, field_list_filter boolean not null default 0
    )');
    $db->query("insert into vm_application_states values (1, 'Eingereicht', 1), (2, 'Angenommen', 0), (3, 'Abgelehnt', 0)");
    $db->query("insert into vm_application_fields_types values
        ('text'), ('boolean'), ('date'), ('combobox_stimmzettel_id'), ('combobox_unregistered_id')");
    $db->query("insert into vm_application_fields
        (field_name, field_label, field_type, field_section, field_required, field_backend_visible, field_backend_editable, sort_order) values
        ('name', 'Name', 'text', 'Person', 1, 1, 1, 0),
        ('birthday', 'Geburtstag', 'date', 'Person', 0, 1, 1, 1),
        ('flag', 'Merkmal', 'boolean', 'Person', 1, 1, 1, 2),
        ('frozen', 'Geschützt', 'text', null, 0, 1, 0, 3),
        ('hidden', 'Verborgen', 'text', null, 0, 0, 1, 4),
        ('ballot', 'Stimmzettel', 'combobox_stimmzettel_id', null, 0, 1, 1, 5),
        ('unregistered', 'Unbekannte Auswahl', 'combobox_unregistered_id', null, 0, 1, 1, 6)");
    $email = 'a@example.invalid';
    $form = '{"name":"Vorher","flag":"1","hidden":"intern","frozen":"fix","other":{"n":18446744073709551615}}';
    $db->execute_query('insert into vm_application (email, state, form) values (?, 1, ?), (?, 2, ?)',
        [$email, $form, 'b@example.invalid', '{}']);
    $editor = (new ReflectionMethod(Applications::class, 'editor'))->invoke(null);
    $call = static function (string $method, mixed ...$args) use ($editor): mixed {
        if (in_array($method, ['listRecords', 'exportRecords'], true)) {
            $args[] = $_GET;
        }
        try {
            return $editor->$method(...$args);
        } catch (ApplicationEditorException $e) {
            return ['status' => $e->getCode()];
        }
    };

    Applications::register();
    expect((Route::$routes['get /votemanager-application/record'] ?? null) === [true, 'votemanager-application.read'], 'Read requires session and scope');
    expect((Route::$routes['get /votemanager-application/export'] ?? null) === [true, 'votemanager-application.read'], 'Export requires the same access as the list');
    expect((Route::$routes['get /votemanager-application/history'] ?? null) === [true, 'votemanager-application.read'], 'History requires the same access as the list');
    expect((Route::$routes['get /votemanager-application/pdf$'] ?? null) === [true, 'votemanager-application.read'], 'PDF requires the same access as the list');
    expect((Route::$routes['post /votemanager-application/record'] ?? null) === [true, 'votemanager-application.write'], 'Write requires session and scope');
    expect((Route::$routes['post /votemanager-application/decision'] ?? null) === [true, 'votemanager-application.write'], 'Decision requires session and write scope');
    $_GET = ['search' => 'example', 'start' => '0'];
    $db->query('create temporary table ds_access (table_name varchar(100), role varchar(100), `read` boolean)');
    $db->query('create temporary table view_session_groups (`group` varchar(100))');
    $db->query("insert into ds_access values ('mail_inbox', 'inbox-reader', 1)");
    expect(!$call('canReadInbox', $db), 'Inbox indicator requires DS read access');
    $list = $call('listRecords', $db, false);
    expect($list['total'] === 1 && array_column($list['data'], 'email') === [$email]
        && $list['data'][0]['state'] === 'Eingereicht', 'Only enabled records are listed');
    expect($list['data'][0]['has_inbox_mail'] === 0, 'Without permission the list does not query the inbox');
    $db->query("insert into view_session_groups values ('inbox-reader')");
    expect($call('canReadInbox', $db), 'Inbox readers may see matching messages');
    $db->query('create temporary table mail_inbox (from_address varchar(255) character set utf8mb4 collate utf8mb4_unicode_ci, index (from_address))');
    $db->query("insert into mail_inbox values ('aa@example.invalid'), ('prefix-a@example.invalid')");
    expect($call('listRecords', $db, true)['data'][0]['has_inbox_mail'] === 0, 'Partial sender addresses do not match');
    $db->query("insert into mail_inbox values ('A@example.invalid'), ('a@example.invalid')");
    $matched = $call('listRecords', $db, true);
    expect($matched['total'] === 1 && count($matched['data']) === 1
        && $matched['data'][0]['has_inbox_mail'] === 1, 'Matching messages show one indicator without duplicating a record');
    expect($matched['metaData']['listColumns'] === [] && (array) $matched['data'][0]['formValues'] === [], 'Extra columns are opt-in');
    $db->query("update vm_application_fields set field_list_visible = 1, field_list_filter = field_name <> 'birthday'
        where field_name in ('name', 'birthday', 'hidden')");
    $_GET['filter'] = '[{"property":"form_name","operator":"like","value":"ORH"}]';
    $filtered = $call('listRecords', $db, true);
    expect($filtered['total'] === 1 && array_column($filtered['metaData']['listColumns'], 'dataIndex') === ['form_name', 'form_birthday']
        && (array) $filtered['data'][0]['formValues'] === ['form_name' => 'Vorher', 'form_birthday' => null],
        'Filter matches the displayed JSON value case-insensitively; missing fields are empty and hidden fields stay hidden');
    $_GET['start'] = 1;
    $next = $call('listRecords', $db, true);
    expect($next['total'] === 1 && $next['data'] === [], 'The count uses the same filter before paging');
    $_GET['start'] = 0;
    $_GET['filter'] = '[{"property":"form_name","operator":"like","value":"nicht vorhanden"}]';
    expect($call('listRecords', $db, true)['total'] === 0, 'Non-matching records are excluded from the count');
    foreach (['form_hidden', 'form_birthday', 'form_unknown'] as $property) {
        $_GET['filter'] = json_encode([['property' => $property, 'value' => 'x']], JSON_THROW_ON_ERROR);
        try {
            $call('listRecords', $db, false);
            throw new RuntimeException('Unexpected acceptance of a non-filterable field');
        } catch (InvalidArgumentException $expected) {
        }
    }
    $db->query("update vm_application_fields set field_list_visible = 1, field_list_filter = 1 where field_name = 'ballot'");
    $db->query("insert into vm_application (email, state, form) values
        ('choices-07@example.invalid', 1, '{\"ballot\":\"07\"}'),
        ('choices-7@example.invalid', 1, '{\"ballot\":\"7\"}'),
        ('choices-70@example.invalid', 1, '{\"ballot\":\"70\"}'),
        ('choices-8@example.invalid', 1, '{\"ballot\":8}')");
    $_GET = ['search' => 'choices-', 'filter' => '[{"property":"form_ballot","operator":"in","value":[7,"8"]}]'];
    $list = $call('listRecords', $db, false);
    expect(array_column($list['metaData']['listColumns'], 'filterType', 'dataIndex') === [
        'form_name' => 'string', 'form_birthday' => null, 'form_ballot' => 'stimmzettel_id_searchlistfilter',
    ] && array_column($list['metaData']['listColumns'], 'renderer', 'dataIndex') === [
        'form_name' => null, 'form_birthday' => null, 'form_ballot' => 'ds_stimmzettel_id',
    ] && $list['total'] === 2 && array_column($list['data'], 'email') === ['choices-7@example.invalid', 'choices-8@example.invalid'],
        'DS filter uses the generated type and exact ID membership; leading zeros and substrings do not match');
    foreach ([
        ['property' => 'form_name', 'operator' => 'in', 'value' => [7]],
        ['property' => 'form_ballot', 'operator' => 'like', 'value' => '7'],
        ['property' => 'form_ballot', 'operator' => 'in', 'value' => [[7]]],
    ] as $invalid) {
        $_GET['filter'] = json_encode([$invalid], JSON_THROW_ON_ERROR);
        try {
            $call('listRecords', $db, false);
            throw new RuntimeException('Unexpected acceptance of an invalid DS filter');
        } catch (InvalidArgumentException $expected) {
        }
    }
    $db->query("delete from vm_application where locate('choices-', email) = 1");
    $_GET = [];
    expect($call('loadRecord', $db, 'b@example.invalid') === null, 'Disabled record cannot be opened');
    $data = $call('editorData', $db, $call('loadRecord', $db, $email));
    expect(array_column($data['fields'], 'field_name') === ['name', 'birthday', 'flag', 'frozen', 'ballot', 'unregistered'], 'Hidden fields excluded, order preserved');
    expect($data['fields'][3]['editable'] === false && !$data['canWrite'], 'Read-only data is marked');
    $save = static fn(array $changes) => $call('saveRecord', $db, (object) [
        'email' => $email, 'version' => $data['version'], 'changes' => (object) $changes,
    ]);
    foreach (['hidden', 'frozen', 'other'] as $name) {
        expect($save([$name => 'update']) === ['status' => 403], 'Uneditable change rejected');
    }
    foreach ([['name' => ' '], ['birthday' => '2025-02-29'], ['ballot' => '8'], ['ballot' => '07'],
        ['ballot' => ['7']], ['unregistered' => '7']] as $invalid) {
        try {
            $save($invalid);
            throw new RuntimeException('Invalid field accepted');
        } catch (InvalidArgumentException) {
        }
    }
    expect($save(['name' => 'Neu', 'flag' => '0', 'ballot' => '7']) === [], 'Valid changes saved, including false and a DS ID');
    $saved = $call('loadRecord', $db, $email);
    $decoded = json_decode($saved['form'], true, flags: JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);
    expect($decoded === ['name' => 'Neu', 'flag' => '0', 'hidden' => 'intern', 'frozen' => 'fix',
        'other' => ['n' => '18446744073709551615'], 'ballot' => '7'], 'JSON patch preserves unrelated fields and precision');
    expect((int) $saved['state'] === 1, 'Save did not change status');
    expect($save(['name' => 'Veraltet']) === ['status' => 409], 'Stale writes are rejected');
    $latest = $call('editorData', $db, $saved);
    expect($call('saveRecord', $db, (object) [
        'email' => $email, 'version' => $latest['version'], 'changes' => (object) ['ballot' => ''],
    ]) === [], 'Optional DS value can be cleared');
    $db->query('update vm_application_states set use_in_form = 0 where id = 1');
    expect($save(['name' => 'Gesperrt']) === ['status' => 404], 'Revoked record cannot be saved');

    $db->query('update vm_application_states set use_in_form = 1 where id = 1');
    $db->query("insert into vm_application (email, state, form) values ('reject@example.invalid', 1, '{}')");
    $sent = [];
    $notify = static function (string $recipient, string $decision) use (&$sent): void {
        $sent[] = [$recipient, $decision];
    };
    $decide = static fn(string $address, string $version, string $decision, callable $send) => $call('decideRecord', $db, (object) [
        'email' => $address, 'version' => $version, 'decision' => $decision,
    ], $send);
    $current = static fn(string $address) => $db->execute_query('select state, last_updated_by from vm_application where email = ?', [$address])->fetch_assoc();
    $version = static fn(string $address) => $call('editorData', $db, $call('loadRecord', $db, $address))['version'];
    expect($decide($email, $data['version'], 'accept', $notify) === ['status' => 409]
        && $sent === [], 'Stale decision never sends mail');
    try {
        $decide($email, $version($email), '2', $notify);
        throw new RuntimeException('Raw status accepted as decision');
    } catch (InvalidArgumentException) {
    }
    $acceptVersion = $version($email);
    $before = $current($email);
    expect($decide($email, $acceptVersion, 'accept', static function (): void {
        throw new RuntimeException('Simulated mail failure');
    }) === ['status' => 502]
        && $current($email) === $before, 'Failed delivery rolls back status and audit fields');
    expect($decide($email, $acceptVersion, 'accept', $notify) === []
        && $current($email) === ['state' => 2, 'last_updated_by' => 'test-user'], 'Acceptance records status and actor');
    $db->query('update vm_application_states set use_in_form = 1 where id = 2');
    expect($decide($email, $version($email), 'reject', $notify) === ['status' => 409],
        'Exposing an accepted status does not allow a second decision');
    $rejected = 'reject@example.invalid';
    expect($decide($rejected, $version($rejected), 'reject', $notify) === []
        && $current($rejected)['state'] === 3, 'Rejection records status 3');
    expect($sent === [[$email, 'accept'], [$rejected, 'reject']], 'Only confirmed server-side transitions notify the stored address');
    if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
        $db->query('create temporary table view_ds_renderer
            (table_name varchar(128), name varchar(100), idfield varchar(100), displayfield varchar(100))');
        $db->query("insert into view_ds_renderer values ('stimmzettel', 'id', 'id', 'name')");
        $db->query("insert into ds_access values ('stimmzettel', 'inbox-reader', 1)");
        Route::$dsRead = true;
        Route::$dsSubScopes = ['stimmzettel'];
        $form = '{"name":"Exporttreffer","frozen":"=1+1","hidden":"intern","unknown":"nicht exportieren","ballot":"007","unregistered":"008"}';
        for ($i = 1; $i <= 51; ++$i) {
            $db->execute_query('insert into vm_application (email, state, form) values (?, 1, ?)',
                [sprintf('export-%02d@example.invalid', $i), $form]);
        }
        $db->execute_query('insert into vm_application (email, state, form) values (?, 3, ?), (?, 1, ?), (?, 1, ?)',
            ['export-hidden@example.invalid', $form, 'export-nonmatch@example.invalid',
                '{"name":"Exporttreffer","ballot":"7"}', 'outside@example.invalid', $form]);
        $db->query('update vm_application_states set use_in_form = 0 where id = 3');
        $_GET = ['search' => 'export-', 'start' => '50',
            'filter' => '[{"property":"form_name","operator":"like","value":"treffer"},'
                . '{"property":"form_ballot","operator":"in","value":["007"]}]'];
        $file = tmpfile();
        try {
            fwrite($file, $call('exportRecords', $db));
            fflush($file);
            $workbook = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load(stream_get_meta_data($file)['uri']);
            $sheet = $workbook->getActiveSheet();
            expect($sheet->rangeToArray('A1:K1')[0] === [
                'email', 'state', 'created_at', 'updated_at', 'last_updated_by', 'Name', 'Geburtstag', 'Merkmal',
                'Geschützt', 'Stimmzettel', 'Unbekannte Auswahl',
            ], 'Export contains base fields without form and all visible field labels, including non-grid fields');
            expect($sheet->getHighestDataRow() === 52 && $sheet->getCell('A2')->getValue() === 'export-01@example.invalid'
                && $sheet->getCell('A52')->getValue() === 'export-51@example.invalid',
                'Export includes all matching pages and excludes rows outside the search, filters, and release rules');
            expect($sheet->getCell('I2')->getValue() === '=1+1' && $sheet->getCell('I2')->getDataType() === 's'
                && $sheet->getCell('J2')->getValue() === '=Industrie' && $sheet->getCell('J2')->getDataType() === 's'
                && $sheet->getCell('K2')->getValue() === '008', 'DS labels are literal text; unregistered values keep their IDs');
            $workbook->disconnectWorksheets();
            Route::$dsSubScopes = ['other'];
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $call('exportRecords', $db));
            fflush($file);
            $workbook = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load(stream_get_meta_data($file)['uri']);
            expect($workbook->getActiveSheet()->getCell('J2')->getValue() === '007',
                'The original ID is exported if the session cannot read the lookup table');
            $workbook->disconnectWorksheets();
        } finally {
            fclose($file);
        }
    } else {
        echo "XLSX checks skipped: load the Composer autoloader with php -d auto_prepend_file=/path/to/vendor/autoload.php.\n";
    }

    $db->query('drop temporary table vm_application');
    $db->query('create table vm_application (
        email varchar(255) primary key, state int, form json not null, last_updated_by varchar(255),
        created_at timestamp default current_timestamp(), updated_at timestamp default current_timestamp() on update current_timestamp()
    ) with system versioning');
    try {
        $db->query("set timestamp = unix_timestamp('2025-01-01 10:00:00')");
        $db->execute_query("insert into vm_application (email, state, form) values (?, 1, '{\"name\":\"Gelöscht\"}')", [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-02 10:00:00')");
        $db->execute_query('delete from vm_application where email = ?', [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-03 10:00:00')");
        $db->execute_query("insert into vm_application (email, state, form, last_updated_by)
            values (?, 1, '{\"name\":\"Vorher\",\"birthday\":\"2000-01-01\",\"hidden\":\"privat\"}', ?)", [$email, $email]);
        $db->query("set timestamp = unix_timestamp('2025-01-04 10:00:00')");
        $db->execute_query("update vm_application set state = 2, form = '{\"name\":\"Nachher\",\"hidden\":\"privat\"}',
            last_updated_by = 'test-user' where email = ?", [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-05 10:00:00')");
        $db->execute_query("update vm_application set form = '{\"name\":\"Nachher\",\"hidden\":\"neu\"}',
            updated_at = updated_at where email = ?", [$email]);
        $history = $call('recordHistory', $db, $email)['events'];
        expect(count($history) === 2 && $history[0]['initial'] && !$history[1]['initial']
            && str_starts_with($history[0]['at'], '2025-01-03 10:00:00')
            && str_starts_with($history[1]['at'], '2025-01-04 10:00:00')
            && $history[1]['by'] === 'test-user', 'History is chronological and excludes revisions from an earlier lifecycle or without visible changes');
        $changes = array_column($history[1]['changes'], null, 'label');
        expect($changes['Status'] === ['label' => 'Status', 'before' => 'Eingereicht (1)', 'after' => 'Angenommen (2)']
            && $changes['Name'] === ['label' => 'Name', 'before' => 'Vorher', 'after' => 'Nachher']
            && $changes['Geburtstag']['before'] === '2000-01-01' && $changes['Geburtstag']['after'] === null
            && !isset($changes['Verborgen'], $changes['form']), 'History reports changes and removals, without hidden fields or raw JSON');
        $db->query("set timestamp = unix_timestamp('2025-01-06 10:00:00')");
        $db->execute_query('update vm_application set state = -1 where email = ?', [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-07 10:00:00')");
        $db->execute_query("update vm_application set state = 1, form = '{\"name\":\"Erneut eingereicht\",\"flag\":\"0\",\"hidden\":\"privat\"}' where email = ?", [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-08 10:00:00')");
        $db->execute_query("update vm_application set form = '{\"name\":\"Nachträglich korrigiert\",\"flag\":\"1\"}' where email = ?", [$email]);
        $db->query("set timestamp = unix_timestamp('2025-01-09 10:00:00')");
        $db->execute_query('update vm_application set state = 2 where email = ?', [$email]);

        $submitted = $call('recordPdfData', $db, $email, true);
        $current = $call('recordPdfData', $db, $email, false);
        $submittedFields = array_column(array_merge(...array_column($submitted['sections'], 'fields')), 'value', 'label');
        $currentFields = array_column(array_merge(...array_column($current['sections'], 'fields')), 'value', 'label');
        expect(str_starts_with($submitted['stand'], '2025-01-07 10:00:00') && $submitted['status'] === 'Eingereicht (1)'
            && $submittedFields['Name'] === 'Erneut eingereicht' && $submittedFields['Merkmal'] === 'Nein'
            && !isset($submittedFields['Verborgen']), 'PDF uses the latest entry into submitted state, not subsequent edits or hidden fields');
        expect(str_starts_with($current['stand'], '2025-01-09 10:00:00') && $current['status'] === 'Angenommen (2)'
            && $currentFields['Name'] === 'Nachträglich korrigiert' && $currentFields['Merkmal'] === 'Ja',
            'Current PDF uses the actual current version');
        $db->query("insert into vm_application (email, state, form) values ('never@example.invalid', 2, '{}')");
        expect($call('recordPdfData', $db, 'never@example.invalid', true) === ['status' => 404],
            'An acceptance without a recorded submission does not produce a submission PDF');
        $db->query('update vm_application_states set use_in_form = 0 where id = 2');
        expect($call('recordHistory', $db, $email) === ['status' => 404],
            'History is inaccessible when the current record is not released, even if a past version was released');
        expect($call('recordPdfData', $db, $email, true) === ['status' => 404]
            && $call('recordPdfData', $db, $email, false) === ['status' => 404],
            'Neither PDF is available once the current record is no longer released');
    } finally {
        $db->query('set timestamp = default');
        $db->query('drop table vm_application');
    }

    echo "Application editor checks passed.\n";
}
