<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * News verwalten (Liste mit Bearbeiten/Löschen)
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
$result = db_query($conn, 'SELECT * FROM pc_news ORDER BY time DESC, id DESC');
$num = mysqli_num_rows($result);
$ownId = (int) ($pcadmin['id'] ?? 0);
$canEditAll = pc_can('news_edit');
$canDel = pc_can('news_del');
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-body-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h1 class="h4 mb-0">News verwalten</h1>
        <?php if (pc_can('news_add')): ?>
            <a class="btn btn-sm btn-primary" id="pcNewsAdd" href="addnews.php">News hinzufügen</a>
        <?php endif; ?>
    </div>
    <?php if ($num === 0): ?>
        <div class="card-body">
            <div class="alert alert-info mb-0" role="alert">Noch keine News vorhanden.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col" style="width: 110px">Datum</th>
                        <th scope="col">Titel</th>
                        <th scope="col" style="width: 200px">Autor</th>
                        <th scope="col" class="text-end" style="width: 200px">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)):
                        $newsId = (int) $row['id'];
                        $title = (string) ($row['title'] ?? '');
                        // BUG-021: Aktionslinks nur bei tatsächlicher Berechtigung; der Autor darf seine News bearbeiten
                        $canEdit = $canEditAll || (int) ($row['userid'] ?? 0) === $ownId;
                        ?>
                        <tr id="pcNewsRow<?php echo $newsId; ?>">
                            <td><span class="text-body-secondary small"><?php echo date('d.m.Y', (int) $row['time']); ?></span></td>
                            <td><?php echo e($title); ?></td>
                            <td><?php echo e($row['nick'] ?? ''); ?></td>
                            <td class="text-end">
                                <?php if (!$canEdit && !$canDel): ?>
                                    <span class="text-body-secondary small">&mdash;</span>
                                <?php else: ?>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Aktionen für die News <?php echo e($title); ?>">
                                        <?php if ($canEdit): ?>
                                            <a class="btn btn-outline-primary" id="pcNewsEdit<?php echo $newsId; ?>" href="editnews.php?newsid=<?php echo $newsId; ?>">Bearbeiten</a>
                                        <?php endif; ?>
                                        <?php if ($canDel): ?>
                                            <a class="btn btn-outline-danger" id="pcNewsDelete<?php echo $newsId; ?>" href="delnews.php?newsid=<?php echo $newsId; ?>">Löschen</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
