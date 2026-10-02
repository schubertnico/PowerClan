<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * News bearbeiten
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

$newsid = (int) ($_GET['newsid'] ?? 0);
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

// Bearbeiten darf, wer „News bearbeiten“ hat, und der Autor seine eigene News
$hasAccess = pc_can('news_edit')
    || ($row !== null && (int) ($row['userid'] ?? 0) === (int) ($pcadmin['id'] ?? 0));

if (!$hasAccess) {
    echo '<div class="alert alert-warning" role="alert">Du hast keinen Zugang zu dieser Funktion!</div>';
} elseif ($newsid <= 0) {
    echo '<div class="alert alert-warning" role="alert">'
        . 'Bitte wähle eine News aus. '
        . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
} elseif ($row === null) {
    echo '<div class="alert alert-warning" role="alert">'
        . 'Die gewählte News existiert nicht. '
        . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
} else {
    $newsIdInt = (int) $row['id'];
    $title = (string) ($row['title'] ?? '');
    $text = (string) ($row['text'] ?? '');
    $errors = [];

    if (($_GET['editnews'] ?? '') === 'YES' && $_SERVER['REQUEST_METHOD'] === 'POST') {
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
            $updateStmt = db_prepare($conn, 'UPDATE pc_news SET title = ?, text = ? WHERE id = ?');
            $updateStmt->bind_param('ssi', $title, $text, $newsIdInt);
            $updateStmt->execute();
            $updateStmt->close();

            echo '<div class="alert alert-success" role="alert">'
                . 'Die News wurde gespeichert. '
                . '<a class="alert-link" href="../index.php#news' . $newsIdInt . '">Auf der Startseite ansehen</a> · '
                . '<a class="alert-link" href="choosenews.php">Zur News-Übersicht</a></div>';
        } else {
            echo '<div class="alert alert-danger" role="alert"><ul class="mb-0"><li>'
                . implode('</li><li>', array_map('e', $errors)) . '</li></ul></div>';
        }
    }
    ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-body-secondary">
            <h1 class="h4 mb-0">News bearbeiten</h1>
        </div>
        <div class="card-body">
            <p class="text-body-secondary small">
                Geschrieben von <strong><?php echo e($row['nick'] ?? ''); ?></strong>
                am <?php echo date('d.m.Y', (int) $row['time']); ?> um <?php echo date('H:i', (int) $row['time']); ?> Uhr.
                Datum und Autor bleiben beim Bearbeiten erhalten.
            </p>
            <form action="editnews.php?editnews=YES&amp;newsid=<?php echo $newsIdInt; ?>" method="post" novalidate>
                <?php echo csrf_field(); ?>
                <div class="row mb-3">
                    <label for="title" class="col-sm-3 col-form-label">Titel <span class="text-danger" aria-hidden="true">*</span></label>
                    <div class="col-sm-9">
                        <input id="title" name="title" type="text" class="form-control<?php echo isset($errors['title']) ? ' is-invalid' : ''; ?>" maxlength="150" value="<?php echo e($title); ?>" required aria-describedby="titleHelp">
                        <?php if (isset($errors['title'])): ?><div class="invalid-feedback"><?php echo e($errors['title']); ?></div><?php endif; ?>
                        <div id="titleHelp" class="form-text">Die Überschrift der News, höchstens 150 Zeichen.</div>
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
                    <button type="submit" id="pcNewsSubmit" class="btn btn-primary">News speichern</button>
                    <a class="btn btn-link ms-auto" href="choosenews.php">Abbrechen</a>
                </div>
            </form>
        </div>
    </div>
    <?php
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
