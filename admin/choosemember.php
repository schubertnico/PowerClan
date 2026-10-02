<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Mitglieder verwalten
 *
 * Knöpfe „Bearbeiten“ und „Löschen“ erscheinen nur, wenn die Aktion erlaubt
 * ist (gleiche Regeln wie in editmember.php und delmember.php). Die eigene
 * Zeile führt ins Profil.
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
$result = db_query($conn, 'SELECT * FROM pc_members ORDER BY nick');
$num = mysqli_num_rows($result);
$selfId = (int) ($pcadmin['id'] ?? 0);
$hasEditRight = pc_can('member_edit');
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-body-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h1 class="h4 mb-0">Mitglieder verwalten</h1>
        <?php if (pc_can('member_add')): ?>
            <a class="btn btn-sm btn-primary" id="pcMemberAdd" href="addmember.php">Mitglied hinzufügen</a>
        <?php endif; ?>
    </div>
    <?php if ($num === 0): ?>
        <div class="card-body">
            <div class="alert alert-info mb-0" role="alert">Es gibt noch keine Mitglieder.</div>
        </div>
    <?php else: ?>
        <ul class="list-group list-group-flush">
            <?php while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)):
                $nick = e($row['nick'] ?? '');
                $work = e($row['work'] ?? '');
                $memberId = (int) $row['id'];
                $isSuperadmin = pc_member_is_superadmin($row);
                $isSelf = $memberId === $selfId;

                // Aktionen nur, wenn sie erlaubt sind (H1, BUG-021)
                $canEdit = $hasEditRight && !$isSelf && pc_member_edit_denied($pcadmin, $row) === null;
                $canDel = pc_can('member_del') && !$isSelf && !$isSuperadmin;
                $editLocked = $hasEditRight && !$isSelf && !$canEdit;
                ?>
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2" id="pcMemberRow<?php echo $memberId; ?>">
                    <div>
                        <span class="fw-semibold"><?php echo $nick; ?></span>
                        <?php if ($work !== ''): ?>
                            <span class="text-body-secondary small ms-1"><?php echo $work; ?></span>
                        <?php endif; ?>
                        <?php if ($isSuperadmin): ?>
                            <span class="badge text-bg-warning ms-1">Superadmin</span>
                        <?php endif; ?>
                        <?php if ($isSelf): ?>
                            <span class="badge text-bg-info ms-1">Du selbst</span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($editLocked): ?>
                            <span class="text-body-secondary small">Bearbeiten nur durch einen Superadmin</span>
                        <?php endif; ?>
                        <?php if ($isSelf): ?>
                            <a class="btn btn-sm btn-outline-primary" id="pcMemberEdit<?php echo $memberId; ?>" href="profile.php">Mein Profil</a>
                        <?php elseif ($canEdit || $canDel): ?>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Aktionen für <?php echo $nick; ?>">
                                <?php if ($canEdit): ?>
                                    <a class="btn btn-outline-primary" id="pcMemberEdit<?php echo $memberId; ?>" href="editmember.php?memberid=<?php echo $memberId; ?>">Bearbeiten</a>
                                <?php endif; ?>
                                <?php if ($canDel): ?>
                                    <a class="btn btn-outline-danger" id="pcMemberDelete<?php echo $memberId; ?>" href="delmember.php?memberid=<?php echo $memberId; ?>">Löschen</a>
                                <?php endif; ?>
                            </div>
                        <?php elseif (!$editLocked): ?>
                            <span class="text-body-secondary small">&mdash;</span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endwhile; ?>
        </ul>
    <?php endif; ?>
</div>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
