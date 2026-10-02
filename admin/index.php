<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Admin Dashboard
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */
/** @var string $pcClanname */

?>
<?php include __DIR__ . '/header.inc.php'; ?>
<!--MAINPAGE-->

<div class="card shadow-sm mb-4">
    <div class="card-header bg-body-secondary">
        <h1 class="h4 mb-0">Willkommen im Adminbereich von <?php echo e($pcClanname); ?></h1>
    </div>
    <div class="card-body">
        <p class="mb-4">
            Hallo <?php echo e($pcadmin['nick'] ?? ''); ?>! Hier kannst Du
            <a class="link-primary" href="profile.php">Dein Profil</a> bearbeiten und – je nach Deinen
            Rechten – News, Clanwars und Mitglieder verwalten. Die Punkte dafür findest Du im Menü links.
        </p>
        <h2 class="h6 text-uppercase text-body-secondary small mb-2">Deine Rechte</h2>
<?php
$rights = pc_admin_rights_summary($pcadmin);

if ($rights === []) {
    echo '<div id="pcRightsNone" class="alert alert-info mb-0" role="status">'
        . 'Du hast <strong>keine</strong> Adminrechte. Du kannst Dein Profil bearbeiten; '
        . 'weitere Rechte vergibt ein Superadmin.</div>';
} else {
    echo '<ul id="pcRights" class="list-group">';
    foreach ($rights as $right) {
        echo '<li class="list-group-item"><strong>' . e($right['area']) . ':</strong> ' . e($right['text']) . '</li>';
    }
    echo '</ul>';
}
?>
    </div>
</div>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
