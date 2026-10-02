<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Profil bearbeiten
 *
 * E-Mail-Adresse und Passwort ändern sich nur mit dem aktuellen Passwort.
 * Nach einem Passwortwechsel bleibt diese Sitzung angemeldet, alle anderen
 * Geräte werden abgemeldet (pw_changed, M7).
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

$memberId = (int) ($pcadmin['id'] ?? 0);
$row = pc_member_load($conn, $memberId);

if ($row === null) {
    echo '<div class="alert alert-warning" role="alert">'
        . 'Dein Konto wurde nicht gefunden. Bitte melde Dich neu an. '
        . '<a class="alert-link" href="index.php">Zur Startseite des Adminbereichs</a></div>';
} else {
    $values = pc_member_profile_from_row($row);
    $errors = [];

    if (($_GET['editprofile'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $values = pc_member_profile_input($_POST);
        // Passwörter nie trimmen: gespeichert wird genau, was beim Anmelden eingegeben wird.
        $password1 = pc_member_post_string($_POST, 'password1');
        $password2 = pc_member_post_string($_POST, 'password2');
        $currentPassword = pc_member_post_string($_POST, 'current_password');

        $errors = pc_member_profile_errors($values, false);
        $passwordProblem = pc_member_new_password_problem($password1, $password2);
        if ($passwordProblem !== null) {
            $errors['password1'] = $passwordProblem;
        }

        $changesPassword = $password1 !== '' || $password2 !== '';
        $changesEmail = $values['email'] !== (string) $row['email'];
        if ($changesPassword || $changesEmail) {
            if ($currentPassword === '') {
                $errors['current_password'] = 'Bitte gib Dein aktuelles Passwort ein, um E-Mail-Adresse oder Passwort zu ändern.';
            } elseif (!password_verify($currentPassword, (string) $row['password'])) {
                $errors['current_password'] = 'Das aktuelle Passwort stimmt nicht.';
            }
        }

        if (!isset($errors['nick']) && !isset($errors['email'])) {
            $errors += pc_member_duplicate_errors($conn, $values['nick'], $values['email'], $memberId);
        }

        if ($errors === []) {
            $age = (int) pc_member_parse_age($values['age']);
            $sql = 'UPDATE pc_members SET nick = ?, email = ?, realname = ?, discord = ?, homepage = ?, '
                . 'age = ?, hardware = ?, info = ?, pic = ?, show_email = ? WHERE id = ?';
            $updateStmt = db_prepare($conn, $sql);
            $updateStmt->bind_param(
                'sssssissssi',
                $values['nick'],
                $values['email'],
                $values['realname'],
                $values['discord'],
                $values['homepage'],
                $age,
                $values['hardware'],
                $values['info'],
                $values['pic'],
                $values['show_email'],
                $memberId
            );
            $updateStmt->execute();
            $updateStmt->close();

            $message = 'Dein Profil wurde gespeichert.';
            if ($password1 !== '') {
                $newHash = password_hash($password1, PASSWORD_DEFAULT);
                $changedAt = time();
                $pwStmt = db_prepare($conn, 'UPDATE pc_members SET password = ?, pw_changed = ? WHERE id = ?');
                $pwStmt->bind_param('sii', $newHash, $changedAt, $memberId);
                $pwStmt->execute();
                $pwStmt->close();

                // Diese Sitzung bleibt gültig, alle älteren Sitzungen verwirft checklogin().
                pc_session_refresh_after_password_change();
                $message .= ' Dein Passwort wurde geändert. Andere angemeldete Geräte wurden abgemeldet.';
            }
            echo '<div class="alert alert-success" role="alert">' . e($message) . '</div>';

            $row = pc_member_load($conn, $memberId) ?? $row;
            $values = pc_member_profile_from_row($row);
        }
    }

    echo pc_member_errors_alert($errors);
    $publicUrl = '../member.php?pcpage=showmember&memberid=' . $memberId;
    ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h1 class="h4 mb-0">Profil bearbeiten</h1>
                <a class="btn btn-sm btn-outline-secondary" id="pcProfilePublic" href="<?php echo e($publicUrl); ?>">Öffentliches Profil ansehen</a>
            </div>
            <div class="card-body">
                <p class="text-body-secondary">
                    Diese Angaben stehen öffentlich auf Deiner Mitgliederseite – außer dem Passwort
                    und der E-Mail-Adresse, solange Du sie nicht freigibst.
                </p>
                <form action="profile.php?editprofile=YES" method="post" novalidate>
                    <?php echo csrf_field(); ?>
                    <div class="row mb-3">
                        <label for="nick" class="col-sm-3 col-form-label">Nickname <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="nick" name="nick" type="text" class="form-control<?php echo pc_member_invalid($errors, 'nick'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['nick']; ?>" value="<?php echo e($values['nick']); ?>" required aria-describedby="nickHelp">
                            <div id="nickHelp" class="form-text">Der Name, unter dem Du im Clan bekannt bist.</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="email" class="col-sm-3 col-form-label">E-Mail-Adresse <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="email" name="email" type="email" class="form-control<?php echo pc_member_invalid($errors, 'email'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['email']; ?>" value="<?php echo e($values['email']); ?>" required autocomplete="email" aria-describedby="emailHelp">
                            <div id="emailHelp" class="form-text">Damit meldest Du Dich an. Zum Ändern brauchst Du Dein aktuelles Passwort (unten).</div>
                        </div>
                    </div>
                    <?php echo pc_member_profile_fields($values, $errors, true); ?>
                    <fieldset class="border-top pt-3">
                        <legend class="h6">Passwort ändern</legend>
                        <div class="row mb-3">
                            <label for="password1" class="col-sm-3 col-form-label">Neues Passwort</label>
                            <div class="col-sm-9">
                                <input id="password1" name="password1" type="password" class="form-control mb-2<?php echo pc_member_invalid($errors, 'password1'); ?>" maxlength="100" autocomplete="new-password" aria-describedby="pwHelp">
                                <label for="password2" class="visually-hidden">Neues Passwort wiederholen</label>
                                <input id="password2" name="password2" type="password" class="form-control<?php echo pc_member_invalid($errors, 'password1'); ?>" maxlength="100" autocomplete="new-password" placeholder="Neues Passwort wiederholen">
                                <div id="pwHelp" class="form-text">Leer lassen, wenn Dein Passwort bleiben soll. Mindestens 8 Zeichen, kein Leerzeichen am Anfang oder Ende. Andere angemeldete Geräte werden danach abgemeldet.</div>
                            </div>
                        </div>
                        <div class="row mb-4">
                            <label for="current_password" class="col-sm-3 col-form-label">Aktuelles Passwort</label>
                            <div class="col-sm-9">
                                <input id="current_password" name="current_password" type="password" class="form-control<?php echo pc_member_invalid($errors, 'current_password'); ?>" maxlength="100" autocomplete="current-password" aria-describedby="currentPwHelp">
                                <div id="currentPwHelp" class="form-text">Nur nötig, wenn Du Deine E-Mail-Adresse oder Dein Passwort änderst.</div>
                            </div>
                        </div>
                    </fieldset>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="pcProfileSubmit">Profil speichern</button>
                    </div>
                </form>
            </div>
        </div>
    <?php
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
