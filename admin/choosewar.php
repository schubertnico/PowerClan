<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Clanwars verwalten (Liste mit Ergebnis bzw. Status)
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
$result = db_query($conn, 'SELECT * FROM pc_wars ORDER BY time DESC');
$num = mysqli_num_rows($result);
$canEdit = pc_can('wars_edit');
$canDel = pc_can('wars_del');
$now = time();
$statusBadge = [
    'open' => ['text-bg-secondary', 'Termin'],
    'won' => ['text-bg-success', 'Gewonnen'],
    'draw' => ['text-bg-warning', 'Unentschieden'],
    'lost' => ['text-bg-danger', 'Verloren'],
];
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-body-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h1 class="h4 mb-0">Clanwars verwalten</h1>
        <?php if (pc_can('wars_add')): ?>
            <a class="btn btn-sm btn-primary" id="pcWarAdd" href="addwar.php">Clanwar hinzufügen</a>
        <?php endif; ?>
    </div>
    <?php if ($num === 0): ?>
        <div class="card-body">
            <div class="alert alert-info mb-0" role="alert">Noch keine Clanwars eingetragen.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col" style="width: 110px">Termin</th>
                        <th scope="col">Gegner</th>
                        <th scope="col">Liga</th>
                        <th scope="col">Maps</th>
                        <th scope="col">Ergebnis</th>
                        <th scope="col" class="text-end" style="width: 200px">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)):
                        $warId = (int) $row['id'];
                        $warTime = (int) $row['time'];
                        $outcome = pc_war_result($row);
                        [$badgeClass, $badgeLabel] = $statusBadge[$outcome['status']];
                        $enemy = (string) ($row['enemy'] ?? '');
                        ?>
                        <tr id="pcWarRow<?php echo $warId; ?>">
                            <td>
                                <span class="d-block"><?php echo date('d.m.Y', $warTime); ?></span>
                                <span class="text-body-secondary small"><?php echo date('H:i', $warTime); ?> Uhr</span>
                            </td>
                            <td>
                                <?php echo e($enemy); ?>
                                <?php if ((string) ($row['enemy_tag'] ?? '') !== ''): ?>
                                    <span class="text-body-secondary small">(<?php echo e($row['enemy_tag']); ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="small"><?php echo e($row['league'] ?? ''); ?></span></td>
                            <td>
                                <ul class="list-unstyled small mb-0">
                                    <?php for ($i = 1; $i <= 3; $i++):
                                        $mapName = trim((string) ($row['map' . $i] ?? ''));
                                        if ($mapName === '') {
                                            continue;
                                        }
                                        $mapResult = pc_parse_result((string) ($row['res' . $i] ?? ''));
                                        ?>
                                        <li>
                                            <?php echo e($mapName); ?>
                                            <?php if ($mapResult !== null): ?>
                                                <span class="text-body-secondary"><?php echo $mapResult[0] . ':' . $mapResult[1]; ?></span>
                                            <?php endif; ?>
                                            <?php if ((string) ($row['screen' . $i] ?? '') !== ''): ?>
                                                <svg class="text-body-secondary ms-1 align-baseline" width="13" height="13" fill="currentColor" viewBox="0 0 16 16" role="img" aria-label="Screenshot vorhanden"><title>Screenshot vorhanden</title><path d="M6.002 5.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0"/><path d="M2.002 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2zm12 1a1 1 0 0 1 1 1v6.5l-3.777-1.947a.5.5 0 0 0-.577.093l-3.71 3.71-2.66-1.772a.5.5 0 0 0-.63.062L1.002 12V3a1 1 0 0 1 1-1z"/></svg>
                                            <?php endif; ?>
                                        </li>
                                    <?php endfor; ?>
                                </ul>
                            </td>
                            <td>
                                <span class="badge <?php echo $badgeClass; ?>"><?php echo $badgeLabel; ?></span>
                                <?php if ($outcome['status'] !== 'open'): ?>
                                    <span class="fw-semibold ms-1"><?php echo $outcome['own'] . ':' . $outcome['enemy']; ?></span>
                                <?php elseif ($warTime < $now): ?>
                                    <span class="d-block text-body-secondary small">noch kein Ergebnis</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if (!$canEdit && !$canDel): ?>
                                    <span class="text-body-secondary small">&mdash;</span>
                                <?php else: ?>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Aktionen für den Clanwar gegen <?php echo e($enemy); ?>">
                                        <?php if ($canEdit): ?>
                                            <a class="btn btn-outline-primary" id="pcWarEdit<?php echo $warId; ?>" href="editwar.php?warid=<?php echo $warId; ?>">Bearbeiten</a>
                                        <?php endif; ?>
                                        <?php if ($canDel): ?>
                                            <a class="btn btn-outline-danger" id="pcWarDelete<?php echo $warId; ?>" href="delwar.php?warid=<?php echo $warId; ?>">Löschen</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer text-body-secondary small">
            Das Ergebnis ist die Summe der Runden aller Maps mit Ergebnis. Clanwars ohne Ergebnis gelten als Termin.
        </div>
    <?php endif; ?>
</div>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
