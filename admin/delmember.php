<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Mitglied löschen
 *
 * Superadmins und das eigene Konto lassen sich nicht löschen. Die News des
 * Mitglieds bleiben unter seinem Namen stehen; darauf weist die Bestätigung hin.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';
require_once __DIR__ . '/member.inc.php';
?>
<!--MAINPAGE-->

<?php
// CSRF protection
csrf_check();

if (!pc_can('member_del')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $memberidInt = pc_member_id_param($_GET, 'memberid') ?: pc_member_id_param($_POST, 'memberid');
    $row = pc_member_load($conn, $memberidInt);

    if ($memberidInt === 0) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Bitte wähle ein Mitglied aus. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } elseif ($row === null) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Das gewählte Mitglied existiert nicht. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } elseif ((int) $row['id'] === (int) ($pcadmin['id'] ?? 0)) {
        echo '<div class="alert alert-danger" role="alert">'
            . 'Du kannst Dich nicht selbst löschen. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } elseif (pc_member_is_superadmin($row)) {
        echo '<div class="alert alert-danger" role="alert">'
            . 'Einen Superadmin kann man nicht löschen. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } else {
        $memberId = (int) $row['id'];
        $nick = e($row['nick'] ?? '');

        $countStmt = db_prepare($conn, 'SELECT COUNT(*) AS n FROM pc_news WHERE userid = ?');
        $countStmt->bind_param('i', $memberId);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countRow = $countResult instanceof mysqli_result ? $countResult->fetch_assoc() : null;
        $newsCount = (int) ($countRow['n'] ?? 0);
        $countStmt->close();
        $newsNote = $newsCount === 1
            ? '1 News bleibt unter seinem Namen stehen.'
            : $newsCount . ' News bleiben unter seinem Namen stehen.';

        if (($_POST['delmember'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $delStmt = db_prepare($conn, 'DELETE FROM pc_members WHERE id = ?');
            $delStmt->bind_param('i', $memberId);
            $delStmt->execute();
            $delStmt->close();
            echo '<div class="alert alert-success" role="alert">'
                . "Das Mitglied <strong>{$nick}</strong> wurde gelöscht."
                . ($newsCount > 0 ? ' ' . e($newsNote) : '')
                . ' <a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
        } else {
            $work = e($row['work'] ?? '');
            ?>
                <div class="card border-danger shadow-sm mb-4">
                    <div class="card-header bg-danger text-white">
                        <h1 class="h5 mb-0">Mitglied löschen?</h1>
                    </div>
                    <div class="card-body">
                        <p>
                            Soll das Mitglied <strong><?php echo $nick; ?></strong>
                            <?php if ($work !== ''): ?>(<?php echo $work; ?>)<?php endif; ?>
                            wirklich gelöscht werden?
                        </p>
                        <div class="alert alert-warning" role="alert">
                            <strong>Achtung:</strong> Das lässt sich nicht rückgängig machen.
                            Konto und Profilangaben werden gelöscht.
                            <?php if ($newsCount > 0): ?>
                                <br><span id="pcMemberNewsNote"><?php echo e($newsNote); ?></span>
                            <?php endif; ?>
                        </div>
                        <form action="delmember.php" method="post" class="d-flex flex-wrap gap-2">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="memberid" value="<?php echo $memberId; ?>">
                            <input type="hidden" name="delmember" value="YES">
                            <button type="submit" class="btn btn-danger" id="pcMemberDeleteConfirm">Ja, Mitglied endgültig löschen</button>
                            <a class="btn btn-outline-secondary" href="choosemember.php">Nein, abbrechen</a>
                        </form>
                    </div>
                </div>
            <?php
        }
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
