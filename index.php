<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Main Index Page
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */

// Kopf einbinden, bevor irgendetwas ausgegeben wird: header.inc.php setzt
// je nach Lage einen Statuscode (z. B. 503 vor der Installation).
include __DIR__ . '/header.inc.php';

?>
<!--MAIN PAGE-->
<?php
$newsLimit = max(1, (int) ($settings['newslimit'] ?? 10));
$warLimit = max(1, (int) ($settings['warlimit'] ?? 10));
$clanTag = e($settings['clantag'] ?? '');

/**
 * Eine Zeile „Clantag vs. Gegnertag“ für die Clanwar-Karten der Startseite.
 *
 * @param array<string, mixed> $war     Zeile aus pc_wars
 * @param string               $clanTag eigener Clantag, bereits maskiert
 * @param string               $badge   fertiges Badge-Markup (Ergebnis oder Liga)
 * @param string               $when    Datum (und ggf. Uhrzeit)
 */
$renderWarItem = static function (array $war, string $clanTag, string $badge, string $when): string {
    $warId = (int) $war['id'];

    return '<li class="list-group-item d-flex justify-content-between align-items-center gap-2 flex-wrap">'
        . '<a class="fw-semibold" href="wars.php#war' . $warId . '">'
        . $clanTag . ' vs. ' . e($war['enemy_tag'] ?? '')
        . '</a>'
        . '<span class="d-inline-flex align-items-center gap-2 flex-wrap">'
        . $badge
        . '<span class="text-body-secondary small text-nowrap">' . $when . '</span>'
        . '</span>'
        . "</li>\n";
};

// Neueste News (Kurzliste und Artikel nutzen dieselbe Abfrage)
$stmt = db_prepare(
    $conn,
    'SELECT n.*, m.id AS member_id, m.nick AS member_nick FROM pc_news n'
    . ' LEFT JOIN pc_members m ON m.id = n.userid ORDER BY n.id DESC LIMIT ?'
);
$stmt->bind_param('i', $newsLimit);
$stmt->execute();
$result = $stmt->get_result();
if ($result === false) {
    throw new RuntimeException('Failed to get result');
}
/** @var list<array<string, mixed>> $newsRows */
$newsRows = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Gespielte Clanwars: mindestens eine Map mit Namen und gültigem Ergebnis (pc_war_result())
$playedWars = [];
$result = db_query($conn, "SELECT * FROM pc_wars WHERE res1 != '' OR res2 != '' OR res3 != '' ORDER BY time DESC, id DESC");
while (count($playedWars) < $warLimit && ($row = $result->fetch_assoc())) {
    $warResult = pc_war_result($row);
    if ($warResult['status'] !== 'open') {
        $playedWars[] = [$row, $warResult];
    }
}
$result->free();

// Nächste Clanwars: Termine in der Zukunft ohne Ergebnis, der nächste zuerst
$upcomingWars = [];
$now = time();
$stmt = db_prepare($conn, 'SELECT * FROM pc_wars WHERE time > ? ORDER BY time ASC, id ASC');
$stmt->bind_param('i', $now);
$stmt->execute();
$result = $stmt->get_result();
if ($result === false) {
    throw new RuntimeException('Failed to get result');
}
while (count($upcomingWars) < $warLimit && ($row = $result->fetch_assoc())) {
    if (pc_war_result($row)['status'] === 'open') {
        $upcomingWars[] = $row;
    }
}
$stmt->close();

$badgeClasses = ['won' => 'text-bg-success', 'draw' => 'text-bg-warning', 'lost' => 'text-bg-danger'];
?>

<div class="row row-cols-1 row-cols-lg-3 g-4 mb-4">
    <div class="col">
        <div id="pcNeuesteNews" class="card h-100 shadow-sm">
            <div class="card-header bg-body-secondary fw-semibold">
                Neueste News
            </div>
            <ul class="list-group list-group-flush">
<?php
if ($newsRows !== []) {
    foreach ($newsRows as $row) {
        echo '<li class="list-group-item d-flex justify-content-between align-items-start gap-3">'
            . '<a class="fw-semibold text-break" href="#news' . (int) $row['id'] . '">' . e($row['title'] ?? '') . '</a>'
            . '<span class="text-body-secondary small text-nowrap">' . date('d.m.Y', (int) $row['time']) . '</span>'
            . "</li>\n";
    }
} else {
    echo '<li class="list-group-item text-body-secondary">Keine News vorhanden</li>';
}
?>
            </ul>
        </div>
    </div>
    <div class="col">
        <div id="pcNaechsteClanwars" class="card h-100 shadow-sm">
            <div class="card-header bg-body-secondary fw-semibold">
                Nächste Clanwars
            </div>
            <ul class="list-group list-group-flush">
<?php
if ($upcomingWars !== []) {
    foreach ($upcomingWars as $row) {
        $league = trim((string) ($row['league'] ?? ''));
        $badge = $league !== '' ? '<span class="badge text-bg-secondary">' . e($league) . '</span>' : '';
        $when = date('d.m.Y', (int) $row['time']) . ', ' . date('H:i', (int) $row['time']) . ' Uhr';
        echo $renderWarItem($row, $clanTag, $badge, $when);
    }
} else {
    echo '<li class="list-group-item text-body-secondary">Keine Clanwars geplant</li>';
}
?>
            </ul>
        </div>
    </div>
    <div class="col">
        <div id="pcNeuesteClanwars" class="card h-100 shadow-sm">
            <div class="card-header bg-body-secondary fw-semibold">
                Neueste Clanwars
            </div>
            <ul class="list-group list-group-flush">
<?php
if ($playedWars !== []) {
    foreach ($playedWars as [$row, $warResult]) {
        $badge = '<span class="badge ' . $badgeClasses[$warResult['status']] . '"'
            . ' title="' . $warResult['label'] . '">'
            . $warResult['own'] . ':' . $warResult['enemy'] . ' ' . $warResult['label']
            . '</span>';
        echo $renderWarItem($row, $clanTag, $badge, date('d.m.Y', (int) $row['time']));
    }
} else {
    echo '<li class="list-group-item text-body-secondary">Noch keine Clanwars gespielt</li>';
}
?>
            </ul>
        </div>
    </div>
</div>

<section aria-label="News">
<?php
if ($newsRows !== []) {
    foreach ($newsRows as $row) {
        $newsId = (int) $row['id'];
        // Autor ohne E-Mail-Adresse; verlinkt aufs Profil, solange es das Mitglied gibt
        if ($row['member_id'] !== null) {
            $author = '<a class="link-secondary" href="member.php?pcpage=showmember&amp;memberid=' . (int) $row['member_id'] . '">'
                . e($row['member_nick'] ?? $row['nick'] ?? '') . '</a>';
        } else {
            $author = e($row['nick'] ?? '');
        }

        echo '<article class="card shadow-sm mb-4" id="news' . $newsId . '">'
            . '<div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">'
            . '<h2 class="h5 mb-0 text-break">' . e($row['title'] ?? '') . '</h2>'
            . '<span class="text-body-secondary small">' . date('d.m.Y', (int) $row['time']) . '</span>'
            . '</div>'
            . '<div class="card-body pc-news-body">' . news_replace((string) ($row['text'] ?? '')) . '</div>'
            . '<div class="card-footer text-body-secondary small">von ' . $author . '</div>'
            . '</article>';
    }
} else {
    echo '<div class="alert alert-info" role="alert">Aktuell sind keine News vorhanden.</div>';
}
?>
</section>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>
