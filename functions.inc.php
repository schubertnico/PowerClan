<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Utility Functions
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/**
 * Display a default error message
 */
function default_error(string $url, string $error): void
{
    // Sanitize URL - block javascript:/data:/vbscript: (auch mit Leerzeichen davor)
    $safeUrl = e($url);
    if (preg_match('/^\s*(javascript|data|vbscript):/i', $url) === 1) {
        $safeUrl = '#';
    }

    $safeError = e($error);
    echo '<div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">'
        . '<span>' . $safeError . '</span>'
        . '<a class="btn btn-sm btn-outline-secondary" href="' . $safeUrl . '">Weiter</a>'
        . '</div>';
}

/**
 * Wandelt News- und Berichtstexte mit BB-Codes sicher in HTML um.
 *
 * Erlaubt sind:
 * - [b]…[/b], [u]…[/u], [i]…[/i] – nur paarweise; ein vergessenes Endtag
 *   bleibt als Text stehen und färbt nichts dahinter. Groß-/Kleinschreibung
 *   ist egal, Überkreuzungen werden sauber verschachtelt.
 * - [url]Adresse[/url], [url=Adresse]Text[/url], [url="Adresse"]Text[/url]
 *   – nur http:// und https:// (pc_valid_url()); „www.…“ bekommt https://
 *   vorangestellt und bleibt als Linktext sichtbar.
 * - [email]Adresse[/email], [email=Adresse]Text[/email] – nur gültige
 *   Adressen (validate_email()).
 *
 * Alles andere, auch ein Link mit ungültigem Ziel, bleibt als Text stehen.
 * Der Text wird zuerst vollständig mit e() maskiert; Link-Ziele werden dafür
 * zurückverwandelt, geprüft und erneut mit e() ins Attribut geschrieben.
 * Zeilenumbrüche werden zu <br>.
 */
function news_replace(string $text): string
{
    return nl2br(pc_bbcode_render(e($text), true));
}

/**
 * Zerlegt einen bereits maskierten Text in BB-Code-Bausteine und gibt HTML zurück.
 *
 * @param string $escaped    Mit e() maskierter Text
 * @param bool   $allowLinks false innerhalb eines Linktextes (keine Links im Link)
 */
function pc_bbcode_render(string $escaped, bool $allowLinks): string
{
    /** @var list<array{type: 'text'|'open'|'close', value: string, tag: string}> $tokens */
    $tokens = [];
    $offset = 0;
    $length = strlen($escaped);
    $pattern = '~\[(?:(?<link>url|email)(?:=(?<arg>[^\[\]]*))?|(?<slash>/?)(?<tag>[bui]))\]~i';

    while ($offset < $length
        && preg_match($pattern, $escaped, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset) === 1
    ) {
        $full = (string) $m[0][0];
        $start = (int) $m[0][1];
        if ($start > $offset) {
            $tokens[] = ['type' => 'text', 'value' => substr($escaped, $offset, $start - $offset), 'tag' => ''];
        }
        $offset = $start + strlen($full);

        if ($m['link'][0] !== null) {
            $link = $allowLinks
                ? pc_bbcode_link($escaped, strtolower((string) $m['link'][0]), $m['arg'][0], $offset)
                : null;
            if ($link !== null) {
                $tokens[] = ['type' => 'text', 'value' => $link['html'], 'tag' => ''];
                $offset = $link['end'];
            } else {
                $tokens[] = ['type' => 'text', 'value' => $full, 'tag' => ''];
            }
            continue;
        }

        $tokens[] = [
            'type' => $m['slash'][0] === '/' ? 'close' : 'open',
            'value' => $full,
            'tag' => strtolower((string) $m['tag'][0]),
        ];
    }
    if ($offset < $length) {
        $tokens[] = ['type' => 'text', 'value' => substr($escaped, $offset), 'tag' => ''];
    }

    return pc_bbcode_balance($tokens);
}

/**
 * Baut einen Link aus [url…]…[/url] bzw. [email…]…[/email], wenn das Ziel taugt.
 *
 * @param string      $escaped      Gesamter maskierter Text
 * @param string      $tag          „url“ oder „email“ (kleingeschrieben)
 * @param string|null $arg          Wert nach „=“ (maskiert) oder null bei [url]…[/url]
 * @param int         $contentStart Position direkt hinter dem öffnenden Tag
 * @return array{html: string, end: int}|null null, wenn kein gültiger Link entsteht
 */
function pc_bbcode_link(string $escaped, string $tag, ?string $arg, int $contentStart): ?array
{
    // Das nächste Link-Tag muss das passende Endtag sein (keine Links im Link).
    if (preg_match('~\[(/?)(url|email)\b~i', $escaped, $n, PREG_OFFSET_CAPTURE, $contentStart) !== 1
        || $n[1][0] !== '/'
        || strtolower($n[2][0]) !== $tag
    ) {
        return null;
    }
    $closeStart = (int) $n[0][1];
    $closeTag = '[/' . $tag . ']';
    if (strtolower(substr($escaped, $closeStart, strlen($closeTag))) !== $closeTag) {
        return null;
    }
    $inner = substr($escaped, $contentStart, $closeStart - $contentStart);

    // Ziel im Klartext prüfen: Maskierung von e() genau rückgängig machen.
    $target = trim(htmlspecialchars_decode($arg ?? $inner, ENT_QUOTES));
    if ($arg !== null && preg_match('/^(["\'])(.*)\1$/s', $target, $quoted) === 1) {
        $target = trim($quoted[2]);
    }

    if ($tag === 'url') {
        if (preg_match('/^www\./i', $target) === 1) {
            $target = 'https://' . $target;
        }
        if (!pc_valid_url($target)) {
            return null;
        }
        $href = $target;
        $attributes = ' target="_blank" rel="noopener noreferrer"';
    } else {
        if (preg_match('/^mailto:/i', $target) === 1) {
            $target = substr($target, 7);
        }
        // Keine Zusätze wie ?cc= im mailto-Link
        if (!validate_email($target) || preg_match('~[?&%#/]~', $target) === 1) {
            return null;
        }
        $href = 'mailto:' . $target;
        $attributes = '';
    }

    if ($arg === null) {
        // [url]www.example.org[/url]: Linktext genau wie eingegeben (maskiert)
        $label = trim($inner);
    } else {
        $label = pc_bbcode_render($inner, false);
        if (trim(strip_tags($label)) === '') {
            $label = e($target);
        }
    }

    return [
        'html' => '<a href="' . e($href) . '"' . $attributes . '>' . $label . '</a>',
        'end' => $closeStart + strlen($closeTag),
    ];
}

/**
 * Setzt [b]/[u]/[i] nur dort um, wo es ein passendes Gegenstück gibt, und
 * erzeugt immer korrekt verschachteltes HTML.
 *
 * @param list<array{type: 'text'|'open'|'close', value: string, tag: string}> $tokens
 */
function pc_bbcode_balance(array $tokens): string
{
    // 1. Je Tag-Art Öffnen und Schließen wie Klammern paaren
    $paired = [];
    $stacks = ['b' => [], 'u' => [], 'i' => []];
    foreach ($tokens as $index => $token) {
        if ($token['type'] === 'open') {
            $stacks[$token['tag']][] = $index;
        } elseif ($token['type'] === 'close' && $stacks[$token['tag']] !== []) {
            $paired[array_pop($stacks[$token['tag']])] = true;
            $paired[$index] = true;
        }
    }

    // 2. Ausgeben; bei Überkreuzung innere Tags schließen und danach wieder öffnen
    $html = '';
    $open = [];
    foreach ($tokens as $index => $token) {
        if ($token['type'] === 'text' || !isset($paired[$index])) {
            $html .= $token['value'];
            continue;
        }
        $tag = $token['tag'];
        if ($token['type'] === 'open') {
            $html .= '<' . $tag . '>';
            $open[] = $tag;
            continue;
        }
        $reopen = [];
        while ($open !== []) {
            $top = array_pop($open);
            $html .= '</' . $top . '>';
            if ($top === $tag) {
                break;
            }
            $reopen[] = $top;
        }
        foreach (array_reverse($reopen) as $again) {
            $html .= '<' . $again . '>';
            $open[] = $again;
        }
    }
    while ($open !== []) {
        $html .= '</' . array_pop($open) . '>';
    }

    return $html;
}

/**
 * Load settings from database
 */
function getsettings(): void
{
    global $conn, $settings;

    $dbSettings = null;
    try {
        $result = $conn->query('SELECT * FROM pc_config WHERE id = 1');
        if (!$result instanceof mysqli_result) {
            throw new Exception('Failed to load configuration');
        }
        if (mysqli_num_rows($result) === 1) {
            $dbSettings = mysqli_fetch_array($result, MYSQLI_ASSOC);
        }
    } catch (Exception $e) {
        error_log('PowerClan: ' . $e->getMessage());
        pc_error_page(
            500,
            'Konfiguration nicht lesbar',
            'Die Konfiguration konnte nicht aus der Datenbank geladen werden. '
            . 'Die genaue Ursache steht im Fehlerprotokoll des Servers.'
        );
    }

    if (!is_array($dbSettings)) {
        pc_error_page(
            500,
            'Konfiguration fehlt',
            'Die Konfiguration des Clans wurde in der Datenbank nicht gefunden. '
            . 'Ist PowerClan vollständig installiert?'
        );
    }
    $settings = array_merge(is_array($settings) ? $settings : [], $dbSettings);
}

/**
 * Zählt alle Clanwars nach Ausgang – mit derselben Regel wie überall
 * (pc_war_result()).
 *
 * @return array{won: int, lost: int, draw: int, open: int, total: int}
 */
function pc_war_stats(mysqli $conn): array
{
    $stats = ['won' => 0, 'lost' => 0, 'draw' => 0, 'open' => 0, 'total' => 0];
    $result = $conn->query('SELECT * FROM pc_wars');
    if (!$result instanceof mysqli_result) {
        return $stats;
    }
    while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)) {
        $stats[pc_war_result($row)['status']]++;
        $stats['total']++;
    }

    return $stats;
}

/**
 * Gibt die Statistik-Karten der Clanwar-Liste aus.
 */
function getwarstats(): void
{
    global $conn;

    $stats = pc_war_stats($conn);
    $num_won = $stats['won'];
    $num_lost = $stats['lost'];
    $num_draw = $stats['draw'];
    $num_open = $stats['open'];
    $allnum = $stats['total'];

    // Die Bedeutung steht immer zusätzlich als Text an der Karte, nicht nur in der Farbe.
    ?>
    <div class="row row-cols-2 row-cols-md-5 g-3 mb-4" aria-label="Clanwar-Statistik">
        <div class="col">
            <div class="card text-bg-success h-100">
                <div class="card-body text-center">
                    <div class="text-uppercase small">Gewonnen</div>
                    <div class="display-6 fw-bold"><?php echo $num_won; ?></div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card text-bg-danger h-100">
                <div class="card-body text-center">
                    <div class="text-uppercase small">Verloren</div>
                    <div class="display-6 fw-bold"><?php echo $num_lost; ?></div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card text-bg-warning h-100">
                <div class="card-body text-center">
                    <div class="text-uppercase small">Unentschieden</div>
                    <div class="display-6 fw-bold"><?php echo $num_draw; ?></div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card text-bg-secondary h-100">
                <div class="card-body text-center">
                    <div class="text-uppercase small">Offen</div>
                    <div class="display-6 fw-bold"><?php echo $num_open; ?></div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card text-bg-primary h-100">
                <div class="card-body text-center">
                    <div class="text-uppercase small">Gesamt</div>
                    <div class="display-6 fw-bold"><?php echo $allnum; ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php
    // Die Farben der Konfiguration (clrwon/clrdraw/clrlost) werden seit 2.4 nicht mehr
    // gepflegt; die Karten nutzen feste Bootstrap-Kontextfarben.
}

/**
 * Liefert ein einzelnes Map-Ergebnis als Bootstrap-Markup zurück.
 *
 * Es gilt dieselbe Regel wie in pc_war_result(): Ein Ergebnis-Badge gibt es nur
 * für eine Map mit Namen UND gültigem Ergebnis („13:11“); nur diese Runden
 * fließen in $endres ein. Die Bedeutung (gewonnen/verloren/unentschieden) steht
 * zusätzlich in `aria-label` und `title`, nicht nur in der Farbe.
 *
 * @param string|null $mapName  Name der Map (z. B. de_dust2).
 * @param string|null $screen   Optionaler Screenshot-Dateiname unterhalb von images/wars/.
 * @param string|null $resRaw   Rohwert wie "16:14".
 * @param array{0:int,1:int} $endres Aufaddiertes Gesamtergebnis (wird modifiziert).
 */
function pc_render_war_map_cell(?string $mapName, ?string $screen, ?string $resRaw, array &$endres): string
{
    $name = trim((string) $mapName);
    $map = e($name);
    $screen = trim((string) $screen);

    if ($screen !== '') {
        $cell = '<a class="link-secondary" href="showpic.php?path=images/wars/' . e(rawurlencode($screen)) . '">'
            . ($map !== '' ? $map : 'Screenshot') . '</a>';
    } else {
        $cell = '<span>' . ($map !== '' ? $map : '<span class="text-body-secondary">—</span>') . '</span>';
    }

    $res = $name !== '' ? pc_parse_result($resRaw) : null;
    if ($res !== null) {
        [$r0, $r1] = $res;

        if ($r0 > $r1) {
            $cls = 'pc-result pc-result-won';
            $label = 'Gewonnen';
        } elseif ($r0 === $r1) {
            $cls = 'pc-result pc-result-draw';
            $label = 'Unentschieden';
        } else {
            $cls = 'pc-result pc-result-lost';
            $label = 'Verloren';
        }
        $endres[0] += $r0;
        $endres[1] += $r1;

        $cell .= '<br><span class="' . $cls . '" aria-label="' . $label . '" title="' . $label . '">'
            . $r0 . ':' . $r1
            . '</span>';
    }

    return $cell;
}

/**
 * Safely escape output for HTML
 * (ungültiges UTF-8 wird ersetzt statt den ganzen Text zu verschlucken)
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Relativer Weg vom aufgerufenen Skript zum PowerClan-Ordner („“ oder „../“),
 * damit eigenständige Seiten Bootstrap auch aus admin/ heraus finden.
 */
function pc_base_prefix(): string
{
    $script = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    $dir = $script !== '' ? realpath(dirname($script)) : false;
    $root = realpath(__DIR__);
    if ($dir === false || $root === false || $dir === $root
        || !str_starts_with($dir, $root . DIRECTORY_SEPARATOR)
    ) {
        return '';
    }
    $depth = substr_count(substr($dir, strlen($root) + 1), DIRECTORY_SEPARATOR) + 1;

    return str_repeat('../', $depth);
}

/**
 * Pfad und Query der vorherigen Seite, wenn sie auf demselben Host liegt, sonst ''.
 */
function pc_same_host_referer(): string
{
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($referer === '' || $host === '') {
        return '';
    }
    $parts = parse_url($referer);
    if (!is_array($parts) || !isset($parts['host'], $parts['path'])) {
        return '';
    }
    $refererHost = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (strcasecmp($refererHost, $host) !== 0) {
        return '';
    }

    return $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

/**
 * Gibt eine kleine, eigenständige Fehlerseite im Bootstrap-Layout aus und
 * beendet das Skript (Datenbank, Konfiguration, Sicherheitsprüfung …).
 * Bereits gepufferte Ausgabe wird verworfen. Auf der Kommandozeile (Tests)
 * wird stattdessen eine RuntimeException geworfen.
 *
 * @param int    $status   HTTP-Statuscode
 * @param string $title    Überschrift, z. B. „Datenbank nicht erreichbar“
 * @param string $message  Erklärung in ganzen Sätzen
 * @param string $linkUrl  Ziel des Knopfes (leer: Startseite des jeweiligen Bereichs)
 * @param string $linkText Beschriftung des Knopfes
 */
function pc_error_page(int $status, string $title, string $message, string $linkUrl = '', string $linkText = ''): never
{
    if (PHP_SAPI === 'cli') {
        throw new RuntimeException($title . ': ' . $message);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    $prefix = pc_base_prefix();
    if ($linkUrl === '') {
        $linkUrl = 'index.php';
        $linkText = $linkText !== '' ? $linkText : 'Zur Startseite';
    }
    $linkText = $linkText !== '' ? $linkText : 'Zurück';

    echo '<!DOCTYPE html>' . "\n"
        . '<html lang="de">' . "\n"
        . '<head>' . "\n"
        . '    <meta charset="UTF-8">' . "\n"
        . '    <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
        . '    <meta name="robots" content="noindex">' . "\n"
        . '    <title>' . e($title) . '</title>' . "\n"
        . '    <link rel="stylesheet" href="' . e($prefix) . 'assets/bootstrap-5.3.3/css/bootstrap.min.css">' . "\n"
        . '</head>' . "\n"
        . '<body class="bg-body-tertiary">' . "\n"
        . '<main class="container py-5" style="max-width: 40rem;">' . "\n"
        . '    <div class="card shadow-sm">' . "\n"
        . '        <div class="card-body p-4">' . "\n"
        . '            <h1 class="h4 mb-3">' . e($title) . '</h1>' . "\n"
        . '            <div id="pcErrorMessage" class="alert alert-danger" role="alert">' . e($message) . '</div>' . "\n"
        . '            <a id="pcErrorBack" class="btn btn-primary" href="' . e($linkUrl) . '">' . e($linkText) . '</a>' . "\n"
        . '        </div>' . "\n"
        . '    </div>' . "\n"
        . '</main>' . "\n"
        . '</body>' . "\n"
        . '</html>' . "\n";
    exit;
}

/**
 * Größe aus einer php.ini-Angabe wie „55M“ in Byte (0 = unbegrenzt/unbekannt).
 */
function pc_ini_bytes(string $directive): int
{
    $value = trim((string) ini_get($directive));
    if ($value === '') {
        return 0;
    }

    return max(0, ini_parse_quantity($value));
}

/**
 * Byte-Angabe für Meldungen, z. B. „50 MB“.
 */
function pc_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return str_replace('.', ',', (string) round($bytes / 1048576, 1)) . ' MB';
    }
    if ($bytes >= 1024) {
        return (string) round($bytes / 1024) . ' KB';
    }

    return $bytes . ' Byte';
}

/**
 * true, wenn ein POST größer als post_max_size war: PHP verwirft dann alle
 * Felder samt CSRF-Token, $_POST und $_FILES sind leer.
 */
function pc_post_too_large(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || $_POST !== [] || $_FILES !== []) {
        return false;
    }
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $limit = pc_ini_bytes('post_max_size');

    return $limit > 0 && $length > $limit;
}

/**
 * Validate email address
 * Replaces deprecated eregi() function
 */
function validate_email(string $email): bool
{
    return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
}

// =============================================================================
// CSRF Protection Functions
// =============================================================================

/**
 * Generate or retrieve CSRF token
 * Stores token in session for validation
 */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Output CSRF token as hidden form field
 * Use inside <form> tags
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate CSRF token from POST request
 * Returns true if valid, false otherwise
 */
function csrf_validate(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $postToken = $_POST['csrf_token'] ?? '';

    if ($sessionToken === '' || $postToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $postToken);
}

/**
 * Validate CSRF token and stop with an error page if invalid.
 * Use at the beginning of POST handlers.
 *
 * Das Token gilt für die ganze Sitzung (erneuert wird es nur beim Anmelden),
 * damit mehrere Tabs nebeneinander funktionieren.
 */
function csrf_check(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    if (csrf_validate()) {
        return;
    }
    if (PHP_SAPI === 'cli') {
        throw new RuntimeException('CSRF validation failed');
    }

    $back = pc_same_host_referer();
    if (pc_post_too_large()) {
        pc_error_page(
            413,
            'Daten zu groß',
            'Die gesendeten Daten sind größer als erlaubt (höchstens '
            . pc_format_bytes(pc_ini_bytes('post_max_size')) . ' auf einmal). '
            . 'Bitte wähle kleinere Dateien und versuche es noch einmal.',
            $back,
            'Zurück zum Formular'
        );
    }
    pc_error_page(
        403,
        'Sicherheitsprüfung fehlgeschlagen',
        'Das Formular ist abgelaufen oder wurde nicht von dieser Seite abgeschickt. '
        . 'Bitte lade das Formular neu und versuche es noch einmal.',
        $back,
        $back !== '' ? 'Formular neu laden' : ''
    );
}

/**
 * Regenerate CSRF token (beim Anmelden; nicht nach jedem Formular)
 */
function csrf_regenerate(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Login-CSRF-Token (separat vom normalen CSRF, damit ein Logout den normalen Token rotieren kann,
 * ohne die Login-Seite zu invalidieren).
 */
function login_csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['login_csrf'])) {
        $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['login_csrf'];
}

function login_csrf_validate(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $postToken = $_POST['login_csrf'] ?? '';
    $sessionToken = $_SESSION['login_csrf'] ?? '';
    if (!is_string($postToken) || $postToken === '' || !is_string($sessionToken) || $sessionToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $postToken);
}

// =============================================================================
// Gemeinsame Helfer (seit 2.4)
// =============================================================================

if (!defined('PC_VERSION')) {
    define('PC_VERSION', '2.4.0');
}

/** Vorgabe der Ligen, solange in der Konfiguration keine eigenen stehen. */
const PC_DEFAULT_LEAGUES = ['Freundschaftsspiel', 'Training', 'Liga', 'Turnier'];

/**
 * Prüft eine Web-Adresse (Homepage, Bild): nur http:// und https://.
 * Leere Eingaben sind Sache des Aufrufers. Zeichen, die in einer Adresse
 * nichts verloren haben und nur zum Ausbrechen aus HTML taugen
 * (" < > ` \ und Steuerzeichen), werden abgelehnt.
 */
function pc_valid_url(string $url): bool
{
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x20\x7f"<>`\\\\]/', $url) === 1
        || filter_var($url, FILTER_VALIDATE_URL) === false
    ) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

    return $scheme === 'http' || $scheme === 'https';
}

/**
 * Prüft ein neues Passwort nach denselben Regeln an allen Stellen.
 * Das Passwort wird nicht getrimmt: gespeichert wird genau, was beim
 * Anmelden eingegeben werden muss.
 *
 * @return string|null Fehlermeldung oder null, wenn das Passwort taugt
 */
function pc_password_problem(string $password): ?string
{
    if (trim($password) === '') {
        return 'Bitte gib ein Passwort ein.';
    }
    if (mb_strlen($password, 'UTF-8') < 8) {
        return 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    }
    if (mb_strlen($password, 'UTF-8') > 100) {
        return 'Das Passwort darf höchstens 100 Zeichen lang sein.';
    }
    if ($password !== trim($password)) {
        return 'Das Passwort darf nicht mit einem Leerzeichen beginnen oder enden.';
    }

    return null;
}

/**
 * Zerlegt ein Map-Ergebnis „eigene:gegner“, etwa „13:11“.
 *
 * @return array{0:int,1:int}|null null bei leerem oder ungültigem Wert
 */
function pc_parse_result(?string $raw): ?array
{
    if ($raw === null || !preg_match('/^\s*(\d{1,3})\s*:\s*(\d{1,3})\s*$/', $raw, $m)) {
        return null;
    }

    return [(int) $m[1], (int) $m[2]];
}

/**
 * Gesamtergebnis eines Clanwars – eine Regel für Startseite, Clanwar-Liste,
 * Statistik und Adminbereich.
 *
 * Gezählt werden die Runden aller Maps, die einen Namen UND ein gültiges
 * Ergebnis haben. Ohne ein solches Map-Ergebnis ist der Clanwar „offen“
 * (ein Termin).
 *
 * @param array<string, mixed> $row Zeile aus pc_wars
 * @return array{own:int, enemy:int, maps:int, status:'open'|'won'|'draw'|'lost', label:string}
 */
function pc_war_result(array $row): array
{
    $own = 0;
    $enemy = 0;
    $maps = 0;
    for ($i = 1; $i <= 3; $i++) {
        $name = trim((string) ($row['map' . $i] ?? ''));
        $res = pc_parse_result(isset($row['res' . $i]) ? (string) $row['res' . $i] : null);
        if ($name === '' || $res === null) {
            continue;
        }
        $own += $res[0];
        $enemy += $res[1];
        $maps++;
    }

    if ($maps === 0) {
        $status = 'open';
    } elseif ($own > $enemy) {
        $status = 'won';
    } elseif ($own === $enemy) {
        $status = 'draw';
    } else {
        $status = 'lost';
    }
    $labels = ['open' => 'Offen', 'won' => 'Gewonnen', 'draw' => 'Unentschieden', 'lost' => 'Verloren'];

    return ['own' => $own, 'enemy' => $enemy, 'maps' => $maps, 'status' => $status, 'label' => $labels[$status]];
}

/**
 * Ligen aus der Konfiguration (eine je Zeile), sonst die Vorgabe.
 *
 * @return list<string>
 */
function pc_leagues(): array
{
    global $settings;

    $raw = (string) ($settings['leagues'] ?? '');
    $list = [];
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line !== '' && !in_array($line, $list, true)) {
            $list[] = $line;
        }
    }

    return $list !== [] ? $list : PC_DEFAULT_LEAGUES;
}

/** Adresse des Adminbereichs aus der Konfiguration („Adresse der Clanseite“ + admin/). */
function pc_admin_url(): string
{
    global $settings;

    $base = trim((string) ($settings['url'] ?? ''));
    if ($base === '') {
        return 'admin/';
    }

    return rtrim($base, '/') . '/admin/';
}

/**
 * Verschickt eine Text-Mail in UTF-8 mit Clanname als Absendername.
 * Absender ist „Absender-Adresse“ aus der Konfiguration, ersatzweise
 * noreply@<Host>.
 */
function pc_mail(string $to, string $subject, string $body): bool
{
    global $settings;

    $to = trim($to);
    if (!validate_email($to)) {
        return false;
    }

    $from = trim((string) ($settings['mail_from'] ?? ''));
    if (!validate_email($from)) {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = preg_replace('/[^A-Za-z0-9.\-]/', '', explode(':', $host)[0]) ?: 'localhost';
        $from = 'noreply@' . $host;
    }
    $name = trim((string) ($settings['clanname'] ?? 'PowerClan'));
    $name = str_replace(["\r", "\n"], '', $name !== '' ? $name : 'PowerClan');

    $headers = 'From: ' . mb_encode_mimeheader($name, 'UTF-8', 'Q') . ' <' . $from . ">\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n"
        . 'X-Mailer: PowerClan ' . PC_VERSION;

    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'Q'), str_replace("\r\n", "\n", $body), $headers);
}

// =============================================================================
// Database Helper Functions
// =============================================================================

/**
 * Prepare a SQL statement with error handling
 *
 * @throws RuntimeException if prepare fails
 */
function db_prepare(mysqli $conn, string $query): mysqli_stmt
{
    $stmt = $conn->prepare($query);
    if ($stmt === false) {
        throw new RuntimeException('Failed to prepare statement: ' . $conn->error);
    }
    return $stmt;
}

/**
 * Execute a query and return the result with error handling
 *
 * @throws RuntimeException if query fails
 */
function db_query(mysqli $conn, string $query): mysqli_result
{
    $result = $conn->query($query);
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException('Query failed: ' . $conn->error);
    }
    return $result;
}
