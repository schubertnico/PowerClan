<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Database Connection Handler
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var array{host: string, user: string, password: string, database: string, port: int} $mysql */

if (!isset($conn)) {
    try {
        // Casts: ältere config.inc.php (2.0–2.3) schreiben den Port als String
        $conn = mysqli_connect(
            (string) $mysql['host'],
            (string) $mysql['user'],
            (string) $mysql['password'],
            (string) $mysql['database'],
            (int) ($mysql['port'] ?? 3306)
        );

        if (!$conn) {
            throw new Exception('PowerClan: MySQL connection failed! Error: ' . mysqli_connect_error());
        }

        // Set charset to UTF-8 for security
        mysqli_set_charset($conn, 'utf8mb4');
    } catch (Exception $e) {
        error_log('PowerClan: ' . $e->getMessage());
        require_once __DIR__ . '/functions.inc.php';
        pc_error_page(
            503,
            'Datenbank nicht erreichbar',
            'Die Verbindung zur Datenbank ist fehlgeschlagen. Bitte versuche es in ein paar Minuten noch einmal. '
            . 'Betreiber finden die genaue Ursache im Fehlerprotokoll des Servers.',
            '',
            'Erneut versuchen'
        );
    }
}
