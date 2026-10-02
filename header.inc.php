<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Header Include File
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

if (!file_exists(__DIR__ . '/config.inc.php') || !file_exists(__DIR__ . '/mysql.inc.php') || !file_exists(__DIR__ . '/functions.inc.php')) {
    // Noch nicht installiert (oder Dateien fehlen): kleine Hinweisseite statt nacktem Text.
    http_response_code(503);
    $pcInstallHint = is_file(__DIR__ . '/install.php')
        ? '<p class="mb-3">Starte die Einrichtung mit dem Installer.</p>'
          . '<a id="pcStartInstall" class="btn btn-primary" href="install.php">Installation starten</a>'
        : '<p class="mb-0">Die Datei <code>config.inc.php</code> fehlt. Lade PowerClan vollständig hoch '
          . 'und richte es mit <code>install.php</code> ein.</p>';
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>PowerClan ist noch nicht eingerichtet</title>'
        . '<link rel="stylesheet" href="assets/bootstrap-5.3.3/css/bootstrap.min.css">'
        . '<link rel="stylesheet" href="powerclan.css">'
        . '</head><body class="bg-body-tertiary"><main class="container py-5">'
        . '<div class="card shadow-sm mx-auto" style="max-width: 640px"><div class="card-body">'
        . '<h1 class="h3 mb-3">PowerClan ist noch nicht eingerichtet</h1>'
        . $pcInstallHint
        . '</div></div></main></body></html>';
    exit;
}

require_once __DIR__ . '/config.inc.php';
require_once __DIR__ . '/mysql.inc.php';
require_once __DIR__ . '/functions.inc.php';

/** @var array<string, mixed>|null $settings */
if (!isset($settings) || !is_array($settings)) {
    $settings = [];
}

getsettings();

if (!function_exists('pc_layout_file')) {
    /**
     * Liefert den Dateinamen einer Header- oder Footer-Datei, die eingebunden
     * werden darf: nur Dateien direkt im PowerClan-Ordner mit der Endung
     * .pc, .html oder .htm. Alles andere (leer, fehlend, PHP-Seiten, Pfade)
     * fällt auf die mitgelieferte Vorgabe zurück, damit die Seite ihr Layout
     * behält und sich nicht selbst einbindet.
     */
    function pc_layout_file(mixed $configured, string $default): string
    {
        $name = is_string($configured) ? trim($configured) : '';
        if (
            $name === ''
            || $name !== basename($name)
            || !preg_match('/\.(pc|html?)$/i', $name)
            || !is_file(__DIR__ . '/' . $name)
        ) {
            return $default;
        }

        return $name;
    }
}

$headerPath = __DIR__ . '/' . pc_layout_file($settings['header'] ?? '', 'header.pc');
if (is_file($headerPath)) {
    include $headerPath;
}
