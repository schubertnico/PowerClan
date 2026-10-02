<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * News löschen
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';
?>
<!--MAINPAGE-->

<?php
// CSRF protection
csrf_check();

if (!pc_can('news_del')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $newsid = (int) ($_GET['newsid'] ?? $_POST['newsid'] ?? 0);
    $row = null;
    if ($newsid > 0) {
        $stmt = db_prepare($conn, 'SELECT * FROM pc_news WHERE id = ?');
        $stmt->bind_param('i', $newsid);
        $stmt->execute();
        $result = $stmt->get_result();
        $fetched = $result instanceof mysqli_result ? mysqli_fetch_array($result, MYSQLI_ASSOC) : null;
        $row = is_array($fetched) ? $fetched : null;
        $stmt->close();
    }

    if ($newsid <= 0) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Bitte wähle eine News aus. '
            . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
    } elseif ($row === null) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Die gewählte News existiert nicht. '
            . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
    } elseif (($_POST['delnews'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $delStmt = db_prepare($conn, 'DELETE FROM pc_news WHERE id = ?');
        $delStmt->bind_param('i', $newsid);
        $delStmt->execute();
        $delStmt->close();
        echo '<div class="alert alert-success" role="alert">'
            . 'Die News wurde gelöscht. '
            . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
    } else {
        ?>
        <div class="card border-danger shadow-sm mb-4">
            <div class="card-header bg-danger text-white">
                <h1 class="h5 mb-0">News löschen?</h1>
            </div>
            <div class="card-body">
                <div class="alert alert-warning" role="alert">
                    <strong>Achtung:</strong> Dieser Vorgang kann nicht rückgängig gemacht werden.
                </div>
                <p>
                    Soll die News <strong>„<?php echo e($row['title'] ?? ''); ?>“</strong>
                    vom <strong><?php echo date('d.m.Y', (int) $row['time']); ?></strong> wirklich gelöscht werden?
                </p>
                <form action="delnews.php" method="post" class="d-flex flex-wrap gap-2">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="newsid" value="<?php echo (int) $row['id']; ?>">
                    <input type="hidden" name="delnews" value="YES">
                    <button type="submit" id="pcDeleteConfirm" class="btn btn-danger">Ja, News endgültig löschen</button>
                    <a class="btn btn-outline-secondary" href="choosenews.php">Nein, abbrechen</a>
                </form>
            </div>
        </div>
        <?php
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
