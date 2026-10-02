<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for public-facing pages
 */
class FrontendPageTest extends PageTestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = __DIR__ . '/../../';
    }

    /**
     * HTML als DOM, um gezielt einzelne Bereiche (Karten, Zeilen) zu prüfen.
     */
    private function dom(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    /**
     * Text eines Elements (Leerraum zusammengefasst) oder '' wenn es fehlt.
     */
    private function text(HTMLDocument $dom, string $selector): string
    {
        $node = $dom->querySelector($selector);

        return $node === null ? '' : trim((string) preg_replace('/\s+/u', ' ', (string) $node->textContent));
    }

    private function setConfig(string $assignments): void
    {
        global $conn, $settings;
        $conn->query('UPDATE pc_config SET ' . $assignments . ' WHERE id = 1');
        $settings = $conn->query('SELECT * FROM pc_config WHERE id = 1')->fetch_assoc();
    }

    // =========================================================================
    // index.php Tests
    // =========================================================================

    #[Test]
    public function indexPageRendersWithNewsAndWars(): void
    {
        $this->createNews(['title' => 'Test News Title', 'text' => 'News body text']);
        $this->createWar([
            'enemy' => 'TestEnemy',
            'enemy_tag' => 'TE',
            'res1' => '10:5',
            'res2' => '8:3',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
            'time' => time() - 86400,
        ]);

        $html = $this->renderPage($this->basePath . 'index.php');
        $dom = $this->dom($html);

        $this->assertStringContainsString('Neueste News', $this->text($dom, '#pcNeuesteNews'));
        $this->assertStringContainsString('Test News Title', $this->text($dom, '#pcNeuesteNews'));
        $this->assertStringContainsString('News body text', $html);
        $this->assertStringContainsString('TC vs. TE', $this->text($dom, '#pcNeuesteClanwars'));
        $this->assertStringContainsString('18:8 Gewonnen', $this->text($dom, '#pcNeuesteClanwars'));
    }

    #[Test]
    public function indexPageRendersEmptyLists(): void
    {
        $html = $this->renderPage($this->basePath . 'index.php');
        $dom = $this->dom($html);

        $this->assertStringContainsString('Keine News vorhanden', $this->text($dom, '#pcNeuesteNews'));
        $this->assertStringContainsString('Keine Clanwars geplant', $this->text($dom, '#pcNaechsteClanwars'));
        $this->assertStringContainsString('Noch keine Clanwars gespielt', $this->text($dom, '#pcNeuesteClanwars'));
    }

    #[Test]
    public function indexPageShowsMultipleNews(): void
    {
        $this->createNews(['title' => 'First News']);
        $this->createNews(['title' => 'Second News']);

        $html = $this->renderPage($this->basePath . 'index.php');

        $this->assertStringContainsString('First News', $html);
        $this->assertStringContainsString('Second News', $html);
    }

    #[Test]
    public function indexNextClanwarsShowsOnlyFutureDatesWithoutResult(): void
    {
        $later = $this->createWar(['enemy_tag' => 'SPAET', 'time' => time() + 2 * 86400, 'league' => 'Turnier']);
        $sooner = $this->createWar(['enemy_tag' => 'BALD', 'time' => time() + 3600]);
        $missed = $this->createWar(['enemy_tag' => 'VERPASST', 'time' => time() - 86400]);
        $played = $this->createWar(['enemy_tag' => 'GESPIELT', 'time' => time() - 2 * 86400, 'res1' => '13:11']);

        $dom = $this->dom($this->renderPage($this->basePath . 'index.php'));
        $next = $dom->querySelectorAll('#pcNaechsteClanwars li a');
        $nextHrefs = array_map(static fn ($a): string => (string) $a->getAttribute('href'), iterator_to_array($next));

        // Der nächste Termin zuerst
        $this->assertSame(['wars.php#war' . $sooner, 'wars.php#war' . $later], $nextHrefs);
        $this->assertStringContainsString('Turnier', $this->text($dom, '#pcNaechsteClanwars'));
        $this->assertStringContainsString('Uhr', $this->text($dom, '#pcNaechsteClanwars'));

        $latest = $this->text($dom, '#pcNeuesteClanwars');
        $this->assertStringContainsString('GESPIELT', $latest);
        $this->assertStringNotContainsString('VERPASST', $latest);
        $this->assertStringNotContainsString('BALD', $latest);
        $this->assertStringNotContainsString('VERPASST', $this->text($dom, '#pcNaechsteClanwars'));
        $this->assertNotNull($dom->querySelector('#pcNeuesteClanwars a[href="wars.php#war' . $played . '"]'));
        $this->assertNull($dom->querySelector('#pcNeuesteClanwars a[href="wars.php#war' . $missed . '"]'));
    }

    #[Test]
    public function clanwarAfter2038IsShownWithCorrectDate(): void
    {
        // 01.01.2040, 20:00 Uhr – passt nur in eine bigint-Spalte
        $time = (new \DateTimeImmutable('2040-01-01 20:00:00'))->getTimestamp();
        $warId = $this->createWar(['enemy_tag' => 'ZUKUNFT', 'time' => $time]);

        $index = $this->dom($this->renderPage($this->basePath . 'index.php'));
        $wars = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $this->assertStringContainsString('01.01.2040, 20:00 Uhr', $this->text($index, '#pcNaechsteClanwars'));
        $this->assertStringContainsString('01.01.2040', $this->text($wars, '#war' . $warId));
    }

    #[Test]
    public function indexClanwarCardsRespectWarlimit(): void
    {
        $this->setConfig('warlimit = 2');
        for ($i = 1; $i <= 3; $i++) {
            $this->createWar(['enemy_tag' => 'T' . $i, 'time' => time() + $i * 3600]);
            $this->createWar(['enemy_tag' => 'P' . $i, 'time' => time() - $i * 3600, 'res1' => '13:' . $i]);
        }

        $dom = $this->dom($this->renderPage($this->basePath . 'index.php'));

        $this->assertCount(2, $dom->querySelectorAll('#pcNaechsteClanwars li a'));
        $this->assertCount(2, $dom->querySelectorAll('#pcNeuesteClanwars li a'));
        $this->assertStringContainsString('T1', $this->text($dom, '#pcNaechsteClanwars'));
        $this->assertStringNotContainsString('T3', $this->text($dom, '#pcNaechsteClanwars'));
        $this->assertStringContainsString('P1', $this->text($dom, '#pcNeuesteClanwars'));
        $this->assertStringNotContainsString('P3', $this->text($dom, '#pcNeuesteClanwars'));
    }

    #[Test]
    public function startpageAndClanwarListCountTheSame(): void
    {
        $past = time() - 86400;
        // BO1 mit nur einem Map-Ergebnis: gewonnen
        $bo1 = $this->createWar(['enemy_tag' => 'BO1', 'map2' => '', 'res1' => '16:10', 'time' => $past]);
        // Bindestrich statt Doppelpunkt: kein gültiges Ergebnis, bleibt offen
        $dash = $this->createWar(['enemy_tag' => 'DASH', 'res1' => '16-14', 'res2' => '16-8', 'time' => $past - 10]);
        // Ergebnis auf Map 3 ohne Map-Namen zählt nicht
        $lost = $this->createWar(['enemy_tag' => 'LOST', 'res1' => '10:13', 'res2' => '13:11', 'res3' => '16:0', 'time' => $past - 20]);
        // Unentschieden über zwei Maps
        $draw = $this->createWar(['enemy_tag' => 'DRAW', 'res1' => '13:11', 'res2' => '11:13', 'time' => $past - 30]);
        // Termin in der Zukunft
        $future = $this->createWar(['enemy_tag' => 'NEXT', 'time' => time() + 86400]);

        $index = $this->dom($this->renderPage($this->basePath . 'index.php'));
        $wars = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $expected = [$bo1 => 'won', $dash => 'open', $lost => 'lost', $draw => 'draw', $future => 'open'];
        $labels = ['won' => 'Gewonnen', 'draw' => 'Unentschieden', 'lost' => 'Verloren'];
        foreach ($expected as $id => $status) {
            $cell = $wars->querySelector('#war' . $id . ' td[data-status]');
            $this->assertNotNull($cell, 'Zeile für Clanwar ' . $id . ' fehlt');
            $this->assertSame($status, $cell->getAttribute('data-status'), 'Status von Clanwar ' . $id);

            $onStart = $index->querySelector('#pcNeuesteClanwars a[href="wars.php#war' . $id . '"]');
            if ($status === 'open') {
                $this->assertNull($onStart, 'Offener Clanwar ' . $id . ' gehört nicht zu „Neueste Clanwars“');
            } else {
                $this->assertNotNull($onStart, 'Gespielter Clanwar ' . $id . ' fehlt auf der Startseite');
                $item = $onStart->parentNode;
                $this->assertStringContainsString($labels[$status], (string) $item?->textContent);
            }
        }
        $this->assertStringContainsString('16:10', (string) $wars->querySelector('#war' . $bo1 . ' td[data-status]')?->textContent);
        $this->assertStringContainsString('23:24', (string) $wars->querySelector('#war' . $lost . ' td[data-status]')?->textContent);

        // Statistik-Karten über der Liste zählen genauso (getwarstats() nutzt pc_war_result())
        $stats = [];
        foreach ($wars->querySelectorAll('[aria-label$="Statistik"] .card-body') as $card) {
            $stats[trim((string) $card->firstElementChild?->textContent)] = (int) trim((string) $card->lastElementChild?->textContent);
        }
        $this->assertSame(1, $stats['Gewonnen'] ?? null);
        $this->assertSame(1, $stats['Verloren'] ?? null);
        $this->assertSame(1, $stats['Unentschieden'] ?? null);
        $this->assertSame(2, $stats['Offen'] ?? null);
        $this->assertSame(5, $stats['Gesamt'] ?? null);
    }

    #[Test]
    public function newsAuthorHasNoMailtoAndLinksToProfile(): void
    {
        $authorId = $this->createMember(['nick' => 'Deichgraf', 'email' => 'deichgraf@example.org']);
        $this->createNews(['title' => 'Mit Autor', 'userid' => $authorId, 'nick' => 'Deichgraf', 'email' => 'deichgraf@example.org']);
        $this->createNews(['title' => 'Verwaist', 'userid' => 99999, 'nick' => 'Ehemalig', 'email' => 'ehemalig@example.org']);

        $html = $this->renderPage($this->basePath . 'index.php');
        $dom = $this->dom($html);

        $this->assertStringNotContainsString('mailto:', $html);
        $this->assertStringNotContainsString('deichgraf@example.org', $html);
        $this->assertStringNotContainsString('ehemalig@example.org', $html);
        $link = $dom->querySelector('a[href="member.php?pcpage=showmember&memberid=' . $authorId . '"]');
        $this->assertNotNull($link);
        $this->assertSame('Deichgraf', trim((string) $link->textContent));
        $this->assertStringContainsString('von Ehemalig', $html);
    }

    #[Test]
    public function navigationMarksCurrentPage(): void
    {
        foreach (['index.php' => 'pcNavStart', 'member.php' => 'pcNavMitglieder', 'wars.php' => 'pcNavClanwars'] as $page => $id) {
            $dom = $this->dom($this->renderPage($this->basePath . $page));
            $current = $dom->querySelectorAll('[aria-current="page"]');
            $this->assertCount(1, $current, $page);
            $this->assertSame($id, $current->item(0)?->getAttribute('id'), $page);
            $this->assertStringContainsString('active', (string) $current->item(0)?->getAttribute('class'));
        }

        $dom = $this->dom($this->renderPage($this->basePath . 'index.php'));
        $this->assertSame('Startseite', $this->text($dom, '#pcNavStart'));
        $this->assertSame('Mitglieder', $this->text($dom, '#pcNavMitglieder'));
        $this->assertSame('Clanwars', $this->text($dom, '#pcNavClanwars'));
        $this->assertSame('admin/', $dom->querySelector('#pcNavLogin')?->getAttribute('href'));
    }

    #[Test]
    public function invalidHeaderAndFooterFilesFallBackToDefaultLayout(): void
    {
        foreach ([['gibtsnicht.pc', 'gibtsnicht.pc'], ['index.php', 'member.php'], ['../header.pc', 'config.inc.php']] as [$header, $footer]) {
            $this->setConfig("header = '" . $header . "', footer = '" . $footer . "'");

            $html = $this->renderPage($this->basePath . 'member.php');

            $this->assertStringContainsString('<!DOCTYPE html>', $html, 'Header ' . $header);
            $this->assertStringContainsString('id="pcNavStart"', $html, 'Header ' . $header);
            $this->assertStringContainsString('bootstrap.bundle.min.js', $html, 'Footer ' . $footer);
            $this->assertSame(1, substr_count($html, '<!DOCTYPE html>'), 'Header ' . $header . ' darf nur einmal eingebunden werden');
        }
    }

    #[Test]
    public function customHtmlHeaderFromConfigurationIsUsed(): void
    {
        $name = 'pc-test-header-' . bin2hex(random_bytes(4)) . '.html';
        file_put_contents($this->basePath . $name, '<!DOCTYPE html><html lang="de"><body><p id="eigenerHeader">Eigener Kopf</p><main>');
        try {
            $this->setConfig("header = '" . $name . "'");
            $html = $this->renderPage($this->basePath . 'index.php');
        } finally {
            unlink($this->basePath . $name);
        }

        $this->assertStringContainsString('id="eigenerHeader"', $html);
        $this->assertStringNotContainsString('id="pcNavStart"', $html);
    }

    // =========================================================================
    // member.php Tests
    // =========================================================================

    #[Test]
    public function memberPageShowsMemberList(): void
    {
        $first = $this->createMember(['nick' => 'Player1', 'work' => 'Sniper']);
        $this->createMember(['nick' => 'Player2', 'work' => 'Medic']);

        $html = $this->renderPage($this->basePath . 'member.php');
        $dom = $this->dom($html);

        $this->assertStringContainsString('Mitglieder', $this->text($dom, 'h1'));
        $this->assertStringContainsString('Player1', $html);
        $this->assertStringContainsString('Player2', $html);
        $this->assertStringContainsString('Sniper', $html);
        $this->assertSame('member.php?pcpage=showmember&memberid=' . $first, $dom->querySelector('#pcMember' . $first)?->getAttribute('href'));
        $this->assertStringNotContainsString('Memberübersicht', $html);
    }

    #[Test]
    public function memberPageShowsEmptyList(): void
    {
        global $conn;
        $conn->query('DELETE FROM pc_members');

        $html = $this->renderPage($this->basePath . 'member.php');

        $this->assertStringContainsString('Es sind keine Mitglieder vorhanden', $html);
    }

    #[Test]
    public function memberProfileHidesEmailByDefault(): void
    {
        $memberId = $this->createMember([
            'nick' => 'DetailPlayer',
            'email' => 'detail@example.com',
            'work' => 'Leader',
            'realname' => 'John Doe',
            'age' => 30,
            'info' => 'Some personal info',
            'hardware' => 'RTX 4090',
        ]);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]);

        $this->assertStringContainsString('DetailPlayer', $html);
        $this->assertStringNotContainsString('detail@example.com', $html);
        $this->assertStringNotContainsString('mailto:', $html);
        $this->assertStringContainsString('Leader', $html);
        $this->assertStringContainsString('Echter Name', $html);
        $this->assertStringContainsString('John Doe', $html);
        $this->assertStringContainsString('30 Jahre', $html);
        $this->assertStringContainsString('Some personal info', $html);
        $this->assertStringContainsString('RTX 4090', $html);
    }

    #[Test]
    public function memberProfileShowsEmailWhenMemberAllowsIt(): void
    {
        $memberId = $this->createMember(['nick' => 'Offen', 'email' => 'offen@example.org', 'show_email' => 'YES']);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]);

        $this->assertStringContainsString('href="mailto:offen@example.org"', $html);
    }

    #[Test]
    public function memberProfileShowsDiscordInsteadOfIcq(): void
    {
        $withDiscord = $this->createMember(['nick' => 'Moewe', 'discord' => 'sturmmoewe', 'icq' => 123456789]);
        $without = $this->createMember(['nick' => 'Stumm', 'discord' => '', 'icq' => 987654321]);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $withDiscord]);
        $this->assertStringContainsString('Discord', $html);
        $this->assertStringContainsString('sturmmoewe', $html);
        $this->assertStringNotContainsString('ICQ', $html);
        $this->assertStringNotContainsString('123456789', $html);
        $this->assertStringNotContainsString('icq.com', $html);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $without]);
        $this->assertStringNotContainsString('Discord', $html);
        $this->assertStringNotContainsString('987654321', $html);
    }

    #[Test]
    public function memberPageShowsErrorForMissingMember(): void
    {
        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => '99999']);

        $this->assertStringContainsString('Dieses Mitglied gibt es nicht.', $html);
    }

    #[Test]
    public function memberPageShowsErrorForEmptyMemberId(): void
    {
        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => '']);

        $this->assertStringContainsString('Bitte wähle ein Mitglied aus.', $html);
    }

    #[Test]
    public function localMemberPictureOpensInShowpic(): void
    {
        $memberId = $this->createMember(['nick' => 'PicPlayer', 'pic' => 'images/member1.jpg']);

        $dom = $this->dom($this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]));

        $this->assertSame('showpic.php?path=images/member1.jpg', $dom->querySelector('#pcMemberPic')?->getAttribute('href'));
        $this->assertSame('images/member1.jpg', $dom->querySelector('#pcMemberPic img')?->getAttribute('src'));
    }

    #[Test]
    public function externalMemberPictureIsLinkedDirectly(): void
    {
        $memberId = $this->createMember(['nick' => 'Lotse', 'pic' => 'https://cdn.example.org/avatar.png?v=2']);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]);
        $dom = $this->dom($html);

        $this->assertSame('https://cdn.example.org/avatar.png?v=2', $dom->querySelector('#pcMemberPic')?->getAttribute('href'));
        $this->assertSame('https://cdn.example.org/avatar.png?v=2', $dom->querySelector('#pcMemberPic img')?->getAttribute('src'));
        $this->assertStringNotContainsString('showpic.php', $html);
    }

    #[Test]
    public function unsafePictureAndHomepageAreNotLinked(): void
    {
        $memberId = $this->createMember(['nick' => 'Boese', 'pic' => 'javascript:alert(1)', 'homepage' => 'javascript:alert(2)']);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]);

        $this->assertStringContainsString('Kein Bild vorhanden', $html);
        $this->assertStringContainsString('Keine Homepage', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    #[Test]
    public function oldHomepagesWithoutSchemeAreLinkedWithHttps(): void
    {
        $memberId = $this->createMember(['nick' => 'Altdaten', 'homepage' => 'www.mein-clan.de']);
        $warId = $this->createWar(['enemy_tag' => 'ALT', 'homepage' => 'www.gegner.de']);

        $member = $this->dom($this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]));
        $wars = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $this->assertNotNull($member->querySelector('a[href="https://www.mein-clan.de"]'));
        $this->assertSame('https://www.gegner.de', $wars->querySelector('#war' . $warId . ' a[target="_blank"]')?->getAttribute('href'));
    }

    #[Test]
    public function memberPageShowsMemberWithoutOptionalFields(): void
    {
        $memberId = $this->createMember([
            'nick' => 'MinimalPlayer',
            'icq' => 0,
            'homepage' => '',
            'realname' => '',
            'age' => 0,
            'info' => '',
            'hardware' => '',
            'pic' => '',
        ]);

        $html = $this->renderPage($this->basePath . 'member.php', ['pcpage' => 'showmember', 'memberid' => (string) $memberId]);

        $this->assertStringContainsString('Keine Angabe', $html);
        $this->assertStringContainsString('Keine Homepage', $html);
        $this->assertStringContainsString('Kein Bild vorhanden', $html);
        $this->assertStringNotContainsString('N/A', $html);
    }

    // =========================================================================
    // wars.php Tests
    // =========================================================================

    #[Test]
    public function warsPageShowsWarList(): void
    {
        $this->createWar([
            'enemy' => 'EnemyClan',
            'enemy_tag' => 'EC',
            'league' => 'ESPL',
            'res1' => '10:5',
            'res2' => '8:3',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
        ]);

        $html = $this->renderPage($this->basePath . 'wars.php');

        $this->assertStringContainsString('EC', $html);
        $this->assertStringContainsString('ESPL', $html);
        $this->assertStringContainsString('de_dust2', $html);
        $this->assertStringContainsString('de_inferno', $html);
        $this->assertStringNotContainsString('Warübersicht', $html);
    }

    #[Test]
    public function warsPageShowsEmptyList(): void
    {
        $html = $this->renderPage($this->basePath . 'wars.php');

        $this->assertStringContainsString('Keine Clanwars vorhanden', $html);
    }

    #[Test]
    public function warsPageShowsReport(): void
    {
        $warId = $this->createWar([
            'enemy' => 'ReportEnemy',
            'enemy_tag' => 'RE',
            'report' => 'This is the war report text.',
            'res1' => '10:5',
            'res2' => '8:3',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
        ]);

        $html = $this->renderPage($this->basePath . 'wars.php', ['pcpage' => 'showreport', 'warid' => (string) $warId]);

        $this->assertStringContainsString('This is the war report text.', $html);
        $this->assertStringContainsString('ReportEnemy', $html);
        $this->assertStringContainsString('TestClan', $html);
        $this->assertStringContainsString('Zurück zu den Clanwars', $html);
    }

    #[Test]
    public function warsPageShowsErrorForMissingReport(): void
    {
        $warId = $this->createWar(['enemy' => 'NoReportEnemy', 'report' => '']);

        $html = $this->renderPage($this->basePath . 'wars.php', ['pcpage' => 'showreport', 'warid' => (string) $warId]);

        $this->assertStringContainsString('Zu diesem Clanwar gibt es noch keinen Bericht.', $html);
    }

    #[Test]
    public function warsPageShowsErrorForNonExistentWar(): void
    {
        $html = $this->renderPage($this->basePath . 'wars.php', ['pcpage' => 'showreport', 'warid' => '99999']);

        $this->assertStringContainsString('Diesen Clanwar gibt es nicht.', $html);
    }

    #[Test]
    public function warsPageShowsErrorForEmptyWarId(): void
    {
        $html = $this->renderPage($this->basePath . 'wars.php', ['pcpage' => 'showreport', 'warid' => '']);

        $this->assertStringContainsString('Bitte wähle einen Clanwar aus.', $html);
    }

    #[Test]
    public function warsPageShowsWarWithThreeMaps(): void
    {
        $warId = $this->createWar([
            'enemy_tag' => 'TM',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
            'map3' => 'de_nuke',
            'res1' => '10:5',
            'res2' => '3:8',
            'res3' => '7:4',
        ]);

        $dom = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $this->assertStringContainsString('de_nuke', $this->text($dom, '#war' . $warId));
        $this->assertStringContainsString('20:17', $this->text($dom, '#war' . $warId . ' td[data-status="won"]'));
    }

    #[Test]
    public function warsPageShowsWarWithScreenshots(): void
    {
        $this->createWar([
            'enemy_tag' => 'SS',
            'map1' => 'de_dust2',
            'res1' => '10:5',
            'res2' => '8:3',
            'screen1' => 'screen1.jpg',
        ]);

        $html = $this->renderPage($this->basePath . 'wars.php');

        $this->assertStringContainsString('showpic.php', $html);
        $this->assertStringContainsString('screen1.jpg', $html);
    }

    #[Test]
    public function warsPageLinksOnlyWebHomepages(): void
    {
        $good = $this->createWar(['enemy_tag' => 'HP', 'homepage' => 'https://enemy-clan.com']);
        $bad = $this->createWar(['enemy_tag' => 'JS', 'homepage' => 'javascript:alert(1)']);

        $dom = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $this->assertSame('https://enemy-clan.com', $dom->querySelector('#war' . $good . ' a[target="_blank"]')?->getAttribute('href'));
        $this->assertNull($dom->querySelector('#war' . $bad . ' a[target="_blank"]'));
        $this->assertStringContainsString('JS', $this->text($dom, '#war' . $bad));
    }

    #[Test]
    public function futureWarWithoutResultIsShownAsOpen(): void
    {
        $warId = $this->createWar(['enemy_tag' => 'OPEN', 'time' => time() + 86400]);

        $dom = $this->dom($this->renderPage($this->basePath . 'wars.php'));

        $this->assertSame('Offen', $this->text($dom, '#war' . $warId . ' td[data-status="open"]'));
    }

    // =========================================================================
    // showpic.php Tests
    // =========================================================================

    #[Test]
    public function showpicPageRendersExistingLocalImage(): void
    {
        $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => 'images/report.gif']);

        $this->assertStringContainsString('<img src="images/report.gif"', $html);
    }

    #[Test]
    public function showpicIgnoresQueryPart(): void
    {
        $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => 'images/report.gif?v=2']);

        $this->assertStringContainsString('<img src="images/report.gif"', $html);
        $this->assertStringNotContainsString('Ungültiger Bildpfad', $html);
    }

    #[Test]
    public function showpicPageBlocksPathTraversal(): void
    {
        foreach (['../../../etc/passwd', 'images/../config.inc.php', 'images/../images/report.gif', 'images/wars/%2e%2e/%2e%2e/index.jpg'] as $path) {
            $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => $path]);

            $this->assertStringContainsString('Ungültiger Bildpfad', $html, $path);
            $this->assertStringNotContainsString('<img src', $html, $path);
        }
    }

    #[Test]
    public function showpicRejectsExternalUrls(): void
    {
        foreach (['https://example.com/image.jpg', 'http://example.com/image.png', '//example.com/image.jpg', 'data:image/png;base64,AAAA'] as $path) {
            $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => $path]);

            $this->assertStringContainsString('Ungültiger Bildpfad', $html, $path);
            $this->assertStringNotContainsString('example.com', $html, $path);
        }
    }

    #[Test]
    public function showpicPageRejectsInvalidExtension(): void
    {
        $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => 'images/test.php']);

        $this->assertStringContainsString('Ungültiger Bildpfad', $html);
    }

    #[Test]
    public function showpicPageHandlesEmptyPath(): void
    {
        $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => '']);

        $this->assertStringContainsString('kein Pfad', $html);
    }

    #[Test]
    public function showpicReportsMissingImage(): void
    {
        $html = $this->renderPage($this->basePath . 'showpic.php', ['path' => 'images/wars/gibtsnicht.png']);

        $this->assertStringContainsString('Das Bild wurde nicht gefunden.', $html);
        $this->assertStringNotContainsString('<img src', $html);
    }
}
