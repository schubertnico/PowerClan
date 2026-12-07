<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Admin Functions
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

require_once __DIR__ . '/session.inc.php';

/** Anmeldedrossel: höchstens so viele Fehlversuche je IP oder je E-Mail … */
const PC_LOGIN_MAX_FAILURES = 10;
/** … innerhalb dieses Zeitfensters (15 Minuten). */
const PC_LOGIN_WINDOW = 900;
/** Fehlversuche, die älter sind (1 Tag), werden gelöscht. */
const PC_LOGIN_RETENTION = 86400;

/**
 * Load current admin from serverside session.
 * Sets $loggedin and $pcadmin globals.
 *
 * Die Sitzung wird verworfen, wenn
 * - das Mitglied nicht mehr existiert,
 * - länger als PC_SESSION_IDLE_TIMEOUT nichts aufgerufen wurde (N14) oder
 * - das Passwort nach der Anmeldung geändert wurde (pw_changed > logged_in_at, M7).
 */
function checklogin(): void
{
    global $loggedin, $pcadmin, $conn;
    $loggedin = 'NO';
    $pcadmin = [];

    $memberId = pc_session_current_member_id();
    if ($memberId <= 0) {
        return;
    }

    $now = time();
    $lastActivity = (int) ($_SESSION['last_activity'] ?? $_SESSION['logged_in_at'] ?? $now);
    if ($now - $lastActivity > PC_SESSION_IDLE_TIMEOUT) {
        pc_session_logout(
            'Du wurdest nach ' . intdiv(PC_SESSION_IDLE_TIMEOUT, 60)
            . ' Minuten ohne Aktivität abgemeldet. Bitte melde Dich erneut an.',
            'warning'
        );
        return;
    }

    $row = null;
    $stmt = db_prepare($conn, 'SELECT * FROM pc_members WHERE id = ?');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result && mysqli_num_rows($result) === 1) {
        $row = mysqli_fetch_array($result, MYSQLI_ASSOC);
    }
    $stmt->close();

    if (!is_array($row)) {
        pc_session_logout();
        return;
    }

    if ((int) ($row['pw_changed'] ?? 0) > (int) ($_SESSION['logged_in_at'] ?? 0)) {
        pc_session_logout(
            'Dein Passwort wurde geändert. Bitte melde Dich mit dem neuen Passwort an.',
            'warning'
        );
        return;
    }

    $_SESSION['last_activity'] = $now;
    $pcadmin = $row;
    $loggedin = 'YES';
}

/**
 * Check whether the current admin has a specific permission.
 * Superadmins always return true.
 */
function pc_can(string $perm): bool
{
    global $pcadmin;
    if (($pcadmin['superadmin'] ?? 'NO') === 'YES') {
        return true;
    }
    return ($pcadmin[$perm] ?? 'NO') === 'YES';
}

/**
 * Hilfsfunktion für aktive Menüeinträge.
 * Markiert den Link als "active", wenn das aktuelle Skript damit übereinstimmt
 * oder zur selben fachlichen Gruppe gehört.
 *
 * @param string[] $matches Liste relativer Skriptnamen, die als aktiv gelten.
 */
function pc_admin_nav_active(string $current, array $matches): string
{
    return in_array($current, $matches, true) ? ' active' : '';
}

/**
 * Seitenmenü des Adminbereichs, gefiltert nach den Rechten des angemeldeten
 * Mitglieds (pc_can()). Gruppen ohne sichtbaren Eintrag fallen weg,
 * „Konfiguration“ sehen nur Superadmins.
 *
 * @return list<array{title: string, items: list<array{id: string, href: string, label: string, scripts: list<string>}>}>
 */
function pc_admin_menu(): array
{
    $news = pc_can('news_add') || pc_can('news_edit') || pc_can('news_del');
    $wars = pc_can('wars_add') || pc_can('wars_edit') || pc_can('wars_del');
    $members = pc_can('member_add') || pc_can('member_edit') || pc_can('member_del');

    $groups = [
        ['title' => '', 'items' => [
            ['id' => 'pcMenuStart', 'href' => 'index.php', 'label' => 'Startseite', 'scripts' => ['index.php'], 'show' => true],
            ['id' => 'pcMenuProfil', 'href' => 'profile.php', 'label' => 'Mein Profil', 'scripts' => ['profile.php'], 'show' => true],
        ]],
        ['title' => 'News', 'items' => [
            ['id' => 'pcMenuNewsNeu', 'href' => 'addnews.php', 'label' => 'News hinzufügen', 'scripts' => ['addnews.php'], 'show' => pc_can('news_add')],
            ['id' => 'pcMenuNews', 'href' => 'choosenews.php', 'label' => 'News verwalten', 'scripts' => ['choosenews.php', 'editnews.php', 'delnews.php'], 'show' => $news],
        ]],
        ['title' => 'Clanwars', 'items' => [
            ['id' => 'pcMenuClanwarNeu', 'href' => 'addwar.php', 'label' => 'Clanwar hinzufügen', 'scripts' => ['addwar.php'], 'show' => pc_can('wars_add')],
            ['id' => 'pcMenuClanwars', 'href' => 'choosewar.php', 'label' => 'Clanwars verwalten', 'scripts' => ['choosewar.php', 'editwar.php', 'delwar.php'], 'show' => $wars],
        ]],
        ['title' => 'Mitglieder', 'items' => [
            ['id' => 'pcMenuMitgliedNeu', 'href' => 'addmember.php', 'label' => 'Mitglied hinzufügen', 'scripts' => ['addmember.php'], 'show' => pc_can('member_add')],
            ['id' => 'pcMenuMitglieder', 'href' => 'choosemember.php', 'label' => 'Mitglieder verwalten', 'scripts' => ['choosemember.php', 'editmember.php', 'delmember.php'], 'show' => $members],
        ]],
        ['title' => 'Einstellungen', 'items' => [
            ['id' => 'pcMenuKonfiguration', 'href' => 'editconfig.php', 'label' => 'Konfiguration', 'scripts' => ['editconfig.php'], 'show' => pc_can('superadmin')],
        ]],
    ];

    $menu = [];
    foreach ($groups as $group) {
        $items = [];
        foreach ($group['items'] as $item) {
            if ($item['show']) {
                unset($item['show']);
                $items[] = $item;
            }
        }
        if ($items !== []) {
            $menu[] = ['title' => $group['title'], 'items' => $items];
        }
    }

    return $menu;
}

/**
 * Verbindet Wörter zu „a, b und c“.
 *
 * @param list<string> $words
 */
function pc_join_words(array $words): string
{
    if (count($words) <= 1) {
        return implode('', $words);
    }
    $last = array_pop($words);

    return implode(', ', $words) . ' und ' . $last;
}

/**
 * Rechte eines Mitglieds in verständlicher Form für die Startseite des
 * Adminbereichs. Superadmins erhalten genau eine Zeile.
 *
 * @param array<string, mixed> $member Zeile aus pc_members
 * @return list<array{area: string, text: string}>
 */
function pc_admin_rights_summary(array $member): array
{
    if (($member['superadmin'] ?? 'NO') === 'YES') {
        return [[
            'area' => 'Superadmin',
            'text' => 'alle Rechte – News, Clanwars und Mitglieder verwalten, Rechte vergeben und die Konfiguration ändern',
        ]];
    }

    $areas = [
        'News' => ['news_add' => 'hinzufügen', 'news_edit' => 'bearbeiten', 'news_del' => 'löschen'],
        'Clanwars' => ['wars_add' => 'hinzufügen', 'wars_edit' => 'bearbeiten', 'wars_del' => 'löschen'],
        'Mitglieder' => ['member_add' => 'hinzufügen', 'member_edit' => 'bearbeiten', 'member_del' => 'löschen'],
    ];
    $lines = [];
    foreach ($areas as $area => $rights) {
        $verbs = [];
        foreach ($rights as $column => $verb) {
            if (($member[$column] ?? 'NO') === 'YES') {
                $verbs[] = $verb;
            }
        }
        if ($verbs !== []) {
            $lines[] = ['area' => $area, 'text' => pc_join_words($verbs)];
        }
    }

    return $lines;
}

// =============================================================================
// Anmeldung: Drossel, Weiterleitung, Abmelden
// =============================================================================

/**
 * IP-Adresse für die Anmeldedrossel. IPv6-Adressen werden auf ihr /64-Netz
 * gekürzt, weil ein Anschluss meist ein ganzes /64 besitzt.
 * X-Forwarded-For wird bewusst nicht ausgewertet (fälschbar).
 */
function pc_client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === '') {
        return PHP_SAPI === 'cli' ? 'cli' : 'unbekannt';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        $packed = inet_pton($ip);
        if ($packed !== false) {
            $network = inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8));
            if ($network !== false) {
                return $network . '/64';
            }
        }
    }

    return substr($ip, 0, 45);
}

/**
 * E-Mail-Adresse in der Form, unter der Fehlversuche gezählt werden.
 */
function pc_login_email_key(string $email): string
{
    return mb_substr(mb_strtolower(trim($email), 'UTF-8'), 0, 200, 'UTF-8');
}

/**
 * Sekunden, bis wieder ein Anmeldeversuch erlaubt ist (0 = sofort).
 * Gesperrt ist, wer in den letzten 15 Minuten PC_LOGIN_MAX_FAILURES
 * Fehlversuche von derselben IP ODER für dieselbe E-Mail-Adresse hatte.
 */
function pc_login_throttle_wait(mysqli $conn, string $ip, string $emailKey): int
{
    $now = time();
    $since = $now - PC_LOGIN_WINDOW;
    $offset = PC_LOGIN_MAX_FAILURES - 1;
    $until = 0;

    try {
        $queries = [
            'SELECT time FROM pc_login_attempts WHERE ip = ? AND time > ? ORDER BY time DESC LIMIT 1 OFFSET ?' => $ip,
            'SELECT time FROM pc_login_attempts WHERE email = ? AND time > ? ORDER BY time DESC LIMIT 1 OFFSET ?' => $emailKey,
        ];
        foreach ($queries as $sql => $value) {
            if ($value === '') {
                continue;
            }
            $stmt = db_prepare($conn, $sql);
            $stmt->bind_param('sii', $value, $since, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result instanceof mysqli_result ? $result->fetch_row() : null;
            $stmt->close();
            if (is_array($row)) {
                $until = max($until, (int) $row[0] + PC_LOGIN_WINDOW);
            }
        }
    } catch (Throwable $e) {
        // Tabelle fehlt (update.php noch nicht gelaufen): Notbehelf je Sitzung
        error_log('PowerClan: Anmeldedrossel ohne pc_login_attempts: ' . $e->getMessage());
        $recent = array_values(array_filter(
            (array) ($_SESSION['login_failures'] ?? []),
            static fn ($t): bool => (int) $t > $since
        ));
        rsort($recent);
        if (count($recent) >= PC_LOGIN_MAX_FAILURES) {
            $until = (int) $recent[$offset] + PC_LOGIN_WINDOW;
        }
    }

    return max(0, $until - $now);
}

/**
 * Merkt sich einen Fehlversuch (je IP und E-Mail-Adresse).
 */
function pc_login_record_failure(mysqli $conn, string $ip, string $emailKey): void
{
    $now = time();
    try {
        $stmt = db_prepare($conn, 'INSERT INTO pc_login_attempts (ip, email, time) VALUES (?, ?, ?)');
        $stmt->bind_param('ssi', $ip, $emailKey, $now);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('PowerClan: Fehlversuch nicht gespeichert: ' . $e->getMessage());
        $failures = (array) ($_SESSION['login_failures'] ?? []);
        $failures[] = $now;
        $_SESSION['login_failures'] = $failures;
    }
}

/**
 * Löscht nach erfolgreicher Anmeldung die Fehlversuche dieser E-Mail-Adresse.
 */
function pc_login_clear_failures(mysqli $conn, string $emailKey): void
{
    unset($_SESSION['login_failures']);
    try {
        $stmt = db_prepare($conn, 'DELETE FROM pc_login_attempts WHERE email = ?');
        $stmt->bind_param('s', $emailKey);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('PowerClan: Fehlversuche nicht gelöscht: ' . $e->getMessage());
    }
}

/**
 * Räumt Fehlversuche auf, die älter als einen Tag sind.
 */
function pc_login_cleanup(mysqli $conn): void
{
    $before = time() - PC_LOGIN_RETENTION;
    try {
        $stmt = db_prepare($conn, 'DELETE FROM pc_login_attempts WHERE time < ?');
        $stmt->bind_param('i', $before);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('PowerClan: Fehlversuche nicht aufgeräumt: ' . $e->getMessage());
    }
}

/**
 * Meldung für eine gesperrte Anmeldung mit Wartezeit in Minuten.
 */
function pc_login_throttle_message(int $waitSeconds): string
{
    $minutes = max(1, (int) ceil($waitSeconds / 60));

    return 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte warte '
        . ($minutes === 1 ? 'eine Minute' : $minutes . ' Minuten')
        . ' und versuche es dann erneut.';
}

/**
 * Prüft E-Mail-Adresse und Passwort. Alte Hashes (base64 aus 1.x,
 * veraltete bcrypt-Kosten) werden dabei auf den aktuellen Hash umgestellt.
 *
 * @return int ID des Mitglieds oder 0
 */
function pc_admin_verify_credentials(mysqli $conn, string $email, string $password): int
{
    if ($email === '' || $password === '' || !validate_email($email)) {
        return 0;
    }

    $candidate = null;
    $stmt = db_prepare($conn, 'SELECT id, password FROM pc_members WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result && mysqli_num_rows($result) === 1) {
        $candidate = mysqli_fetch_array($result, MYSQLI_ASSOC);
    }
    $stmt->close();

    if (!is_array($candidate)) {
        // Unbekannte Adresse: Die Prüfung läuft trotzdem gegen einen Hash, damit die
        // Rechenzeit gleich bleibt und sich Adressen nicht erraten lassen. ID 0 meldet
        // niemanden an.
        $candidate = ['id' => 0, 'password' => '$2y$12$Y1vPCUVZpvst3iXStuedLO3iz1otWPBgb8mk/01udu9VtqCaCC9oS'];
    }

    $memberId = (int) $candidate['id'];
    $storedPassword = (string) ($candidate['password'] ?? '');
    $authenticated = false;
    $rehash = false;

    if (str_starts_with($storedPassword, '$2y$') || str_starts_with($storedPassword, '$argon2')) {
        $authenticated = password_verify($password, $storedPassword);
        $rehash = $authenticated && password_needs_rehash($storedPassword, PASSWORD_DEFAULT);
    } elseif ($storedPassword !== '' && hash_equals($storedPassword, base64_encode($password))) {
        $authenticated = true;
        $rehash = true;
    }

    if ($rehash && $memberId > 0) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $update = db_prepare($conn, 'UPDATE pc_members SET password = ? WHERE id = ?');
        $update->bind_param('si', $newHash, $memberId);
        $update->execute();
        $update->close();
    }

    return $authenticated ? $memberId : 0;
}

/**
 * Ein Anmeldeversuch samt Drossel.
 *
 * @return array{status: 'ok'|'failed'|'throttled', member_id: int, wait: int}
 */
function pc_admin_attempt_login(mysqli $conn, string $email, string $password, string $ip): array
{
    $email = trim($email);
    $emailKey = pc_login_email_key($email);

    pc_login_cleanup($conn);
    $wait = pc_login_throttle_wait($conn, $ip, $emailKey);
    if ($wait > 0) {
        return ['status' => 'throttled', 'member_id' => 0, 'wait' => $wait];
    }

    $memberId = pc_admin_verify_credentials($conn, $email, $password);
    if ($memberId > 0) {
        pc_login_clear_failures($conn, $emailKey);
        return ['status' => 'ok', 'member_id' => $memberId, 'wait' => 0];
    }

    pc_login_record_failure($conn, $ip, $emailKey);
    $wait = pc_login_throttle_wait($conn, $ip, $emailKey);

    return ['status' => $wait > 0 ? 'throttled' : 'failed', 'member_id' => 0, 'wait' => $wait];
}

/**
 * Nur Seiten direkt in admin/ sind als Ziel nach der Anmeldung erlaubt
 * (z. B. „editwar.php?warid=3“); alles andere führt zu „index.php“.
 */
function pc_admin_safe_redirect(string $target): string
{
    if (preg_match('~^([A-Za-z0-9_]+\.php)(\?[^\s#\\\\]*)?$~', $target, $m) !== 1
        || !is_file(__DIR__ . '/' . $m[1])
    ) {
        return 'index.php';
    }

    return $target;
}

/**
 * Name des aufgerufenen Admin-Skripts, z. B. „editwar.php“.
 */
function pc_admin_current_script(): string
{
    foreach (['SCRIPT_NAME', 'PHP_SELF'] as $key) {
        $script = basename((string) ($_SERVER[$key] ?? ''));
        if (preg_match('~^[A-Za-z0-9_]+\.php$~', $script) === 1 && is_file(__DIR__ . '/' . $script)) {
            return $script;
        }
    }

    return 'index.php';
}

/**
 * Aufgerufene Admin-Seite samt Parametern als Ziel nach der Anmeldung (N5).
 * Anmelde-/Abmeldeparameter fallen weg; bei einem abgeschickten Formular auch
 * die Aktionsschalter (…=YES), damit nach der Anmeldung nichts ohne Daten
 * erneut ausgeführt wird.
 */
function pc_admin_current_target(): string
{
    $query = [];
    foreach ($_GET as $key => $value) {
        if (!is_string($key) || !is_scalar($value) || in_array($key, ['login', 'logout', 'token'], true)) {
            continue;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $value === 'YES') {
            continue;
        }
        $query[$key] = (string) $value;
    }
    $target = pc_admin_current_script() . ($query !== [] ? '?' . http_build_query($query) : '');

    return pc_admin_safe_redirect($target);
}

/**
 * Abmelde-Link mit dem Sitzungs-Token (N6).
 */
function pc_admin_logout_url(): string
{
    return 'index.php?logout=YES&token=' . rawurlencode(csrf_token());
}

/**
 * Prüft das Token eines Abmelde-Links.
 */
function pc_admin_logout_token_valid(string $token): bool
{
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    return $sessionToken !== '' && $token !== '' && hash_equals($sessionToken, $token);
}

/**
 * Anmeldeformular (Karte) für den Adminbereich.
 *
 * @param array{error?: string, notice?: string, notice_type?: string, email?: string, redirect?: string, action?: string} $options
 */
function pc_admin_login_form(array $options = []): string
{
    $error = (string) ($options['error'] ?? '');
    $notice = (string) ($options['notice'] ?? '');
    $noticeType = in_array($options['notice_type'] ?? '', ['success', 'warning', 'info'], true)
        ? (string) $options['notice_type'] : 'info';
    $redirect = pc_admin_safe_redirect((string) ($options['redirect'] ?? 'index.php'));
    $action = pc_admin_safe_redirect((string) ($options['action'] ?? 'index.php'));
    $action = strtok($action, '?') . '?login=YES';

    $html = '<div class="container">' . "\n"
        . '    <div class="row justify-content-center">' . "\n"
        . '        <div class="col-12 col-md-8 col-lg-5">' . "\n"
        . '            <div class="card shadow-sm">' . "\n"
        . '                <div class="card-header bg-body-secondary">' . "\n"
        . '                    <h1 class="h5 mb-0">Anmelden</h1>' . "\n"
        . '                </div>' . "\n"
        . '                <div class="card-body">' . "\n";
    if ($notice !== '') {
        $html .= '                    <div id="pcLoginNotice" class="alert alert-' . $noticeType . '" role="status">' . e($notice) . '</div>' . "\n";
    }
    if ($error !== '') {
        $html .= '                    <div id="pcLoginError" class="alert alert-danger" role="alert">' . e($error) . '</div>' . "\n";
    }
    $html .= '                    <p class="text-body-secondary small mb-3">' . "\n"
        . '                        Melde Dich mit Deiner E-Mail-Adresse und Deinem Passwort an, um den Adminbereich zu nutzen.' . "\n"
        . '                    </p>' . "\n"
        . '                    <form action="' . e($action) . '" method="post" novalidate>' . "\n"
        . '                        <input type="hidden" name="login_csrf" value="' . e(login_csrf_token()) . '">' . "\n"
        . '                        <input type="hidden" name="pc_redirect" value="' . e($redirect) . '">' . "\n"
        . '                        <div class="mb-3">' . "\n"
        . '                            <label for="loginemail" class="form-label">E-Mail-Adresse</label>' . "\n"
        . '                            <input id="loginemail" name="loginemail" type="email" class="form-control" maxlength="200" autocomplete="username" required value="' . e($options['email'] ?? '') . '">' . "\n"
        . '                        </div>' . "\n"
        . '                        <div class="mb-3">' . "\n"
        . '                            <label for="loginpassword" class="form-label">Passwort</label>' . "\n"
        . '                            <input id="loginpassword" name="loginpassword" type="password" class="form-control" maxlength="100" autocomplete="current-password" required>' . "\n"
        . '                        </div>' . "\n"
        . '                        <button id="pcLoginSubmit" type="submit" class="btn btn-primary w-100">Anmelden</button>' . "\n"
        . '                    </form>' . "\n"
        . '                </div>' . "\n"
        . '                <div class="card-footer text-body-secondary small text-center">' . "\n"
        . '                    Passwort vergessen? Ein Admin Deines Clans kann Dir ein neues setzen.' . "\n"
        . '                </div>' . "\n"
        . '            </div>' . "\n"
        . '        </div>' . "\n"
        . '    </div>' . "\n"
        . '</div>' . "\n";

    return $html;
}

/**
 * Load settings from database (admin version)
 */
if (!function_exists('getsettings')) {
    function getsettings(): void
    {
        global $conn, $settings;

        $query = 'SELECT * FROM pc_config WHERE id = 1';
        $result = $conn->query($query);

        if ($result === false || mysqli_num_rows($result) !== 1) {
            pc_error_page(
                500,
                'Konfiguration fehlt',
                'Die Konfiguration des Clans wurde in der Datenbank nicht gefunden. '
                . 'Ist PowerClan vollständig installiert?'
            );
        }

        $dbSettings = mysqli_fetch_array($result, MYSQLI_ASSOC);
        if (is_array($dbSettings)) {
            $settings = array_merge($settings ?? [], $dbSettings);
        }
    }
} // end function_exists('getsettings')

/**
 * Hash a password securely
 */
function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Safely escape output for HTML
 */
if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/**
 * Validate email address using filter_var (replaces deprecated eregi)
 */
if (!function_exists('validate_email')) {
    function validate_email(string $email): bool
    {
        return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }
}
