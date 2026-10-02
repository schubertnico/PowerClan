<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Footer Include File
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var array<string, mixed> $settings */

// Erlaubte Footer-Datei aus der Konfiguration, sonst die mitgelieferte footer.pc
// (pc_layout_file() stammt aus header.inc.php).
$footerFile = function_exists('pc_layout_file')
    ? pc_layout_file($settings['footer'] ?? '', 'footer.pc')
    : 'footer.pc';
$footerPath = __DIR__ . '/' . $footerFile;
if (is_file($footerPath)) {
    include $footerPath;
}
