<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Clanwars im Adminbereich: Formular, Prüfung der Eingaben, Screenshots
 *
 * Gemeinsam genutzt von addwar.php, editwar.php und delwar.php.
 *
 * Screenshots liegen als images/wars/{ID}_map{1|2|3}.{jpg|png|webp}; die
 * Spalten screen1–3 in pc_wars enthalten den Dateinamen.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

// Das Formular nutzt die BB-Code-Leiste (pc_bbcode_toolbar, pc_bbcode_help).
require_once __DIR__ . '/bbcode.inc.php';

/** Erlaubte Bildtypen für Screenshots: Endung => MIME-Typ. */
const PC_WAR_IMAGE_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

/** Frühestes und spätestes Jahr für einen Termin (pc_wars.time ist seit 2.4 ein bigint). */
const PC_WAR_MIN_YEAR = 1970;
const PC_WAR_MAX_YEAR = 2099;

/** Höchstlängen laut powerclan.sql. */
const PC_WAR_MAX_LENGTH = [
    'enemy' => 150,
    'enemy_tag' => 10,
    'homepage' => 250,
    'league' => 150,
    'map1' => 100,
    'map2' => 100,
    'map3' => 100,
];

/**
 * Ordner der Screenshots (ohne abschließenden Schrägstrich).
 * Tests können ihn über die Konstante PC_WAR_SCREEN_DIR umlenken.
 */
function pc_war_screen_dir(): string
{
    if (defined('PC_WAR_SCREEN_DIR')) {
        return rtrim((string) constant('PC_WAR_SCREEN_DIR'), '/\\');
    }

    return dirname(__DIR__) . '/images/wars';
}

/**
 * Größte Datei, die der Server annimmt: das Kleinere aus upload_max_filesize
 * und post_max_size. 0 = keine Grenze bekannt.
 */
function pc_war_upload_limit(): int
{
    $limits = array_filter(
        [pc_ini_bytes('upload_max_filesize'), pc_ini_bytes('post_max_size')],
        static fn (int $bytes): bool => $bytes > 0
    );

    return $limits === [] ? 0 : min($limits);
}

/**
 * Meldung, wenn pc_post_too_large() zutrifft: PHP hat dann alle Felder samt
 * CSRF-Token verworfen.
 */
function pc_war_post_too_large_message(): string
{
    return 'Die gewählten Dateien sind zusammen größer als ' . pc_format_bytes(pc_ini_bytes('post_max_size'))
        . ' – mehr nimmt der Server auf einmal nicht an. Es wurde nichts gespeichert. '
        . 'Wähle kleinere Screenshots oder lade sie nacheinander hoch.';
}

/**
 * Ligen für die Auswahl: die Liste aus der Konfiguration, dazu die aktuell
 * gespeicherte Liga, falls sie dort nicht (mehr) steht.
 *
 * @return list<string>
 */
function pc_war_league_options(string $current): array
{
    $leagues = pc_leagues();
    if ($current !== '' && !in_array($current, $leagues, true)) {
        $leagues[] = $current;
    }

    return $leagues;
}

/**
 * Formularwerte aus einer Zeile von pc_wars, ohne Zeile die Vorgaben für
 * einen neuen Clanwar (heute, 20:00 Uhr, erste Liga).
 *
 * @param array<string, mixed>|null $row
 * @return array<string, string>
 */
function pc_war_form_values(?array $row): array
{
    $values = [];
    foreach (['enemy', 'enemy_tag', 'homepage', 'league', 'map1', 'map2', 'map3', 'res1', 'res2', 'res3', 'report'] as $field) {
        $values[$field] = $row === null ? '' : (string) ($row[$field] ?? '');
    }
    if ($row === null) {
        $values['league'] = pc_leagues()[0] ?? '';
        $values['war_date'] = date('Y-m-d');
        $values['war_time'] = '20:00';
    } else {
        $time = (int) ($row['time'] ?? 0);
        $values['war_date'] = date('Y-m-d', $time);
        $values['war_time'] = date('H:i', $time);
    }

    return $values;
}

/**
 * Liest und prüft die Felder des Clanwar-Formulars (ohne Dateien).
 *
 * - Pflicht: Gegner, Clantag, Liga, Datum, Uhrzeit, Map 1
 * - Homepage optional, nur http(s)
 * - Liga aus pc_leagues() oder die bisher gespeicherte
 * - Ergebnisse leer (Termin) oder „eigene:gegnerische“ Runden, nur mit Map-Namen
 * - Datum und Uhrzeit unverändert: der gespeicherte Zeitpunkt bleibt auf die
 *   Sekunde erhalten
 *
 * @param array<mixed> $post   meist $_POST
 * @param array<string, mixed>|null $stored gespeicherte Zeile beim Bearbeiten
 * @return array{values: array<string, string>, remove: array<int, bool>, errors: array<string, string>, time: int}
 */
function pc_war_read_form(array $post, ?array $stored): array
{
    $text = static fn (string $key): string => is_scalar($post[$key] ?? null) ? trim((string) $post[$key]) : '';

    $values = [];
    foreach (['enemy', 'enemy_tag', 'homepage', 'league', 'war_date', 'war_time', 'map1', 'map2', 'map3', 'res1', 'res2', 'res3', 'report'] as $field) {
        $values[$field] = $text($field);
    }
    $removeRaw = is_array($post['screen_remove'] ?? null) ? $post['screen_remove'] : [];
    $remove = [];
    for ($i = 1; $i <= 3; $i++) {
        $remove[$i] = ($removeRaw[$i] ?? '') === '1';
    }

    $errors = [];
    if ($values['enemy'] === '') {
        $errors['enemy'] = 'Bitte gib den Namen des Gegners ein.';
    }
    if ($values['enemy_tag'] === '') {
        $errors['enemy_tag'] = 'Bitte gib den Clantag des Gegners ein.';
    }
    if ($values['map1'] === '') {
        $errors['map1'] = 'Bitte gib den Namen von Map 1 ein.';
    }
    if ($values['homepage'] !== '' && !pc_valid_url($values['homepage'])) {
        $errors['homepage'] = 'Die Homepage muss eine vollständige Adresse mit http:// oder https:// sein.';
    }
    foreach (PC_WAR_MAX_LENGTH as $field => $max) {
        if (!isset($errors[$field]) && mb_strlen($values[$field], 'UTF-8') > $max) {
            $errors[$field] = 'Höchstens ' . $max . ' Zeichen.';
        }
    }
    if (strlen($values['report']) > 65535) {
        $errors['report'] = 'Der Bericht ist zu lang.';
    }

    $storedLeague = $stored === null ? '' : (string) ($stored['league'] ?? '');
    if ($values['league'] === '' || (!in_array($values['league'], pc_leagues(), true) && $values['league'] !== $storedLeague)) {
        $errors['league'] = 'Bitte wähle eine Liga aus der Liste.';
    }

    // Datum und Uhrzeit
    $date = null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $values['war_date'], $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
        $date = [(int) $d[1], (int) $d[2], (int) $d[3]];
        if ($date[0] < PC_WAR_MIN_YEAR || $date[0] > PC_WAR_MAX_YEAR) {
            $errors['war_date'] = 'Das Datum muss zwischen ' . PC_WAR_MIN_YEAR . ' und ' . PC_WAR_MAX_YEAR . ' liegen.';
            $date = null;
        }
    } else {
        $errors['war_date'] = 'Bitte gib ein gültiges Datum an.';
    }
    $clock = null;
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $values['war_time'], $t) && (int) $t[1] < 24 && (int) $t[2] < 60) {
        $clock = [(int) $t[1], (int) $t[2]];
        $values['war_time'] = sprintf('%02d:%02d', $clock[0], $clock[1]);
    } else {
        $errors['war_time'] = 'Bitte gib eine gültige Uhrzeit an, zum Beispiel 20:00.';
    }
    $time = 0;
    if ($date !== null && $clock !== null) {
        $storedTime = $stored === null ? null : (int) ($stored['time'] ?? 0);
        if ($storedTime !== null && date('Y-m-d H:i', $storedTime) === $values['war_date'] . ' ' . $values['war_time']) {
            $time = $storedTime;
        } else {
            $time = (int) mktime($clock[0], $clock[1], 0, $date[1], $date[2], $date[0]);
        }
    }

    // Ergebnisse
    for ($i = 1; $i <= 3; $i++) {
        $raw = $values['res' . $i];
        if ($raw === '') {
            continue;
        }
        $parsed = pc_parse_result($raw);
        if ($parsed === null) {
            $errors['res' . $i] = 'Ergebnis bitte als eigene:gegnerische Runden, zum Beispiel 13:11.';
        } elseif ($values['map' . $i] === '') {
            $errors['res' . $i] = 'Ein Ergebnis braucht einen Map-Namen. Trage den Namen von Map ' . $i . ' ein oder leere das Ergebnis.';
        } else {
            $values['res' . $i] = $parsed[0] . ':' . $parsed[1];
        }
    }

    return ['values' => $values, 'remove' => $remove, 'errors' => $errors, 'time' => $time];
}

/**
 * Erkennt den Bildtyp einer Datei am Inhalt (getimagesize() und finfo).
 *
 * @return string|null 'jpg', 'png' oder 'webp'; null für alles andere
 */
function pc_war_image_type(string $path): ?string
{
    if (!is_file($path) || !is_readable($path) || filesize($path) === 0) {
        return null;
    }
    $info = @getimagesize($path);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        return null;
    }
    $ext = match ($info[2]) {
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        default => null,
    };
    if ($ext === null) {
        return null;
    }
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($mime !== PC_WAR_IMAGE_TYPES[$ext]) {
            return null;
        }
    }

    return $ext;
}

/**
 * Verständliche Meldung zu einem Upload-Fehlercode, null bei UPLOAD_ERR_OK
 * und UPLOAD_ERR_NO_FILE.
 */
function pc_war_upload_error(int $code, int $map): ?string
{
    return match ($code) {
        UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE => null,
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Der Screenshot für Map ' . $map . ' ist größer als '
            . pc_format_bytes(pc_war_upload_limit()) . '. Verkleinere das Bild oder speichere es als JPG.',
        UPLOAD_ERR_PARTIAL => 'Der Screenshot für Map ' . $map . ' wurde nur teilweise übertragen. Bitte wähle ihn noch einmal aus.',
        default => 'Der Screenshot für Map ' . $map . ' konnte auf dem Server nicht zwischengespeichert werden (Fehlercode '
            . $code . '). Bitte wende Dich an Deinen Webhoster.',
    };
}

/**
 * Prüft einen Eintrag aus $_FILES.
 *
 * @return array{status: 'none'|'ok'|'error', tmp: string, ext: string, message: string}
 */
function pc_war_check_upload(mixed $file, int $map): array
{
    $result = ['status' => 'none', 'tmp' => '', 'ext' => '', 'message' => ''];
    if (!is_array($file) || !array_key_exists('error', $file)) {
        return $result;
    }
    if (!is_int($file['error'])) {
        return ['status' => 'error', 'message' => 'Der Screenshot für Map ' . $map . ' konnte nicht gelesen werden.'] + $result;
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return $result;
    }
    $message = pc_war_upload_error($file['error'], $map);
    if ($message !== null) {
        return ['status' => 'error', 'message' => $message] + $result;
    }
    $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['status' => 'error', 'message' => 'Der Screenshot für Map ' . $map
            . ' kam nicht vollständig an. Bitte wähle ihn noch einmal aus.'] + $result;
    }
    $ext = pc_war_image_type($tmp);
    if ($ext === null) {
        return ['status' => 'error', 'message' => 'Der Screenshot für Map ' . $map
            . ' ist kein JPG-, PNG- oder WebP-Bild.'] + $result;
    }

    return ['status' => 'ok', 'tmp' => $tmp, 'ext' => $ext, 'message' => ''];
}

/**
 * Gehört der Dateiname zu diesem Clanwar und dieser Map? Nur solche Dateien
 * werden je gelöscht – so trifft PowerClan nie eine fremde Datei.
 */
function pc_war_screen_name_ok(int $warId, int $map, string $file): bool
{
    return $warId > 0 && preg_match('/^' . $warId . '_map' . $map . '\.(?:jpe?g|png|webp|gif)$/D', $file) === 1;
}

/** Löscht den Screenshot einer Map, sofern der Name passt und die Datei existiert. */
function pc_war_delete_screenshot(int $warId, int $map, string $file): bool
{
    if (!pc_war_screen_name_ok($warId, $map, $file)) {
        return false;
    }
    $path = pc_war_screen_dir() . '/' . $file;

    return is_file($path) && @unlink($path);
}

/**
 * Löscht alle Screenshots eines Clanwars (beim Löschen des Clanwars).
 *
 * @param array<string, mixed> $row Zeile aus pc_wars
 * @return int Anzahl gelöschter Dateien
 */
function pc_war_delete_screenshots(array $row): int
{
    $warId = (int) ($row['id'] ?? 0);
    $deleted = 0;
    for ($i = 1; $i <= 3; $i++) {
        if (pc_war_delete_screenshot($warId, $i, (string) ($row['screen' . $i] ?? ''))) {
            $deleted++;
        }
    }

    return $deleted;
}

/**
 * Prüft die hochgeladenen Screenshots aller Maps.
 *
 * @param array<mixed> $files meist $_FILES
 * @param array<string, string> $values geprüfte Formularwerte (Map-Namen)
 * @param array<int, bool> $remove „Screenshot entfernen“ je Map
 * @param array<int, string> $current gespeicherte Dateinamen je Map
 * @param array<string, string> $errors Fehler je Feld (wird ergänzt)
 * @return array<int, array{tmp: string, ext: string}> gültige Uploads je Map
 */
function pc_war_check_uploads(array $files, array $values, array $remove, array $current, array &$errors): array
{
    $uploads = [];
    for ($i = 1; $i <= 3; $i++) {
        $check = pc_war_check_upload($files['screen' . $i] ?? null, $i);
        $hasMap = ($values['map' . $i] ?? '') !== '';
        if ($check['status'] === 'error') {
            $errors['screen' . $i] = $check['message'];
        } elseif ($check['status'] === 'ok') {
            if ($hasMap) {
                $uploads[$i] = ['tmp' => $check['tmp'], 'ext' => $check['ext']];
            } else {
                $errors['screen' . $i] = 'Ein Screenshot braucht einen Map-Namen. Trage den Namen von Map ' . $i . ' ein.';
            }
        } elseif (!$hasMap && ($current[$i] ?? '') !== '' && !($remove[$i] ?? false)) {
            $errors['screen' . $i] = 'Map ' . $i . ' hat einen Screenshot. Trage den Map-Namen ein oder entferne den Screenshot.';
        }
    }
    if ($uploads !== [] && !is_writable(pc_war_screen_dir())) {
        foreach (array_keys($uploads) as $i) {
            $errors['screen' . $i] = 'Der Ordner images/wars ist nicht beschreibbar. Bitte setze die Schreibrechte (z. B. 755 oder 775).';
        }
        $uploads = [];
    }

    return $uploads;
}

/**
 * Speichert neue Screenshots, entfernt markierte und schreibt die Spalten
 * screen1–3. Vorher mit pc_war_check_uploads() prüfen.
 *
 * @param array<int, array{tmp: string, ext: string}> $uploads
 * @param array<int, bool> $remove
 * @param array<int, string> $current gespeicherte Dateinamen je Map
 * @return array{saved: list<int>, removed: list<int>, failed: list<int>}
 */
function pc_war_apply_screenshots(mysqli $conn, int $warId, array $uploads, array $remove, array $current): array
{
    $report = ['saved' => [], 'removed' => [], 'failed' => []];
    for ($i = 1; $i <= 3; $i++) {
        $old = $current[$i] ?? '';
        $new = $old;
        if (isset($uploads[$i])) {
            $name = $warId . '_map' . $i . '.' . $uploads[$i]['ext'];
            if (move_uploaded_file($uploads[$i]['tmp'], pc_war_screen_dir() . '/' . $name)) {
                @chmod(pc_war_screen_dir() . '/' . $name, 0644);
                if ($old !== '' && $old !== $name) {
                    pc_war_delete_screenshot($warId, $i, $old);
                }
                $new = $name;
                $report['saved'][] = $i;
            } else {
                $report['failed'][] = $i;
            }
        } elseif (($remove[$i] ?? false) && $old !== '') {
            pc_war_delete_screenshot($warId, $i, $old);
            $new = '';
            $report['removed'][] = $i;
        }
        if ($new !== $old) {
            $column = 'screen' . $i;
            $stmt = db_prepare($conn, "UPDATE pc_wars SET {$column} = ? WHERE id = ?");
            $stmt->bind_param('si', $new, $warId);
            $stmt->execute();
            $stmt->close();
        }
    }

    return $report;
}

/**
 * Kurzer Text zu pc_war_apply_screenshots() für die Erfolgsmeldung.
 *
 * @param array{saved: list<int>, removed: list<int>, failed: list<int>} $report
 */
function pc_war_screenshot_summary(array $report): string
{
    $parts = [];
    $maps = static fn (array $list): string => 'Map ' . implode(', Map ', $list);
    if ($report['saved'] !== []) {
        $parts[] = (count($report['saved']) === 1 ? 'Screenshot hochgeladen: ' : 'Screenshots hochgeladen: ') . $maps($report['saved']) . '.';
    }
    if ($report['removed'] !== []) {
        $parts[] = (count($report['removed']) === 1 ? 'Screenshot entfernt: ' : 'Screenshots entfernt: ') . $maps($report['removed']) . '.';
    }

    return implode(' ', $parts);
}

/**
 * Gespeicherte Screenshot-Dateinamen je Map.
 *
 * @param array<string, mixed>|null $row
 * @return array<int, string>
 */
function pc_war_current_screens(?array $row): array
{
    $screens = [];
    for ($i = 1; $i <= 3; $i++) {
        $screens[$i] = $row === null ? '' : (string) ($row['screen' . $i] ?? '');
    }

    return $screens;
}

/**
 * Fehlermeldungen als Bootstrap-Alert.
 *
 * @param array<string, string> $errors
 */
function pc_war_error_alert(array $errors): string
{
    if ($errors === []) {
        return '';
    }
    $html = '<div class="alert alert-danger" role="alert"><p class="mb-1 fw-semibold">'
        . (count($errors) === 1 ? 'Bitte prüfe diese Angabe:' : 'Bitte prüfe diese Angaben:') . '</p><ul class="mb-0">';
    $labels = [
        'enemy' => 'Gegner', 'enemy_tag' => 'Clantag', 'homepage' => 'Homepage', 'league' => 'Liga',
        'map1' => 'Map 1', 'map2' => 'Map 2', 'map3' => 'Map 3', 'report' => 'Bericht',
    ];
    foreach ($errors as $field => $message) {
        // Meldungen, die für sich allein nicht sagen, welches Feld gemeint ist
        $prefix = match (true) {
            preg_match('/^res([1-3])$/', $field, $m) === 1 => 'Ergebnis Map ' . $m[1] . ': ',
            str_starts_with($message, 'Höchstens') => ($labels[$field] ?? $field) . ': ',
            default => '',
        };
        $html .= '<li>' . e($prefix . $message) . '</li>';
    }

    return $html . '</ul></div>';
}

/**
 * Das Clanwar-Formular (Anlegen und Bearbeiten).
 *
 * @param array<string, string> $values Formularwerte
 * @param array<int, bool> $remove „Screenshot entfernen“ je Map
 * @param array<string, string> $errors Fehler je Feld
 * @param array<int, string> $screens gespeicherte Screenshots je Map
 * @param string $storedLeague bisher gespeicherte Liga (bleibt wählbar)
 */
function pc_war_form(
    string $heading,
    string $action,
    string $submitLabel,
    array $values,
    array $remove,
    array $errors,
    array $screens,
    string $storedLeague = ''
): string {
    $v = static fn (string $key): string => e($values[$key] ?? '');
    $invalid = static fn (string $key): string => isset($errors[$key]) ? ' is-invalid' : '';
    $feedback = static fn (string $key): string => isset($errors[$key])
        ? '<div class="invalid-feedback">' . e($errors[$key]) . '</div>' : '';

    $leagueOptions = pc_war_league_options($storedLeague);
    if ($values['league'] !== '' && !in_array($values['league'], $leagueOptions, true)) {
        $leagueOptions[] = $values['league'];
    }
    $limit = pc_war_upload_limit();
    $limitText = $limit > 0 ? ', höchstens ' . pc_format_bytes($limit) . ' je Datei' : '';

    ob_start();
    ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-body-secondary">
            <h1 class="h4 mb-0"><?php echo e($heading); ?></h1>
        </div>
        <div class="card-body">
            <form action="<?php echo e($action); ?>" method="post" enctype="multipart/form-data" novalidate>
                <?php echo csrf_field(); ?>
                <div class="row mb-3">
                    <label for="enemy" class="col-sm-3 col-form-label">Gegner <span class="text-danger" aria-hidden="true">*</span></label>
                    <div class="col-sm-9">
                        <input id="enemy" name="enemy" type="text" class="form-control<?php echo $invalid('enemy'); ?>" maxlength="150" value="<?php echo $v('enemy'); ?>" required aria-describedby="enemyHelp">
                        <?php echo $feedback('enemy'); ?>
                        <div id="enemyHelp" class="form-text">Der Name des Clans, gegen den Ihr spielt.</div>
                    </div>
                </div>
                <div class="row mb-3">
                    <label for="enemy_tag" class="col-sm-3 col-form-label">Clantag <span class="text-danger" aria-hidden="true">*</span></label>
                    <div class="col-sm-9">
                        <input id="enemy_tag" name="enemy_tag" type="text" class="form-control<?php echo $invalid('enemy_tag'); ?>" maxlength="10" value="<?php echo $v('enemy_tag'); ?>" required aria-describedby="enemyTagHelp">
                        <?php echo $feedback('enemy_tag'); ?>
                        <div id="enemyTagHelp" class="form-text">Das Kürzel des gegnerischen Clans, höchstens 10 Zeichen.</div>
                    </div>
                </div>
                <div class="row mb-3">
                    <label for="homepage" class="col-sm-3 col-form-label">Homepage</label>
                    <div class="col-sm-9">
                        <input id="homepage" name="homepage" type="url" class="form-control<?php echo $invalid('homepage'); ?>" maxlength="250" value="<?php echo $v('homepage'); ?>" placeholder="https://" aria-describedby="homepageHelp">
                        <?php echo $feedback('homepage'); ?>
                        <div id="homepageHelp" class="form-text">Optional – die Website des Gegners, beginnend mit https://.</div>
                    </div>
                </div>
                <div class="row mb-3">
                    <label for="league" class="col-sm-3 col-form-label">Liga <span class="text-danger" aria-hidden="true">*</span></label>
                    <div class="col-sm-9">
                        <select id="league" name="league" class="form-select<?php echo $invalid('league'); ?>" required aria-describedby="leagueHelp">
                            <?php foreach ($leagueOptions as $league): ?>
                                <option value="<?php echo e($league); ?>"<?php echo $league === $values['league'] ? ' selected' : ''; ?>><?php echo e($league); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php echo $feedback('league'); ?>
                        <div id="leagueHelp" class="form-text">
                            <?php if ($storedLeague !== '' && !in_array($storedLeague, pc_leagues(), true)): ?>
                                „<?php echo e($storedLeague); ?>“ steht nicht mehr in der Ligenliste der Konfiguration, bleibt für diesen Clanwar aber erhalten.
                            <?php else: ?>
                                Die Ligen legt der Superadmin in der Konfiguration fest.
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <fieldset class="row mb-4">
                    <legend class="col-sm-3 col-form-label pt-0">Termin <span class="text-danger" aria-hidden="true">*</span></legend>
                    <div class="col-sm-9">
                        <div class="row g-2">
                            <div class="col-7 col-md-4">
                                <label for="war_date" class="form-label small">Datum</label>
                                <input id="war_date" name="war_date" type="date" class="form-control<?php echo $invalid('war_date'); ?>" min="<?php echo PC_WAR_MIN_YEAR; ?>-01-01" max="<?php echo PC_WAR_MAX_YEAR; ?>-12-31" value="<?php echo $v('war_date'); ?>" required>
                                <?php echo $feedback('war_date'); ?>
                            </div>
                            <div class="col-5 col-md-3">
                                <label for="war_time" class="form-label small">Uhrzeit</label>
                                <input id="war_time" name="war_time" type="time" class="form-control<?php echo $invalid('war_time'); ?>" value="<?php echo $v('war_time'); ?>" required>
                                <?php echo $feedback('war_time'); ?>
                            </div>
                        </div>
                        <div class="form-text">Auch vergangene Clanwars lassen sich so nachtragen.</div>
                    </div>
                </fieldset>

                <h2 class="h5 mb-1">Maps und Ergebnisse</h2>
                <p id="pcWarMapsHelp" class="form-text mt-0 mb-3">
                    Ergebnis als eigene:gegnerische Runden, zum Beispiel <code>13:11</code>. Leer lassen, solange noch nicht gespielt wurde.
                    Das Gesamtergebnis ist die Summe der Runden aller Maps.
                    Screenshots: JPG, PNG oder WebP<?php echo e($limitText); ?>.
                </p>
                <?php for ($i = 1; $i <= 3; $i++):
                    $screen = $screens[$i] ?? '';
                    $screenPath = pc_war_screen_dir() . '/' . $screen;
                    $screenExists = $screen !== '' && is_file($screenPath);
                    ?>
                    <fieldset class="border rounded p-3 mb-3">
                        <legend class="float-none w-auto fs-6 fw-semibold px-2 mb-0">Map <?php echo $i; ?><?php if ($i === 1): ?> <span class="text-danger" aria-hidden="true">*</span><?php else: ?> <span class="text-body-secondary fw-normal small">(optional)</span><?php endif; ?></legend>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="map<?php echo $i; ?>" class="form-label small">Name der Map</label>
                                <input id="map<?php echo $i; ?>" name="map<?php echo $i; ?>" type="text" class="form-control<?php echo $invalid('map' . $i); ?>" maxlength="100" value="<?php echo $v('map' . $i); ?>"<?php echo $i === 1 ? ' required' : ''; ?>>
                                <?php echo $feedback('map' . $i); ?>
                            </div>
                            <div class="col-md-3">
                                <label for="res<?php echo $i; ?>" class="form-label small">Ergebnis</label>
                                <input id="res<?php echo $i; ?>" name="res<?php echo $i; ?>" type="text" class="form-control<?php echo $invalid('res' . $i); ?>" maxlength="9" inputmode="numeric" value="<?php echo $v('res' . $i); ?>" aria-describedby="res<?php echo $i; ?>Help">
                                <?php echo $feedback('res' . $i); ?>
                                <div id="res<?php echo $i; ?>Help" class="form-text">eigene:gegnerische Runden, z. B. 13:11</div>
                            </div>
                            <div class="col-md-4">
                                <span class="form-label small d-block mb-2">Screenshot</span>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <input id="screen<?php echo $i; ?>" name="screen<?php echo $i; ?>" type="file" class="visually-hidden pc-file-input" tabindex="-1" accept="image/jpeg,image/png,image/webp" data-name-target="pcScreenName<?php echo $i; ?>"<?php if ($limit > 0): ?> data-max-bytes="<?php echo $limit; ?>" data-max-label="<?php echo e(pc_format_bytes($limit)); ?>"<?php endif; ?>>
                                    <label for="screen<?php echo $i; ?>" id="pcScreenLabel<?php echo $i; ?>" class="btn btn-outline-primary btn-sm mb-0" role="button" tabindex="0" aria-describedby="pcScreenName<?php echo $i; ?>">Datei auswählen</label>
                                    <span id="pcScreenName<?php echo $i; ?>" class="small text-body-secondary text-break" aria-live="polite">Keine Datei ausgewählt</span>
                                </div>
                                <?php if (isset($errors['screen' . $i])): ?>
                                    <div class="invalid-feedback d-block"><?php echo e($errors['screen' . $i]); ?></div>
                                <?php endif; ?>
                                <?php if ($screen !== ''): ?>
                                    <div class="mt-2">
                                        <?php if ($screenExists): ?>
                                            <a href="../images/wars/<?php echo e(rawurlencode($screen)); ?>" target="_blank" rel="noopener noreferrer" title="Screenshot in voller Größe öffnen">
                                                <img id="pcScreenPreview<?php echo $i; ?>" src="../images/wars/<?php echo e(rawurlencode($screen)); ?>?v=<?php echo (int) filemtime($screenPath); ?>" alt="Aktueller Screenshot von Map <?php echo $i; ?>" class="img-thumbnail d-block" style="max-width: 12rem;">
                                            </a>
                                        <?php else: ?>
                                            <div class="small text-warning-emphasis">Die Datei <?php echo e($screen); ?> fehlt im Ordner images/wars.</div>
                                        <?php endif; ?>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" id="pcScreenRemove<?php echo $i; ?>" name="screen_remove[<?php echo $i; ?>]" value="1"<?php echo ($remove[$i] ?? false) ? ' checked' : ''; ?>>
                                            <label class="form-check-label small" for="pcScreenRemove<?php echo $i; ?>">Screenshot entfernen</label>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </fieldset>
                <?php endfor; ?>

                <div class="row mb-4 mt-4">
                    <label for="report" class="col-sm-3 col-form-label">Bericht</label>
                    <div class="col-sm-9">
                        <?php echo pc_bbcode_toolbar('report'); ?>
                        <textarea id="report" name="report" class="form-control<?php echo $invalid('report'); ?>" rows="8" aria-describedby="reportHelp"><?php echo $v('report'); ?></textarea>
                        <?php echo $feedback('report'); ?>
                        <?php echo pc_bbcode_help('reportHelp'); ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" id="pcWarSubmit" class="btn btn-primary"><?php echo e($submitLabel); ?></button>
                    <a class="btn btn-link ms-auto" href="choosewar.php">Abbrechen</a>
                </div>
            </form>
        </div>
    </div>
    <script>
    document.querySelectorAll('.pc-file-input').forEach(function (input) {
        var label = document.querySelector('label[for="' + input.id + '"]');
        var name = document.getElementById(input.getAttribute('data-name-target'));
        var empty = name ? name.textContent : '';
        input.addEventListener('change', function () {
            if (!name) {
                return;
            }
            var max = parseInt(input.getAttribute('data-max-bytes') || '0', 10);
            var file = input.files && input.files[0];
            name.classList.remove('text-danger');
            if (!file) {
                name.textContent = empty;
            } else if (max > 0 && file.size > max) {
                name.textContent = file.name + ' ist größer als ' + input.getAttribute('data-max-label') + '.';
                name.classList.add('text-danger');
                input.value = '';
            } else {
                name.textContent = file.name;
            }
        });
        if (label) {
            label.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    input.click();
                }
            });
        }
    });
    </script>
    <?php

    return (string) ob_get_clean();
}
