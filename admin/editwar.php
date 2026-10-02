<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Clanwar bearbeiten (Daten, Ergebnisse, Bericht und Screenshots in einem Formular)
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

/**
 * Lädt einen Clanwar.
 *
 * @return array<string, mixed>|null
 */
$pcLoadWar = static function (mysqli $conn, int $id): ?array {
    $stmt = db_prepare($conn, 'SELECT * FROM pc_wars WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result instanceof mysqli_result ? mysqli_fetch_array($result, MYSQLI_ASSOC) : null;
    $stmt->close();

    return is_array($row) ? $row : null;
};

if (!pc_can('wars_edit')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $warid = (int) ($_GET['warid'] ?? 0);
    $row = $warid > 0 ? $pcLoadWar($conn, $warid) : null;

    if ($warid <= 0) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Bitte wähle einen Clanwar aus. '
            . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
    } elseif ($row === null) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Der gewählte Clanwar existiert nicht. '
            . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
    } else {
        $rowId = (int) $row['id'];
        $values = pc_war_form_values($row);
        $remove = [1 => false, 2 => false, 3 => false];
        $errors = [];

        if ($postTooLarge) {
            echo '<div class="alert alert-danger" role="alert">' . e(pc_war_post_too_large_message()) . '</div>';
        } elseif (($_GET['editwar'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = pc_war_read_form($_POST, $row);
            $values = $input['values'];
            $remove = $input['remove'];
            $errors = $input['errors'];
            $current = pc_war_current_screens($row);
            $uploads = pc_war_check_uploads($_FILES, $values, $remove, $current, $errors);

            if ($errors === []) {
                $time = $input['time'];
                $sql = 'UPDATE pc_wars SET enemy = ?, enemy_tag = ?, homepage = ?, league = ?, '
                    . 'map1 = ?, map2 = ?, map3 = ?, time = ?, report = ?, res1 = ?, res2 = ?, res3 = ? '
                    . 'WHERE id = ?';
                $updateStmt = db_prepare($conn, $sql);
                $updateStmt->bind_param(
                    'sssssssissssi',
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
                    $values['res3'],
                    $rowId
                );
                $updateStmt->execute();
                $updateStmt->close();

                $screens = pc_war_apply_screenshots($conn, $rowId, $uploads, $remove, $current);
                $summary = pc_war_screenshot_summary($screens);
                echo '<div class="alert alert-success" role="alert">'
                    . 'Der Clanwar wurde gespeichert.' . ($summary !== '' ? ' ' . e($summary) : '') . ' '
                    . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
                if ($screens['failed'] !== []) {
                    echo '<div class="alert alert-warning" role="alert">'
                        . 'Nicht gespeichert: Screenshot für Map ' . implode(', Map ', $screens['failed'])
                        . '. Bitte prüfe die Schreibrechte des Ordners images/wars.</div>';
                }

                // Frisch geladen anzeigen: neue Vorschaubilder, normalisierte Ergebnisse
                $row = $pcLoadWar($conn, $rowId) ?? $row;
                $values = pc_war_form_values($row);
                $remove = [1 => false, 2 => false, 3 => false];
            } else {
                if ($uploads !== []) {
                    $errors['_files'] = 'Gewählte Screenshots wurden nicht gespeichert. Bitte wähle sie nach dem Korrigieren noch einmal aus.';
                }
                echo pc_war_error_alert($errors);
            }
        }

        echo pc_war_form(
            'Clanwar bearbeiten',
            'editwar.php?editwar=YES&warid=' . $rowId,
            'Clanwar speichern',
            $values,
            $remove,
            $errors,
            pc_war_current_screens($row),
            (string) ($row['league'] ?? '')
        );
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
