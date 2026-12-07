<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Gemeinsame Logik für Mitglieder und Profil (seit 2.4)
 *
 * Rechte (wer darf wen bearbeiten, wer vergibt Rechte), Prüfung der
 * Profilfelder, Passwortregeln, Mailtexte und die gemeinsamen
 * Formularteile von „Mitglied hinzufügen“, „Mitglied bearbeiten“ und
 * „Profil“.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/**
 * Adminrechte in den Gruppen, wie sie beim Anlegen und Bearbeiten erscheinen.
 * Schlüssel = Spalte in pc_members.
 */
const PC_MEMBER_RIGHT_GROUPS = [
    'News' => [
        'news_add' => 'News hinzufügen',
        'news_edit' => 'News bearbeiten',
        'news_del' => 'News löschen',
    ],
    'Clanwars' => [
        'wars_add' => 'Clanwars hinzufügen',
        'wars_edit' => 'Clanwars bearbeiten',
        'wars_del' => 'Clanwars löschen',
    ],
    'Mitglieder' => [
        'member_add' => 'Mitglieder hinzufügen',
        'member_edit' => 'Mitglieder bearbeiten',
        'member_del' => 'Mitglieder löschen',
    ],
];

/**
 * Höchstlängen der Eingaben, passend zu powerclan.sql (Textfelder: Grenze in
 * Zeichen, die sicher unter den 65.535 Byte einer TEXT-Spalte bleibt).
 */
const PC_MEMBER_MAXLEN = [
    'nick' => 100,
    'email' => 200,
    'work' => 200,
    'realname' => 250,
    'homepage' => 250,
    'pic' => 250,
    'discord' => 100,
    'hardware' => 10000,
    'info' => 10000,
];

/** Aufgabe eines neuen Mitglieds, wenn nichts eingetragen wird. */
const PC_MEMBER_DEFAULT_WORK = 'Mitglied';

/**
 * Alle Rechte-Spalten (ohne superadmin).
 *
 * @return list<string>
 */
function pc_member_right_keys(): array
{
    $keys = [];
    foreach (PC_MEMBER_RIGHT_GROUPS as $rights) {
        foreach (array_keys($rights) as $key) {
            $keys[] = $key;
        }
    }

    return $keys;
}

/**
 * Lädt ein Mitglied.
 *
 * @return array<string, mixed>|null
 */
function pc_member_load(mysqli $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $stmt = db_prepare($conn, 'SELECT * FROM pc_members WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
    $stmt->close();

    return is_array($row) ? $row : null;
}

/**
 * Positive ID aus GET/POST, sonst 0 (auch bei Arrays oder Text).
 *
 * @param array<array-key, mixed> $source $_GET oder $_POST (Schlüssel können auch Zahlen sein)
 */
function pc_member_id_param(array $source, string $key): int
{
    $value = $source[$key] ?? '';
    if (is_int($value)) {
        return max(0, $value);
    }

    return is_string($value) && preg_match('/^\d{1,10}$/', trim($value)) === 1 ? (int) trim($value) : 0;
}

/**
 * @param array<string, mixed> $member Zeile aus pc_members
 */
function pc_member_is_superadmin(array $member): bool
{
    return ($member['superadmin'] ?? 'NO') === 'YES';
}

/**
 * Darf $editor das Mitglied $target über „Mitglied bearbeiten“ ändern?
 *
 * Regeln:
 * - Die eigenen Daten ändert jeder nur im Profil (dort mit aktuellem Passwort).
 * - Superadmins dürfen alle anderen bearbeiten.
 * - Wer „Mitglieder bearbeiten“ hat, bearbeitet nur Mitglieder, die kein
 *   Superadmin sind und keine Rechte haben, die er selbst nicht hat. Sonst
 *   könnte er über E-Mail-Adresse und Passwort ein mächtigeres Konto übernehmen.
 *
 * @param array<string, mixed> $editor angemeldetes Mitglied
 * @param array<string, mixed> $target zu bearbeitendes Mitglied
 * @return string|null null = erlaubt, sonst der Grund für die Meldung
 */
function pc_member_edit_denied(array $editor, array $target): ?string
{
    if ((int) ($editor['id'] ?? 0) === (int) ($target['id'] ?? -1)) {
        return 'Deine eigenen Daten änderst Du im Profil.';
    }
    if (pc_member_is_superadmin($editor)) {
        return null;
    }
    if (($editor['member_edit'] ?? 'NO') !== 'YES') {
        return 'Du hast keinen Zugang zu dieser Funktion!';
    }
    if (pc_member_is_superadmin($target)) {
        return 'Einen Superadmin kann nur ein Superadmin bearbeiten.';
    }
    foreach (pc_member_right_keys() as $key) {
        if (($target[$key] ?? 'NO') === 'YES' && ($editor[$key] ?? 'NO') !== 'YES') {
            return 'Dieses Mitglied hat Rechte, die Du selbst nicht hast. Bearbeiten kann es nur ein Superadmin.';
        }
    }

    return null;
}

/**
 * Darf $editor beim Anlegen bzw. Bearbeiten von $target Rechte vergeben?
 * Nur Superadmins, und bei Superadmins gibt es nichts zu vergeben
 * (sie dürfen immer alles).
 *
 * @param array<string, mixed> $editor
 * @param array<string, mixed> $target bisherige Zeile, beim Anlegen []
 */
function pc_member_may_grant_rights(array $editor, array $target): bool
{
    return pc_member_is_superadmin($editor) && !pc_member_is_superadmin($target);
}

/**
 * Rechte, die gespeichert werden: Vergibt der Bearbeiter Rechte, zählen die
 * Häkchen aus dem Formular; sonst bleiben die bisherigen Rechte (beim
 * Anlegen: keine). Ein manipuliertes Formular kann so nichts freischalten.
 *
 * @param array<string, mixed>    $editor
 * @param array<array-key, mixed> $post   Formulardaten ($_POST)
 * @param array<string, mixed>    $target bisherige Zeile, beim Anlegen []
 * @return array<string, 'YES'|'NO'>
 */
function pc_member_rights_to_store(array $editor, array $post, array $target): array
{
    $mayGrant = pc_member_may_grant_rights($editor, $target);
    $rights = [];
    foreach (pc_member_right_keys() as $key) {
        $source = $mayGrant ? ($post[$key] ?? '') : ($target[$key] ?? 'NO');
        $rights[$key] = $source === 'YES' ? 'YES' : 'NO';
    }

    return $rights;
}

/**
 * Text aus den Formulardaten; Arrays und andere Typen gelten als leer.
 *
 * @param array<array-key, mixed> $post $_POST (Schlüssel können auch Zahlen sein)
 */
function pc_member_post_string(array $post, string $key): string
{
    $value = $post[$key] ?? '';

    return is_string($value) ? $value : '';
}

/**
 * Liest die Profilfelder aus dem Formular. Das Alter bleibt Text, damit ein
 * leeres Feld als „keine Angabe“ gilt und nicht zu einem Datenbankfehler führt.
 *
 * @param array<array-key, mixed> $post $_POST
 * @return array{nick:string, email:string, work:string, discord:string, homepage:string, realname:string, age:string, hardware:string, info:string, pic:string, show_email:'YES'|'NO'}
 */
function pc_member_profile_input(array $post): array
{
    return [
        'nick' => trim(pc_member_post_string($post, 'nick')),
        'email' => trim(pc_member_post_string($post, 'email')),
        'work' => trim(pc_member_post_string($post, 'work')),
        'discord' => trim(pc_member_post_string($post, 'discord')),
        'homepage' => trim(pc_member_post_string($post, 'homepage')),
        'realname' => trim(pc_member_post_string($post, 'realname')),
        'age' => trim(pc_member_post_string($post, 'age')),
        'hardware' => trim(strip_tags(pc_member_post_string($post, 'hardware'))),
        'info' => trim(strip_tags(pc_member_post_string($post, 'info'))),
        'pic' => trim(pc_member_post_string($post, 'pic')),
        'show_email' => pc_member_post_string($post, 'show_email') === 'YES' ? 'YES' : 'NO',
    ];
}

/**
 * Formularwerte aus einer gespeicherten Zeile.
 *
 * @param array<string, mixed> $row
 * @return array{nick:string, email:string, work:string, discord:string, homepage:string, realname:string, age:string, hardware:string, info:string, pic:string, show_email:'YES'|'NO'}
 */
function pc_member_profile_from_row(array $row): array
{
    $age = (int) ($row['age'] ?? 0);

    return [
        'nick' => (string) ($row['nick'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
        'work' => (string) ($row['work'] ?? ''),
        'discord' => (string) ($row['discord'] ?? ''),
        'homepage' => (string) ($row['homepage'] ?? ''),
        'realname' => (string) ($row['realname'] ?? ''),
        'age' => $age > 0 ? (string) $age : '',
        'hardware' => (string) ($row['hardware'] ?? ''),
        'info' => (string) ($row['info'] ?? ''),
        'pic' => (string) ($row['pic'] ?? ''),
        'show_email' => ($row['show_email'] ?? 'NO') === 'YES' ? 'YES' : 'NO',
    ];
}

/**
 * Alter aus der Eingabe: leer = 0 (keine Angabe), sonst 0 bis 99.
 *
 * @return int|null null bei ungültiger Eingabe
 */
function pc_member_parse_age(string $raw): ?int
{
    $raw = trim($raw);
    if ($raw === '') {
        return 0;
    }
    if (preg_match('/^\d{1,2}$/', $raw) !== 1) {
        return null;
    }

    return (int) $raw;
}

/**
 * Bild im Profil: leer, eine https://-Adresse oder ein Pfad unter images/
 * mit Bildendung (jpg, jpeg, png, gif, webp), etwa images/members/sturmmoewe.jpg.
 */
function pc_member_valid_pic(string $pic): bool
{
    if ($pic === '') {
        return true;
    }
    if (preg_match('~^[a-z][a-z0-9+.\-]*://~i', $pic) === 1) {
        return strtolower((string) parse_url($pic, PHP_URL_SCHEME)) === 'https' && pc_valid_url($pic);
    }
    if (str_contains($pic, '..')) {
        return false;
    }

    return preg_match('~^images/(?:[A-Za-z0-9_\-][A-Za-z0-9_.\-]*/)*[A-Za-z0-9_\-][A-Za-z0-9_.\-]*\.(?:jpe?g|png|gif|webp)$~i', $pic) === 1;
}

/**
 * Prüft Nickname und E-Mail-Adresse (Pflichtfelder beim Anlegen, Bearbeiten
 * und im Profil).
 *
 * @return array<string, string> Feld => Fehlermeldung
 */
function pc_member_account_errors(string $nick, string $email): array
{
    $errors = [];
    if ($nick === '') {
        $errors['nick'] = 'Bitte gib einen Nickname ein.';
    } elseif (mb_strlen($nick, 'UTF-8') > PC_MEMBER_MAXLEN['nick']) {
        $errors['nick'] = 'Der Nickname darf höchstens ' . PC_MEMBER_MAXLEN['nick'] . ' Zeichen lang sein.';
    }
    if ($email === '') {
        $errors['email'] = 'Bitte gib eine E-Mail-Adresse ein.';
    } elseif (mb_strlen($email, 'UTF-8') > PC_MEMBER_MAXLEN['email']) {
        $errors['email'] = 'Die E-Mail-Adresse darf höchstens ' . PC_MEMBER_MAXLEN['email'] . ' Zeichen lang sein.';
    } elseif (!validate_email($email)) {
        $errors['email'] = 'Die E-Mail-Adresse ist ungültig.';
    }

    return $errors;
}

/**
 * Prüft alle Profilfelder.
 *
 * @param array{nick:string, email:string, work:string, discord:string, homepage:string, realname:string, age:string, hardware:string, info:string, pic:string, show_email:string} $input
 * @param bool $withWork true, wenn das Feld „Aufgabe“ im Formular steht (Mitglied bearbeiten)
 * @return array<string, string> Feld => Fehlermeldung
 */
function pc_member_profile_errors(array $input, bool $withWork): array
{
    $errors = pc_member_account_errors($input['nick'], $input['email']);

    $lengthChecks = [
        'discord' => 'Der Discord-Name',
        'realname' => 'Der echte Name',
        'hardware' => 'Die Angabe zur Hardware',
        'info' => 'Die persönlichen Infos',
    ];
    if ($withWork) {
        $lengthChecks = ['work' => 'Die Aufgabe'] + $lengthChecks;
    }
    foreach ($lengthChecks as $field => $label) {
        $max = PC_MEMBER_MAXLEN[$field];
        if (mb_strlen($input[$field], 'UTF-8') > $max) {
            $errors[$field] = $label . ' darf höchstens ' . number_format($max, 0, ',', '.') . ' Zeichen lang sein.';
        }
    }

    if ($input['homepage'] !== '') {
        if (mb_strlen($input['homepage'], 'UTF-8') > PC_MEMBER_MAXLEN['homepage']) {
            $errors['homepage'] = 'Die Homepage-Adresse darf höchstens ' . PC_MEMBER_MAXLEN['homepage'] . ' Zeichen lang sein.';
        } elseif (!pc_valid_url($input['homepage'])) {
            $errors['homepage'] = 'Die Homepage muss eine vollständige Adresse mit http:// oder https:// sein, zum Beispiel https://example.org.';
        }
    }

    if (pc_member_parse_age($input['age']) === null) {
        $errors['age'] = 'Das Alter muss eine Zahl zwischen 0 und 99 sein (0 oder leer = keine Angabe).';
    }

    if (mb_strlen($input['pic'], 'UTF-8') > PC_MEMBER_MAXLEN['pic']) {
        $errors['pic'] = 'Die Bild-Adresse darf höchstens ' . PC_MEMBER_MAXLEN['pic'] . ' Zeichen lang sein.';
    } elseif (!pc_member_valid_pic($input['pic'])) {
        $errors['pic'] = 'Das Bild muss eine https://-Adresse oder ein Pfad unter images/ sein, '
            . 'zum Beispiel images/members/sturmmoewe.jpg (Endung jpg, png, gif oder webp).';
    }

    return $errors;
}

/**
 * Prüft ein neues Passwort samt Wiederholung. Beide Felder leer heißt
 * „Passwort nicht ändern“. Das Passwort wird nie getrimmt.
 *
 * @return string|null Fehlermeldung oder null
 */
function pc_member_new_password_problem(string $password1, string $password2): ?string
{
    if ($password1 === '' && $password2 === '') {
        return null;
    }
    if ($password1 === '' || $password2 === '') {
        return 'Bitte gib das neue Passwort in beide Felder ein.';
    }
    $problem = pc_password_problem($password1);
    if ($problem !== null) {
        return $problem;
    }
    if ($password1 !== $password2) {
        return 'Die beiden neuen Passwörter stimmen nicht überein.';
    }

    return null;
}

/**
 * Sucht andere Mitglieder mit derselben E-Mail-Adresse oder demselben Nickname.
 *
 * @param int $exceptId eigene ID beim Bearbeiten, 0 beim Anlegen
 * @return array<string, string> Feld => Fehlermeldung
 */
function pc_member_duplicate_errors(mysqli $conn, string $nick, string $email, int $exceptId): array
{
    $errors = [];
    $checks = [
        'email' => ['SELECT id FROM pc_members WHERE email = ? AND id <> ?', $email, 'Es gibt schon ein Mitglied mit dieser E-Mail-Adresse.'],
        'nick' => ['SELECT id FROM pc_members WHERE nick = ? AND id <> ?', $nick, 'Es gibt schon ein Mitglied mit diesem Nickname.'],
    ];
    foreach ($checks as $field => [$sql, $value, $message]) {
        $stmt = db_prepare($conn, $sql);
        $stmt->bind_param('si', $value, $exceptId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result instanceof mysqli_result && $result->num_rows > 0) {
            $errors[$field] = $message;
        }
        $stmt->close();
    }

    return $errors;
}

/**
 * Adresse des Adminbereichs für Mails. Ohne „Adresse der Clanseite“ in der
 * Konfiguration wird sie aus dem aktuellen Aufruf abgeleitet, damit in der
 * Mail nie ein halber Link steht.
 */
function pc_member_login_url(): string
{
    $url = pc_admin_url();
    if (preg_match('~^https?://~i', $url) === 1) {
        return $url;
    }

    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^(?:[A-Za-z0-9.\-]+|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$/', $host) !== 1) {
        return $url;
    }
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')));

    return ($https ? 'https' : 'http') . '://' . $host . rtrim($dir, '/') . '/';
}

/**
 * Willkommensmail für ein neues Mitglied.
 *
 * @return array{subject:string, body:string}
 */
function pc_member_welcome_mail(string $nick, string $email, string $password, string $adminNick, string $clanname, string $loginUrl): array
{
    $body = "Hallo {$nick},\n\n"
        . "{$adminNick} hat Dich als Mitglied bei {$clanname} eingetragen.\n\n"
        . "Melde Dich mit Deiner E-Mail-Adresse und diesem Passwort an:\n"
        . "{$loginUrl}\n\n"
        . "E-Mail-Adresse: {$email}\n"
        . "Passwort: {$password}\n\n"
        . "Dein Passwort und Deine Angaben änderst Du nach der Anmeldung unter „Mein Profil“.\n\n"
        . "-- \n"
        . "Diese Mail wurde automatisch verschickt. Bitte antworte nicht darauf.\n";

    return ['subject' => "Dein Zugang zu {$clanname}", 'body' => $body];
}

/**
 * Mail mit einem neuen Passwort, das ein Admin gesetzt hat.
 *
 * @return array{subject:string, body:string}
 */
function pc_member_password_mail(string $nick, string $email, string $password, string $adminNick, string $clanname, string $loginUrl): array
{
    $body = "Hallo {$nick},\n\n"
        . "{$adminNick} hat Dir ein neues Passwort für {$clanname} gegeben.\n\n"
        . "Melde Dich mit Deiner E-Mail-Adresse und diesem Passwort an:\n"
        . "{$loginUrl}\n\n"
        . "E-Mail-Adresse: {$email}\n"
        . "Passwort: {$password}\n\n"
        . "Das Passwort änderst Du nach der Anmeldung jederzeit unter „Mein Profil“.\n\n"
        . "-- \n"
        . "Diese Mail wurde automatisch verschickt. Bitte antworte nicht darauf.\n";

    return ['subject' => "Neues Passwort für {$clanname}", 'body' => $body];
}

/**
 * Meldungskasten mit allen Fehlern eines Formulars.
 *
 * @param array<string, string> $errors
 */
function pc_member_errors_alert(array $errors): string
{
    if ($errors === []) {
        return '';
    }
    $html = '<div class="alert alert-danger" role="alert" id="pcMemberErrors">';
    if (count($errors) === 1) {
        return $html . e((string) reset($errors)) . '</div>';
    }
    $html .= '<p class="mb-1">Bitte prüfe Deine Eingaben:</p><ul class="mb-0">';
    foreach ($errors as $message) {
        $html .= '<li>' . e($message) . '</li>';
    }

    return $html . '</ul></div>';
}

/**
 * CSS-Klasse und ARIA-Attribut für ein Feld mit Fehler.
 *
 * @param array<string, string> $errors
 */
function pc_member_invalid(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid" aria-invalid="true' : '';
}

/**
 * Rechte-Checkboxen in drei Gruppen (News, Clanwars, Mitglieder) – gleich
 * beim Anlegen und Bearbeiten. Nur für Superadmins aufrufen.
 *
 * @param array<string, mixed> $current gesetzte Rechte ('YES')
 */
function pc_member_rights_fieldset(array $current, string $help): string
{
    $html = '<fieldset class="row mb-4" id="pcMemberRights">'
        . '<legend class="col-sm-3 col-form-label pt-0">Adminrechte</legend>'
        . '<div class="col-sm-9"><div class="row g-3">';
    foreach (PC_MEMBER_RIGHT_GROUPS as $group => $rights) {
        $html .= '<div class="col-12 col-md-4">'
            . '<h2 class="h6 text-uppercase text-body-secondary small mb-2">' . e($group) . '</h2>';
        foreach ($rights as $key => $label) {
            $checked = ($current[$key] ?? 'NO') === 'YES' ? ' checked' : '';
            $html .= '<div class="form-check">'
                . '<input class="form-check-input" type="checkbox" id="right_' . $key . '" name="' . $key . '" value="YES"' . $checked . '>'
                . '<label class="form-check-label" for="right_' . $key . '">' . e($label) . '</label>'
                . '</div>';
        }
        $html .= '</div>';
    }

    return $html . '</div><div class="form-text mt-2">' . e($help) . '</div></div></fieldset>';
}

/**
 * Hinweis statt der Rechte-Checkboxen (wer keine Rechte vergeben darf
 * oder einen Superadmin bearbeitet).
 */
function pc_member_rights_note(string $text): string
{
    return '<div class="row mb-4"><div class="col-sm-3 col-form-label pt-0 fw-semibold">Adminrechte</div>'
        . '<div class="col-sm-9"><p class="text-body-secondary mb-0" id="pcMemberRightsNote">' . e($text) . '</p></div></div>';
}

/**
 * Die Profilfelder, die im Profil und unter „Mitglied bearbeiten“ gleich
 * aussehen: E-Mail öffentlich zeigen, Discord, Homepage, echter Name, Alter,
 * Hardware, persönliche Infos und Bild.
 *
 * @param array{nick:string, email:string, work:string, discord:string, homepage:string, realname:string, age:string, hardware:string, info:string, pic:string, show_email:string} $values
 * @param array<string, string> $errors
 * @param bool $own true im eigenen Profil (Anrede „Dein“), false beim Bearbeiten eines Mitglieds
 */
function pc_member_profile_fields(array $values, array $errors, bool $own): string
{
    $checked = $values['show_email'] === 'YES' ? ' checked' : '';
    $max = PC_MEMBER_MAXLEN;
    $showEmailHelp = $own
        ? 'Ohne Haken bleibt Deine Adresse verborgen; Du meldest Dich trotzdem damit an.'
        : 'Ohne Haken bleibt die Adresse verborgen; angemeldet wird trotzdem damit.';
    $discordHelp = $own ? 'Dein Benutzername bei Discord, zum Beispiel sturmmoewe.' : 'Benutzername bei Discord, zum Beispiel sturmmoewe.';
    $picHelp = 'Eine https://-Adresse oder ein Pfad unter images/, zum Beispiel images/members/sturmmoewe.jpg.';
    $hardwareHelp = 'CPU, Grafikkarte, Maus, Headset …';
    $infoHelp = 'Hobbys, Beruf, Lieblingsmaps …';

    ob_start();
    ?>
    <div class="row mb-3">
        <div class="col-sm-9 offset-sm-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="show_email" name="show_email" value="YES"<?php echo $checked; ?> aria-describedby="show_emailHelp">
                <label class="form-check-label" for="show_email">E-Mail-Adresse öffentlich im Profil zeigen</label>
            </div>
            <div id="show_emailHelp" class="form-text"><?php echo e($showEmailHelp); ?></div>
        </div>
    </div>
    <div class="row mb-3">
        <label for="discord" class="col-sm-3 col-form-label">Discord</label>
        <div class="col-sm-9">
            <input id="discord" name="discord" type="text" class="form-control<?php echo pc_member_invalid($errors, 'discord'); ?>" maxlength="<?php echo $max['discord']; ?>" value="<?php echo e($values['discord']); ?>" placeholder="sturmmoewe" aria-describedby="discordHelp">
            <div id="discordHelp" class="form-text"><?php echo e($discordHelp); ?></div>
        </div>
    </div>
    <div class="row mb-3">
        <label for="homepage" class="col-sm-3 col-form-label">Homepage</label>
        <div class="col-sm-9">
            <input id="homepage" name="homepage" type="url" class="form-control<?php echo pc_member_invalid($errors, 'homepage'); ?>" maxlength="<?php echo $max['homepage']; ?>" value="<?php echo e($values['homepage']); ?>" placeholder="https://" aria-describedby="homepageHelp">
            <div id="homepageHelp" class="form-text">Vollständige Adresse mit http:// oder https://.</div>
        </div>
    </div>
    <div class="row mb-3">
        <label for="realname" class="col-sm-3 col-form-label">Echter Name</label>
        <div class="col-sm-9">
            <input id="realname" name="realname" type="text" class="form-control<?php echo pc_member_invalid($errors, 'realname'); ?>" maxlength="<?php echo $max['realname']; ?>" value="<?php echo e($values['realname']); ?>">
        </div>
    </div>
    <div class="row mb-3">
        <label for="age" class="col-sm-3 col-form-label">Alter</label>
        <div class="col-sm-9">
            <input id="age" name="age" type="number" min="0" max="99" step="1" inputmode="numeric" class="form-control<?php echo pc_member_invalid($errors, 'age'); ?>" value="<?php echo e($values['age']); ?>" aria-describedby="ageHelp">
            <div id="ageHelp" class="form-text">0 bis 99. Leer oder 0 = keine Angabe.</div>
        </div>
    </div>
    <div class="row mb-3">
        <label for="hardware" class="col-sm-3 col-form-label">Hardware</label>
        <div class="col-sm-9">
            <textarea id="hardware" name="hardware" class="form-control<?php echo pc_member_invalid($errors, 'hardware'); ?>" rows="3" maxlength="<?php echo $max['hardware']; ?>" aria-describedby="hardwareHelp"><?php echo e($values['hardware']); ?></textarea>
            <div id="hardwareHelp" class="form-text"><?php echo e($hardwareHelp); ?></div>
        </div>
    </div>
    <div class="row mb-3">
        <label for="info" class="col-sm-3 col-form-label">Persönliche Infos</label>
        <div class="col-sm-9">
            <textarea id="info" name="info" class="form-control<?php echo pc_member_invalid($errors, 'info'); ?>" rows="3" maxlength="<?php echo $max['info']; ?>" aria-describedby="infoHelp"><?php echo e($values['info']); ?></textarea>
            <div id="infoHelp" class="form-text"><?php echo e($infoHelp); ?></div>
        </div>
    </div>
    <div class="row mb-4">
        <label for="pic" class="col-sm-3 col-form-label">Bild</label>
        <div class="col-sm-9">
            <input id="pic" name="pic" type="text" class="form-control<?php echo pc_member_invalid($errors, 'pic'); ?>" maxlength="<?php echo $max['pic']; ?>" value="<?php echo e($values['pic']); ?>" placeholder="https://" aria-describedby="picHelp">
            <div id="picHelp" class="form-text"><?php echo e($picHelp); ?></div>
        </div>
    </div>
    <?php

    return (string) ob_get_clean();
}
