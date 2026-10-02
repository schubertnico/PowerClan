<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Admin Header
 *
 * Lädt Konfiguration und Sitzung, verarbeitet An- und Abmeldung und gibt den
 * Rahmen des Adminbereichs aus (Navigationsleiste, Seitenmenü). Ohne gültige
 * Anmeldung erscheint das Anmeldeformular und das Skript endet hier.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array{host: string, user: string, password: string, database: string, port: int} $mysql */
/** @var array<string, mixed> $settings */

if (file_exists(__DIR__ . '/../config.inc.php') && file_exists(__DIR__ . '/../mysql.inc.php')
    && file_exists(__DIR__ . '/../functions.inc.php') && file_exists(__DIR__ . '/functions.inc.php')
) {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../mysql.inc.php';
    require_once __DIR__ . '/../functions.inc.php'; // Hauptfunktionen (CSRF, Helfer)
    require_once __DIR__ . '/functions.inc.php';    // Adminfunktionen + Sitzung
} else {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Dateien fehlen</title>'
        . '<link rel="stylesheet" href="../assets/bootstrap-5.3.3/css/bootstrap.min.css"></head>'
        . '<body class="bg-body-tertiary"><main class="container py-5" style="max-width: 40rem;">'
        . '<div class="card shadow-sm"><div class="card-body p-4"><h1 class="h4 mb-3">Dateien fehlen</h1>'
        . '<div class="alert alert-danger" role="alert">Es fehlen wichtige Dateien (zum Beispiel config.inc.php). '
        . 'Ist PowerClan schon installiert? Sonst rufe zuerst install.php auf.</div>'
        . '</div></div></main></body></html>';
    exit;
}

// HTTP-Security-Header; Adminseiten nie zwischenspeichern
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

// Output-Buffering, damit Fehlerseiten (CSRF, Datenbank) den Rahmen verwerfen und einen
// eigenen Statuscode senden können. Ein Puffer aus output_buffering=4096 (php.ini) reicht
// nicht: Er gibt alle 4 KB aus, danach sind die Header schon gesendet.
$pcObStatus = ob_get_status();
if (ob_get_level() === 0 || (int) ($pcObStatus['chunk_size'] ?? 0) > 0) {
    ob_start();
}

pc_session_start();
getsettings();

// Ligen für die Clanwar-Formulare (Konfiguration, sonst Vorgabe)
$leagues = pc_leagues();

// Die früheren Farbvariablen werden im Bootstrap-Layout nicht mehr genutzt,
// bleiben aber für ältere Admin-Skripte als leere Strings bestehen.
$admin_tbl1 = '';
$admin_tbl2 = '';
$admin_tbl3 = '';

/** @var 'YES'|'NO' $loggedin */
$loggedin = 'NO';
/** @var array<string, mixed> $pcadmin wird von checklogin() (global) gefüllt */
$pcadmin = [];

$pcAdminCurrentScript = pc_admin_current_script();
$pcClanname = trim((string) ($settings['clanname'] ?? ''));
$pcClanname = $pcClanname !== '' ? $pcClanname : 'PowerClan';

// Abmelden nur mit gültigem Token (N6); ein fremder Link meldet niemanden ab
if (($_GET['logout'] ?? '') === 'YES') {
    if (pc_admin_logout_token_valid((string) ($_GET['token'] ?? ''))) {
        pc_session_logout('Du wurdest abgemeldet.');
    }
    header('Location: index.php');
    exit;
}

// $pcadmin / $loggedin aus der Sitzung (Leerlauf, Passwortwechsel, gelöschtes Konto)
checklogin();

$pcLoginError = '';
$pcLoginStatus = 200;
$pcLoginEmail = '';
$pcLoginRedirect = pc_admin_current_target();

// Anmeldung
if (($_GET['login'] ?? '') === 'YES' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $pcLoginRedirect = pc_admin_safe_redirect((string) ($_POST['pc_redirect'] ?? 'index.php'));
    $pcLoginEmail = mb_substr(trim((string) ($_POST['loginemail'] ?? '')), 0, 200, 'UTF-8');

    if (!login_csrf_validate()) {
        $pcLoginStatus = 403;
        $pcLoginError = 'Das Anmeldeformular war abgelaufen. Bitte melde Dich noch einmal an. '
            . 'Klappt es wieder nicht, erlaube Cookies für diese Seite.';
    } else {
        $pcLoginResult = pc_admin_attempt_login(
            $conn,
            $pcLoginEmail,
            (string) ($_POST['loginpassword'] ?? ''),
            pc_client_ip()
        );
        if ($pcLoginResult['status'] === 'ok') {
            pc_session_login($pcLoginResult['member_id']);
            header('Location: ' . $pcLoginRedirect);
            exit;
        }
        if ($pcLoginResult['status'] === 'throttled') {
            $pcLoginStatus = 429;
            $pcLoginError = pc_login_throttle_message($pcLoginResult['wait']);
        } else {
            $_SESSION['login_error'] = 'Die Anmeldung ist fehlgeschlagen. Bitte prüfe E-Mail-Adresse und Passwort.';
            $_SESSION['login_email'] = $pcLoginEmail;
            header('Location: ' . $pcLoginRedirect);
            exit;
        }
    }
    $loggedin = 'NO';
    $pcadmin = [];
}

if ($loggedin === 'NO' && $pcLoginStatus !== 200) {
    http_response_code($pcLoginStatus);
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo e($pcClanname); ?> · Adminbereich</title>
    <meta name="author" content="PowerScripts">
    <link rel="stylesheet" href="../assets/bootstrap-5.3.3/css/bootstrap.min.css">
    <link rel="stylesheet" href="../powerclan.css">
</head>
<body class="bg-body-tertiary">
<a class="visually-hidden-focusable position-absolute top-0 start-0 m-2 btn btn-primary" href="#admin-main">Zum Inhalt springen</a>
<nav class="navbar navbar-dark bg-dark mb-4" aria-label="Adminnavigation">
    <div class="container-fluid flex-nowrap gap-2">
        <a class="navbar-brand fw-semibold text-truncate" href="index.php">
            <?php echo e($pcClanname); ?> <span class="text-white-50" aria-hidden="true">·</span> Adminbereich
        </a>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
<?php if ($loggedin === 'YES'): ?>
            <span class="navbar-text pc-on-dark small d-none d-md-inline">
                Angemeldet als <strong><?php echo e($pcadmin['nick'] ?? ''); ?></strong>
            </span>
<?php endif; ?>
            <a id="pcBackToSite" class="btn btn-outline-light btn-sm" href="../">Zur Clanseite</a>
<?php if ($loggedin === 'YES'): ?>
            <a id="pcAdminLogout" class="btn btn-outline-warning btn-sm fw-semibold" href="<?php echo e(pc_admin_logout_url()); ?>">Abmelden</a>
<?php endif; ?>
        </div>
    </div>
</nav>
<?php if ($loggedin === 'NO'): ?>
<main id="admin-main">
<?php
    $pcLoginNotice = pc_session_take_notice();
    if ($pcLoginError === '') {
        $pcLoginError = (string) ($_SESSION['login_error'] ?? '');
        $pcLoginEmail = $pcLoginEmail !== '' ? $pcLoginEmail : (string) ($_SESSION['login_email'] ?? '');
    }
    unset($_SESSION['login_error'], $_SESSION['login_email']);
    echo pc_admin_login_form([
        'error' => $pcLoginError,
        'notice' => $pcLoginNotice['text'],
        'notice_type' => $pcLoginNotice['type'],
        'email' => $pcLoginEmail,
        'redirect' => $pcLoginRedirect,
        'action' => $pcAdminCurrentScript,
    ]);
    ?>
</main>
<footer class="py-4 text-center text-body-secondary small">
    PowerClan <?php echo e(PC_VERSION); ?>
</footer>
</body>
</html>
<?php
    exit;
endif;
?>
<div class="container-fluid">
    <div class="row g-4">
        <aside class="col-12 col-lg-3 col-xl-2 pc-admin-sidebar">
            <div class="card shadow-sm sticky-lg-top" style="top: 1rem;">
                <div class="card-body">
                    <div class="text-center mb-3">
                        <div class="fw-semibold text-break"><?php echo e($pcadmin['nick'] ?? ''); ?></div>
                        <div class="text-body-secondary small">
                            <?php echo ($pcadmin['superadmin'] ?? 'NO') === 'YES' ? 'Superadmin' : e(($pcadmin['work'] ?? '') !== '' ? $pcadmin['work'] : 'Mitglied'); ?>
                        </div>
                    </div>
                    <nav aria-label="Seitenmenü">
<?php foreach (pc_admin_menu() as $pcMenuGroup): ?>
<?php if ($pcMenuGroup['title'] !== ''): ?>
                        <h2 class="h6 text-uppercase text-body-secondary small mb-2"><?php echo e($pcMenuGroup['title']); ?></h2>
<?php endif; ?>
                        <ul class="nav flex-column mb-3">
<?php foreach ($pcMenuGroup['items'] as $pcMenuItem):
    $pcMenuActive = pc_admin_nav_active($pcAdminCurrentScript, $pcMenuItem['scripts']); ?>
                            <li class="nav-item"><a id="<?php echo e($pcMenuItem['id']); ?>" class="nav-link p-1<?php echo $pcMenuActive; ?>"<?php echo $pcMenuActive !== '' ? ' aria-current="page"' : ''; ?> href="<?php echo e($pcMenuItem['href']); ?>"><?php echo e($pcMenuItem['label']); ?></a></li>
<?php endforeach; ?>
                        </ul>
<?php endforeach; ?>
                    </nav>
                    <hr>
                    <div class="text-center small">
                        <a class="link-secondary" href="https://www.powerscripts.org" target="_blank" rel="noopener noreferrer">PowerScripts.org</a>
                    </div>
                </div>
            </div>
        </aside>
        <section id="admin-main" class="col-12 col-lg-9 col-xl-10">
