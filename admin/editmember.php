<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Mitglied bearbeiten
 *
 * Superadmins bearbeiten alle anderen Mitglieder samt Rechten. Wer nur
 * „Mitglieder bearbeiten“ darf, ändert die Profildaten anderer Mitglieder,
 * aber keine Rechte, keine Superadmins, keine Mitglieder mit Rechten, die er
 * selbst nicht hat, und nicht sich selbst – dafür gibt es das Profil (H1).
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
// CSRF-Schutz (BUG-017)
csrf_check();

if (!pc_can('member_edit')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $memberidInt = pc_member_id_param($_GET, 'memberid');
    $row = pc_member_load($conn, $memberidInt);

    if ($memberidInt === 0) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Bitte wähle ein Mitglied aus. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } elseif ($row === null) {
        echo '<div class="alert alert-warning" role="alert">'
            . 'Das gewählte Mitglied existiert nicht. '
            . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
    } elseif (($denied = pc_member_edit_denied($pcadmin, $row)) !== null) {
        if ((int) $row['id'] === (int) ($pcadmin['id'] ?? 0)) {
            echo '<div class="alert alert-info" role="alert" id="pcMemberEditSelf">'
                . 'Deine eigenen Daten änderst Du im <a class="alert-link" href="profile.php">Profil</a>.</div>';
        } else {
            echo '<div class="alert alert-danger" role="alert">' . e($denied)
                . ' <a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
        }
    } else {
        $rowId = (int) $row['id'];
        $values = pc_member_profile_from_row($row);
        $rightsShown = $row;
        $errors = [];

        if (($_GET['editmember'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $values = pc_member_profile_input($_POST);
            // Passwörter nie trimmen: gespeichert wird genau, was beim Anmelden eingegeben wird.
            $password1 = pc_member_post_string($_POST, 'password1');
            $password2 = pc_member_post_string($_POST, 'password2');

            $errors = pc_member_profile_errors($values, true);
            $passwordProblem = pc_member_new_password_problem($password1, $password2);
            if ($passwordProblem !== null) {
                $errors['password1'] = $passwordProblem;
            }
            if (!isset($errors['nick']) && !isset($errors['email'])) {
                $errors += pc_member_duplicate_errors($conn, $values['nick'], $values['email'], $rowId);
            }
            // Rechte nur vom Superadmin, sonst bleiben die gespeicherten Rechte.
            $rights = pc_member_rights_to_store($pcadmin, $_POST, $row);
            $rightsShown = $rights;

            if ($errors === []) {
                $age = (int) pc_member_parse_age($values['age']);
                $sql = 'UPDATE pc_members SET nick = ?, email = ?, work = ?, realname = ?, discord = ?, '
                    . 'homepage = ?, age = ?, hardware = ?, info = ?, pic = ?, show_email = ?, '
                    . 'member_add = ?, member_edit = ?, member_del = ?, news_add = ?, '
                    . 'news_edit = ?, news_del = ?, wars_add = ?, wars_edit = ?, wars_del = ? '
                    . 'WHERE id = ?';
                $updateStmt = db_prepare($conn, $sql);
                $updateStmt->bind_param(
                    'ssssssisssssssssssssi',
                    $values['nick'],
                    $values['email'],
                    $values['work'],
                    $values['realname'],
                    $values['discord'],
                    $values['homepage'],
                    $age,
                    $values['hardware'],
                    $values['info'],
                    $values['pic'],
                    $values['show_email'],
                    $rights['member_add'],
                    $rights['member_edit'],
                    $rights['member_del'],
                    $rights['news_add'],
                    $rights['news_edit'],
                    $rights['news_del'],
                    $rights['wars_add'],
                    $rights['wars_edit'],
                    $rights['wars_del'],
                    $rowId
                );
                $updateStmt->execute();
                $updateStmt->close();

                $nickEsc = e($values['nick']);
                echo '<div class="alert alert-success" role="alert">'
                    . "Das Mitglied <strong>{$nickEsc}</strong> wurde gespeichert. "
                    . '<a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';

                if ($password1 !== '') {
                    // pw_changed meldet das Mitglied auf allen Geräten ab (checklogin()).
                    $newHash = password_hash($password1, PASSWORD_DEFAULT);
                    $changedAt = time();
                    $pwStmt = db_prepare($conn, 'UPDATE pc_members SET password = ?, pw_changed = ? WHERE id = ?');
                    $pwStmt->bind_param('sii', $newHash, $changedAt, $rowId);
                    $pwStmt->execute();
                    $pwStmt->close();

                    // Bei neuer Adresse geht die Mail an die neue Adresse.
                    $mail = pc_member_password_mail(
                        $values['nick'],
                        $values['email'],
                        $password1,
                        (string) ($pcadmin['nick'] ?? 'Admin'),
                        (string) ($settings['clanname'] ?? 'PowerClan'),
                        pc_member_login_url()
                    );
                    $emailEsc = e($values['email']);
                    if (pc_mail($values['email'], $mail['subject'], $mail['body'])) {
                        echo '<div class="alert alert-info" role="alert" id="pcMemberPasswordMailed">'
                            . "Das neue Passwort wurde an <strong>{$emailEsc}</strong> geschickt. "
                            . "Auf anderen Geräten ist {$nickEsc} jetzt abgemeldet.</div>";
                    } else {
                        echo '<div class="alert alert-warning" role="alert" id="pcMemberMailFailed">'
                            . "<strong>Die Mail an {$emailEsc} konnte nicht verschickt werden.</strong> "
                            . "Gib {$nickEsc} das neue Passwort bitte selbst weiter: "
                            . '<code id="pcMemberPassword" class="user-select-all">' . e($password1) . '</code><br>'
                            . '<small>Das Passwort wird nur dieses eine Mal angezeigt.</small></div>';
                    }
                }

                $row = pc_member_load($conn, $rowId) ?? $row;
                $values = pc_member_profile_from_row($row);
                $rightsShown = $row;
            }
        }

        echo pc_member_errors_alert($errors);
        $mayGrant = pc_member_may_grant_rights($pcadmin, $row);
        $targetIsSuperadmin = pc_member_is_superadmin($row);
        ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary d-flex flex-wrap align-items-center gap-2">
                <h1 class="h4 mb-0">Mitglied bearbeiten</h1>
                <span class="text-body-secondary"><?php echo e($row['nick'] ?? ''); ?></span>
                <?php if ($targetIsSuperadmin): ?>
                    <span class="badge text-bg-warning">Superadmin</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form action="editmember.php?memberid=<?php echo $rowId; ?>&amp;editmember=YES" method="post" novalidate>
                    <?php echo csrf_field(); ?>
                    <div class="row mb-3">
                        <label for="nick" class="col-sm-3 col-form-label">Nickname <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="nick" name="nick" type="text" class="form-control<?php echo pc_member_invalid($errors, 'nick'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['nick']; ?>" value="<?php echo e($values['nick']); ?>" required>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="work" class="col-sm-3 col-form-label">Aufgabe</label>
                        <div class="col-sm-9">
                            <input id="work" name="work" type="text" class="form-control<?php echo pc_member_invalid($errors, 'work'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['work']; ?>" value="<?php echo e($values['work']); ?>" aria-describedby="workHelp">
                            <div id="workHelp" class="form-text">Steht öffentlich in der Mitgliederliste, zum Beispiel Mitglied, Leader oder Taktiker.</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="email" class="col-sm-3 col-form-label">E-Mail-Adresse <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="email" name="email" type="email" class="form-control<?php echo pc_member_invalid($errors, 'email'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['email']; ?>" value="<?php echo e($values['email']); ?>" required aria-describedby="emailHelp">
                            <div id="emailHelp" class="form-text">Damit meldet sich das Mitglied an.</div>
                        </div>
                    </div>
                    <?php echo pc_member_profile_fields($values, $errors, false); ?>
                    <hr class="mt-0 mb-3">
                    <div class="row mb-4">
                        <label for="password1" class="col-sm-3 col-form-label">Neues Passwort</label>
                        <div class="col-sm-9">
                            <input id="password1" name="password1" type="password" class="form-control mb-2<?php echo pc_member_invalid($errors, 'password1'); ?>" maxlength="100" autocomplete="new-password" aria-describedby="pwHelp">
                            <label for="password2" class="visually-hidden">Neues Passwort wiederholen</label>
                            <input id="password2" name="password2" type="password" class="form-control<?php echo pc_member_invalid($errors, 'password1'); ?>" maxlength="100" autocomplete="new-password" placeholder="Neues Passwort wiederholen">
                            <div id="pwHelp" class="form-text">Leer lassen, wenn das Passwort bleiben soll. Mindestens 8 Zeichen, kein Leerzeichen am Anfang oder Ende. Das Mitglied bekommt das neue Passwort per Mail und wird auf anderen Geräten abgemeldet.</div>
                        </div>
                    </div>
                    <?php
        if ($mayGrant) {
            echo pc_member_rights_fieldset($rightsShown, 'Superadmin wird man hier nicht.');
        } elseif ($targetIsSuperadmin) {
            echo pc_member_rights_note('Superadmins haben immer alle Rechte.');
        } else {
            echo pc_member_rights_note('Rechte vergibt nur ein Superadmin.');
        }
        ?>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="pcMemberSubmit">Speichern</button>
                        <a class="btn btn-link ms-auto" href="choosemember.php">Abbrechen</a>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
