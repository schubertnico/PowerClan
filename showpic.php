<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Picture Display (with Path Traversal Protection)
 *
 * Zeigt nur Bilder aus dem eigenen Ordner images/ (Mitgliederbilder,
 * Clanwar-Screenshots). Externe Bilder verlinkt das Profil direkt.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

if (!function_exists('pc_showpic_resolve')) {
    /**
     * Prüft einen Bildpfad und liefert den sauberen relativen Pfad unter images/
     * oder eine Fehlermeldung.
     *
     * Ein angehängter Query-Teil (etwa „?v=2“) wird ignoriert. Erlaubt sind nur
     * vorhandene Dateien mit den Endungen jpg, jpeg, png, gif und webp, die nach
     * dem Auflösen aller Pfadangaben wirklich im Ordner images/ liegen.
     *
     * @return array{path: string|null, error: string|null}
     */
    function pc_showpic_resolve(string $raw): array
    {
        $invalid = ['path' => null, 'error' => 'Ungültiger Bildpfad!'];

        $raw = trim($raw);
        if ($raw === '') {
            return ['path' => null, 'error' => 'Es wurde kein Pfad angegeben!'];
        }
        // Keine Adressen mit Schema oder Host, keine Backslashes, keine Nullbytes
        if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $raw) || str_starts_with($raw, '//') || str_contains($raw, '\\') || str_contains($raw, "\0")) {
            return $invalid;
        }

        $path = (string) parse_url($raw, PHP_URL_PATH);
        $path = ltrim(rawurldecode($path), '/');
        if (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }
        if (!str_starts_with($path, 'images/') || str_contains($path, '..')) {
            return $invalid;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return $invalid;
        }

        $imagesDir = realpath(__DIR__ . '/images');
        $real = realpath(__DIR__ . '/' . $path);
        if ($imagesDir === false || $real === false || !is_file($real)) {
            return ['path' => null, 'error' => 'Das Bild wurde nicht gefunden.'];
        }
        if (!str_starts_with($real, $imagesDir . DIRECTORY_SEPARATOR)) {
            return $invalid;
        }

        return ['path' => $path, 'error' => null];
    }
}

// Kopf einbinden, bevor irgendetwas ausgegeben wird: header.inc.php setzt
// je nach Lage einen Statuscode (z. B. 503 vor der Installation).
include __DIR__ . '/header.inc.php';

?>
<!--MAIN PAGE-->

<div class="card shadow-sm mb-4">
    <div class="card-body text-center">
<?php
$picture = pc_showpic_resolve(is_string($_GET['path'] ?? null) ? $_GET['path'] : '');

if ($picture['path'] !== null) {
    // Jeden Pfadteil einzeln kodieren (Leerzeichen, Umlaute im Dateinamen)
    $src = implode('/', array_map('rawurlencode', explode('/', $picture['path'])));
    echo '<a class="d-inline-block" href="javascript:history.back()" title="Zur vorherigen Seite">'
        . '<img src="' . e($src) . '" class="img-fluid rounded shadow-sm" alt="Großansicht">'
        . '</a>'
        . '<div class="mt-3"><a id="pcShowpicBack" class="btn btn-outline-secondary btn-sm" href="javascript:history.back()">&laquo; Zurück</a></div>';
} else {
    default_error('index.php', (string) $picture['error']);
}
?>
    </div>
</div>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
