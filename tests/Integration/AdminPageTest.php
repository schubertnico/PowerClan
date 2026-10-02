<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for admin pages
 *
 * Die Konfiguration (editconfig.php) ist in ConfigTest.php abgedeckt.
 */
class AdminPageTest extends PageTestCase
{
    private string $adminPath;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminPath = __DIR__ . '/../../admin/';
        $this->adminId = $this->createAdmin([
            'nick' => 'TestAdmin',
            'email' => 'admin@test.com',
            'password' => password_hash('adminpass', PASSWORD_DEFAULT),
        ]);
    }

    // =========================================================================
    // admin/index.php Tests
    // =========================================================================

    #[Test]
    public function adminIndexShowsDashboardWithPermissions(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'index.php', $this->adminId);

        $this->assertStringContainsString('Willkommen im Adminbereich von TestClan', $html);
        // N10: Superadmin genau einmal zusammengefasst, keine neun Einzelrechte
        $this->assertStringContainsString('<strong>Superadmin:</strong>', $html);
        $this->assertStringContainsString('Konfiguration ändern', $html);
        $this->assertStringNotContainsString('<strong>News:</strong>', $html);
        // N11: Anrede groß
        $this->assertStringContainsString('Dein Profil</a>', $html);
    }

    #[Test]
    public function adminIndexShowsNoPermissionsForRegularMember(): void
    {
        $memberId = $this->createMember([
            'nick' => 'RegularUser',
            'email' => 'regular@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'index.php', $memberId);

        $this->assertStringContainsString('id="pcRightsNone"', $html);
        $this->assertStringContainsString('keine', $html);
    }

    #[Test]
    public function adminIndexSummarizesRightsPerArea(): void
    {
        $memberId = $this->createMember([
            'news_add' => 'YES',
            'news_edit' => 'YES',
            'news_del' => 'YES',
            'wars_edit' => 'YES',
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'index.php', $memberId);

        $this->assertStringContainsString('<strong>News:</strong> hinzufügen, bearbeiten und löschen', $html);
        $this->assertStringContainsString('<strong>Clanwars:</strong> bearbeiten', $html);
        $this->assertStringNotContainsString('<strong>Mitglieder:</strong>', $html);
    }

    // =========================================================================
    // Admin-Rahmen (header.inc.php): Marke, Menü nach Rechten, Abmelden
    // =========================================================================

    #[Test]
    public function headerShowsClannameBrandAndStableIds(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'index.php', $this->adminId);

        $this->assertStringContainsString('<title>TestClan · Adminbereich</title>', $html);
        $this->assertMatchesRegularExpression('/navbar-brand[^>]*>\s*TestClan\s*<span[^>]*>·<\/span>\s*Adminbereich/u', $html);
        $this->assertStringContainsString('id="pcBackToSite"', $html);
        $this->assertStringContainsString('Angemeldet als <strong>TestAdmin</strong>', $html);
        $ids = ['pcMenuStart', 'pcMenuProfil', 'pcMenuNews', 'pcMenuNewsNeu', 'pcMenuClanwars',
            'pcMenuClanwarNeu', 'pcMenuMitglieder', 'pcMenuMitgliedNeu', 'pcMenuKonfiguration'];
        foreach ($ids as $id) {
            $this->assertSame(1, substr_count($html, 'id="' . $id . '"'), $id);
        }
        // M15: keine alten Begriffe im Rahmen und auf der Startseite
        foreach (['>Logout', '>Login', 'Eingeloggt', 'editieren', 'Member', 'War hinzu'] as $old) {
            $this->assertStringNotContainsString($old, $html, $old);
        }
    }

    #[Test]
    public function headerLogoutLinkCarriesSessionToken(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'index.php', $this->adminId);

        $this->assertSame(1, substr_count($html, 'id="pcAdminLogout"'));
        $this->assertStringContainsString(
            'href="index.php?logout=YES&amp;token=' . $_SESSION['csrf_token'] . '"',
            $html
        );
        $this->assertStringContainsString('>Abmelden</a>', $html);
    }

    #[Test]
    public function headerMenuHidesEntriesWithoutRights(): void
    {
        $memberId = $this->createMember(['news_add' => 'YES']);

        $html = $this->renderAdminPage($this->adminPath . 'index.php', $memberId);

        foreach (['pcMenuStart', 'pcMenuProfil', 'pcMenuNewsNeu', 'pcMenuNews'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html, $id);
        }
        foreach (['pcMenuClanwars', 'pcMenuClanwarNeu', 'pcMenuMitglieder', 'pcMenuMitgliedNeu', 'pcMenuKonfiguration'] as $id) {
            $this->assertStringNotContainsString('id="' . $id . '"', $html, $id);
        }
        // Gruppen ohne Eintrag erscheinen nicht
        $this->assertStringNotContainsString('>Clanwars</h2>', $html);
        $this->assertStringNotContainsString('>Mitglieder</h2>', $html);
        $this->assertStringNotContainsString('>Einstellungen</h2>', $html);
    }

    #[Test]
    public function headerMenuForMemberWithoutRightsShowsOnlyStartAndProfile(): void
    {
        $memberId = $this->createMember();

        $html = $this->renderAdminPage($this->adminPath . 'index.php', $memberId);

        $this->assertSame(2, preg_match_all('/id="pcMenu[A-Za-z]+"/', $html));
        $this->assertStringContainsString('id="pcMenuStart"', $html);
        $this->assertStringContainsString('id="pcMenuProfil"', $html);
    }

    #[Test]
    public function headerMarksActiveMenuEntry(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'index.php', $this->adminId);

        $this->assertMatchesRegularExpression('/id="pcMenuStart" class="nav-link p-1 active" aria-current="page"/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="pcMenuNews" class="[^"]*active/', $html);
    }

    // =========================================================================
    // admin/addmember.php Tests
    // =========================================================================

    #[Test]
    public function addmemberShowsForm(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $this->adminId);

        $this->assertStringContainsString('Mitglied hinzufügen', $html);
        $this->assertStringContainsString('name="nickname"', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('csrf_token', $html);
    }

    #[Test]
    public function addmemberCreatesNewMember(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'addmember.php',
            $this->adminId,
            ['addmember' => 'YES'],
            [
                'nickname' => 'NewMember',
                'email' => 'newmember@test.com',
                'csrf_token' => $token,
                'member_add' => 'YES',
                'news_add' => 'YES',
            ]
        );

        $this->assertStringContainsString('wurde angelegt', $html);

        // Verify member was created in DB
        global $conn;
        $result = $conn->query("SELECT * FROM pc_members WHERE nick = 'NewMember'");
        $this->assertSame(1, $result->num_rows);
        $row = $result->fetch_assoc();
        $this->assertSame('newmember@test.com', $row['email']);
        $this->assertSame('YES', $row['member_add']);
        $this->assertSame('YES', $row['news_add']);
    }

    #[Test]
    public function addmemberDeniesAccessWithoutPermission(): void
    {
        $memberId = $this->createMember([
            'nick' => 'NoPerms',
            'email' => 'noperms@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $memberId);

        $this->assertStringContainsString('keinen Zugang', $html);
    }

    // =========================================================================
    // admin/addnews.php Tests
    // =========================================================================

    #[Test]
    public function addnewsShowsForm(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addnews.php', $this->adminId);

        $this->assertStringContainsString('News hinzuf', $html);
        $this->assertStringContainsString('name="title"', $html);
        $this->assertStringContainsString('name="text"', $html);
    }

    #[Test]
    public function addnewsCreatesNewEntry(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'addnews.php',
            $this->adminId,
            ['addnews' => 'YES'],
            [
                'title' => 'New Test News',
                'text' => 'This is news content.',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Die News wurde veröffentlicht.', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_news WHERE title = 'New Test News'");
        $this->assertSame(1, $result->num_rows);
    }

    #[Test]
    public function addnewsShowsErrorForEmptyFields(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'addnews.php',
            $this->adminId,
            ['addnews' => 'YES'],
            [
                'title' => '',
                'text' => '',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Bitte gib einen Titel ein.', $html);
        $this->assertStringContainsString('Bitte gib einen Text ein.', $html);
    }

    #[Test]
    public function csrfTokenStaysValidForSecondForm(): void
    {
        // M14: Das Token gilt je Sitzung; ein zweites Formular (zweiter Tab) klappt weiter.
        $token = $this->setupCsrfToken();
        foreach (['Erste News', 'Zweite News'] as $title) {
            $html = $this->renderAdminPage(
                $this->adminPath . 'addnews.php',
                $this->adminId,
                ['addnews' => 'YES'],
                ['title' => $title, 'text' => 'Text', 'csrf_token' => $token]
            );
            $this->assertStringContainsString('Die News wurde veröffentlicht.', $html, $title);
        }
        $this->assertSame($token, $_SESSION['csrf_token']);
    }

    // =========================================================================
    // admin/addwar.php Tests
    // =========================================================================

    #[Test]
    public function addwarShowsForm(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addwar.php', $this->adminId);

        $this->assertStringContainsString('Clanwar hinzufügen', $html);
        $this->assertStringContainsString('name="enemy"', $html);
        $this->assertStringContainsString('name="league"', $html);
    }

    #[Test]
    public function addwarCreatesNewEntry(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'addwar.php',
            $this->adminId,
            ['addwar' => 'YES'],
            [
                'enemy' => 'WarEnemy',
                'enemy_tag' => 'WE',
                'homepage' => 'https://enemy.com',
                'league' => 'Liga',
                'map1' => 'de_dust2',
                'map2' => 'de_inferno',
                'map3' => '',
                'war_date' => '2026-06-15',
                'war_time' => '20:00',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('wurde angelegt', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_wars WHERE enemy = 'WarEnemy'");
        $this->assertSame(1, $result->num_rows);
    }

    #[Test]
    public function addwarShowsErrorForEmptyFields(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'addwar.php',
            $this->adminId,
            ['addwar' => 'YES'],
            [
                'enemy' => '',
                'enemy_tag' => '',
                'homepage' => '',
                'league' => '',
                'map1' => '',
                'map2' => '',
                'war_date' => '',
                'war_time' => '',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Bitte prüfe diese Angaben:', $html);
        $this->assertStringContainsString('Bitte gib den Namen des Gegners ein.', $html);
    }

    // =========================================================================
    // admin/profile.php Tests
    // =========================================================================

    #[Test]
    public function profileShowsForm(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'profile.php', $this->adminId);

        $this->assertStringContainsString('Profil bearbeiten', $html);
        $this->assertStringContainsString('TestAdmin', $html);
        $this->assertStringContainsString('admin@test.com', $html);
    }

    #[Test]
    public function profileUpdatesSuccessfully(): void
    {
        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'profile.php',
            $this->adminId,
            ['editprofile' => 'YES'],
            [
                'nick' => 'UpdatedAdmin',
                'email' => 'updated@test.com',
                'password1' => '',
                'password2' => '',
                'icq' => '12345',
                'homepage' => 'https://myhome.com',
                'realname' => 'Admin Name',
                'age' => '30',
                'hardware' => 'Good PC',
                'info' => 'Some info',
                'pic' => '',
                'current_password' => 'adminpass',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Dein Profil wurde gespeichert.', $html);

        $member = $this->getMember($this->adminId);
        $this->assertSame('UpdatedAdmin', $member['nick']);
        $this->assertSame('updated@test.com', $member['email']);
    }

    // =========================================================================
    // admin/choosemember.php Tests
    // =========================================================================

    #[Test]
    public function choosememberShowsMemberList(): void
    {
        $this->createMember([
            'nick' => 'ListMember1',
            'email' => 'list1@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'choosemember.php', $this->adminId);

        $this->assertStringContainsString('ListMember1', $html);
        $this->assertStringContainsString('Bearbeiten', $html);
        $this->assertStringContainsString('schen', $html); // löschen
    }

    #[Test]
    public function choosememberShowsEmptyMessage(): void
    {
        global $conn;
        $conn->query('DELETE FROM pc_members');

        // Re-create admin for this test
        $this->adminId = $this->createAdmin([
            'nick' => 'OnlyAdmin',
            'email' => 'only@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'choosemember.php', $this->adminId);

        $this->assertStringContainsString('Mitglieder verwalten', $html);
    }

    // =========================================================================
    // admin/choosenews.php Tests
    // =========================================================================

    #[Test]
    public function choosenewsShowsNewsList(): void
    {
        $this->createNews(['title' => 'ChooseThisNews']);

        $html = $this->renderAdminPage($this->adminPath . 'choosenews.php', $this->adminId);

        $this->assertStringContainsString('ChooseThisNews', $html);
        $this->assertStringContainsString('Bearbeiten', $html);
    }

    #[Test]
    public function choosenewsShowsEmptyMessage(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'choosenews.php', $this->adminId);

        $this->assertStringContainsString('Noch keine News vorhanden.', $html);
    }

    // =========================================================================
    // admin/choosewar.php Tests
    // =========================================================================

    #[Test]
    public function choosewarShowsWarList(): void
    {
        $this->createWar([
            'enemy' => 'ChooseWarEnemy',
            'enemy_tag' => 'CW',
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'choosewar.php', $this->adminId);

        $this->assertStringContainsString('ChooseWarEnemy', $html);
        $this->assertStringContainsString('Bearbeiten', $html);
    }

    #[Test]
    public function choosewarShowsEmptyMessage(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'choosewar.php', $this->adminId);

        $this->assertStringContainsString('Noch keine Clanwars eingetragen.', $html);
    }

    #[Test]
    public function choosewarShowsResultHighlight(): void
    {
        $this->createWar([
            'enemy' => 'ResultEnemy',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
            'res1' => '10:5',
        ]);

        $html = $this->renderAdminPage($this->adminPath . 'choosewar.php', $this->adminId);

        // Status über pc_war_result(): 10:5 auf Map 1 = gewonnen
        $this->assertStringContainsString('text-bg-success', $html);
        $this->assertStringContainsString('Gewonnen', $html);
    }

    // =========================================================================
    // admin/editmember.php Tests
    // =========================================================================

    #[Test]
    public function editmemberShowsForm(): void
    {
        $memberId = $this->createMember([
            'nick' => 'EditMe',
            'email' => 'editme@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
            'work' => 'Sniper',
        ]);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->adminId,
            ['memberid' => (string) $memberId]
        );

        $this->assertStringContainsString('Mitglied bearbeiten', $html);
        $this->assertStringContainsString('EditMe', $html);
        $this->assertStringContainsString('editme@test.com', $html);
    }

    #[Test]
    public function editmemberUpdatesSuccessfully(): void
    {
        $memberId = $this->createMember([
            'nick' => 'ToEdit',
            'email' => 'toedit@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->adminId,
            ['memberid' => (string) $memberId, 'editmember' => 'YES'],
            [
                'csrf_token' => $token,
                'nick' => 'Edited',
                'email' => 'edited@test.com',
                'password1' => '',
                'password2' => '',
                'work' => 'Leader',
                'icq' => '0',
                'homepage' => '',
                'realname' => 'Real Name',
                'age' => '25',
                'hardware' => 'PC',
                'info' => 'Info',
                'pic' => '',
                'member_add' => 'YES',
                'news_add' => 'YES',
            ]
        );

        $this->assertStringContainsString('wurde gespeichert', $html);

        $member = $this->getMember($memberId);
        $this->assertSame('Edited', $member['nick']);
        $this->assertSame('edited@test.com', $member['email']);
        $this->assertSame('YES', $member['member_add']);
    }

    #[Test]
    public function editmemberShowsErrorForMissingMember(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->adminId,
            ['memberid' => '99999']
        );

        $this->assertStringContainsString('existiert nicht', $html);
    }

    #[Test]
    public function editmemberShowsErrorForEmptyMemberId(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->adminId
        );

        $this->assertStringContainsString('Mitglied aus', $html);
    }

    // =========================================================================
    // admin/editnews.php Tests
    // =========================================================================

    #[Test]
    public function editnewsShowsForm(): void
    {
        $newsId = $this->createNews(['title' => 'EditNews', 'text' => 'News content']);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId]
        );

        $this->assertStringContainsString('News bearbeiten', $html);
        $this->assertStringContainsString('EditNews', $html);
    }

    #[Test]
    public function editnewsUpdatesSuccessfully(): void
    {
        $newsId = $this->createNews(['title' => 'OldTitle', 'text' => 'Old text']);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'editnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId, 'editnews' => 'YES'],
            [
                'title' => 'Updated Title',
                'text' => 'Updated text content',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Die News wurde gespeichert.', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_news WHERE id = {$newsId}");
        $row = $result->fetch_assoc();
        $this->assertSame('Updated Title', $row['title']);
    }

    #[Test]
    public function editnewsShowsErrorForMissingNews(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'editnews.php',
            $this->adminId,
            ['newsid' => '99999']
        );

        $this->assertStringContainsString('existiert nicht', $html);
    }

    // =========================================================================
    // admin/editwar.php Tests
    // =========================================================================

    #[Test]
    public function editwarShowsForm(): void
    {
        $warId = $this->createWar([
            'enemy' => 'EditWarEnemy',
            'enemy_tag' => 'EW',
        ]);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId,
            ['warid' => (string) $warId]
        );

        $this->assertStringContainsString('Clanwar bearbeiten', $html);
        $this->assertStringContainsString('EditWarEnemy', $html);
        $this->assertStringContainsString('Screenshot', $html);
    }

    #[Test]
    public function editwarUpdatesSuccessfully(): void
    {
        $warId = $this->createWar([
            'enemy' => 'OldEnemy',
            'enemy_tag' => 'OE',
        ]);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId,
            ['warid' => (string) $warId, 'editwar' => 'YES'],
            [
                'enemy' => 'NewEnemy',
                'enemy_tag' => 'NE',
                'homepage' => 'https://new-enemy.com',
                'league' => 'Liga',
                'map1' => 'de_dust2',
                'map2' => 'de_inferno',
                'map3' => '',
                'war_date' => '2026-08-20',
                'war_time' => '21:30',
                'report' => 'War report text.',
                'res1' => '10:5',
                'res2' => '8:3',
                'res3' => '',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Der Clanwar wurde gespeichert.', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_wars WHERE id = {$warId}");
        $row = $result->fetch_assoc();
        $this->assertSame('NewEnemy', $row['enemy']);
        $this->assertSame('10:5', $row['res1']);
    }

    #[Test]
    public function editwarShowsErrorForMissingWar(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId,
            ['warid' => '99999']
        );

        $this->assertStringContainsString('existiert nicht', $html);
    }

    #[Test]
    public function editwarShowsErrorForEmptyWarId(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId
        );

        $this->assertStringContainsString('Bitte wähle einen Clanwar aus.', $html);
    }

    // =========================================================================
    // admin/delmember.php Tests
    // =========================================================================

    #[Test]
    public function delmemberShowsConfirmation(): void
    {
        $memberId = $this->createMember([
            'nick' => 'DeleteMe',
            'email' => 'deleteme@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
            'work' => 'Fighter',
        ]);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delmember.php',
            $this->adminId,
            ['memberid' => (string) $memberId]
        );

        $this->assertStringContainsString('DeleteMe', $html);
        $this->assertStringContainsString('wirklich gel', $html);
        $this->assertStringContainsString('delmember', $html);
    }

    #[Test]
    public function delmemberDeletesSuccessfully(): void
    {
        $memberId = $this->createMember([
            'nick' => 'ToDelete',
            'email' => 'todelete@test.com',
            'password' => password_hash('pass', PASSWORD_DEFAULT),
        ]);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'delmember.php',
            $this->adminId,
            ['memberid' => (string) $memberId],
            [
                'memberid' => (string) $memberId,
                'delmember' => 'YES',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('wurde gelöscht', $html);

        $member = $this->getMember($memberId);
        $this->assertNull($member);
    }

    #[Test]
    public function delmemberShowsErrorForMissingMember(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'delmember.php',
            $this->adminId,
            ['memberid' => '99999']
        );

        $this->assertStringContainsString('existiert nicht', $html);
    }

    // =========================================================================
    // admin/delnews.php Tests
    // =========================================================================

    #[Test]
    public function delnewsShowsConfirmation(): void
    {
        $newsId = $this->createNews(['title' => 'DeleteThisNews']);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId]
        );

        $this->assertStringContainsString('DeleteThisNews', $html);
        $this->assertStringContainsString('wirklich gel', $html);
    }

    #[Test]
    public function delnewsDeletesSuccessfully(): void
    {
        $newsId = $this->createNews(['title' => 'ToDeleteNews']);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'delnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId],
            [
                'newsid' => (string) $newsId,
                'delnews' => 'YES',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Die News wurde gelöscht.', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_news WHERE id = {$newsId}");
        $this->assertSame(0, $result->num_rows);
    }

    // =========================================================================
    // admin/delwar.php Tests
    // =========================================================================

    #[Test]
    public function delwarShowsConfirmation(): void
    {
        $warId = $this->createWar(['enemy' => 'DeleteWarEnemy']);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delwar.php',
            $this->adminId,
            ['warid' => (string) $warId]
        );

        $this->assertStringContainsString('DeleteWarEnemy', $html);
        $this->assertStringContainsString('wirklich gel', $html);
    }

    #[Test]
    public function delwarDeletesSuccessfully(): void
    {
        $warId = $this->createWar(['enemy' => 'ToDeleteWar']);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage(
            $this->adminPath . 'delwar.php',
            $this->adminId,
            ['warid' => (string) $warId],
            [
                'warid' => (string) $warId,
                'delwar' => 'YES',
                'csrf_token' => $token,
            ]
        );

        $this->assertStringContainsString('Der Clanwar wurde gelöscht.', $html);

        global $conn;
        $result = $conn->query("SELECT * FROM pc_wars WHERE id = {$warId}");
        $this->assertSame(0, $result->num_rows);
    }

    #[Test]
    public function delwarShowsErrorForMissingWar(): void
    {
        $html = $this->renderAdminPage(
            $this->adminPath . 'delwar.php',
            $this->adminId,
            ['warid' => '99999']
        );

        $this->assertStringContainsString('existiert nicht', $html);
    }

    // =========================================================================
    // admin/editmember2.php wurde entfernt (BUG-028 Fix) - Tests gelöscht.
    // Der aktive Edit-Flow wird durch die editmember*-Tests oben abgedeckt.
    // =========================================================================
}
