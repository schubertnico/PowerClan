<?php

declare(strict_types=1);

/**
 * PowerClan - PHPUnit Bootstrap
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 */

// Composer Autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Ohne config.inc.php beendet header.inc.php die Seitentests mit exit, und PHPUnit
// hört mitten im Lauf mit Status 0 auf. Deshalb hier gleich mit Fehler abbrechen.
if (!file_exists(__DIR__ . '/../config.inc.php')) {
    fwrite(STDERR, "config.inc.php fehlt. Für die Tests genügt eine Kopie von config.inc.php.example.\n");
    exit(1);
}

// Test-Datenbank-Konfiguration
// Detect if running in Docker (db host resolves) or locally
$isDocker = gethostbyname('db') !== 'db';
$GLOBALS['test_mysql'] = [
    'host' => getenv('DB_HOST') ?: ($isDocker ? 'db' : 'localhost'),
    'user' => getenv('DB_USER') ?: 'powerclan',
    'password' => getenv('DB_PASSWORD') ?: 'powerclan_secure_2024',
    'database' => getenv('DB_DATABASE') ?: 'powerclan_v2.0',
    'port' => (int) (getenv('DB_PORT') ?: ($isDocker ? 3306 : 3316)),
];

// Globale Variablen für Tests initialisieren
$settings = [];
$pcadmin = [];
$loggedin = 'NO';
