<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Clanwar löschen (samt Screenshots)
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';
require_once __DIR__ . '/wars.inc.php';
?>
<!--MAINPAGE-->

<?php
// CSRF protection
csrf_check();

if (!pc_can('wars_del')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $warid = (int) ($_GET['warid'] ?? $_POST['warid'] ?? 0);
    $row = null;
    if ($warid > 0) {
        $stmt = db_prepare($conn, 'SELECT * FROM pc_wars WHERE id = ?');
        $stmt->bind_param('i', $warid);
        $stmt->execute();
        $result = $stmt->get_result();
        $fetched = $result instanceof mysqli_result ? mysqli_fetch_array($result, MYSQLI_ASSOC) : null;
        $row = is_array($fetched) ? $fetched : null;
        $stmt->close();
    }

    if ($warid <= 0) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Bitte wähle einen Clanwar aus. '
            . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
    } elseif ($row === null) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Der gewählte Clanwar existiert nicht. '
            . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
    } elseif (($_POST['delwar'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $delStmt = db_prepare($conn, 'DELETE FROM pc_wars WHERE id = ?');
        $delStmt->bind_param('i', $warid);
        $delStmt->execute();
        $delStmt->close();
        $deletedFiles = pc_war_delete_screenshots($row);

        $note = match (true) {
            $deletedFiles === 1 => ' Der Screenshot wurde ebenfalls gelöscht.',
            $deletedFiles > 1 => ' Die ' . $deletedFiles . ' Screenshots wurden ebenfalls gelöscht.',
            default => '',
        };
        echo '<div class="alert alert-success" role="alert">'
            . 'Der Clanwar wurde gelöscht.' . $note . ' '
            . '<a class="alert-link" href="choosewar.php">Zur Clanwar-Übersicht</a></div>';
    } else {
        $date = date('d.m.Y', (int) $row['time']);
        $time = date('H:i', (int) $row['time']);
        $screenCount = 0;
        for ($i = 1; $i <= 3; $i++) {
            if ((string) ($row['screen' . $i] ?? '') !== '') {
                $screenCount++;
            }
        }
        ?>
        <div class="card border-danger shadow-sm mb-4">
            <div class="card-header bg-danger text-white">
                <h1 class="h5 mb-0">Clanwar löschen?</h1>
            </div>
            <div class="card-body">
                <div class="alert alert-warning" role="alert">
                    <strong>Achtung:</strong> Dieser Vorgang kann nicht rückgängig gemacht werden.
                </div>
                <p>
                    Soll der Clanwar gegen <strong><?php echo e($row['enemy'] ?? ''); ?></strong> am
                    <strong><?php echo $date; ?></strong> um <strong><?php echo $time; ?> Uhr</strong>
                    wirklich gelöscht werden?
                    <?php if ($screenCount === 1): ?>
                        Sein Screenshot wird ebenfalls gelöscht.
                    <?php elseif ($screenCount > 1): ?>
                        Seine <?php echo $screenCount; ?> Screenshots werden ebenfalls gelöscht.
                    <?php endif; ?>
                </p>
                <form action="delwar.php" method="post" class="d-flex flex-wrap gap-2">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="warid" value="<?php echo (int) $row['id']; ?>">
                    <input type="hidden" name="delwar" value="YES">
                    <button type="submit" id="pcDeleteConfirm" class="btn btn-danger">Ja, Clanwar endgültig löschen</button>
                    <a class="btn btn-outline-secondary" href="choosewar.php">Nein, abbrechen</a>
                </form>
            </div>
        </div>
        <?php
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
