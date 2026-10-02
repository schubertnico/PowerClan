<?php

declare(strict_types=1);

namespace PowerClan\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for admin/functions.inc.php
 */
class AdminFunctionsTest extends TestCase
{
    private static bool $functionsLoaded = false;

    protected function setUp(): void
    {
        if (!self::$functionsLoaded) {
            require_once __DIR__ . '/../../admin/functions.inc.php';
            self::$functionsLoaded = true;
        }
    }

    // =========================================================================
    // hash_password() Tests
    // =========================================================================

    #[Test]
    public function hashPasswordReturnsValidBcryptHash(): void
    {
        $hash = hash_password('testpassword');

        $this->assertNotEmpty($hash);
        $this->assertTrue(str_starts_with($hash, '$2y$'));
    }

    #[Test]
    public function hashPasswordCanBeVerified(): void
    {
        $password = 'SecurePassword123!';
        $hash = hash_password($password);

        $this->assertTrue(password_verify($password, $hash));
    }

    #[Test]
    public function hashPasswordIsDifferentEachTime(): void
    {
        $password = 'testpassword';
        $hash1 = hash_password($password);
        $hash2 = hash_password($password);

        // Different salts should produce different hashes
        $this->assertNotSame($hash1, $hash2);

        // But both should verify
        $this->assertTrue(password_verify($password, $hash1));
        $this->assertTrue(password_verify($password, $hash2));
    }

    #[Test]
    public function hashPasswordHandlesEmptyString(): void
    {
        $hash = hash_password('');

        $this->assertNotEmpty($hash);
        $this->assertTrue(password_verify('', $hash));
    }

    #[Test]
    public function hashPasswordHandlesSpecialCharacters(): void
    {
        $password = "P@ssw0rd!#$%^&*()_+-=[]{}|;':\",./<>?";
        $hash = hash_password($password);

        $this->assertTrue(password_verify($password, $hash));
    }

    #[Test]
    public function hashPasswordHandlesUnicode(): void
    {
        $password = 'Passwort_äöü_日本語';
        $hash = hash_password($password);

        $this->assertTrue(password_verify($password, $hash));
    }

    // =========================================================================
    // validate_email() Tests (Admin version)
    // =========================================================================

    #[Test]
    public function validateEmailAcceptsValidEmails(): void
    {
        $this->assertTrue(validate_email('user@example.com'));
        $this->assertTrue(validate_email('user.name@subdomain.example.com'));
        $this->assertTrue(validate_email('user+tag@example.org'));
        $this->assertTrue(validate_email('firstname.lastname@company.co.uk'));
    }

    #[Test]
    public function validateEmailRejectsInvalidEmails(): void
    {
        $this->assertFalse(validate_email('notanemail'));
        $this->assertFalse(validate_email('missing@domain'));
        $this->assertFalse(validate_email('@nodomain.com'));
        $this->assertFalse(validate_email('spaces in@email.com'));
        $this->assertFalse(validate_email('double@@at.com'));
    }

    #[Test]
    public function validateEmailTrimsWhitespace(): void
    {
        $this->assertTrue(validate_email('  user@example.com  '));
        $this->assertTrue(validate_email("\tuser@example.com\n"));
    }

    // =========================================================================
    // e() Tests (Admin version - HTML escaping)
    // =========================================================================

    #[Test]
    public function eEscapesHtmlTags(): void
    {
        $this->assertSame('&lt;script&gt;', e('<script>'));
        $this->assertSame('&lt;/script&gt;', e('</script>'));
        $this->assertSame('&lt;img src=&quot;x&quot; onerror=&quot;alert(1)&quot;&gt;', e('<img src="x" onerror="alert(1)">'));
    }

    #[Test]
    public function eEscapesQuotesAndAmpersands(): void
    {
        $this->assertSame('&quot;double&quot;', e('"double"'));
        $this->assertSame('&#039;single&#039;', e("'single'"));
        $this->assertSame('&amp;', e('&'));
        $this->assertSame('Tom &amp; Jerry', e('Tom & Jerry'));
    }

    #[Test]
    public function eHandlesNonStringTypes(): void
    {
        $this->assertSame('42', e(42));
        $this->assertSame('3.14', e(3.14));
        $this->assertSame('1', e(true));
        $this->assertSame('', e(false));
        $this->assertSame('', e(null));
    }

    #[Test]
    public function ePreservesNormalText(): void
    {
        $this->assertSame('Hello World', e('Hello World'));
        $this->assertSame('Test 123 ABC', e('Test 123 ABC'));
        $this->assertSame('', e(''));
    }

    #[Test]
    public function eHandlesGermanUmlauts(): void
    {
        $this->assertSame('äöüÄÖÜß', e('äöüÄÖÜß'));
        $this->assertSame('Größe', e('Größe'));
    }

    // =========================================================================
    // Seitenmenü nach Rechten (M8)
    // =========================================================================

    /**
     * @param array<string, string> $rights
     * @return list<string>
     */
    private function menuIds(array $rights): array
    {
        $GLOBALS['pcadmin'] = $rights;
        $ids = [];
        foreach (pc_admin_menu() as $group) {
            foreach ($group['items'] as $item) {
                $ids[] = $item['id'];
            }
        }
        $GLOBALS['pcadmin'] = [];

        return $ids;
    }

    #[Test]
    public function menuForSuperadminShowsEverything(): void
    {
        $this->assertSame(
            ['pcMenuStart', 'pcMenuProfil', 'pcMenuNewsNeu', 'pcMenuNews', 'pcMenuClanwarNeu', 'pcMenuClanwars',
                'pcMenuMitgliedNeu', 'pcMenuMitglieder', 'pcMenuKonfiguration'],
            $this->menuIds(['superadmin' => 'YES'])
        );
    }

    #[Test]
    public function menuWithoutRightsShowsOnlyStartAndProfile(): void
    {
        $this->assertSame(['pcMenuStart', 'pcMenuProfil'], $this->menuIds([]));
        $GLOBALS['pcadmin'] = ['superadmin' => 'NO'];
        $this->assertCount(1, pc_admin_menu(), 'Gruppen ohne Eintrag fallen weg');
        $GLOBALS['pcadmin'] = [];
    }

    #[Test]
    public function menuFollowsSingleRights(): void
    {
        $base = ['pcMenuStart', 'pcMenuProfil'];
        $this->assertSame([...$base, 'pcMenuNewsNeu', 'pcMenuNews'], $this->menuIds(['news_add' => 'YES']));
        $this->assertSame([...$base, 'pcMenuNews'], $this->menuIds(['news_edit' => 'YES']));
        $this->assertSame([...$base, 'pcMenuNews'], $this->menuIds(['news_del' => 'YES']));
        $this->assertSame([...$base, 'pcMenuClanwarNeu', 'pcMenuClanwars'], $this->menuIds(['wars_add' => 'YES']));
        $this->assertSame([...$base, 'pcMenuClanwars'], $this->menuIds(['wars_edit' => 'YES']));
        $this->assertSame([...$base, 'pcMenuClanwars'], $this->menuIds(['wars_del' => 'YES']));
        $this->assertSame([...$base, 'pcMenuMitgliedNeu', 'pcMenuMitglieder'], $this->menuIds(['member_add' => 'YES']));
        $this->assertSame([...$base, 'pcMenuMitglieder'], $this->menuIds(['member_edit' => 'YES']));
        $this->assertSame([...$base, 'pcMenuMitglieder'], $this->menuIds(['member_del' => 'YES']));
    }

    #[Test]
    public function configurationOnlyForSuperadmin(): void
    {
        $allRights = [
            'member_add' => 'YES', 'member_edit' => 'YES', 'member_del' => 'YES',
            'news_add' => 'YES', 'news_edit' => 'YES', 'news_del' => 'YES',
            'wars_add' => 'YES', 'wars_edit' => 'YES', 'wars_del' => 'YES',
            'superadmin' => 'NO',
        ];
        $this->assertNotContains('pcMenuKonfiguration', $this->menuIds($allRights));
        $this->assertContains('pcMenuKonfiguration', $this->menuIds(['superadmin' => 'YES']));
    }

    #[Test]
    public function menuEntriesUseNewTerms(): void
    {
        $GLOBALS['pcadmin'] = ['superadmin' => 'YES'];
        $labels = [];
        $titles = [];
        foreach (pc_admin_menu() as $group) {
            $titles[] = $group['title'];
            foreach ($group['items'] as $item) {
                $labels[$item['id']] = $item['label'];
            }
        }
        $GLOBALS['pcadmin'] = [];

        $this->assertSame(['', 'News', 'Clanwars', 'Mitglieder', 'Einstellungen'], $titles);
        $this->assertSame('Startseite', $labels['pcMenuStart']);
        $this->assertSame('News verwalten', $labels['pcMenuNews']);
        $this->assertSame('Clanwar hinzufügen', $labels['pcMenuClanwarNeu']);
        $this->assertSame('Mitglieder verwalten', $labels['pcMenuMitglieder']);
        $this->assertSame('Konfiguration', $labels['pcMenuKonfiguration']);
    }

    // =========================================================================
    // Rechte auf der Startseite des Adminbereichs (N10)
    // =========================================================================

    #[Test]
    public function rightsSummaryForSuperadminIsOneLine(): void
    {
        $summary = pc_admin_rights_summary(['superadmin' => 'YES', 'news_add' => 'YES', 'member_add' => 'YES']);

        $this->assertCount(1, $summary);
        $this->assertSame('Superadmin', $summary[0]['area']);
    }

    #[Test]
    public function rightsSummaryGroupsByArea(): void
    {
        $summary = pc_admin_rights_summary([
            'news_add' => 'YES', 'news_edit' => 'NO', 'news_del' => 'YES',
            'wars_edit' => 'YES',
            'member_add' => 'NO',
        ]);

        $this->assertSame([
            ['area' => 'News', 'text' => 'hinzufügen und löschen'],
            ['area' => 'Clanwars', 'text' => 'bearbeiten'],
        ], $summary);
        $this->assertSame([], pc_admin_rights_summary([]));
    }

    #[Test]
    public function joinWordsUsesUnd(): void
    {
        $this->assertSame('', pc_join_words([]));
        $this->assertSame('a', pc_join_words(['a']));
        $this->assertSame('a und b', pc_join_words(['a', 'b']));
        $this->assertSame('a, b und c', pc_join_words(['a', 'b', 'c']));
    }

    // =========================================================================
    // Anmeldung: Weiterleitung (N5), IP, Meldungen, Formular
    // =========================================================================

    #[Test]
    public function safeRedirectAllowsOnlyAdminPages(): void
    {
        $this->assertSame('editwar.php?warid=3', pc_admin_safe_redirect('editwar.php?warid=3'));
        $this->assertSame('choosenews.php', pc_admin_safe_redirect('choosenews.php'));
        $bad = [
            'https://evil.example/', '//evil.example/x.php', '/admin/index.php', '../index.php',
            'header.inc.php', 'gibtsnicht.php', "index.php?\r\nLocation: https://evil.example", 'index.php#x',
            'editwar.php?x=\\evil', '', 'javascript:alert(1)',
        ];
        foreach ($bad as $target) {
            $this->assertSame('index.php', pc_admin_safe_redirect($target), $target);
        }
    }

    #[Test]
    public function currentTargetKeepsParametersButDropsLoginSwitches(): void
    {
        $server = $_SERVER;
        $get = $_GET;
        try {
            $_SERVER['SCRIPT_NAME'] = '/admin/editwar.php';
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = ['warid' => '301', 'login' => 'YES', 'logout' => 'YES', 'token' => 'x'];
            $this->assertSame('editwar.php?warid=301', pc_admin_current_target());

            // Abgeschicktes Formular: Aktionsschalter (…=YES) fallen weg
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['warid' => '301', 'editwar' => 'YES'];
            $this->assertSame('editwar.php?warid=301', pc_admin_current_target());

            $_SERVER['SCRIPT_NAME'] = '/vendor/bin/phpunit';
            $_SERVER['PHP_SELF'] = '/admin/../../evil.php';
            $_GET = [];
            $this->assertSame('index.php', pc_admin_current_target());
        } finally {
            $_SERVER = $server;
            $_GET = $get;
        }
    }

    #[Test]
    public function clientIpGroupsIpv6ByNetwork(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
            $this->assertSame('203.0.113.7', pc_client_ip());
            $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:aaaa:bbbb:cccc:dddd';
            $this->assertSame('2001:db8:1:2::/64', pc_client_ip());
            $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::ffff';
            $this->assertSame('2001:db8:1:2::/64', pc_client_ip());
        } finally {
            $_SERVER = $server;
        }
    }

    #[Test]
    public function throttleMessageNamesWaitingTime(): void
    {
        $this->assertStringContainsString('eine Minute', pc_login_throttle_message(30));
        $this->assertStringContainsString('eine Minute', pc_login_throttle_message(60));
        $this->assertStringContainsString('2 Minuten', pc_login_throttle_message(61));
        $this->assertStringContainsString('15 Minuten', pc_login_throttle_message(900));
    }

    #[Test]
    public function loginEmailKeyIsNormalized(): void
    {
        $this->assertSame('admin@example.com', pc_login_email_key('  Admin@Example.COM '));
        $this->assertSame(200, mb_strlen(pc_login_email_key(str_repeat('ä', 300))));
    }

    #[Test]
    public function loginFormHasStableIdsAndEscapesValues(): void
    {
        $html = pc_admin_login_form([
            'error' => 'Fehler <b>',
            'notice' => 'Du wurdest abgemeldet.',
            'notice_type' => 'success',
            'email' => '"><script>alert(1)</script>',
            'redirect' => 'editwar.php?warid=3',
            'action' => 'editwar.php',
        ]);

        $this->assertStringContainsString('id="pcLoginSubmit"', $html);
        $this->assertStringContainsString('>Anmelden</button>', $html);
        $this->assertStringContainsString('<div id="pcLoginNotice" class="alert alert-success" role="status">Du wurdest abgemeldet.</div>', $html);
        $this->assertStringContainsString('class="alert alert-danger" role="alert">Fehler &lt;b&gt;</div>', $html);
        $this->assertStringContainsString('action="editwar.php?login=YES"', $html);
        $this->assertStringContainsString('name="pc_redirect" value="editwar.php?warid=3"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('name="login_csrf"', $html);
    }

    #[Test]
    public function loginFormRejectsForeignRedirect(): void
    {
        $html = pc_admin_login_form(['redirect' => 'https://evil.example/', 'action' => '//evil.example']);

        $this->assertStringContainsString('name="pc_redirect" value="index.php"', $html);
        $this->assertStringContainsString('action="index.php?login=YES"', $html);
        $this->assertStringNotContainsString('pcLoginNotice', $html);
        $this->assertStringNotContainsString('alert-danger', $html);
    }
}
