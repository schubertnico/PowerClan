<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;

/**
 * Regressionstests für die Rechte-Eskalation im Adminbereich (Befunde H1/H2):
 * Nur Superadmins sehen und vergeben Rechte. Wer „Mitglieder hinzufügen“
 * darf, legt Mitglieder ohne Rechte an. Wer „Mitglieder bearbeiten“ darf,
 * ändert Profildaten anderer Nicht-Superadmins, aber keine Rechte, keine
 * Superadmins, keine mächtigeren Konten und nicht sich selbst.
 */
class MemberRightsTest extends PageTestCase
{
    private const ALL_RIGHTS = [
        'member_add', 'member_edit', 'member_del',
        'news_add', 'news_edit', 'news_del',
        'wars_add', 'wars_edit', 'wars_del',
    ];

    private string $adminPath;
    private int $superadminId;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../admin/member.inc.php';
        $this->adminPath = __DIR__ . '/../../admin/';
        $this->superadminId = $this->createAdmin([
            'nick' => 'Chef',
            'email' => 'chef@example.org',
            'password' => password_hash('Deichsturm26', PASSWORD_DEFAULT),
        ]);
    }

    // =========================================================================
    // H2: Mitglied hinzufügen
    // =========================================================================

    #[Test]
    public function memberAddOnlyCannotGrantRights(): void
    {
        $recruiter = $this->createMember(['nick' => 'NurMemberAdd', 'email' => 'add@example.org', 'member_add' => 'YES']);

        $post = ['nickname' => 'Zweitkonto', 'email' => 'zweit@example.org', 'work' => 'Mitglied'];
        foreach (self::ALL_RIGHTS as $right) {
            $post[$right] = 'YES';
        }
        $post['superadmin'] = 'YES';
        $post['csrf_token'] = $this->setupCsrfToken();

        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $recruiter, ['addmember' => 'YES'], $post);

        $this->assertStringContainsString('wurde angelegt', $html);
        $created = $this->findMemberByNick('Zweitkonto');
        $this->assertNotNull($created);
        foreach (self::ALL_RIGHTS as $right) {
            $this->assertSame('NO', $created[$right], "Recht {$right} darf nicht vergeben werden");
        }
        $this->assertSame('NO', $created['superadmin']);
    }

    #[Test]
    public function memberAddOnlyDoesNotSeeRightCheckboxes(): void
    {
        $recruiter = $this->createMember(['nick' => 'NurMemberAdd', 'email' => 'add@example.org', 'member_add' => 'YES']);

        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $recruiter);

        $this->assertStringNotContainsString('id="right_', $html);
        $this->assertStringContainsString('Das neue Mitglied erhält keine Adminrechte. Rechte vergibt nur ein Superadmin.', $html);
    }

    #[Test]
    public function superadminGrantsRightsWhenAdding(): void
    {
        $post = [
            'nickname' => 'Redakteur',
            'email' => 'redaktion@example.org',
            'work' => 'Redaktion',
            'news_add' => 'YES',
            'news_edit' => 'YES',
            'superadmin' => 'YES',
            'csrf_token' => $this->setupCsrfToken(),
        ];

        $this->renderAdminPage($this->adminPath . 'addmember.php', $this->superadminId, ['addmember' => 'YES'], $post);

        $created = $this->findMemberByNick('Redakteur');
        $this->assertNotNull($created);
        $this->assertSame('YES', $created['news_add']);
        $this->assertSame('YES', $created['news_edit']);
        $this->assertSame('NO', $created['news_del']);
        $this->assertSame('NO', $created['superadmin'], 'Superadmin wird man nicht über das Formular');
    }

    #[Test]
    public function rightsLayoutIsTheSameForAddAndEdit(): void
    {
        $memberId = $this->createMember(['nick' => 'Layout', 'email' => 'layout@example.org', 'wars_edit' => 'YES']);

        $add = $this->renderAdminPage($this->adminPath . 'addmember.php', $this->superadminId);
        $edit = $this->renderAdminPage($this->adminPath . 'editmember.php', $this->superadminId, ['memberid' => (string) $memberId]);

        foreach ([$add, $edit] as $html) {
            foreach (self::ALL_RIGHTS as $right) {
                $this->assertStringContainsString('id="right_' . $right . '"', $html);
            }
            $news = strpos($html, '>News</h2>');
            $wars = strpos($html, '>Clanwars</h2>');
            $members = strpos($html, '>Mitglieder</h2>');
            $this->assertNotFalse($news);
            $this->assertNotFalse($wars);
            $this->assertNotFalse($members);
            $this->assertTrue($news < $wars && $wars < $members, 'Reihenfolge News, Clanwars, Mitglieder');
        }
        $this->assertMatchesRegularExpression('/id="right_wars_edit" name="wars_edit" value="YES" checked/', $edit);
    }

    // =========================================================================
    // H1: Mitglied bearbeiten
    // =========================================================================

    #[Test]
    public function memberEditCannotTakeOverSuperadmin(): void
    {
        $editor = $this->createMember(['nick' => 'NurMemberEdit', 'email' => 'edit@example.org', 'member_edit' => 'YES']);
        $before = $this->getMember($this->superadminId);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $this->superadminId]);
        $this->assertStringContainsString('Einen Superadmin kann nur ein Superadmin bearbeiten.', $html);
        $this->assertStringNotContainsString('id="pcMemberSubmit"', $html);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $editor,
            ['memberid' => (string) $this->superadminId, 'editmember' => 'YES'],
            [
                'csrf_token' => $this->setupCsrfToken(),
                'nick' => 'Chef',
                'email' => 'uebernommen@example.org',
                'password1' => 'Gekapert1',
                'password2' => 'Gekapert1',
            ]
        );

        $this->assertStringContainsString('Einen Superadmin kann nur ein Superadmin bearbeiten.', $html);
        $after = $this->getMember($this->superadminId);
        $this->assertSame($before['email'], $after['email']);
        $this->assertSame($before['password'], $after['password']);
        $this->assertFalse(password_verify('Gekapert1', $after['password']));
    }

    #[Test]
    public function memberEditCannotGiveItselfRights(): void
    {
        $editor = $this->createMember(['nick' => 'NurMemberEdit', 'email' => 'edit@example.org', 'member_edit' => 'YES']);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $editor]);
        $this->assertStringContainsString('Deine eigenen Daten änderst Du im', $html);
        $this->assertStringContainsString('href="profile.php"', $html);

        $post = ['csrf_token' => $this->setupCsrfToken(), 'nick' => 'NurMemberEdit', 'email' => 'edit@example.org'];
        foreach (self::ALL_RIGHTS as $right) {
            $post[$right] = 'YES';
        }
        $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $editor, 'editmember' => 'YES'], $post);

        $after = $this->getMember($editor);
        foreach (self::ALL_RIGHTS as $right) {
            $this->assertSame($right === 'member_edit' ? 'YES' : 'NO', $after[$right], "Recht {$right} unverändert");
        }
    }

    #[Test]
    public function superadminAlsoEditsOwnDataOnlyInProfile(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $this->superadminId, ['memberid' => (string) $this->superadminId]);

        $this->assertStringContainsString('Deine eigenen Daten änderst Du im', $html);
        $this->assertStringNotContainsString('id="pcMemberSubmit"', $html);
    }

    #[Test]
    public function memberEditChangesProfileDataButNotRights(): void
    {
        $editor = $this->createMember(['nick' => 'NurMemberEdit', 'email' => 'edit@example.org', 'member_edit' => 'YES']);
        $target = $this->createMember(['nick' => 'Ziel', 'email' => 'ziel@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $target]);
        $this->assertStringContainsString('id="pcMemberSubmit"', $html);
        $this->assertStringNotContainsString('id="right_', $html, 'Rechte sieht nur ein Superadmin');
        $this->assertStringContainsString('Rechte vergibt nur ein Superadmin.', $html);

        $post = [
            'csrf_token' => $this->setupCsrfToken(),
            'nick' => 'Ziel',
            'email' => 'ziel@example.org',
            'work' => 'Sniper',
            'age' => '',
        ];
        foreach (self::ALL_RIGHTS as $right) {
            $post[$right] = 'YES';
        }
        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $target, 'editmember' => 'YES'], $post);

        $this->assertStringContainsString('wurde gespeichert', $html);
        $after = $this->getMember($target);
        $this->assertSame('Sniper', $after['work']);
        foreach (self::ALL_RIGHTS as $right) {
            $this->assertSame('NO', $after[$right], "Recht {$right} darf nicht vergeben werden");
        }
    }

    #[Test]
    public function memberEditKeepsExistingRightsOfTarget(): void
    {
        $editor = $this->createMember(['nick' => 'Editor', 'email' => 'editor@example.org', 'member_edit' => 'YES', 'news_add' => 'YES']);
        $target = $this->createMember(['nick' => 'Schreiber', 'email' => 'schreiber@example.org', 'news_add' => 'YES']);

        // Formular ohne Häkchen: die Rechte des Ziels bleiben trotzdem erhalten.
        $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $editor,
            ['memberid' => (string) $target, 'editmember' => 'YES'],
            ['csrf_token' => $this->setupCsrfToken(), 'nick' => 'Schreiber', 'email' => 'schreiber@example.org']
        );

        $this->assertSame('YES', $this->getMember($target)['news_add']);
    }

    #[Test]
    public function memberEditCannotTakeOverMorePowerfulMember(): void
    {
        $editor = $this->createMember(['nick' => 'NurMemberEdit', 'email' => 'edit@example.org', 'member_edit' => 'YES']);
        $target = $this->createMember(['nick' => 'Kriegsrat', 'email' => 'rat@example.org', 'wars_del' => 'YES']);
        $before = $this->getMember($target);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $editor, ['memberid' => (string) $target]);
        $this->assertStringContainsString('Rechte, die Du selbst nicht hast', $html);

        $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $editor,
            ['memberid' => (string) $target, 'editmember' => 'YES'],
            [
                'csrf_token' => $this->setupCsrfToken(),
                'nick' => 'Kriegsrat',
                'email' => 'meins@example.org',
                'password1' => 'Uebernahme1',
                'password2' => 'Uebernahme1',
            ]
        );

        $after = $this->getMember($target);
        $this->assertSame($before['email'], $after['email']);
        $this->assertSame($before['password'], $after['password']);
    }

    #[Test]
    public function superadminEditsRightsOfOthers(): void
    {
        $target = $this->createMember(['nick' => 'Befördert', 'email' => 'befoerdert@example.org', 'news_add' => 'YES']);

        $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->superadminId,
            ['memberid' => (string) $target, 'editmember' => 'YES'],
            [
                'csrf_token' => $this->setupCsrfToken(),
                'nick' => 'Befördert',
                'email' => 'befoerdert@example.org',
                'wars_add' => 'YES',
                'wars_edit' => 'YES',
                'superadmin' => 'YES',
            ]
        );

        $after = $this->getMember($target);
        $this->assertSame('NO', $after['news_add'], 'Häkchen entfernt = Recht entzogen');
        $this->assertSame('YES', $after['wars_add']);
        $this->assertSame('YES', $after['wars_edit']);
        $this->assertSame('NO', $after['superadmin']);
    }

    #[Test]
    public function superadminEditsOtherSuperadminWithoutRightCheckboxes(): void
    {
        $vize = $this->createAdmin(['nick' => 'Vize', 'email' => 'vize@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $this->superadminId, ['memberid' => (string) $vize]);

        $this->assertStringContainsString('id="pcMemberSubmit"', $html);
        $this->assertStringContainsString('Superadmins haben immer alle Rechte.', $html);
        $this->assertStringNotContainsString('id="right_', $html);

        // Rechte und Superadmin-Status bleiben beim Speichern unangetastet.
        $this->renderAdminPage(
            $this->adminPath . 'editmember.php',
            $this->superadminId,
            ['memberid' => (string) $vize, 'editmember' => 'YES'],
            ['csrf_token' => $this->setupCsrfToken(), 'nick' => 'Vize', 'email' => 'vize@example.org', 'work' => 'Vertretung']
        );
        $after = $this->getMember($vize);
        $this->assertSame('Vertretung', $after['work']);
        $this->assertSame('YES', $after['superadmin']);
        $this->assertSame('YES', $after['member_edit']);
    }

    #[Test]
    public function withoutMemberEditNoAccess(): void
    {
        $nobody = $this->createMember(['nick' => 'OhneRechte', 'email' => 'ohne@example.org']);
        $target = $this->createMember(['nick' => 'Ziel', 'email' => 'ziel@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'editmember.php', $nobody, ['memberid' => (string) $target]);
        $this->assertStringContainsString('Du hast keinen Zugang zu dieser Funktion!', $html);

        $html = $this->renderAdminPage($this->adminPath . 'addmember.php', $nobody);
        $this->assertStringContainsString('Du hast keinen Zugang zu dieser Funktion!', $html);

        $html = $this->renderAdminPage($this->adminPath . 'delmember.php', $nobody, ['memberid' => (string) $target]);
        $this->assertStringContainsString('Du hast keinen Zugang zu dieser Funktion!', $html);
    }

    // =========================================================================
    // Regeln als Funktion und Knöpfe in „Mitglieder verwalten“
    // =========================================================================

    #[Test]
    public function editRuleMatrix(): void
    {
        $super = ['id' => 1, 'superadmin' => 'YES'];
        $editor = ['id' => 2, 'member_edit' => 'YES', 'news_add' => 'YES'];
        $plain = ['id' => 3];
        $subset = ['id' => 4, 'news_add' => 'YES'];
        $stronger = ['id' => 5, 'news_del' => 'YES'];
        $otherSuper = ['id' => 6, 'superadmin' => 'YES'];

        $this->assertNull(pc_member_edit_denied($super, $plain));
        $this->assertNull(pc_member_edit_denied($super, $otherSuper));
        $this->assertNotNull(pc_member_edit_denied($super, $super));
        $this->assertNull(pc_member_edit_denied($editor, $plain));
        $this->assertNull(pc_member_edit_denied($editor, $subset));
        $this->assertNotNull(pc_member_edit_denied($editor, $stronger));
        $this->assertNotNull(pc_member_edit_denied($editor, $otherSuper));
        $this->assertNotNull(pc_member_edit_denied($editor, $editor));
        $this->assertNotNull(pc_member_edit_denied($plain, $subset));

        $allYes = array_fill_keys(self::ALL_RIGHTS, 'YES');
        $this->assertSame(array_fill_keys(pc_member_right_keys(), 'NO'), pc_member_rights_to_store($editor, $allYes, []));
        $this->assertSame('YES', pc_member_rights_to_store($editor, [], $subset)['news_add']);
        $this->assertSame('YES', pc_member_rights_to_store($super, $allYes, [])['member_edit']);
        $this->assertSame('YES', pc_member_rights_to_store($super, [], $otherSuper + ['wars_del' => 'YES'])['wars_del']);
    }

    #[Test]
    public function chooseMemberShowsOnlyAllowedButtons(): void
    {
        $editor = $this->createMember(['nick' => 'NurMemberEdit', 'email' => 'edit@example.org', 'member_edit' => 'YES']);
        $plain = $this->createMember(['nick' => 'Einfach', 'email' => 'einfach@example.org']);
        $stronger = $this->createMember(['nick' => 'Stark', 'email' => 'stark@example.org', 'news_del' => 'YES']);

        $html = $this->renderAdminPage($this->adminPath . 'choosemember.php', $editor);

        $this->assertStringContainsString('Mitglieder verwalten', $html);
        $this->assertStringContainsString('id="pcMemberEdit' . $plain . '"', $html);
        $this->assertStringNotContainsString('id="pcMemberEdit' . $this->superadminId . '"', $html);
        $this->assertStringNotContainsString('id="pcMemberEdit' . $stronger . '"', $html);
        $this->assertStringNotContainsString('id="pcMemberDelete', $html, 'Ohne Löschrecht kein Löschknopf');
        $this->assertMatchesRegularExpression('~id="pcMemberEdit' . $editor . '" href="profile.php"~', $html, 'Eigene Zeile führt ins Profil');
        $this->assertStringContainsString('Bearbeiten nur durch einen Superadmin', $html);
    }

    #[Test]
    public function chooseMemberForSuperadmin(): void
    {
        $plain = $this->createMember(['nick' => 'Einfach', 'email' => 'einfach@example.org']);
        $vize = $this->createAdmin(['nick' => 'Vize', 'email' => 'vize@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'choosemember.php', $this->superadminId);

        $this->assertStringContainsString('id="pcMemberEdit' . $plain . '" href="editmember.php?memberid=' . $plain . '"', $html);
        $this->assertStringContainsString('id="pcMemberDelete' . $plain . '"', $html);
        $this->assertStringContainsString('id="pcMemberEdit' . $vize . '"', $html);
        $this->assertStringNotContainsString('id="pcMemberDelete' . $vize . '"', $html, 'Superadmins lassen sich nicht löschen');
        $this->assertStringNotContainsString('id="pcMemberDelete' . $this->superadminId . '"', $html);
        $this->assertStringContainsString('id="pcMemberAdd"', $html);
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
}
