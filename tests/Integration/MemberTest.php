<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Integrationstests für Mitglieder und Profil:
 * Datenbank, gemeinsame Prüfregeln (admin/member.inc.php), Profil, Mails,
 * Mitglied anlegen, bearbeiten und löschen.
 *
 * Die Rechte-Eskalation (H1/H2) prüft MemberRightsTest.
 */
class MemberTest extends PageTestCase
{
    private string $adminPath;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../admin/member.inc.php';
        $this->adminPath = __DIR__ . '/../../admin/';
        $this->adminId = $this->createAdmin([
            'nick' => 'Chef',
            'email' => 'chef@example.org',
            'password' => password_hash('Deichsturm26', PASSWORD_DEFAULT),
        ]);
    }

    // =========================================================================
    // Datenbank
    // =========================================================================

    #[Test]
    public function canCreateMemberWithRequiredFields(): void
    {
        $memberId = $this->createMember([
            'nick' => 'NewMember',
            'email' => 'newmember@example.com',
        ]);

        $member = $this->getMember($memberId);

        $this->assertNotNull($member);
        $this->assertSame('NewMember', $member['nick']);
        $this->assertSame('newmember@example.com', $member['email']);
    }

    #[Test]
    public function newMemberHasDefaultPermissionsAndPrivacy(): void
    {
        $memberId = $this->createMember([
            'nick' => 'DefaultPerms',
            'email' => 'default@example.com',
        ]);

        $member = $this->getMember($memberId);

        $this->assertSame('NO', $member['superadmin']);
        $this->assertSame('NO', $member['member_add']);
        $this->assertSame('NO', $member['member_edit']);
        $this->assertSame('NO', $member['member_del']);
        $this->assertSame('NO', $member['show_email'], 'E-Mail ist ab Werk nicht öffentlich');
        $this->assertSame('', $member['discord']);
        $this->assertSame(0, (int) $member['pw_changed']);
    }

    #[Test]
    public function passwordIsHashedNotPlaintext(): void
    {
        $password = 'PlainTextPassword';

        $memberId = $this->createMember([
            'nick' => 'HashTest',
            'email' => 'hash@example.com',
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        $member = $this->getMember($memberId);

        $this->assertNotSame($password, $member['password']);
        $this->assertTrue(str_starts_with($member['password'], '$2y$'));
    }

    // =========================================================================
    // Gemeinsame Prüfregeln (admin/member.inc.php)
    // =========================================================================

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function ageProvider(): array
    {
        return [
            'leer = keine Angabe' => ['', 0],
            'nur Leerzeichen' => ['  ', 0],
            'null' => ['0', 0],
            'normal' => ['25', 25],
            'Höchstwert' => ['99', 99],
            'zu alt' => ['100', null],
            'aus dem Audit' => ['150', null],
            'negativ' => ['-1', null],
            'Text' => ['abc', null],
            'Kommazahl' => ['2.5', null],
        ];
    }

    #[Test]
    #[DataProvider('ageProvider')]
    public function ageIsParsedSafely(string $raw, ?int $expected): void
    {
        $this->assertSame($expected, pc_member_parse_age($raw));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function picProvider(): array
    {
        return [
            'leer' => ['', true],
            'https mit Endung' => ['https://example.org/bild.jpg', true],
            'https ohne Endung' => ['https://cdn.example.org/avatar/123', true],
            'lokal' => ['images/members/sturmmoewe.jpg', true],
            'lokal direkt' => ['images/logo.PNG', true],
            'lokal webp' => ['images/members/a-b_c.webp', true],
            'http' => ['http://example.org/bild.jpg', false],
            'javascript' => ['javascript:alert(1)', false],
            'data-URL' => ['data:image/png;base64,AAAA', false],
            'Pfad nach oben' => ['images/../config.inc.php', false],
            'Pfad nach oben am Anfang' => ['../images/x.jpg', false],
            'PHP-Datei' => ['images/members/x.php', false],
            'absoluter Pfad' => ['/etc/passwd', false],
            'außerhalb images' => ['admin/x.jpg', false],
            'mit Query' => ['images/x.jpg?x=1', false],
        ];
    }

    #[Test]
    #[DataProvider('picProvider')]
    public function picMustBeHttpsOrLocalImage(string $pic, bool $valid): void
    {
        $this->assertSame($valid, pc_member_valid_pic($pic));
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function passwordProvider(): array
    {
        return [
            'nichts ändern' => ['', '', null],
            'nur erstes Feld' => ['Geheim2026', '', 'beide Felder'],
            'nur zweites Feld' => ['', 'Geheim2026', 'beide Felder'],
            'zu kurz' => ['kurz', 'kurz', 'mindestens 8'],
            'ein Zeichen (Audit)' => ['a', 'a', 'mindestens 8'],
            'nur Leerzeichen (Audit)' => ['        ', '        ', 'Bitte gib ein Passwort ein'],
            'Leerzeichen am Rand (Audit)' => ['  Leer zeichen9  ', '  Leer zeichen9  ', 'Leerzeichen'],
            'zu lang' => [str_repeat('x', 101), str_repeat('x', 101), 'höchstens 100'],
            'Tippfehler' => ['Geheim2026', 'Geheim2027', 'stimmen nicht überein'],
            'in Ordnung' => ['Geheim2026', 'Geheim2026', null],
            'Leerzeichen in der Mitte' => ['Deich sturm 26', 'Deich sturm 26', null],
        ];
    }

    #[Test]
    #[DataProvider('passwordProvider')]
    public function newPasswordRulesAreTheSameEverywhere(string $password1, string $password2, ?string $expected): void
    {
        $problem = pc_member_new_password_problem($password1, $password2);
        if ($expected === null) {
            $this->assertNull($problem);
        } else {
            $this->assertNotNull($problem);
            $this->assertStringContainsString($expected, $problem);
        }
    }

    #[Test]
    public function profileErrorsCoverUrlsLengthsAndAge(): void
    {
        $input = pc_member_profile_input([
            'nick' => str_repeat('N', 101),
            'email' => str_repeat('a', 190) . '@example.org',
            'discord' => str_repeat('d', 101),
            'homepage' => 'javascript:alert(document.domain)',
            'realname' => str_repeat('r', 251),
            'age' => '150',
            'hardware' => str_repeat('h', 10001),
            'info' => 'ok',
            'pic' => 'http://example.org/bild.jpg',
            'work' => str_repeat('w', 201),
        ]);
        $errors = pc_member_profile_errors($input, true);

        foreach (['nick', 'email', 'discord', 'homepage', 'realname', 'age', 'hardware', 'pic', 'work'] as $field) {
            $this->assertArrayHasKey($field, $errors, "Fehler für {$field} erwartet");
        }
        $this->assertArrayNotHasKey('info', $errors);
        $this->assertStringContainsString('http://', $errors['homepage']);
        $this->assertStringContainsString('10.000', $errors['hardware']);

        $ok = pc_member_profile_input([
            'nick' => 'Sturmmöwe',
            'email' => 'moewe@example.org',
            'homepage' => 'https://deichstuermer.example.org',
            'age' => '',
            'pic' => 'images/members/sturmmoewe.jpg',
        ]);
        $this->assertSame([], pc_member_profile_errors($ok, false));
    }

    #[Test]
    public function profileInputIgnoresArraysAndReadsCheckbox(): void
    {
        $input = pc_member_profile_input(['nick' => ['x'], 'email' => ' a@b.de ', 'show_email' => 'YES', 'discord' => ' sturmmoewe ']);

        $this->assertSame('', $input['nick']);
        $this->assertSame('a@b.de', $input['email']);
        $this->assertSame('YES', $input['show_email']);
        $this->assertSame('sturmmoewe', $input['discord']);
        $this->assertSame('NO', pc_member_profile_input([])['show_email']);
    }

    // =========================================================================
    // Mailtexte (H5, H8, M16)
    // =========================================================================

    #[Test]
    public function welcomeMailNamesEmailLoginAndAdminUrl(): void
    {
        $mail = pc_member_welcome_mail(
            'Sturmmöwe',
            'moewe@example.org',
            'a1b2c3d4e5f60718',
            'Chef',
            'Deichstürmer',
            'https://clan.example.org/admin/'
        );

        $this->assertSame('Dein Zugang zu Deichstürmer', $mail['subject']);
        $this->assertStringContainsString('Hallo Sturmmöwe,', $mail['body']);
        $this->assertStringContainsString('Melde Dich mit Deiner E-Mail-Adresse und diesem Passwort an:', $mail['body']);
        $this->assertStringContainsString("https://clan.example.org/admin/\n", $mail['body']);
        $this->assertStringContainsString('E-Mail-Adresse: moewe@example.org', $mail['body']);
        $this->assertStringContainsString('Passwort: a1b2c3d4e5f60718', $mail['body']);
        $this->assertStringNotContainsString('Nickname:', $mail['body'], 'Angemeldet wird nur mit der E-Mail-Adresse');
        $this->assertStringNotContainsString('powerscripts.org', $mail['body']);
        $this->assertNoPseudoUmlauts($mail['subject'] . "\n" . $mail['body']);
    }

    #[Test]
    public function passwordMailHasSubjectAndNewData(): void
    {
        $mail = pc_member_password_mail(
            'Sturmmöwe',
            'neu@example.org',
            'Neu12345!',
            'Chef',
            'Deichstürmer',
            'https://clan.example.org/admin/'
        );

        $this->assertSame('Neues Passwort für Deichstürmer', $mail['subject']);
        $this->assertStringContainsString('Melde Dich mit Deiner E-Mail-Adresse und diesem Passwort an:', $mail['body']);
        $this->assertStringContainsString('E-Mail-Adresse: neu@example.org', $mail['body']);
        $this->assertStringContainsString('Passwort: Neu12345!', $mail['body']);
        $this->assertNoPseudoUmlauts($mail['subject'] . "\n" . $mail['body']);
    }

    #[Test]
    public function loginUrlComesFromConfigOrCurrentRequest(): void
    {
        global $settings;

        $settings['url'] = 'https://clan.example.org/';
        $this->assertSame('https://clan.example.org/admin/', pc_member_login_url());

        $settings['url'] = '';
        $_SERVER['HTTP_HOST'] = 'localhost:8762';
        $_SERVER['SCRIPT_NAME'] = '/admin/addmember.php';
        unset($_SERVER['HTTPS']);
        $this->assertSame('http://localhost:8762/admin/', pc_member_login_url());

        $_SERVER['HTTP_HOST'] = 'evil.example"><script>';
        $this->assertSame('admin/', pc_member_login_url(), 'Ungültiger Host wird nicht übernommen');
        unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);
    }

    // =========================================================================
    // Profil (H7, N1, N2, N4, M3, M6, M7, show_email)
    // =========================================================================

    #[Test]
    public function profileFormShowsDiscordAndShowEmailButNoIcq(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'profile.php', $this->adminId);

        $this->assertStringContainsString('Profil bearbeiten', $html);
        $this->assertStringContainsString('id="discord"', $html);
        $this->assertStringContainsString('id="show_email"', $html);
        $this->assertStringContainsString('E-Mail-Adresse öffentlich im Profil zeigen', $html);
        $this->assertStringContainsString('id="current_password"', $html);
        $this->assertStringContainsString('id="pcProfileSubmit"', $html);
        $this->assertStringNotContainsString('ICQ', $html);
        $this->assertStringNotContainsString('name="icq"', $html);
        $this->assertStringContainsString('maxlength="200"', $html, 'E-Mail-Feld passt zur Spalte varchar(200)');
        $this->assertStringNotContainsString('maxlength="400"', $html);
    }

    #[Test]
    public function profileWithEmptyNumberFieldsSaves(): void
    {
        $html = $this->postProfile(['age' => '', 'discord' => '']);

        $this->assertStringContainsString('Dein Profil wurde gespeichert.', $html);
        $member = $this->getMember($this->adminId);
        $this->assertSame(0, (int) $member['age']);
        $this->assertSame('', $member['discord']);
    }

    #[Test]
    public function profileSavesDiscordShowEmailAndLocalPicture(): void
    {
        $html = $this->postProfile([
            'nick' => 'Sturmmöwe',
            'discord' => 'sturmmoewe',
            'show_email' => 'YES',
            'age' => '27',
            'realname' => 'Mia Möller',
            'pic' => 'images/members/sturmmoewe.jpg',
            'homepage' => 'https://moewe.example.org',
        ]);

        $this->assertStringContainsString('alert-success', $html);
        $member = $this->getMember($this->adminId);
        $this->assertSame('Sturmmöwe', $member['nick']);
        $this->assertSame('sturmmoewe', $member['discord']);
        $this->assertSame('YES', $member['show_email']);
        $this->assertSame(27, (int) $member['age']);
        $this->assertSame('images/members/sturmmoewe.jpg', $member['pic']);

        // Checkbox ohne Haken = nicht öffentlich
        $this->postProfile(['nick' => 'Sturmmöwe']);
        $this->assertSame('NO', $this->getMember($this->adminId)['show_email']);
    }

    #[Test]
    public function profileRejectsInvalidValuesWithoutSaving(): void
    {
        $html = $this->postProfile([
            'age' => '150',
            'homepage' => 'javascript:alert(document.domain)',
            'pic' => 'http://example.org/bild.jpg',
            'nick' => str_repeat('N', 101),
        ]);

        $this->assertStringContainsString('alert-danger', $html);
        $this->assertStringContainsString('zwischen 0 und 99', $html);
        $this->assertStringContainsString('http:// oder https://', $html);
        $this->assertStringContainsString('Das Bild muss eine https://-Adresse', $html);
        $this->assertStringContainsString('höchstens 100 Zeichen', $html);
        $this->assertStringContainsString('is-invalid', $html);
        $this->assertStringNotContainsString('Dein Profil wurde gespeichert.', $html);

        $member = $this->getMember($this->adminId);
        $this->assertSame('Chef', $member['nick']);
        $this->assertSame('', $member['homepage']);
        $this->assertSame(25, (int) $member['age']);
    }

    #[Test]
    public function profileKeepsEnteredValuesAfterError(): void
    {
        $html = $this->postProfile(['age' => 'abc', 'realname' => 'Mia Möller', 'discord' => 'sturmmoewe']);

        $this->assertStringContainsString('value="Mia Möller"', $html);
        $this->assertStringContainsString('value="sturmmoewe"', $html);
    }

    #[Test]
    public function profilePasswordChangeNeedsCurrentPassword(): void
    {
        $before = $this->getMember($this->adminId)['password'];

        $html = $this->postProfile(['password1' => 'NeuesPasswort1', 'password2' => 'NeuesPasswort1']);
        $this->assertStringContainsString('aktuelles Passwort', $html);
        $this->assertSame($before, $this->getMember($this->adminId)['password']);

        $html = $this->postProfile([
            'password1' => 'NeuesPasswort1',
            'password2' => 'NeuesPasswort1',
            'current_password' => 'falsch123',
        ]);
        $this->assertStringContainsString('Das aktuelle Passwort stimmt nicht.', $html);
        $this->assertSame($before, $this->getMember($this->adminId)['password']);
    }

    #[Test]
    public function profileEmailChangeNeedsCurrentPassword(): void
    {
        $html = $this->postProfile(['email' => 'neu@example.org']);

        $this->assertStringContainsString('aktuelles Passwort', $html);
        $this->assertSame('chef@example.org', $this->getMember($this->adminId)['email']);

        $html = $this->postProfile(['email' => 'neu@example.org', 'current_password' => 'Deichsturm26']);
        $this->assertStringContainsString('Dein Profil wurde gespeichert.', $html);
        $this->assertSame('neu@example.org', $this->getMember($this->adminId)['email']);
    }

    #[Test]
    public function profilePasswordChangeKeepsSessionAndLogsOutOthers(): void
    {
        $start = time();
        $html = $this->postProfile([
            'password1' => ' Neu Passwort9',
            'password2' => ' Neu Passwort9',
            'current_password' => 'Deichsturm26',
        ]);
        // Leerzeichen am Rand wird abgelehnt, nicht stillschweigend gekürzt (M6)
        $this->assertStringContainsString('Leerzeichen', $html);

        $html = $this->postProfile([
            'password1' => 'Neu Passwort9',
            'password2' => 'Neu Passwort9',
            'current_password' => 'Deichsturm26',
        ]);

        $this->assertStringContainsString('Dein Passwort wurde geändert. Andere angemeldete Geräte wurden abgemeldet.', $html);
        $member = $this->getMember($this->adminId);
        $this->assertTrue(password_verify('Neu Passwort9', $member['password']), 'Passwort wird ungekürzt gespeichert');
        $this->assertGreaterThanOrEqual($start, (int) $member['pw_changed']);
        $this->assertGreaterThanOrEqual((int) $member['pw_changed'], (int) $_SESSION['logged_in_at'], 'Eigene Sitzung bleibt gültig');
        $this->assertSame($this->adminId, (int) $_SESSION['member_id']);
    }

    // =========================================================================
    // Mitglied hinzufügen (H5, H8, M19, N12)
    // =========================================================================

    #[Test]
    public function addmemberFormHasWorkWithDefault(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $this->adminId);

        $this->assertStringContainsString('Mitglied hinzufügen', $html);
        $this->assertStringContainsString('id="work"', $html);
        $this->assertStringContainsString('value="Mitglied"', $html);
        $this->assertStringContainsString('id="pcMemberSubmit"', $html);
        $this->assertStringContainsString('maxlength="200"', $html);
    }

    #[Test]
    public function addmemberStoresWorkAndShowsPasswordWhenMailFails(): void
    {
        $html = $this->postAddMember(['nickname' => 'Sturmmöwe', 'email' => 'moewe@example.org', 'work' => 'Taktiker']);

        $this->assertStringContainsString('Das Mitglied <strong>Sturmmöwe</strong> wurde angelegt.', $html);
        $member = $this->findMemberByNick('Sturmmöwe');
        $this->assertNotNull($member);
        $this->assertSame('Taktiker', $member['work']);
        $this->assertSame('NO', $member['show_email']);

        // Im Test scheitert der Versand: Das Passwort steht einmalig in der Meldung (M19).
        if (str_contains($html, 'pcMemberMailFailed')) {
            $this->assertMatchesRegularExpression('~<code id="pcMemberPassword"[^>]*>([0-9a-f]{16})</code>~', $html);
            preg_match('~<code id="pcMemberPassword"[^>]*>([0-9a-f]{16})</code>~', $html, $m);
            $this->assertTrue(password_verify($m[1], $member['password']));
            $this->assertStringContainsString('nur dieses eine Mal', $html);
        } else {
            $this->assertStringNotContainsString('pcMemberPassword', $html);
        }
    }

    #[Test]
    public function addmemberUsesMemberAsDefaultWork(): void
    {
        $this->postAddMember(['nickname' => 'Ohneaufgabe', 'email' => 'ohne@example.org', 'work' => '']);

        $this->assertSame('Mitglied', $this->findMemberByNick('Ohneaufgabe')['work']);
    }

    #[Test]
    public function addmemberRejectsDuplicatesAndInvalidInput(): void
    {
        $this->createMember(['nick' => 'Vorhanden', 'email' => 'vorhanden@example.org']);

        $html = $this->postAddMember(['nickname' => 'Vorhanden', 'email' => 'vorhanden@example.org']);
        $this->assertStringContainsString('Es gibt schon ein Mitglied mit dieser E-Mail-Adresse.', $html);
        $this->assertStringContainsString('Es gibt schon ein Mitglied mit diesem Nickname.', $html);

        $html = $this->postAddMember(['nickname' => 'Neu', 'email' => 'kein-at']);
        $this->assertStringContainsString('Die E-Mail-Adresse ist ungültig.', $html);
        $this->assertStringContainsString('value="Neu"', $html, 'Eingaben bleiben stehen');

        $html = $this->postAddMember(['nickname' => 'Neu', 'email' => str_repeat('a', 195) . '@example.org']);
        $this->assertStringContainsString('höchstens 200 Zeichen', $html);
        $this->assertNull($this->findMemberByNick('Neu'));
    }

    // =========================================================================
    // Mitglied bearbeiten (M6, M16, N1, N9)
    // =========================================================================

    #[Test]
    public function editmemberSavesWithEmptyAgeAndNamesNewNick(): void
    {
        $memberId = $this->createMember(['nick' => 'AltNick', 'email' => 'alt@example.org', 'age' => 30]);

        $html = $this->postEditMember($memberId, [
            'nick' => 'NeuNick',
            'email' => 'alt@example.org',
            'age' => '',
            'discord' => 'neunick',
            'show_email' => 'YES',
        ]);

        $this->assertStringContainsString('Das Mitglied <strong>NeuNick</strong> wurde gespeichert.', $html);
        $member = $this->getMember($memberId);
        $this->assertSame('NeuNick', $member['nick']);
        $this->assertSame(0, (int) $member['age']);
        $this->assertSame('neunick', $member['discord']);
        $this->assertSame('YES', $member['show_email']);
    }

    #[Test]
    public function editmemberFormShowsDiscordNotIcq(): void
    {
        $memberId = $this->createMember(['nick' => 'Formular', 'email' => 'formular@example.org', 'icq' => 123456]);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $this->adminId, ['memberid' => (string) $memberId]);

        $this->assertStringContainsString('Mitglied bearbeiten', $html);
        $this->assertStringContainsString('id="discord"', $html);
        $this->assertStringContainsString('id="show_email"', $html);
        $this->assertStringContainsString('id="work"', $html);
        $this->assertStringContainsString('id="pcMemberSubmit"', $html);
        $this->assertStringNotContainsString('ICQ', $html);
        $this->assertStringNotContainsString('123456', $html);
    }

    #[Test]
    public function editmemberPasswordFollowsRulesAndIsNotTrimmed(): void
    {
        $memberId = $this->createMember(['nick' => 'PwZiel', 'email' => 'pw@example.org']);
        $before = $this->getMember($memberId)['password'];

        $html = $this->postEditMember($memberId, ['nick' => 'PwZiel', 'email' => 'pw@example.org', 'password1' => 'a', 'password2' => 'a']);
        $this->assertStringContainsString('mindestens 8 Zeichen', $html);
        $this->assertSame($before, $this->getMember($memberId)['password']);

        $start = time();
        $html = $this->postEditMember($memberId, [
            'nick' => 'PwZiel',
            'email' => 'neu.pw@example.org',
            'password1' => 'Neu 12345',
            'password2' => 'Neu 12345',
        ]);
        $member = $this->getMember($memberId);
        $this->assertTrue(password_verify('Neu 12345', $member['password']));
        $this->assertGreaterThanOrEqual($start, (int) $member['pw_changed'], 'Mitglied wird auf anderen Geräten abgemeldet');

        // Die Passwortmail geht an die NEUE Adresse (M16).
        if (str_contains($html, 'pcMemberMailFailed')) {
            $this->assertStringContainsString('Die Mail an neu.pw@example.org konnte nicht verschickt werden.', $html);
            $this->assertStringContainsString('<code id="pcMemberPassword" class="user-select-all">Neu 12345</code>', $html);
        } else {
            $this->assertStringContainsString('<strong>neu.pw@example.org</strong>', $html);
        }
    }

    // =========================================================================
    // Mitglied löschen (M13)
    // =========================================================================

    #[Test]
    public function delmemberWarnsAboutRemainingNews(): void
    {
        $memberId = $this->createMember(['nick' => 'Wegwerf', 'email' => 'weg@example.org']);
        $this->createNews(['userid' => $memberId, 'nick' => 'Wegwerf']);
        $this->createNews(['userid' => $memberId, 'nick' => 'Wegwerf']);

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $this->adminId, ['memberid' => (string) $memberId]);

        $this->assertStringContainsString('Mitglied löschen?', $html);
        $this->assertStringContainsString('2 News bleiben unter seinem Namen stehen.', $html);
        $this->assertStringContainsString('id="pcMemberDeleteConfirm"', $html);

        $token = $this->setupCsrfToken();
        $html = $this->renderAdminPage(
            $this->adminPath . 'delmember.php',
            $this->adminId,
            [],
            ['memberid' => (string) $memberId, 'delmember' => 'YES', 'csrf_token' => $token]
        );
        $this->assertStringContainsString('Das Mitglied <strong>Wegwerf</strong> wurde gelöscht.', $html);
        $this->assertNull($this->getMember($memberId));
    }

    #[Test]
    public function delmemberUsesSingularAndHidesHintWithoutNews(): void
    {
        $one = $this->createMember(['nick' => 'EineNews', 'email' => 'eine@example.org']);
        $this->createNews(['userid' => $one]);
        $none = $this->createMember(['nick' => 'KeineNews', 'email' => 'keine@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $this->adminId, ['memberid' => (string) $one]);
        $this->assertStringContainsString('1 News bleibt unter seinem Namen stehen.', $html);

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $this->adminId, ['memberid' => (string) $none]);
        $this->assertStringNotContainsString('pcMemberNewsNote', $html);
    }

    #[Test]
    public function delmemberProtectsSelfAndSuperadmins(): void
    {
        $otherAdmin = $this->createAdmin(['nick' => 'Vize', 'email' => 'vize@example.org']);
        $deleter = $this->createMember(['nick' => 'Löscher', 'email' => 'loescher@example.org', 'member_del' => 'YES']);
        $token = $this->setupCsrfToken();

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $deleter, [], ['memberid' => (string) $otherAdmin, 'delmember' => 'YES', 'csrf_token' => $token]);
        $this->assertStringContainsString('Einen Superadmin kann man nicht löschen.', $html);
        $this->assertNotNull($this->getMember($otherAdmin));

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $deleter, [], ['memberid' => (string) $deleter, 'delmember' => 'YES', 'csrf_token' => $token]);
        $this->assertStringContainsString('Du kannst Dich nicht selbst löschen.', $html);
        $this->assertNotNull($this->getMember($deleter));
    }

    // =========================================================================
    // Texte
    // =========================================================================

    #[Test]
    public function memberPagesUseGermanTermsWithoutPseudoUmlauts(): void
    {
        $memberId = $this->createMember(['nick' => 'Textprobe', 'email' => 'text@example.org']);
        $pages = [
            $this->renderAdminPage($this->adminPath . 'addmember.php', $this->adminId),
            $this->renderAdminPage($this->adminPath . 'editmember.php', $this->adminId, ['memberid' => (string) $memberId]),
            $this->renderAdminPage($this->adminPath . 'delmember.php', $this->adminId, ['memberid' => (string) $memberId]),
            $this->renderAdminPage($this->adminPath . 'choosemember.php', $this->adminId),
            $this->renderAdminPage($this->adminPath . 'profile.php', $this->adminId),
        ];

        foreach ($pages as $html) {
            $main = $this->mainPart($html);
            $this->assertDoesNotMatchRegularExpression('/\bMember\b|editieren|Realname|Fighter|ICQ/u', $main);
            $this->assertNoPseudoUmlauts(strip_tags($main));
        }
    }

    // =========================================================================
    // Hilfen
    // =========================================================================

    /**
     * Schickt das Profilformular mit Vorgaben ab (aktuelle Daten des Admins).
     *
     * @param array<string, string> $overrides
     */
    private function postProfile(array $overrides): string
    {
        $token = $this->setupCsrfToken();
        $post = array_merge([
            'csrf_token' => $token,
            'nick' => 'Chef',
            'email' => 'chef@example.org',
            'password1' => '',
            'password2' => '',
            'current_password' => '',
            'discord' => '',
            'homepage' => '',
            'realname' => '',
            'age' => '25',
            'hardware' => '',
            'info' => '',
            'pic' => '',
        ], $overrides);

        return $this->renderAdminPage($this->adminPath . 'profile.php', $this->adminId, ['editprofile' => 'YES'], $post);
    }

    /**
     * @param array<string, string> $post
     */
    private function postAddMember(array $post): string
    {
        $post['csrf_token'] = $this->setupCsrfToken();

        return $this->renderAdminPage($this->adminPath . 'addmember.php', $this->adminId, ['addmember' => 'YES'], $post);
    }

    /**
     * @param array<string, string> $post
     */
    private function postEditMember(int $memberId, array $post): string
    {
        $post['csrf_token'] = $this->setupCsrfToken();
        $post += ['password1' => '', 'password2' => '', 'work' => 'Mitglied'];

        return $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->adminId,
            ['memberid' => (string) $memberId, 'editmember' => 'YES'],
            $post
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findMemberByNick(string $nick): ?array
    {
        global $conn;
        $stmt = $conn->prepare('SELECT * FROM pc_members WHERE nick = ?');
        $stmt->bind_param('s', $nick);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return is_array($row) ? $row : null;
    }

    /** Inhalt der Seite ohne Admin-Rahmen (Menü gehört nicht zu diesen Seiten). */
    private function mainPart(string $html): string
    {
        $start = strpos($html, '<!--MAINPAGE-->');
        $end = strpos($html, '<!--FOOTER FILE-->');
        if ($start === false || $end === false) {
            return $html;
        }

        return substr($html, $start, $end - $start);
    }

    private function assertNoPseudoUmlauts(string $text): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/\b(fuer|ueber|aendern|geaendert|koennen|muessen|loeschen|geloescht|hinzufuegen|waehle|persoenlich|naechste|zurueck|groesse|Passwoerter)\b/iu',
            $text
        );
    }
}
