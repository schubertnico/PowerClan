<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * News hinzufügen
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */
/** @var array<string, mixed> $pcadmin */

include __DIR__ . '/header.inc.php';
require_once __DIR__ . '/bbcode.inc.php';
?>
<!--MAINPAGE-->

<?php
// CSRF protection
csrf_check();

if (!pc_can('news_add')) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} else {
    $title = '';
    $text = '';
    $errors = [];
    $saved = false;

    if (($_GET['addnews'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $text = is_string($_POST['text'] ?? null) ? trim($_POST['text']) : '';

        if ($title === '') {
            $errors['title'] = 'Bitte gib einen Titel ein.';
        } elseif (mb_strlen($title, 'UTF-8') > 150) {
            $errors['title'] = 'Der Titel darf höchstens 150 Zeichen lang sein.';
        }
        if ($text === '') {
            $errors['text'] = 'Bitte gib einen Text ein.';
        } elseif (strlen($text) > 65535) {
            $errors['text'] = 'Der Text ist zu lang.';
        }

        if ($errors === []) {
            // BUG-025: kein strip_tags, die Ausgabe wird mit e()/news_replace() maskiert
            $now = time();
            $userId = (int) ($pcadmin['id'] ?? 0);
            $nick = (string) ($pcadmin['nick'] ?? '');
            $email = (string) ($pcadmin['email'] ?? '');

            $stmt = db_prepare($conn, 'INSERT INTO pc_news (userid, time, nick, email, title, text) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('iissss', $userId, $now, $nick, $email, $title, $text);
            $stmt->execute();
            $newId = (int) $conn->insert_id;
            $stmt->close();
            $saved = true;
            ?>
            <div class="alert alert-success" role="alert">
                <p class="mb-2">Die News wurde veröffentlicht.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-success" href="../index.php#news<?php echo $newId; ?>">Auf der Startseite ansehen</a>
                    <a class="btn btn-sm btn-outline-success" href="choosenews.php">Zur News-Übersicht</a>
                    <a class="btn btn-sm btn-outline-success" href="addnews.php">Weitere News schreiben</a>
                </div>
            </div>
            <?php
        } else {
            echo '<div class="alert alert-danger" role="alert"><ul class="mb-0"><li>'
                . implode('</li><li>', array_map('e', $errors)) . '</li></ul></div>';
        }
    }

    if (!$saved) {
        ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary">
                <h1 class="h4 mb-0">News hinzufügen</h1>
            </div>
            <div class="card-body">
                <p class="text-body-secondary small">
                    Du schreibst als <strong><?php echo e($pcadmin['nick'] ?? ''); ?></strong>.
                    Deinen Nickname änderst Du in <a class="link-primary" href="profile.php">Deinem Profil</a>.
                </p>
                <form action="addnews.php?addnews=YES" method="post" novalidate>
                    <?php echo csrf_field(); ?>
                    <div class="row mb-3">
                        <label for="title" class="col-sm-3 col-form-label">Titel <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <input id="title" name="title" type="text" class="form-control<?php echo isset($errors['title']) ? ' is-invalid' : ''; ?>" maxlength="150" value="<?php echo e($title); ?>" required aria-describedby="titleHelp">
                            <?php if (isset($errors['title'])): ?><div class="invalid-feedback"><?php echo e($errors['title']); ?></div><?php endif; ?>
                            <div id="titleHelp" class="form-text">Die Überschrift Deiner News, höchstens 150 Zeichen.</div>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <label for="text" class="col-sm-3 col-form-label">Text <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="col-sm-9">
                            <?php echo pc_bbcode_toolbar('text'); ?>
                            <textarea id="text" name="text" class="form-control<?php echo isset($errors['text']) ? ' is-invalid' : ''; ?>" rows="12" required aria-describedby="textHelp"><?php echo e($text); ?></textarea>
                            <?php if (isset($errors['text'])): ?><div class="invalid-feedback"><?php echo e($errors['text']); ?></div><?php endif; ?>
                            <?php echo pc_bbcode_help('textHelp'); ?>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" id="pcNewsSubmit" class="btn btn-primary">News veröffentlichen</button>
                        <a class="btn btn-link ms-auto" href="choosenews.php">Abbrechen</a>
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
