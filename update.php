<?php

declare(strict_types=1);

/**
 * PowerClan - Aktualisierung einer bestehenden Installation (2.0 bis 2.3) auf 2.4
 *
 * Arbeitet nur ergänzend und lässt sich beliebig oft aufrufen: fehlende
 * Tabellen und Spalten werden aus powerclan.sql angelegt, nichts wird gelöscht
 * (auch die alte ICQ-Spalte bleibt). Was zu tun ist, zeigt die Seite vorher an;
 * gestartet wird die Aktualisierung nach Anmeldung als Superadmin.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 */

if (!is_file(__DIR__ . '/functions.inc.php') || !is_file(__DIR__ . '/powerclan.sql')) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>PowerClan-Aktualisierung</title></head><body>'
        . '<p>Es fehlen Dateien (functions.inc.php oder powerclan.sql). Bitte lade PowerClan 2.4 vollständig hoch.</p>'
        . '</body></html>';
    exit;
}
require_once __DIR__ . '/functions.inc.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (empty($_SESSION['update_csrf']) || !is_string($_SESSION['update_csrf'])) {
    $_SESSION['update_csrf'] = bin2hex(random_bytes(32));
}

// =============================================================================
// Hilfsfunktionen
// =============================================================================

if (!defined('PC_UPDATE_PURPOSES')) {
    /** Kurze Erklärung neuer Tabellen und Spalten für die Anzeige. */
    define('PC_UPDATE_PURPOSES', [
        'pc_login_attempts' => 'Schutz vor dem Durchprobieren von Passwörtern',
        'pc_config.leagues' => 'eigene Ligen',
        'pc_config.mail_from' => 'Absender-Adresse für Mails',
        'pc_members.discord' => 'Discord statt ICQ',
        'pc_members.show_email' => 'E-Mail-Adresse öffentlich zeigen',
        'pc_members.pw_changed' => 'Abmelden anderer Geräte nach Passwortwechsel',
        'pc_members.realname' => 'echter Name',
        'pc_wars.time:bigint' => 'Termine nach dem 19.01.2038',
        'pc_news.time:bigint' => 'Datum nach dem 19.01.2038',
    ]);
}

if (!function_exists('pc_update_page')) {
    /** Gibt eine vollständige Seite der Aktualisierung aus. */
    function pc_update_page(string $title, string $body): void
    {
        echo '<!DOCTYPE html>' . "\n"
            . '<html lang="de">' . "\n"
            . '<head>' . "\n"
            . '    <meta charset="UTF-8">' . "\n"
            . '    <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
            . '    <meta name="robots" content="noindex">' . "\n"
            . '    <title>' . e($title) . ' – PowerClan</title>' . "\n"
            . '    <link rel="stylesheet" href="assets/bootstrap-5.3.3/css/bootstrap.min.css">' . "\n"
            . '    <link rel="stylesheet" href="powerclan.css">' . "\n"
            . '</head>' . "\n"
            . '<body class="bg-body-tertiary d-flex flex-column min-vh-100">' . "\n"
            . '<nav class="navbar navbar-dark bg-dark mb-4" aria-label="Aktualisierung">' . "\n"
            . '    <div class="container">' . "\n"
            . '        <span class="navbar-brand fw-semibold">PowerClan-Aktualisierung</span>' . "\n"
            . '        <span class="badge text-bg-secondary">Version ' . e(PC_VERSION) . '</span>' . "\n"
            . '    </div>' . "\n"
            . '</nav>' . "\n"
            . '<main class="container flex-grow-1 pb-5">' . "\n"
            . '    <div class="card shadow-sm mx-auto" style="max-width: 820px"><div class="card-body">' . "\n"
            . $body . "\n"
            . '    </div></div>' . "\n"
            . '</main>' . "\n"
            . '<footer class="border-top bg-body py-3">' . "\n"
            . '    <div class="container text-center text-body-secondary small">' . "\n"
            . '        PowerClan &copy; Copyright 2001-2026 by' . "\n"
            . '        <a class="link-secondary" href="https://www.powerscripts.org" target="_blank" rel="noopener noreferrer">PowerScripts</a>' . "\n"
            . '    </div>' . "\n"
            . '</footer>' . "\n"
            . '</body>' . "\n"
            . '</html>' . "\n";
    }

    /**
     * Tabellen und Spalten aus powerclan.sql.
     *
     * @return array<string, array{create: string, columns: array<string, string>}>
     */
    function pc_update_schema(string $sql): array
    {
        $schema = [];
        preg_match_all('/CREATE TABLE\s+(\w+)\s*\((.*?)\)\s*ENGINE[^;]*;/is', $sql, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $columns = [];
            foreach (preg_split('/\R/', $match[2]) ?: [] as $line) {
                $line = rtrim(trim($line), ',');
                if ($line === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FOREIGN)\b/i', $line)) {
                    continue;
                }
                $columns[strtolower((string) strtok($line, " \t"))] = $line;
            }
            $schema[strtolower($match[1])] = ['create' => trim($match[0], " \t\n\r;"), 'columns' => $columns];
        }

        return $schema;
    }

    /**
     * Spalten einer vorhandenen Tabelle.
     *
     * @return array<string, array{type: string, null: string, default: string|null}>
     */
    function pc_update_db_columns(mysqli $conn, string $table): array
    {
        $columns = [];
        $result = $conn->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`');
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $columns[strtolower((string) $row['Field'])] = [
                    'type' => strtolower((string) $row['Type']),
                    'null' => (string) $row['Null'],
                    'default' => $row['Default'] === null ? null : (string) $row['Default'],
                ];
            }
            $result->free();
        }

        return $columns;
    }

    /** Vorschlag für die Adresse der Clanseite aus der aufgerufenen Adresse. */
    function pc_update_suggest_url(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '';
        if ($host === '') {
            return '';
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/update.php'))), '/');

        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
    }

    /**
     * Ermittelt, was für den Stand 2.4 fehlt. Jede Aufgabe ist für sich
     * wiederholbar; nach einem vollständigen Lauf ist die Liste leer.
     *
     * @param array<string, array{create: string, columns: array<string, string>}> $schema
     * @return array{error: string|null, tasks: list<array{label: string, run: Closure(mysqli): void}>, notes: list<string>}
     */
    function pc_update_plan(mysqli $conn, array $schema, string $lockFile, string $suggestedUrl): array
    {
        $tables = [];
        $result = $conn->query("SHOW TABLE STATUS LIKE 'pc\\_%'");
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $tables[strtolower((string) $row['Name'])] = strtolower((string) ($row['Collation'] ?? ''));
            }
            $result->free();
        }
        if (!isset($tables['pc_config'], $tables['pc_members'])) {
            return [
                'error' => 'In dieser Datenbank gibt es keine PowerClan-Tabellen. Für eine neue Installation rufe <code>install.php</code> auf.',
                'tasks' => [],
                'notes' => [],
            ];
        }

        $tasks = [];
        $notes = [];
        $addedColumns = [];

        foreach ($schema as $table => $definition) {
            if (!isset($tables[$table])) {
                $create = $definition['create'];
                $purpose = PC_UPDATE_PURPOSES[$table] ?? '';
                $tasks[] = [
                    'label' => 'Tabelle ' . $table . ' anlegen' . ($purpose !== '' ? ' (' . $purpose . ')' : ''),
                    'run' => static function (mysqli $c) use ($create): void {
                        $c->query($create);
                    },
                ];
                continue;
            }

            $existing = pc_update_db_columns($conn, $table);
            $defaults = [];
            foreach ($definition['columns'] as $column => $columnSql) {
                if (!isset($existing[$column])) {
                    $addedColumns[] = $table . '.' . $column;
                    $purpose = PC_UPDATE_PURPOSES[$table . '.' . $column] ?? '';
                    $tasks[] = [
                        'label' => 'Spalte ' . $table . '.' . $column . ' ergänzen' . ($purpose !== '' ? ' (' . $purpose . ')' : ''),
                        'run' => static function (mysqli $c) use ($table, $columnSql): void {
                            $c->query('ALTER TABLE ' . $table . ' ADD COLUMN ' . $columnSql);
                        },
                    ];
                    continue;
                }
                // Zahlenspalten, die 2.4 als bigint führt (Zeitstempel nach dem 19.01.2038)
                if (
                    preg_match('/^\S+\s+bigint\b/i', $columnSql)
                    && preg_match('/^(tiny|small|medium)?int\b/', $existing[$column]['type'])
                ) {
                    $purpose = PC_UPDATE_PURPOSES[$table . '.' . $column . ':bigint'] ?? '';
                    $tasks[] = [
                        'label' => 'Spalte ' . $table . '.' . $column . ' auf bigint erweitern' . ($purpose !== '' ? ' (' . $purpose . ')' : ''),
                        'run' => static function (mysqli $c) use ($table, $columnSql): void {
                            $c->query('ALTER TABLE ' . $table . ' MODIFY ' . $columnSql);
                        },
                    ];
                    continue;
                }
                // Vorgabewert nachtragen, wo 2.4 einen kennt und die alte Spalte keinen hat
                if (
                    $existing[$column]['default'] === null
                    && $existing[$column]['null'] === 'NO'
                    && preg_match("/\\bDEFAULT\\s+('(?:[^'\\\\]|\\\\.)*'|[0-9]+)/i", $columnSql, $default)
                ) {
                    $defaults[$column] = $default[1];
                }
            }
            if ($defaults !== []) {
                $tasks[] = [
                    'label' => 'Vorgabewerte für nicht mehr genutzte Spalten setzen (' . $table . ': ' . implode(', ', array_keys($defaults)) . ')',
                    'run' => static function (mysqli $c) use ($table, $defaults): void {
                        foreach ($defaults as $column => $value) {
                            $c->query('ALTER TABLE ' . $table . ' ALTER COLUMN ' . $column . ' SET DEFAULT ' . $value);
                        }
                    },
                ];
            }

            // PowerClan 2.0 speicherte Passwörter in varchar(25); sichere Hashes brauchen mehr Platz
            if ($table === 'pc_members' && isset($existing['password'])
                && preg_match('/^(?:var)?char\((\d+)\)/', $existing['password']['type'], $length) && (int) $length[1] < 255) {
                $tasks[] = [
                    'label' => 'Spalte pc_members.password auf 255 Zeichen erweitern (für sichere Passwort-Hashes)',
                    'run' => static function (mysqli $c): void {
                        $c->query('ALTER TABLE pc_members MODIFY password varchar(255) NOT NULL');
                    },
                ];
            }
        }

        // Ligen: Vorgabe plus alle Ligen, die in den Clanwars vorkommen
        if (in_array('pc_config.leagues', $addedColumns, true) && isset($tables['pc_wars'])) {
            $leagues = PC_DEFAULT_LEAGUES;
            $result = $conn->query("SELECT league, COUNT(*) AS n FROM pc_wars WHERE TRIM(league) <> '' GROUP BY league ORDER BY n DESC, league");
            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $league = trim((string) $row['league']);
                    if (!in_array($league, $leagues, true) && mb_strlen(implode("\n", [...$leagues, $league])) <= 1000) {
                        $leagues[] = $league;
                    }
                }
                $result->free();
            }
            $leagueText = implode("\n", $leagues);
            $tasks[] = [
                'label' => 'Ligen in die Konfiguration übernehmen: ' . implode(', ', $leagues),
                'run' => static function (mysqli $c) use ($leagueText): void {
                    $stmt = db_prepare($c, 'UPDATE pc_config SET leagues = ?');
                    $stmt->bind_param('s', $leagueText);
                    $stmt->execute();
                    $stmt->close();
                },
            ];
        }

        // Adresse der Clanseite: leer oder noch die alte Vorgabe powerscripts.org
        $result = $conn->query('SELECT url FROM pc_config WHERE id = 1');
        $currentUrl = $result instanceof mysqli_result ? (string) ($result->fetch_row()[0] ?? '') : '';
        $oldDefault = preg_match('~^https?://(www\.)?powerscripts\.org/?$~i', trim($currentUrl)) === 1;
        if ($suggestedUrl !== '' && (trim($currentUrl) === '' || $oldDefault)) {
            $tasks[] = [
                'label' => $oldDefault
                    ? 'Adresse der Clanseite von der alten Vorgabe ' . trim($currentUrl) . ' auf ' . $suggestedUrl . ' umstellen'
                    : 'Adresse der Clanseite eintragen: ' . $suggestedUrl,
                'run' => static function (mysqli $c) use ($suggestedUrl): void {
                    $stmt = db_prepare($c, 'UPDATE pc_config SET url = ? WHERE id = 1');
                    $stmt->bind_param('s', $suggestedUrl);
                    $stmt->execute();
                    $stmt->close();
                },
            ];
        }

        // install.lock sperrt den Installer (Installationen vor 2.3 haben keine)
        if (!is_file($lockFile)) {
            $tasks[] = [
                'label' => 'Datei install.lock anlegen (sperrt den Installer)',
                'run' => static function (mysqli $c) use ($lockFile): void {
                    if (file_put_contents($lockFile, 'PowerClan aktualisiert auf ' . PC_VERSION . ' am ' . date('c') . "\n", LOCK_EX) === false) {
                        throw new RuntimeException('install.lock konnte nicht angelegt werden (keine Schreibrechte). Lösche install.php per FTP.');
                    }
                },
            ];
        }

        $foreign = array_keys(array_filter($tables, static fn (string $collation): bool => $collation !== '' && !str_starts_with($collation, 'utf8mb4')));
        if ($foreign !== []) {
            $notes[] = 'Die Tabellen ' . implode(', ', $foreign) . ' nutzen noch einen älteren Zeichensatz. update.php stellt ihn nicht um, '
                . 'weil das bei falsch gespeicherten Umlauten Daten verändern kann. Neue Tabellen legt es mit utf8mb4 an.';
        }

        return ['error' => null, 'tasks' => $tasks, 'notes' => $notes];
    }

    /** Prüft die Anmeldedaten eines Superadmins (auch alte Base64-Passwörter aus 2.0). */
    function pc_update_verify_superadmin(mysqli $conn, string $email, string $password): bool
    {
        if ($email === '' || $password === '') {
            return false;
        }
        $stmt = db_prepare($conn, 'SELECT password, superadmin FROM pc_members WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $ok = false;
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $stored = (string) $row['password'];
                $matches = str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2')
                    ? password_verify($password, $stored)
                    : $stored !== '' && hash_equals($stored, base64_encode($password));
                if ($matches && $row['superadmin'] === 'YES') {
                    $ok = true;
                }
            }
        }
        $stmt->close();

        return $ok;
    }

    /** Kasten „update.php jetzt löschen“. */
    function pc_update_delete_box(string $self): string
    {
        $installHint = is_file(__DIR__ . '/install.php')
            ? '<p>Auch <code>install.php</code> liegt noch auf dem Server. Sie ist durch <code>install.lock</code> gesperrt, '
                . 'wird aber nicht mehr gebraucht – lösche sie ebenfalls (per FTP).</p>'
            : '';

        return '<div class="alert alert-warning border-2 p-4 mt-4" role="alert">'
            . '<h2 class="h4 alert-heading">update.php jetzt löschen</h2>'
            . '<p>Die Datei <code>update.php</code> wird nicht mehr gebraucht. Lösche sie, damit sie niemand später aufruft. '
            . 'Der Knopf versucht, sie für Dich zu löschen.</p>'
            . $installHint
            . '<form action="' . e($self) . '" method="post" class="mb-0">'
            . '<input type="hidden" name="csrf_token" value="' . e((string) $_SESSION['update_csrf']) . '">'
            . '<input type="hidden" name="action" value="delete">'
            . '<button id="pcUpdateDelete" type="submit" class="btn btn-danger btn-lg">update.php jetzt löschen</button>'
            . '</form></div>';
    }

    /** Links zum Adminbereich und zur Clanseite. */
    function pc_update_links(): string
    {
        return '<div class="d-flex flex-wrap gap-2 mt-4">'
            . '<a id="pcUpdateAdmin" class="btn btn-primary" href="admin/">Zum Adminbereich &raquo;</a>'
            . '<a id="pcUpdateSite" class="btn btn-outline-secondary" href="index.php">Zur Clanseite</a>'
            . '</div>';
    }
}

// =============================================================================
// Ablauf
// =============================================================================

$self = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'update.php')) ?: 'update.php';
if (!str_ends_with($self, '.php')) {
    $self = 'update.php';
}
$lockFile = defined('PC_UPDATE_LOCK_FILE') ? (string) constant('PC_UPDATE_LOCK_FILE') : __DIR__ . '/install.lock';
$targetVersion = implode('.', array_slice(explode('.', PC_VERSION), 0, 2));

// Datenbankverbindung: aus config.inc.php (alte Dateien schreiben den Port als Text)
$conn = ($GLOBALS['conn'] ?? null) instanceof mysqli ? $GLOBALS['conn'] : null;
if ($conn === null) {
    if (!is_file(__DIR__ . '/config.inc.php')) {
        pc_update_page('Keine Installation gefunden', '<h1 class="h3 mb-3">Keine Installation gefunden</h1>'
            . '<p class="mb-0">Es gibt keine Datei <code>config.inc.php</code>. Für eine neue Installation rufe <a href="install.php">install.php</a> auf.</p>');
        exit;
    }
    /** @var array<string, mixed> $mysql */
    $mysql = [];
    require __DIR__ . '/config.inc.php';
    try {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = mysqli_init();
        if ($conn === false) {
            throw new mysqli_sql_exception('mysqli_init() fehlgeschlagen');
        }
        $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
        @$conn->real_connect(
            (string) ($mysql['host'] ?? ''),
            (string) ($mysql['user'] ?? ''),
            (string) ($mysql['password'] ?? ''),
            (string) ($mysql['database'] ?? ''),
            (int) ($mysql['port'] ?? 3306)
        );
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $e) {
        error_log('PowerClan update.php: ' . $e->getMessage());
        pc_update_page('Keine Verbindung zur Datenbank', '<h1 class="h3 mb-3">Keine Verbindung zur Datenbank</h1>'
            . '<p class="mb-0">Mit den Angaben aus <code>config.inc.php</code> ließ sich keine Verbindung herstellen. '
            . 'Prüfe Datenbankserver, Benutzername, Passwort und Datenbankname in dieser Datei.</p>');
        exit;
    }
}

$schemaSql = (string) file_get_contents(__DIR__ . '/powerclan.sql');
$schema = pc_update_schema($schemaSql);
$plan = pc_update_plan($conn, $schema, $lockFile, pc_update_suggest_url());
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$authenticated = ($_SESSION['update_auth'] ?? false) === true;
$heading = '<h1 class="h3 mb-3">PowerClan auf Version ' . e($targetVersion) . ' aktualisieren</h1>';
$errors = [];
$body = '';

if ($isPost && !(is_string($_POST['csrf_token'] ?? null) && hash_equals((string) $_SESSION['update_csrf'], (string) $_POST['csrf_token']))) {
    http_response_code(403);
    $body = $heading . '<div class="alert alert-danger" role="alert">Das Formular ist abgelaufen oder ungültig. '
        . '<a class="alert-link" href="' . e($self) . '">Seite neu laden</a></div>';
} elseif ($plan['error'] !== null) {
    $body = $heading . '<div class="alert alert-danger" role="alert">' . $plan['error'] . '</div>';
} elseif ($isPost && $action === 'delete') {
    if ($authenticated || $plan['tasks'] === []) {
        $deleted = @unlink(__FILE__);
        $body = $heading . ($deleted
            ? '<div id="pcUpdateDeleted" class="alert alert-success" role="alert"><strong>update.php wurde gelöscht.</strong></div>'
            : '<div id="pcUpdateDeleteFailed" class="alert alert-danger" role="alert"><strong>update.php konnte nicht gelöscht werden</strong> – '
                . 'PowerClan hat dafür keine Schreibrechte. Lösche die Datei bitte per FTP.</div>')
            . pc_update_links();
    } else {
        $body = $heading . '<div class="alert alert-danger" role="alert">Bitte führe zuerst die Aktualisierung durch.</div>';
    }
} else {
    if ($isPost && $action === 'start' && $plan['tasks'] !== []) {
        if (!$authenticated) {
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (pc_update_verify_superadmin($conn, $email, $password)) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
                $_SESSION['update_auth'] = true;
                $authenticated = true;
            } else {
                usleep(300000);
                $errors[] = 'Anmeldung fehlgeschlagen: Die E-Mail-Adresse oder das Passwort stimmt nicht, oder das Konto ist kein Superadmin.';
            }
        }

        if ($authenticated) {
            $log = [];
            $failure = null;
            foreach ($plan['tasks'] as $task) {
                try {
                    ($task['run'])($conn);
                    $log[] = $task['label'];
                } catch (Throwable $e) {
                    $failure = 'Bei „' . $task['label'] . '“ ist ein Fehler aufgetreten: ' . $e->getMessage();
                    break;
                }
            }
            $plan = pc_update_plan($conn, $schema, $lockFile, pc_update_suggest_url());
            $logHtml = '';
            foreach ($log as $entry) {
                $logHtml .= '<li class="list-group-item"><span class="text-success fw-bold me-2" aria-hidden="true">✓</span>' . e($entry) . '</li>';
            }

            if ($failure === null && $plan['tasks'] === []) {
                $body = '<h1 class="h3 mb-3">Aktualisierung abgeschlossen</h1>'
                    . '<div id="pcUpdateDone" class="alert alert-success" role="alert">Die Datenbank ist jetzt auf dem Stand ' . e($targetVersion) . '.</div>'
                    . '<h2 class="h6 text-uppercase text-body-secondary mt-4 mb-2">Erledigt</h2>'
                    . '<ul id="pcUpdateLog" class="list-group mb-0">' . $logHtml . '</ul>'
                    . pc_update_delete_box($self)
                    . pc_update_links();
            } else {
                $errors[] = e($failure ?? 'Nicht alle Schritte ließen sich ausführen.')
                    . ' Bereits erledigte Schritte bleiben erhalten; Du kannst update.php nach dem Beheben erneut aufrufen.';
                if ($logHtml !== '') {
                    $body = '<h2 class="h6 text-uppercase text-body-secondary mb-2">Bereits erledigt</h2>'
                        . '<ul id="pcUpdateLog" class="list-group mb-4">' . $logHtml . '</ul>';
                }
            }
        }
    }

    if ($body === '' || $errors !== []) {
        if ($plan['tasks'] === []) {
            $body = $heading
                . '<div id="pcUpdateCurrent" class="alert alert-success" role="alert">Die Datenbank ist bereits auf dem Stand ' . e($targetVersion) . '.</div>'
                . pc_update_delete_box($self)
                . pc_update_links();
        } else {
            $planHtml = '';
            foreach ($plan['tasks'] as $task) {
                $planHtml .= '<li class="list-group-item">' . e($task['label']) . '</li>';
            }
            $notesHtml = '';
            foreach ($plan['notes'] as $note) {
                $notesHtml .= '<p class="form-text">' . e($note) . '</p>';
            }
            $errorHtml = '';
            if ($errors !== []) {
                $errorHtml = '<div class="alert alert-danger" role="alert">' . implode('<br>', $errors) . '</div>';
            }
            $loginFields = $authenticated
                ? '<p>Du bist als Superadmin bestätigt.</p>'
                : '<h2 class="h6 text-uppercase text-body-secondary mt-4 mb-2">Als Superadmin bestätigen</h2>'
                    . '<p>Melde Dich mit den Zugangsdaten eines Superadmins an, um die Aktualisierung zu starten.</p>'
                    . '<div class="row mb-3"><label for="email" class="col-sm-4 col-form-label">E-Mail-Adresse</label>'
                    . '<div class="col-sm-8"><input id="email" name="email" type="email" class="form-control" maxlength="200" required autocomplete="username"></div></div>'
                    . '<div class="row mb-4"><label for="password" class="col-sm-4 col-form-label">Passwort</label>'
                    . '<div class="col-sm-8"><input id="password" name="password" type="password" class="form-control" maxlength="100" required autocomplete="current-password"></div></div>';

            $body = $heading
                . $errorHtml
                . $body
                . '<p>update.php bringt die Datenbank einer bestehenden Installation (PowerClan 2.0 bis 2.3) auf den Stand ' . e($targetVersion) . '. '
                . 'Vorhandene Daten bleiben erhalten: Es werden nur fehlende Tabellen, Spalten und Einstellungen ergänzt, nichts wird gelöscht.</p>'
                . '<h2 class="h6 text-uppercase text-body-secondary mt-4 mb-2">Das wird erledigt</h2>'
                . '<ol id="pcUpdatePlan" class="list-group list-group-numbered mb-3">' . $planHtml . '</ol>'
                . $notesHtml
                . '<div class="alert alert-info" role="alert">Lege vorher eine Sicherung der Datenbank an, zum Beispiel in phpMyAdmin über „Exportieren“.</div>'
                . '<form action="' . e($self) . '" method="post" novalidate>'
                . '<input type="hidden" name="csrf_token" value="' . e((string) $_SESSION['update_csrf']) . '">'
                . '<input type="hidden" name="action" value="start">'
                . $loginFields
                . '<button id="pcUpdateStart" type="submit" class="btn btn-primary">Aktualisierung starten</button>'
                . '</form>';
        }
    }
}

pc_update_page('Aktualisierung auf ' . $targetVersion, $body);
