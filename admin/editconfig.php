<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Edit Configuration (Superadmin Only)
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';

if (!function_exists('pc_config_suggest_url')) {
    /**
     * Schlägt die Adresse der Clanseite aus der aufgerufenen Adresse vor:
     * Schema, Host und der Ordner oberhalb von admin/.
     */
    function pc_config_suggest_url(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '';
        if ($host === '') {
            return '';
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '/admin/editconfig.php')));
        $dir = preg_replace('~/admin$~', '', rtrim($dir, '/')) ?? '';

        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
    }

    /**
     * Prüft eine Header- oder Footer-Datei: nur ein Dateiname im
     * PowerClan-Ordner, Endung .pc/.html/.htm, die Datei muss existieren.
     *
     * @return string|null Fehlermeldung oder null
     */
    function pc_config_layout_problem(string $label, string $name): ?string
    {
        if ($name === '') {
            return 'Bitte gib eine ' . $label . ' an.';
        }
        if ($name !== basename($name) || str_contains($name, '\\')) {
            return 'Die ' . $label . ' muss direkt im PowerClan-Ordner liegen – bitte nur den Dateinamen angeben, ohne Ordner.';
        }
        if (!preg_match('/\.(pc|html?)$/i', $name)) {
            return 'Die ' . $label . ' muss auf .pc, .html oder .htm enden – PHP-Seiten wie index.php sind nicht erlaubt.';
        }
        if (!is_file(dirname(__DIR__) . '/' . $name)) {
            return 'Die ' . $label . ' „' . $name . '“ gibt es im PowerClan-Ordner nicht.';
        }

        return null;
    }

    /**
     * Zerlegt das Ligen-Textfeld: eine Liga je Zeile, ohne Leerzeilen und Doppelte.
     *
     * @return list<string>
     */
    function pc_config_parse_leagues(string $raw): array
    {
        $list = [];
        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $list, true)) {
                $list[] = $line;
            }
        }

        return $list;
    }
}

$canEditConfig = ($pcadmin['superadmin'] ?? '') === 'YES';
?>
<!--MAINPAGE-->

<?php
// CSRF protection
csrf_check();

if ($canEditConfig) {
    $stmt = db_prepare($conn, 'SELECT * FROM pc_config WHERE id = 1');
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result === false) {
        throw new RuntimeException('Failed to get result');
    }
    $row = $result->num_rows === 1 ? $result->fetch_assoc() : null;
    $stmt->close();

    if (is_array($row)) {
        $values = [
            'clanname' => (string) ($row['clanname'] ?? ''),
            'clantag' => (string) ($row['clantag'] ?? ''),
            'url' => (string) ($row['url'] ?? ''),
            'mail_from' => (string) ($row['mail_from'] ?? ''),
            'leagues' => implode("\n", pc_config_parse_leagues((string) ($row['leagues'] ?? ''))),
            'newslimit' => (string) ($row['newslimit'] ?? '10'),
            'warlimit' => (string) ($row['warlimit'] ?? '10'),
            // Leer bedeutet schon heute „Vorgabe“ – im Formular steht sie ausdrücklich
            'header' => trim((string) ($row['header'] ?? '')) ?: 'header.pc',
            'footer' => trim((string) ($row['footer'] ?? '')) ?: 'footer.pc',
        ];
        if ($values['leagues'] === '') {
            $values['leagues'] = implode("\n", pc_leagues());
        }
        $urlSuggested = false;
        if (trim($values['url']) === '') {
            $values['url'] = pc_config_suggest_url();
            $urlSuggested = $values['url'] !== '';
        }

        $errors = [];
        $saved = false;

        if (($_GET['editconfig'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (array_keys($values) as $field) {
                $posted = $_POST[$field] ?? '';
                $values[$field] = is_string($posted) ? trim($posted) : '';
            }
            $urlSuggested = false;
            $leagueList = pc_config_parse_leagues($values['leagues']);
            $values['leagues'] = implode("\n", $leagueList);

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
            if ($values['url'] === '' || !pc_valid_url($values['url'])) {
                $errors[] = 'Bitte gib die Adresse der Clanseite vollständig an, zum Beispiel https://www.mein-clan.de/.';
            } elseif (mb_strlen($values['url']) > 250) {
                $errors[] = 'Die Adresse der Clanseite darf höchstens 250 Zeichen lang sein.';
            }
            if ($values['mail_from'] !== '' && (!validate_email($values['mail_from']) || mb_strlen($values['mail_from']) > 200)) {
                $errors[] = 'Die Absender-Adresse ist keine gültige E-Mail-Adresse.';
            }
            if ($leagueList === []) {
                $errors[] = 'Bitte gib mindestens eine Liga an (eine je Zeile).';
            } elseif (mb_strlen($values['leagues']) > 1000) {
                $errors[] = 'Die Ligen dürfen zusammen höchstens 1000 Zeichen lang sein.';
            } else {
                foreach ($leagueList as $league) {
                    if (mb_strlen($league) > 150) {
                        $errors[] = 'Eine Liga darf höchstens 150 Zeichen lang sein.';
                        break;
                    }
                }
            }
            foreach (['newslimit' => 'News auf der Startseite', 'warlimit' => 'Clanwars auf der Startseite'] as $field => $label) {
                if (!preg_match('/^\d{1,2}$/', $values[$field]) || (int) $values[$field] < 1) {
                    $errors[] = '„' . $label . '“ muss eine ganze Zahl zwischen 1 und 99 sein.';
                }
            }
            foreach (['header' => 'Header-Datei', 'footer' => 'Footer-Datei'] as $field => $label) {
                $problem = pc_config_layout_problem($label, $values[$field]);
                if ($problem !== null) {
                    $errors[] = $problem;
                }
            }

            if ($errors === []) {
                $newslimit = (int) $values['newslimit'];
                $warlimit = (int) $values['warlimit'];
                $updateStmt = db_prepare($conn, 'UPDATE pc_config SET
                    clanname = ?, clantag = ?, url = ?, mail_from = ?, leagues = ?,
                    newslimit = ?, warlimit = ?, header = ?, footer = ?
                    WHERE id = 1');
                $updateStmt->bind_param(
                    'sssssiiss',
                    $values['clanname'],
                    $values['clantag'],
                    $values['url'],
                    $values['mail_from'],
                    $values['leagues'],
                    $newslimit,
                    $warlimit,
                    $values['header'],
                    $values['footer']
                );
                $updateStmt->execute();
                $updateStmt->close();
                $saved = true;

                foreach (['clanname', 'clantag', 'url', 'mail_from', 'leagues', 'header', 'footer'] as $field) {
                    $settings[$field] = $values[$field];
                }
                $settings['newslimit'] = $newslimit;
                $settings['warlimit'] = $warlimit;
            }
        }

        $phpSelf = e($_SERVER['PHP_SELF']);
        $leagueRows = max(4, min(10, count(pc_config_parse_leagues($values['leagues'])) + 1));
        ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary">
                <h1 class="h4 mb-0">Konfiguration</h1>
            </div>
            <div class="card-body">
                <?php if ($saved): ?>
                    <div class="alert alert-success" role="alert">Die Konfiguration wurde gespeichert.</div>
                <?php elseif ($errors !== []): ?>
                    <div class="alert alert-danger" role="alert">
                        <p class="fw-semibold mb-1">Die Konfiguration wurde nicht gespeichert:</p>
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo e($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <form action="<?php echo $phpSelf; ?>?editconfig=YES" method="post" novalidate>
                    <?php echo csrf_field(); ?>
                    <h2 class="h6 text-uppercase text-body-secondary mb-3">Clan</h2>
                    <div class="row mb-3">
                        <label for="clanname" class="col-sm-3 col-form-label">Clanname <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="clanname" name="clanname" type="text" class="form-control" maxlength="150" value="<?php echo e($values['clanname']); ?>" required>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="clantag" class="col-sm-3 col-form-label">Clantag <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="clantag" name="clantag" type="text" class="form-control" maxlength="10" value="<?php echo e($values['clantag']); ?>" required aria-describedby="clantagHelp">
                            <div id="clantagHelp" class="form-text">Kürzel des Clans, höchstens 10 Zeichen (zum Beispiel <code>DS</code>).</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="url" class="col-sm-3 col-form-label">Adresse der Clanseite <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="url" name="url" type="url" class="form-control" maxlength="250" value="<?php echo e($values['url']); ?>" required aria-describedby="urlHelp">
                            <div id="urlHelp" class="form-text">
                                <?php if ($urlSuggested): ?>
                                    <strong>Vorschlag aus der aktuellen Adresse – bitte prüfen und speichern.</strong>
                                <?php endif; ?>
                                Vollständige Adresse des Ordners, in dem PowerClan liegt. Daraus entsteht der Link zum Adminbereich in den Mails an neue Mitglieder.
                            </div>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <label for="mail_from" class="col-sm-3 col-form-label">Absender-Adresse</label>
                        <div class="col-sm-9">
                            <input id="mail_from" name="mail_from" type="email" class="form-control" maxlength="200" value="<?php echo e($values['mail_from']); ?>" placeholder="clan@mein-clan.de" aria-describedby="mailFromHelp">
                            <div id="mailFromHelp" class="form-text">
                                Von dieser Adresse verschickt PowerClan Mails, etwa Zugangsdaten für neue Mitglieder. Nimm eine Adresse Deiner eigenen Domain, sonst landen Mails im Spam.
                                Bleibt das Feld leer, wird <code>noreply@</code> mit dem Namen Deines Servers verwendet.
                            </div>
                        </div>
                    </div>

                    <h2 class="h6 text-uppercase text-body-secondary mb-3">Clanwars und Startseite</h2>
                    <div class="row mb-3">
                        <label for="leagues" class="col-sm-3 col-form-label">Ligen <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <textarea id="leagues" name="leagues" class="form-control" rows="<?php echo $leagueRows; ?>" maxlength="1000" required aria-describedby="leaguesHelp"><?php echo e($values['leagues']); ?></textarea>
                            <div id="leaguesHelp" class="form-text">Eine Liga je Zeile. Diese Auswahl erscheint beim Anlegen und Bearbeiten eines Clanwars.</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="newslimit" class="col-sm-3 col-form-label">News auf der Startseite <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="newslimit" name="newslimit" type="number" min="1" max="99" step="1" class="form-control" value="<?php echo e($values['newslimit']); ?>" required aria-describedby="newslimitHelp">
                            <div id="newslimitHelp" class="form-text">So viele News zeigt die Startseite (1 bis 99).</div>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <label for="warlimit" class="col-sm-3 col-form-label">Clanwars auf der Startseite <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="warlimit" name="warlimit" type="number" min="1" max="99" step="1" class="form-control" value="<?php echo e($values['warlimit']); ?>" required aria-describedby="warlimitHelp">
                            <div id="warlimitHelp" class="form-text">So viele Einträge zeigen die Karten „Nächste Clanwars“ und „Neueste Clanwars“ (1 bis 99).</div>
                        </div>
                    </div>

                    <h2 class="h6 text-uppercase text-body-secondary mb-3">Aussehen</h2>
                    <div class="row mb-3">
                        <label for="header" class="col-sm-3 col-form-label">Header-Datei <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="header" name="header" type="text" class="form-control" maxlength="200" value="<?php echo e($values['header']); ?>" required aria-describedby="headerHelp">
                            <div id="headerHelp" class="form-text">Oberer Seitenteil mit Navigation. Vorgabe: <code>header.pc</code>.</div>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <label for="footer" class="col-sm-3 col-form-label">Footer-Datei <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="footer" name="footer" type="text" class="form-control" maxlength="200" value="<?php echo e($values['footer']); ?>" required aria-describedby="footerHelp">
                            <div id="footerHelp" class="form-text">
                                Unterer Seitenteil. Vorgabe: <code>footer.pc</code>. Eigene Dateien legst Du in den PowerClan-Ordner;
                                erlaubt sind die Endungen <code>.pc</code>, <code>.html</code> und <code>.htm</code>.
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button id="pcConfigSubmit" type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        <a class="btn btn-outline-secondary" href="<?php echo $phpSelf; ?>">Änderungen verwerfen</a>
                    </div>
                </form>
            </div>
        </div>
        <?php
    } else {
        echo '<div class="alert alert-danger" role="alert">Die Konfiguration konnte nicht geladen werden.</div>';
    }
} else {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
