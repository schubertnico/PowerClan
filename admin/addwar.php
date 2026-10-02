<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Clanwar hinzufügen (Termin oder gespielter Clanwar mit Ergebnissen und Screenshots)
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';
require_once __DIR__ . '/bbcode.inc.php';
require_once __DIR__ . '/wars.inc.php';
?>
<!--MAINPAGE-->

<?php
// Zu große Anfrage: PHP hat alle Felder samt CSRF-Token verworfen – erst
// erkennen, dann (nur sonst) das Token prüfen.
$postTooLarge = pc_post_too_large();
if (!$postTooLarge) {
    csrf_check();
}

if (!pc_can('wars_add')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $values = pc_war_form_values(null);
    $remove = [1 => false, 2 => false, 3 => false];
    $errors = [];
    $saved = false;

    if ($postTooLarge) {
        echo '<div class="alert alert-danger" role="alert">' . e(pc_war_post_too_large_message()) . '</div>';
    } elseif (($_GET['addwar'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = pc_war_read_form($_POST, null);
        $values = $input['values'];
        $errors = $input['errors'];
        $none = [1 => '', 2 => '', 3 => ''];
        $uploads = pc_war_check_uploads($_FILES, $values, $remove, $none, $errors);

        if ($errors === []) {
            $time = $input['time'];
            $sql = 'INSERT INTO pc_wars (enemy, enemy_tag, homepage, league, map1, map2, map3, '
                . 'time, report, res1, res2, res3, screen1, screen2, screen3) '
                . "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', '')";
            $stmt = db_prepare($conn, $sql);
            $stmt->bind_param(
                'sssssssissss',
                $values['enemy'],
                $values['enemy_tag'],
                $values['homepage'],
                $values['league'],
                $values['map1'],
                $values['map2'],
                $values['map3'],
                $time,
                $values['report'],
                $values['res1'],
                $values['res2'],
                $values['res3']
            );
            $stmt->execute();
            $newId = (int) $conn->insert_id;
            $stmt->close();

            $screens = pc_war_apply_screenshots($conn, $newId, $uploads, $remove, $none);
            $summary = pc_war_screenshot_summary($screens);
            $saved = true;
            ?>
            <div class="alert alert-success" role="alert">
                <p class="mb-2">
                    Der Clanwar gegen <strong><?php echo e($values['enemy']); ?></strong> wurde angelegt.
                    <?php echo e($summary); ?>
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-success" id="pcWarEditNew" href="editwar.php?warid=<?php echo $newId; ?>">Clanwar bearbeiten</a>
                    <a class="btn btn-sm btn-outline-success" href="choosewar.php">Zur Clanwar-Übersicht</a>
                    <a class="btn btn-sm btn-outline-success" href="addwar.php">Weiteren Clanwar hinzufügen</a>
                </div>
            </div>
            <?php
            if ($screens['failed'] !== []) {
                echo '<div class="alert alert-warning" role="alert">'
                    . 'Nicht gespeichert: Screenshot für Map ' . implode(', Map ', $screens['failed'])
                    . '. Bitte prüfe die Schreibrechte des Ordners images/wars.</div>';
            }
        } else {
            if ($uploads !== []) {
                $errors['_files'] = 'Gewählte Screenshots wurden nicht gespeichert. Bitte wähle sie nach dem Korrigieren noch einmal aus.';
            }
            echo pc_war_error_alert($errors);
        }
    }

    if (!$saved) {
        echo pc_war_form(
            'Clanwar hinzufügen',
            'addwar.php?addwar=YES',
            'Clanwar anlegen',
            $values,
            $remove,
            $errors,
            [1 => '', 2 => '', 3 => '']
        );
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
