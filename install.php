<?php

declare(strict_types=1);

/**
 * PowerClan - Installer
 *
 * Ablauf: Willkommen (Voraussetzungen) → 1 Datenbank → 2 Clan →
 * 3 Superadmin (legt Tabellen, Konfigurationsdatei und install.lock an) →
 * 4 Fertig (install.php löschen).
 *
 * Die Tabellen stammen aus powerclan.sql (einzige Quelle des Schemas, ohne den
 * dort enthaltenen Standard-Admin). Nach dem Lauf sperrt install.lock den
 * Installer; eine bestehende Installation wird mit update.php aktualisiert.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 */

if (!is_file(__DIR__ . '/functions.inc.php') || !is_file(__DIR__ . '/powerclan.sql')) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>PowerClan-Installer</title></head><body>'
        . '<p>Es fehlen Dateien (functions.inc.php oder powerclan.sql). Bitte lade PowerClan vollständig hoch.</p>'
        . '</body></html>';
    exit;
}
require_once __DIR__ . '/functions.inc.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (empty($_SESSION['install_csrf']) || !is_string($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['pc_install']) || !is_array($_SESSION['pc_install'])) {
    $_SESSION['pc_install'] = [];
}

const PC_INSTALL_STEPS = [1 => 'Datenbank', 2 => 'Clan', 3 => 'Superadmin', 4 => 'Fertig'];

$lockFile = __DIR__ . '/install.lock';
$configFile = __DIR__ . '/config.inc.php';
$self = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'install.php')) ?: 'install.php';

// =============================================================================
// Hilfsfunktionen
// =============================================================================

/**
 * Gibt eine vollständige Installer-Seite aus.
 *
 * @param int    $step   aktueller Schritt (0 = Willkommen)
 * @param string $title  Seitentitel (Tab)
 * @param string $body   Inhalt der Hauptkarte (fertiges HTML)
 */
function install_page(int $step, string $title, string $body): void
{
    $steps = '';
    foreach (PC_INSTALL_STEPS as $number => $label) {
        $state = $number < $step ? 'done' : ($number === $step ? 'active' : 'todo');
        $badge = $state === 'done' ? 'text-bg-success' : ($state === 'active' ? 'text-bg-primary' : 'text-bg-light border');
        $steps .= '<li class="d-flex align-items-center gap-2 mb-2' . ($state === 'active' ? ' fw-bold' : '') . '"'
            . ($state === 'active' ? ' aria-current="step"' : '') . '>'
            . '<span class="badge rounded-pill ' . $badge . '">' . ($state === 'done' ? '✓' : $number) . '</span>'
            . e($label) . '</li>';
    }

    echo '<!DOCTYPE html>' . "\n"
        . '<html lang="de">' . "\n"
        . '<head>' . "\n"
        . '    <meta charset="UTF-8">' . "\n"
        . '    <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
        . '    <meta name="robots" content="noindex">' . "\n"
        . '    <title>' . e($title) . ' – PowerClan-Installer</title>' . "\n"
        . '    <link rel="stylesheet" href="assets/bootstrap-5.3.3/css/bootstrap.min.css">' . "\n"
        . '    <link rel="stylesheet" href="powerclan.css">' . "\n"
        . '</head>' . "\n"
        . '<body class="bg-body-tertiary d-flex flex-column min-vh-100">' . "\n"
        . '<nav class="navbar navbar-dark bg-dark mb-4" aria-label="Installer">' . "\n"
        . '    <div class="container">' . "\n"
        . '        <span class="navbar-brand fw-semibold">PowerClan-Installer</span>' . "\n"
        . '        <span class="badge text-bg-secondary">Version ' . e(PC_VERSION) . '</span>' . "\n"
        . '    </div>' . "\n"
        . '</nav>' . "\n"
        . '<main class="container flex-grow-1 pb-5">' . "\n"
        . '    <div class="row g-4">' . "\n"
        . '        <aside class="col-12 col-md-3">' . "\n"
        . '            <div class="card shadow-sm"><div class="card-body">' . "\n"
        . '                <h2 class="h6 text-uppercase text-body-secondary small mb-3">Schritte</h2>' . "\n"
        . '                <ol id="pcInstallSteps" class="list-unstyled mb-0">' . $steps . '</ol>' . "\n"
        . '            </div></div>' . "\n"
        . '        </aside>' . "\n"
        . '        <section class="col-12 col-md-9">' . "\n"
        . '            <div class="card shadow-sm"><div class="card-body">' . "\n"
        . $body . "\n"
        . '            </div></div>' . "\n"
        . '        </section>' . "\n"
        . '    </div>' . "\n"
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

/** Kleine Seite für gesperrte Zustände (bereits installiert, Sicherheitsfehler). */
function install_blocked_page(int $status, string $heading, string $html): void
{
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex">'
        . '<title>' . e($heading) . '</title>'
        . '<link rel="stylesheet" href="assets/bootstrap-5.3.3/css/bootstrap.min.css">'
        . '<link rel="stylesheet" href="powerclan.css">'
        . '</head><body class="bg-body-tertiary"><main class="container py-5">'
        . '<div class="card shadow-sm mx-auto" style="max-width: 640px"><div class="card-body">'
        . '<h1 class="h3 mb-3">' . e($heading) . '</h1>' . $html
        . '</div></div></main></body></html>';
}

/** Leitet innerhalb des Installers weiter (Post/Redirect/Get). */
function install_redirect(string $self, int $step): never
{
    header('Location: ' . $self . '?step=' . $step, true, 303);
    exit;
}

function install_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e((string) $_SESSION['install_csrf']) . '">';
}

function install_csrf_ok(): bool
{
    $token = $_POST['csrf_token'] ?? '';

    return is_string($token) && $token !== '' && hash_equals((string) $_SESSION['install_csrf'], $token);
}

/** Wert aus $_POST als getrimmter String. */
function install_post(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

/**
 * Baut eine Datenbankverbindung mit kurzer Wartezeit auf.
 *
 * @param array{host: string, port: int, database: string, user: string, password: string, overwrite?: bool} $db
 * @throws mysqli_sql_exception
 */
function install_connect(array $db): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = mysqli_init();
    if ($conn === false) {
        throw new mysqli_sql_exception('mysqli_init() fehlgeschlagen');
    }
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    @$conn->real_connect($db['host'], $db['user'], $db['password'], $db['database'], $db['port']);
    $conn->set_charset('utf8mb4');

    return $conn;
}

/** Verständliche Meldung zu einem Verbindungsfehler. */
function install_connect_error(mysqli_sql_exception $e, string $host, string $database): string
{
    return match ($e->getCode()) {
        1045 => 'Die Datenbank hat die Anmeldung abgelehnt: Benutzername oder Passwort stimmen nicht.',
        1044 => 'Der Benutzer darf nicht auf die Datenbank „' . $database . '“ zugreifen.',
        1049 => 'Die Datenbank „' . $database . '“ gibt es auf dem Server nicht. Lege sie beim Hoster an oder prüfe den Namen.',
        2002, 2003, 2005, 2006 => 'Der Datenbankserver „' . $host . '“ ist nicht erreichbar. Prüfe Servername und Port.',
        default => 'Die Verbindung zur Datenbank ist fehlgeschlagen (Fehler ' . $e->getCode() . ').',
    };
}

/**
 * Vorhandene PowerClan-Tabellen in der Datenbank.
 *
 * @return list<string>
 */
function install_existing_tables(mysqli $conn): array
{
    $tables = [];
    $result = $conn->query("SHOW TABLES LIKE 'pc\\_%'");
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_row()) {
            $tables[] = (string) $row[0];
        }
        $result->free();
    }

    return $tables;
}

/** Darf PowerClan die Konfigurationsdatei schreiben? */
function install_config_writable(string $configFile): bool
{
    if (file_exists($configFile)) {
        return is_file($configFile) && is_writable($configFile);
    }

    return is_writable(dirname($configFile));
}

/** Vorschlag für die Adresse der Clanseite aus der aufgerufenen Adresse. */
function install_suggest_url(): string
{
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '';
    if ($host === '') {
        return '';
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php'))), '/');

    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

/**
 * Anweisungen aus powerclan.sql ohne Kommentare und ohne den Standard-Admin.
 *
 * @return list<string>
 */
function install_schema_statements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) ?: [] as $line) {
        if (!str_starts_with(ltrim($line), '--')) {
            $lines[] = $line;
        }
    }
    $statements = [];
    foreach (preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement === '' || preg_match('/^INSERT\s+INTO\s+pc_members\b/i', $statement)) {
            continue;
        }
        $statements[] = $statement;
    }

    return $statements;
}

/** Inhalt der Konfigurationsdatei (nur Datenbank; der Rest steht in pc_config). */
/** @param array{host: string, port: int, database: string, user: string, password: string, overwrite?: bool} $db */
function install_config_content(array $db): string
{
    $lines = '';
    foreach (['host', 'user', 'password', 'database'] as $key) {
        $lines .= '    ' . var_export($key, true) . ' => ' . var_export((string) $db[$key], true) . ",\n";
    }
    $lines .= "    'port' => " . (int) $db['port'] . ",\n";

    return "<?php\n\ndeclare(strict_types=1);\n\n"
        . "/**\n"
        . ' * PowerClan – Konfiguration, angelegt von install.php am ' . date('d.m.Y \u\m H:i') . " Uhr.\n"
        . " * Alle übrigen Einstellungen stehen in der Datenbank (Adminbereich → Konfiguration).\n"
        . " */\n\n"
        . "\$mysql = [\n" . $lines . "];\n\n"
        . "\$settings = [];\n";
}

/**
 * Führt die Installation aus: Tabellen, Konfiguration, Superadmin,
 * config.inc.php und install.lock.
 *
 * @param array{host: string, port: int, database: string, user: string, password: string, overwrite: bool} $db
 * @param array{clanname: string, clantag: string, url: string} $clan
 * @param array{nickname: string, email: string, password: string} $admin
 * @return string|null Fehlermeldung (HTML-sicher) oder null bei Erfolg
 */
function install_run(array $db, array $clan, array $admin, string $configFile, string $lockFile): ?string
{
    if (!install_config_writable($configFile)) {
        return 'PowerClan darf die Datei config.inc.php nicht anlegen. Gib dem PowerClan-Ordner per FTP Schreibrechte '
            . '(meist chmod 755, bei manchen Hostern 775) und klicke dann erneut auf „PowerClan installieren“.';
    }
    $schema = file_get_contents(__DIR__ . '/powerclan.sql');
    if ($schema === false) {
        return 'Die Datei powerclan.sql konnte nicht gelesen werden. Bitte lade PowerClan vollständig hoch.';
    }

    try {
        $conn = install_connect($db);
    } catch (mysqli_sql_exception $e) {
        return install_connect_error($e, $db['host'], $db['database']);
    }

    try {
        if (!$db['overwrite'] && install_existing_tables($conn) !== []) {
            return 'In der Datenbank gibt es inzwischen PowerClan-Tabellen. Gehe zurück zu Schritt 1 und bestätige, dass sie gelöscht werden dürfen.';
        }
        foreach (install_schema_statements($schema) as $statement) {
            $conn->query($statement);
        }

        $stmt = db_prepare($conn, 'UPDATE pc_config SET clanname = ?, clantag = ?, url = ? WHERE id = 1');
        $stmt->bind_param('sss', $clan['clanname'], $clan['clantag'], $clan['url']);
        $stmt->execute();
        $stmt->close();

        $hash = password_hash($admin['password'], PASSWORD_DEFAULT);
        $now = time();
        $stmt = db_prepare(
            $conn,
            'INSERT INTO pc_members (nick, email, password, work, realname, homepage, hardware, info, pic,'
            . ' member_add, member_edit, member_del, news_add, news_edit, news_del, wars_add, wars_edit, wars_del,'
            . " superadmin, pw_changed) VALUES (?, ?, ?, 'Webmaster', '', '', '', '', '',"
            . " 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', ?)"
        );
        $stmt->bind_param('sssi', $admin['nickname'], $admin['email'], $hash, $now);
        $stmt->execute();
        $stmt->close();
    } catch (mysqli_sql_exception|RuntimeException $e) {
        return 'Die Tabellen konnten nicht angelegt werden: ' . e($e->getMessage());
    } finally {
        $conn->close();
    }

    if (file_put_contents($configFile, install_config_content($db), LOCK_EX) === false) {
        return 'Die Tabellen sind angelegt, aber die Datei config.inc.php konnte nicht geschrieben werden. '
            . 'Gib dem PowerClan-Ordner Schreibrechte und starte die Installation erneut.';
    }
    if (file_put_contents($lockFile, 'PowerClan ' . PC_VERSION . ' installiert am ' . date('c') . "\n", LOCK_EX) === false) {
        return 'Fast fertig: Die Datei install.lock konnte nicht angelegt werden. Lösche install.php jetzt per FTP.';
    }

    return null;
}

/** Fehlerliste als Bootstrap-Alert. */
/** @param list<string> $errors Meldungen (bereits HTML-sicher) */
function install_errors(array $errors): string
{
    if ($errors === []) {
        return '';
    }
    $items = '';
    foreach ($errors as $error) {
        $items .= '<li>' . $error . '</li>';
    }

    return '<div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">' . $items . '</ul></div>';
}

/** Ein Formularfeld im Installer-Layout. */
function install_field(string $id, string $label, string $type, string $value, string $help = '', string $extra = ''): string
{
    $describedBy = $help !== '' ? ' aria-describedby="' . $id . 'Help"' : '';

    return '<div class="row mb-3">'
        . '<label for="' . $id . '" class="col-sm-4 col-form-label">' . $label . '</label>'
        . '<div class="col-sm-8">'
        . '<input id="' . $id . '" name="' . $id . '" type="' . $type . '" class="form-control" value="' . e($value) . '"' . $describedBy . ' ' . $extra . '>'
        . ($help !== '' ? '<div id="' . $id . 'Help" class="form-text">' . $help . '</div>' : '')
        . '</div></div>';
}

// =============================================================================
// Ablauf
// =============================================================================

/** @var array<string, mixed> $state */
$state = &$_SESSION['pc_install'];
$step = (int) ($_GET['step'] ?? 0);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$done = ($state['done'] ?? false) === true;

if ($isPost && !install_csrf_ok()) {
    install_blocked_page(403, 'Sicherheitsfehler', '<p class="mb-3">Das Formular ist abgelaufen oder ungültig.</p>'
        . '<a class="btn btn-primary" href="' . e($self) . '">Installer neu laden</a>');
    exit;
}

// Gesperrt: install.lock vorhanden (außer direkt nach der eigenen Installation für Schritt 4)
if (is_file($lockFile) && !($done && $step === 4)) {
    install_blocked_page(403, 'PowerClan ist bereits installiert', '<p>Der Installer ist durch die Datei <code>install.lock</code> gesperrt.</p>'
        . '<p class="mb-0">Eine bestehende Installation aktualisierst Du mit <code>update.php</code>. '
        . 'Für eine Neuinstallation lösche <code>install.lock</code> und <code>config.inc.php</code>.</p>');
    exit;
}
// Gesperrt: config.inc.php vorhanden, aber kein install.lock – etwa eine Installation aus
// PowerClan 2.0 bis 2.2 oder eine Einrichtung von Hand. Der Installer schreibt die Datei erst
// ganz am Ende; eine vorhandene Datei gehört also zu einer bestehenden Installation.
if (!$done && is_file($configFile)) {
    install_blocked_page(403, 'PowerClan ist bereits eingerichtet', '<p>Hier gibt es schon die Datei <code>config.inc.php</code>.</p>'
        . '<p class="mb-0">Eine bestehende Installation aktualisierst Du mit <a href="update.php">update.php</a>. '
        . 'Für eine Neuinstallation lösche zuerst <code>config.inc.php</code>.</p>');
    exit;
}

$errors = [];

switch ($step) {
    case 1: // Datenbank
        $db = is_array($state['db'] ?? null) ? $state['db'] : [];
        $values = [
            'mysql_host' => (string) ($db['host'] ?? 'localhost'),
            'mysql_port' => (string) ($db['port'] ?? '3306'),
            'mysql_database' => (string) ($db['database'] ?? ''),
            'mysql_user' => (string) ($db['user'] ?? ''),
        ];
        $existingTables = [];

        if ($isPost) {
            foreach (array_keys($values) as $key) {
                $values[$key] = install_post($key);
            }
            $password = is_string($_POST['mysql_password'] ?? null) ? $_POST['mysql_password'] : '';
            $overwrite = ($_POST['overwrite'] ?? '') === 'YES';

            if ($values['mysql_host'] === '') {
                $errors[] = 'Bitte gib den Datenbankserver an.';
            }
            if (!preg_match('/^\d{1,5}$/', $values['mysql_port']) || (int) $values['mysql_port'] < 1 || (int) $values['mysql_port'] > 65535) {
                $errors[] = 'Der Port muss eine Zahl zwischen 1 und 65535 sein (meist 3306).';
            }
            if ($values['mysql_database'] === '') {
                $errors[] = 'Bitte gib den Namen der Datenbank an.';
            }
            if ($values['mysql_user'] === '') {
                $errors[] = 'Bitte gib den Benutzernamen der Datenbank an.';
            }

            if ($errors === []) {
                $candidate = [
                    'host' => $values['mysql_host'],
                    'port' => (int) $values['mysql_port'],
                    'database' => $values['mysql_database'],
                    'user' => $values['mysql_user'],
                    'password' => $password,
                ];
                try {
                    $conn = install_connect($candidate);
                    try {
                        // Darf der Benutzer Tabellen anlegen?
                        $conn->query('CREATE TABLE IF NOT EXISTS pc_install_check (id int NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                        $conn->query('DROP TABLE IF EXISTS pc_install_check');
                        $existingTables = install_existing_tables($conn);
                    } catch (mysqli_sql_exception) {
                        $errors[] = 'Die Verbindung klappt, aber der Benutzer darf in der Datenbank keine Tabellen anlegen. '
                            . 'Gib ihm beim Hoster alle Rechte für diese Datenbank.';
                    }
                    $conn->close();
                } catch (mysqli_sql_exception $e) {
                    $errors[] = e(install_connect_error($e, $candidate['host'], $candidate['database']));
                }

                if ($errors === [] && $existingTables !== [] && !$overwrite) {
                    $errors[] = 'In dieser Datenbank gibt es schon PowerClan-Tabellen (' . e(implode(', ', $existingTables)) . '). '
                        . 'Willst Du eine bestehende Installation aktualisieren, nimm <a class="alert-link" href="update.php">update.php</a>. '
                        . 'Für eine Neuinstallation hake unten an, dass die vorhandenen Tabellen gelöscht werden dürfen, und gib das Passwort erneut ein.';
                }
                if ($errors === [] && !install_config_writable($configFile)) {
                    $errors[] = 'Die Datenbank passt, aber PowerClan darf die Datei <code>config.inc.php</code> nicht anlegen. '
                        . 'Gib dem PowerClan-Ordner per FTP Schreibrechte (meist chmod 755, bei manchen Hostern 775) und klicke erneut auf „Weiter“.';
                }
                if ($errors === []) {
                    $state['db'] = $candidate + ['overwrite' => $existingTables !== []];
                    install_redirect($self, 2);
                }
            }
        }

        $overwriteBox = '';
        if ($existingTables !== []) {
            $overwriteBox = '<div class="form-check mb-4">'
                . '<input class="form-check-input" type="checkbox" id="overwrite" name="overwrite" value="YES">'
                . '<label class="form-check-label" for="overwrite">Vorhandene PowerClan-Tabellen löschen und neu anlegen (alle Daten darin gehen verloren)</label>'
                . '</div>';
        }

        $body = '<h1 class="h3 mb-2">Schritt 1 von 4: Datenbank</h1>'
            . '<p class="mb-4">Trage die Zugangsdaten ein, die Du beim Hoster für Deine MySQL-Datenbank bekommen hast.</p>'
            . install_errors($errors)
            . '<form action="' . e($self) . '?step=1" method="post" novalidate>'
            . install_csrf_field()
            . install_field('mysql_host', 'Datenbankserver', 'text', $values['mysql_host'], 'Beim Hoster oft nicht <code>localhost</code>, sondern ein eigener Servername.', 'maxlength="200" required')
            . install_field('mysql_port', 'Port', 'number', $values['mysql_port'], 'Fast immer 3306.', 'min="1" max="65535" required')
            . install_field('mysql_database', 'Datenbankname', 'text', $values['mysql_database'], '', 'maxlength="200" required')
            . install_field('mysql_user', 'Benutzername', 'text', $values['mysql_user'], '', 'maxlength="200" required autocomplete="off"')
            . install_field('mysql_password', 'Passwort', 'password', '', '', 'maxlength="200" autocomplete="new-password"')
            . $overwriteBox
            . '<div class="d-flex flex-wrap gap-2">'
            . '<button id="pcInstallNext" type="submit" class="btn btn-primary">Weiter &raquo;</button>'
            . '<a class="btn btn-outline-secondary" href="' . e($self) . '">Zurück</a>'
            . '</div></form>';
        install_page(1, 'Datenbank', $body);
        break;

    case 2: // Clan
        if (!is_array($state['db'] ?? null)) {
            install_redirect($self, 1);
        }
        $clan = is_array($state['clan'] ?? null) ? $state['clan'] : [];
        $values = [
            'clanname' => (string) ($clan['clanname'] ?? ''),
            'clantag' => (string) ($clan['clantag'] ?? ''),
            'url' => (string) ($clan['url'] ?? install_suggest_url()),
        ];

        if ($isPost) {
            foreach (array_keys($values) as $key) {
                $values[$key] = install_post($key);
            }
            if ($values['clanname'] === '') {
                $errors[] = 'Bitte gib den Clannamen an.';
            } elseif (mb_strlen($values['clanname']) > 150) {
                $errors[] = 'Der Clanname darf höchstens 150 Zeichen lang sein.';
            }
            if ($values['clantag'] === '') {
                $errors[] = 'Bitte gib den Clantag an.';
            } elseif (mb_strlen($values['clantag']) > 10) {
                $errors[] = 'Der Clantag darf höchstens 10 Zeichen lang sein.';
            }
            if (!pc_valid_url($values['url']) || mb_strlen($values['url']) > 250) {
                $errors[] = 'Bitte gib die Adresse der Clanseite vollständig an, zum Beispiel https://www.mein-clan.de/.';
            }
            if ($errors === []) {
                $state['clan'] = $values;
                install_redirect($self, 3);
            }
            $errors = array_map('e', $errors);
        }

        $body = '<h1 class="h3 mb-2">Schritt 2 von 4: Clan</h1>'
            . '<p class="mb-4">Wie heißt Dein Clan, und unter welcher Adresse ist die Clanseite erreichbar? Alles lässt sich später unter „Konfiguration“ ändern.</p>'
            . install_errors($errors)
            . '<form action="' . e($self) . '?step=2" method="post" novalidate>'
            . install_csrf_field()
            . install_field('clanname', 'Clanname', 'text', $values['clanname'], '', 'maxlength="150" required')
            . install_field('clantag', 'Clantag', 'text', $values['clantag'], 'Kürzel des Clans, höchstens 10 Zeichen.', 'maxlength="10" required')
            . install_field('url', 'Adresse der Clanseite', 'url', $values['url'], 'Vorgeschlagen aus der aufgerufenen Adresse. Daraus entsteht der Link zum Adminbereich in Mails an neue Mitglieder.', 'maxlength="250" required')
            . '<div class="d-flex flex-wrap gap-2">'
            . '<button id="pcInstallNext" type="submit" class="btn btn-primary">Weiter &raquo;</button>'
            . '<a id="pcInstallBack" class="btn btn-outline-secondary" href="' . e($self) . '?step=1">Zurück</a>'
            . '</div></form>';
        install_page(2, 'Clan', $body);
        break;

    case 3: // Superadmin + Installation
        if (!is_array($state['db'] ?? null)) {
            install_redirect($self, 1);
        }
        if (!is_array($state['clan'] ?? null)) {
            install_redirect($self, 2);
        }
        $values = ['nickname' => '', 'email' => ''];

        if ($isPost) {
            $values['nickname'] = install_post('nickname');
            $values['email'] = install_post('email');
            // Passwörter werden nicht getrimmt: gespeichert wird genau die Eingabe
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $password2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';

            if ($values['nickname'] === '') {
                $errors[] = 'Bitte gib Deinen Nickname an.';
            } elseif (mb_strlen($values['nickname']) > 100) {
                $errors[] = 'Der Nickname darf höchstens 100 Zeichen lang sein.';
            }
            if (!validate_email($values['email']) || mb_strlen($values['email']) > 200) {
                $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
            }
            $passwordProblem = pc_password_problem($password);
            if ($passwordProblem !== null) {
                $errors[] = $passwordProblem;
            } elseif ($password !== $password2) {
                $errors[] = 'Die beiden Passwörter stimmen nicht überein.';
            }
            $errors = array_map('e', $errors);

            if ($errors === []) {
                /** @var array{host: string, port: int, database: string, user: string, password: string, overwrite: bool} $db */
                $db = $state['db'];
                /** @var array{clanname: string, clantag: string, url: string} $clan */
                $clan = $state['clan'];
                $problem = install_run($db, $clan, ['nickname' => $values['nickname'], 'email' => $values['email'], 'password' => $password], $configFile, $lockFile);
                if ($problem === null) {
                    session_regenerate_id(true);
                    $_SESSION['pc_install'] = [
                        'done' => true,
                        'email' => $values['email'],
                        'clanname' => $clan['clanname'],
                    ];
                    install_redirect($self, 4);
                }
                $errors[] = $problem;
            }
        }

        $body = '<h1 class="h3 mb-2">Schritt 3 von 4: Superadmin</h1>'
            . '<p class="mb-4">Mit diesem Konto meldest Du Dich im Adminbereich an. Es hat alle Rechte und darf als einziges die Konfiguration ändern.</p>'
            . install_errors($errors)
            . '<form action="' . e($self) . '?step=3" method="post" novalidate>'
            . install_csrf_field()
            . install_field('nickname', 'Nickname', 'text', $values['nickname'], '', 'maxlength="100" required')
            . install_field('email', 'E-Mail-Adresse', 'email', $values['email'], 'Mit dieser Adresse meldest Du Dich an.', 'maxlength="200" required autocomplete="email"')
            . install_field('password', 'Passwort', 'password', '', 'Mindestens 8 Zeichen, ohne Leerzeichen am Anfang oder Ende.', 'maxlength="100" required autocomplete="new-password"')
            . install_field('password2', 'Passwort wiederholen', 'password', '', '', 'maxlength="100" required autocomplete="new-password"')
            . '<div class="d-flex flex-wrap gap-2">'
            . '<button id="pcInstallNext" type="submit" class="btn btn-primary">PowerClan installieren</button>'
            . '<a id="pcInstallBack" class="btn btn-outline-secondary" href="' . e($self) . '?step=2">Zurück</a>'
            . '</div></form>';
        install_page(3, 'Superadmin', $body);
        break;

    case 4: // Fertig
        if (!$done) {
            install_redirect($self, 1);
        }
        $deleteResult = '';
        $deleted = false;
        if ($isPost && ($_POST['action'] ?? '') === 'delete') {
            $deleted = @unlink(__FILE__);
            $deleteResult = $deleted
                ? '<div id="pcInstallDeleted" class="alert alert-success" role="alert"><strong>install.php wurde gelöscht.</strong> Der Installer ist damit vom Server verschwunden.</div>'
                : '<div id="pcInstallDeleteFailed" class="alert alert-danger" role="alert"><strong>install.php konnte nicht gelöscht werden</strong> – PowerClan hat dafür keine Schreibrechte. '
                    . 'Lösche die Datei bitte per FTP. Bis dahin sperrt <code>install.lock</code> den Installer.</div>';
        }

        $deleteBox = $deleted
            ? ''
            : '<div class="alert alert-warning border-2 p-4" role="alert">'
                . '<h2 class="h4 alert-heading">install.php jetzt löschen</h2>'
                . '<p>Die Datei <code>install.php</code> wird nicht mehr gebraucht. Die Datei <code>install.lock</code> sperrt sie zwar, '
                . 'aber sicher ist nur eine gelöschte Datei. Der Knopf versucht, sie für Dich zu löschen.</p>'
                . '<form action="' . e($self) . '?step=4" method="post" class="mb-0">'
                . install_csrf_field()
                . '<input type="hidden" name="action" value="delete">'
                . '<button id="pcInstallDelete" type="submit" class="btn btn-danger btn-lg">install.php jetzt löschen</button>'
                . '</form></div>';

        $body = '<h1 class="h3 mb-3">Fertig: PowerClan ist installiert</h1>'
            . '<div class="alert alert-success" role="alert">Tabellen, Konfiguration und Superadmin sind angelegt. '
            . 'Melde Dich im Adminbereich mit <strong>' . e((string) ($state['email'] ?? '')) . '</strong> und Deinem Passwort an.</div>'
            . $deleteResult
            . $deleteBox
            . '<div class="d-flex flex-wrap gap-2 mt-4">'
            . '<a id="pcInstallAdmin" class="btn btn-primary" href="admin/">Zum Adminbereich &raquo;</a>'
            . '<a id="pcInstallSite" class="btn btn-outline-secondary" href="index.php">Zur Clanseite</a>'
            . '</div>';
        install_page(4, 'Fertig', $body);
        break;

    default: // Willkommen mit Prüfung der Voraussetzungen
        $checks = [
            ['PHP 8.4 oder neuer (installiert: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.4.0', '>='), true],
            ['PHP-Erweiterung mysqli', extension_loaded('mysqli'), true],
            ['PHP-Erweiterung mbstring', extension_loaded('mbstring'), true],
            ['Schreibrecht für config.inc.php im PowerClan-Ordner', install_config_writable($configFile), true],
            ['Schreibrecht für images/wars (Screenshots der Clanwars)', is_dir(__DIR__ . '/images/wars') && is_writable(__DIR__ . '/images/wars'), false],
        ];
        $list = '';
        $blocked = false;
        foreach ($checks as [$label, $ok, $required]) {
            if (!$ok && $required) {
                $blocked = true;
            }
            $badge = $ok
                ? '<span class="badge text-bg-success">in Ordnung</span>'
                : ($required ? '<span class="badge text-bg-danger">fehlt</span>' : '<span class="badge text-bg-warning">fehlt</span>');
            $list .= '<li class="list-group-item d-flex justify-content-between align-items-center gap-3">'
                . '<span>' . e($label) . '</span>' . $badge . '</li>';
        }

        $hint = $blocked
            ? '<div class="alert alert-danger" role="alert">Bitte behebe zuerst die rot markierten Punkte. '
                . 'Schreibrechte setzt Du per FTP (meist chmod 755, bei manchen Hostern 775); PHP-Version und Erweiterungen stellst Du beim Hoster ein.</div>'
                . '<a id="pcInstallRecheck" class="btn btn-outline-secondary" href="' . e($self) . '">Erneut prüfen</a>'
            : '<a id="pcInstallNext" class="btn btn-primary" href="' . e($self) . '?step=1">Installation starten &raquo;</a>';

        $body = '<h1 class="h3 mb-3">Willkommen beim PowerClan-Installer</h1>'
            . '<p>In drei Schritten richtest Du PowerClan ein: Datenbank, Clan und Superadmin. '
            . 'Halte die Zugangsdaten Deiner MySQL-Datenbank vom Hoster bereit.</p>'
            . '<h2 class="h6 text-uppercase text-body-secondary mt-4 mb-2">Voraussetzungen</h2>'
            . '<ul id="pcInstallChecks" class="list-group mb-4">' . $list . '</ul>'
            . $hint
            . '<p class="form-text mt-4 mb-0">Du aktualisierst eine bestehende Installation? Dann rufe stattdessen <code>update.php</code> auf.</p>';
        install_page(0, 'Willkommen', $body);
        break;
}
