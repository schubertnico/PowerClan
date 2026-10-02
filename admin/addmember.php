<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Mitglied hinzufügen
 *
 * Rechte vergeben nur Superadmins. Wer nur „Mitglieder hinzufügen“ darf,
 * legt Mitglieder ohne Adminrechte an (H2).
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

if (!pc_can('member_add')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $mayGrant = pc_member_may_grant_rights($pcadmin, []);
    $values = ['nick' => '', 'email' => '', 'work' => PC_MEMBER_DEFAULT_WORK];
    $rights = [];
    $errors = [];

    if (($_GET['addmember'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $values = [
            'nick' => trim(pc_member_post_string($_POST, 'nickname')),
            'email' => trim(pc_member_post_string($_POST, 'email')),
            'work' => trim(pc_member_post_string($_POST, 'work')),
        ];
        // Ohne Superadmin-Recht zählen die Häkchen nicht, auch nicht aus einem manipulierten Formular.
        $rights = pc_member_rights_to_store($pcadmin, $_POST, []);

        $errors = pc_member_account_errors($values['nick'], $values['email']);
        if (mb_strlen($values['work'], 'UTF-8') > PC_MEMBER_MAXLEN['work']) {
            $errors['work'] = 'Die Aufgabe darf höchstens ' . PC_MEMBER_MAXLEN['work'] . ' Zeichen lang sein.';
        }
        if (!isset($errors['nick']) && !isset($errors['email'])) {
            $errors += pc_member_duplicate_errors($conn, $values['nick'], $values['email'], 0);
        }

        if ($errors === []) {
            $work = $values['work'] !== '' ? $values['work'] : PC_MEMBER_DEFAULT_WORK;
            $generatedPassword = bin2hex(random_bytes(8)); // 16 Zeichen
            $passwordHash = password_hash($generatedPassword, PASSWORD_DEFAULT);

            $sql = 'INSERT INTO pc_members (nick, email, password, work, member_add, member_edit, '
                . 'member_del, news_add, news_edit, news_del, wars_add, wars_edit, wars_del, '
                . 'superadmin, realname, homepage, hardware, info, pic, discord, show_email) '
                . "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'NO', '', '', '', '', '', '', 'NO')";
            $insertStmt = db_prepare($conn, $sql);
            $insertStmt->bind_param(
                'sssssssssssss',
                $values['nick'],
                $values['email'],
                $passwordHash,
                $work,
                $rights['member_add'],
                $rights['member_edit'],
                $rights['member_del'],
                $rights['news_add'],
                $rights['news_edit'],
                $rights['news_del'],
                $rights['wars_add'],
                $rights['wars_edit'],
                $rights['wars_del']
            );
            $insertStmt->execute();
            $insertStmt->close();

            $loginUrl = pc_member_login_url();
            $mail = pc_member_welcome_mail(
                $values['nick'],
                $values['email'],
                $generatedPassword,
                (string) ($pcadmin['nick'] ?? 'Admin'),
                (string) ($settings['clanname'] ?? 'PowerClan'),
                $loginUrl
            );
            $mailSent = pc_mail($values['email'], $mail['subject'], $mail['body']);

            $nickEsc = e($values['nick']);
            $emailEsc = e($values['email']);
            echo '<div class="alert alert-success" role="alert">'
                . "Das Mitglied <strong>{$nickEsc}</strong> wurde angelegt."
                . ($mailSent ? " Die Zugangsdaten wurden an <strong>{$emailEsc}</strong> geschickt." : '')
                . ' <a class="alert-link" href="choosemember.php">Zur Übersicht</a></div>';
            if (!$mailSent) {
                echo '<div class="alert alert-warning" role="alert" id="pcMemberMailFailed">'
                    . "<strong>Die Mail an {$emailEsc} konnte nicht verschickt werden.</strong> "
                    . "Gib {$nickEsc} die Zugangsdaten bitte selbst weiter:"
                    . '<ul class="mb-2 mt-2">'
                    . '<li>Anmeldung: ' . e($loginUrl) . '</li>'
                    . "<li>E-Mail-Adresse: {$emailEsc}</li>"
                    . '<li>Passwort: <code id="pcMemberPassword" class="user-select-all">' . e($generatedPassword) . '</code></li>'
                    . '</ul>'
                    . '<small>Das Passwort wird nur dieses eine Mal angezeigt.</small></div>';
            }

            // Formular für das nächste Mitglied leeren
            $values = ['nick' => '', 'email' => '', 'work' => PC_MEMBER_DEFAULT_WORK];
            $rights = [];
        }
    }

    echo pc_member_errors_alert($errors);
    ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary">
                <h1 class="h4 mb-0">Mitglied hinzufügen</h1>
            </div>
            <div class="card-body">
                <form action="addmember.php?addmember=YES" method="post" novalidate>
                    <?php echo csrf_field(); ?>
                    <div class="row mb-3">
                        <label for="nickname" class="col-sm-3 col-form-label">Nickname <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="nickname" name="nickname" type="text" class="form-control<?php echo pc_member_invalid($errors, 'nick'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['nick']; ?>" value="<?php echo e($values['nick']); ?>" required aria-describedby="nicknameHelp">
                            <div id="nicknameHelp" class="form-text">Der Name, unter dem das Mitglied im Clan bekannt ist.</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="email" class="col-sm-3 col-form-label">E-Mail-Adresse <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="email" name="email" type="email" class="form-control<?php echo pc_member_invalid($errors, 'email'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['email']; ?>" value="<?php echo e($values['email']); ?>" required aria-describedby="emailHelp">
                            <div id="emailHelp" class="form-text">Damit meldet sich das Mitglied an. PowerClan schickt das Passwort an diese Adresse.</div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <label for="work" class="col-sm-3 col-form-label">Aufgabe</label>
                        <div class="col-sm-9">
                            <input id="work" name="work" type="text" class="form-control<?php echo pc_member_invalid($errors, 'work'); ?>" maxlength="<?php echo PC_MEMBER_MAXLEN['work']; ?>" value="<?php echo e($values['work']); ?>" aria-describedby="workHelp">
                            <div id="workHelp" class="form-text">Steht öffentlich in der Mitgliederliste, zum Beispiel Mitglied, Leader oder Taktiker.</div>
                        </div>
                    </div>
                    <?php
                    if ($mayGrant) {
                        echo pc_member_rights_fieldset($rights, 'Wähle nur Rechte aus, die das neue Mitglied wirklich braucht. Superadmin wird man hier nicht.');
                    } else {
                        echo pc_member_rights_note('Das neue Mitglied erhält keine Adminrechte. Rechte vergibt nur ein Superadmin.');
                    }
    ?>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="pcMemberSubmit">Mitglied hinzufügen</button>
                        <a class="btn btn-link ms-auto" href="choosemember.php">Abbrechen</a>
                    </div>
                </form>
            </div>
        </div>
    <?php
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
