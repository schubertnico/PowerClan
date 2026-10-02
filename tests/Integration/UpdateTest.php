<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PowerClan\Tests\Fixtures\TestDatabase;

/**
 * update.php: Aktualisierung einer Datenbank mit dem Schema von 2.3 (bzw. 2.0)
 * auf 2.4 – ergänzend, nicht zerstörend, wiederholbar.
 */
class UpdateTest extends IntegrationTestCase
{
    private const string ADMIN_EMAIL = 'admin@example.com';
    private const string ADMIN_PASSWORD = 'admin123';

    private static string $lockFile;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!defined('PC_UPDATE_LOCK_FILE')) {
            define('PC_UPDATE_LOCK_FILE', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pc-update-test-' . getmypid() . '.lock');
        }
        self::$lockFile = (string) constant('PC_UPDATE_LOCK_FILE');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_file(self::$lockFile)) {
            unlink(self::$lockFile);
        }
        // Für die folgenden Testklassen wieder das 2.4-Schema
        TestDatabase::initialize();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadSchema23();
        if (is_file(self::$lockFile)) {
            unlink(self::$lockFile);
        }
        $_SESSION = [];
        $_SERVER['HTTP_HOST'] = 'clan.example';
        $_SERVER['SCRIPT_NAME'] = '/update.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        $_POST = [];
        $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);
    }

    /**
     * Tabellen wie bei einer Installation von PowerClan 2.3, mit Beispieldaten.
     */
    private function loadSchema23(): void
    {
        $conn = TestDatabase::getConnection();
        $conn->query('DROP TABLE IF EXISTS pc_login_attempts');
        $conn->multi_query((string) file_get_contents(__DIR__ . '/../Fixtures/schema-2.3.sql'));
        while ($conn->next_result()) {
            // Ergebnisse verwerfen
        }
        $conn->query("INSERT INTO pc_members (nick, email, password, work, realname, icq, homepage, age, hardware, info, pic)
            VALUES ('Funker', 'funker@example.org', '" . password_hash('funkgeraet1', PASSWORD_DEFAULT) . "', 'Mitglied', '', 123456789, '', 0, '', '', '')");
        $conn->query("INSERT INTO pc_news (time, userid, nick, email, title, text) VALUES (1700000000, 1, 'Admin', 'admin@example.com', 'Alte News', 'Text')");
        foreach ([['Friendly', '16:10'], ['ESPL', '13:11'], ['Friendly', ''], ['Training', '']] as $i => [$league, $res]) {
            $conn->query("INSERT INTO pc_wars (enemy, enemy_tag, homepage, league, map1, map2, map3, time, report, res1, res2, res3, screen1, screen2, screen3)
                VALUES ('Gegner{$i}', 'G{$i}', '', '{$league}', 'de_dust2', '', '', " . (1700000000 + $i) . ", '', '{$res}', '', '', '', '', '')");
        }
    }

    /**
     * Ruft update.php auf wie der Browser.
     *
     * @param array<string, string> $post
     */
    private function runUpdate(array $post = []): string
    {
        $_POST = $post;
        $_SERVER['REQUEST_METHOD'] = $post === [] ? 'GET' : 'POST';
        ob_start();
        try {
            include __DIR__ . '/../../update.php';
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /** @param array<string, string> $extra */
    private function start(string $email = self::ADMIN_EMAIL, string $password = self::ADMIN_PASSWORD, array $extra = []): string
    {
        $this->runUpdate();

        return $this->runUpdate(array_merge([
            'csrf_token' => (string) $_SESSION['update_csrf'],
            'action' => 'start',
            'email' => $email,
            'password' => $password,
        ], $extra));
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        $result = TestDatabase::getConnection()->query('SHOW COLUMNS FROM ' . $table);

        return array_map(static fn (array $row): string => (string) $row['Field'], $result->fetch_all(MYSQLI_ASSOC));
    }

    private function tableExists(string $table): bool
    {
        return TestDatabase::getConnection()->query("SHOW TABLES LIKE '" . $table . "'")->num_rows === 1;
    }

    /**
     * Alle Daten der vier Alt-Tabellen, um Veränderungen zu erkennen.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        $data = [];
        foreach (['pc_config', 'pc_members', 'pc_news', 'pc_wars'] as $table) {
            $data[$table] = TestDatabase::getConnection()->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetch_all(MYSQLI_ASSOC);
        }

        return $data;
    }

    #[Test]
    public function analysisListsPendingChangesWithoutChangingAnything(): void
    {
        $html = $this->runUpdate();

        $this->assertStringContainsString('PowerClan auf Version 2.4 aktualisieren', $html);
        $this->assertStringContainsString('id="pcUpdatePlan"', $html);
        $this->assertStringContainsString('id="pcUpdateStart"', $html);
        foreach ([
            'Tabelle pc_login_attempts anlegen',
            'Spalte pc_config.leagues ergänzen',
            'Spalte pc_config.mail_from ergänzen',
            'Spalte pc_members.discord ergänzen',
            'Spalte pc_members.show_email ergänzen',
            'Spalte pc_members.pw_changed ergänzen',
            'Spalte pc_news.time auf bigint erweitern (Datum nach dem 19.01.2038)',
            'Spalte pc_wars.time auf bigint erweitern (Termine nach dem 19.01.2038)',
            'Ligen in die Konfiguration übernehmen: Freundschaftsspiel, Training, Liga, Turnier, Friendly, ESPL',
            'Adresse der Clanseite von der alten Vorgabe https://www.powerscripts.org/ auf http://clan.example/ umstellen',
            'Datei install.lock anlegen',
        ] as $task) {
            $this->assertStringContainsString($task, $html);
        }
        $this->assertNotContains('leagues', $this->columns('pc_config'));
        $this->assertFalse($this->tableExists('pc_login_attempts'));
        $this->assertFileDoesNotExist(self::$lockFile);
    }

    #[Test]
    public function updateNeedsSuperadminCredentials(): void
    {
        $before = $this->snapshot();

        $html = $this->start(self::ADMIN_EMAIL, 'falsch');
        $this->assertStringContainsString('Anmeldung fehlgeschlagen', $html);

        $html = $this->start('funker@example.org', 'funkgeraet1');
        $this->assertStringContainsString('Anmeldung fehlgeschlagen', $html);

        $this->assertSame($before, $this->snapshot());
        $this->assertNotContains('discord', $this->columns('pc_members'));
        $this->assertFileDoesNotExist(self::$lockFile);
    }

    #[Test]
    public function invalidCsrfTokenIsRejected(): void
    {
        $this->runUpdate();
        $html = $this->runUpdate(['csrf_token' => 'falsch', 'action' => 'start', 'email' => self::ADMIN_EMAIL, 'password' => self::ADMIN_PASSWORD]);

        $this->assertStringContainsString('Das Formular ist abgelaufen oder ungültig.', $html);
        $this->assertNotContains('discord', $this->columns('pc_members'));
    }

    #[Test]
    public function updateBringsSchema23To24AndKeepsData(): void
    {
        $before = $this->snapshot();

        $html = $this->start();

        $this->assertStringContainsString('Aktualisierung abgeschlossen', $html);
        $this->assertStringContainsString('Die Datenbank ist jetzt auf dem Stand 2.4.', $html);
        $this->assertStringContainsString('id="pcUpdateLog"', $html);
        $this->assertStringContainsString('id="pcUpdateDelete"', $html);
        $this->assertStringContainsString('update.php jetzt löschen', $html);

        $this->assertTrue($this->tableExists('pc_login_attempts'));
        foreach (['leagues', 'mail_from'] as $column) {
            $this->assertContains($column, $this->columns('pc_config'));
        }
        foreach (['discord', 'show_email', 'pw_changed', 'icq'] as $column) {
            $this->assertContains($column, $this->columns('pc_members'));
        }

        $after = $this->snapshot();
        $config = $after['pc_config'][0];
        $this->assertSame("Freundschaftsspiel\nTraining\nLiga\nTurnier\nFriendly\nESPL", $config['leagues']);
        $this->assertSame('http://clan.example/', $config['url']);
        $this->assertSame('', $config['mail_from']);
        // Alle übrigen Daten bleiben, wie sie waren (die ICQ-Nummer inklusive)
        unset($config['leagues'], $config['url'], $config['mail_from']);
        $oldConfig = $before['pc_config'][0];
        unset($oldConfig['url']);
        $this->assertSame($oldConfig, $config);
        $this->assertSame($before['pc_news'], $after['pc_news']);
        $this->assertSame($before['pc_wars'], $after['pc_wars']);
        $this->assertCount(count($before['pc_members']), $after['pc_members']);
        $this->assertSame(123456789, (int) $after['pc_members'][1]['icq']);
        $this->assertSame('NO', $after['pc_members'][1]['show_email']);
        $this->assertSame('', $after['pc_members'][1]['discord']);
        $this->assertFileExists(self::$lockFile);

        // Zeitstempel als bigint: Termine nach dem 19.01.2038 passen hinein
        foreach (['pc_wars', 'pc_news'] as $table) {
            $type = TestDatabase::getConnection()->query('SHOW COLUMNS FROM ' . $table . " LIKE 'time'")->fetch_assoc()['Type'] ?? '';
            $this->assertSame('bigint', strtolower((string) $type), $table);
        }
        TestDatabase::getConnection()->query('UPDATE pc_wars SET time = 2208988800 WHERE id = 1');
        $this->assertSame(2208988800, (int) TestDatabase::getConnection()->query('SELECT time FROM pc_wars WHERE id = 1')->fetch_row()[0]);

        // Nicht mehr gepflegte Spalten haben jetzt einen Vorgabewert: Anlegen ohne sie klappt
        TestDatabase::getConnection()->query("INSERT INTO pc_config (clanname, clantag, url, header, footer, newslimit, warlimit) VALUES ('X', 'X', '', 'header.pc', 'footer.pc', 1, 1)");
        TestDatabase::getConnection()->query('DELETE FROM pc_config WHERE id > 1');
    }

    #[Test]
    public function secondRunChangesNothing(): void
    {
        $this->start();
        $afterFirst = $this->snapshot();

        $html = $this->runUpdate();
        $this->assertStringContainsString('Die Datenbank ist bereits auf dem Stand 2.4.', $html);
        $this->assertStringNotContainsString('id="pcUpdateStart"', $html);
        $this->assertStringContainsString('id="pcUpdateDelete"', $html);

        // Auch ein erneutes Absenden ändert nichts
        $html = $this->runUpdate(['csrf_token' => (string) $_SESSION['update_csrf'], 'action' => 'start']);
        $this->assertStringContainsString('Die Datenbank ist bereits auf dem Stand 2.4.', $html);
        $this->assertSame($afterFirst, $this->snapshot());
    }

    #[Test]
    public function customisedLeaguesSurviveAnotherRun(): void
    {
        $this->start();
        TestDatabase::getConnection()->query("UPDATE pc_config SET leagues = 'Nordliga', url = 'https://mein-clan.example/' WHERE id = 1");

        $this->runUpdate();
        $this->runUpdate(['csrf_token' => (string) $_SESSION['update_csrf'], 'action' => 'start']);

        $config = $this->snapshot()['pc_config'][0];
        $this->assertSame('Nordliga', $config['leagues']);
        $this->assertSame('https://mein-clan.example/', $config['url']);
    }

    #[Test]
    public function powerclan20PasswordsWork(): void
    {
        $conn = TestDatabase::getConnection();
        // PowerClan 2.0: Passwort Base64-kodiert in varchar(25)
        $conn->query("UPDATE pc_members SET password = '" . base64_encode('Altpasswort') . "' WHERE id = 1");
        $conn->query("UPDATE pc_members SET password = '" . base64_encode('funkgeraet1') . "' WHERE id > 1");
        $conn->query('ALTER TABLE pc_members MODIFY password varchar(25) NOT NULL');

        $this->assertStringContainsString('auf 255 Zeichen erweitern', $this->runUpdate());
        $html = $this->start(self::ADMIN_EMAIL, 'Altpasswort');

        $this->assertStringContainsString('Die Datenbank ist jetzt auf dem Stand 2.4.', $html);
        $type = $conn->query("SHOW COLUMNS FROM pc_members LIKE 'password'")->fetch_assoc()['Type'] ?? '';
        $this->assertSame('varchar(255)', strtolower((string) $type));
        $this->assertSame(base64_encode('Altpasswort'), $conn->query('SELECT password FROM pc_members WHERE id = 1')->fetch_row()[0]);
    }

    #[Test]
    public function currentDatabaseIsReportedAsUpToDate(): void
    {
        TestDatabase::initialize();
        touch(self::$lockFile);

        $html = $this->runUpdate();

        $this->assertStringContainsString('Die Datenbank ist bereits auf dem Stand 2.4.', $html);
        $this->assertStringContainsString('id="pcUpdateCurrent"', $html);
        $this->assertStringNotContainsString('id="pcUpdatePlan"', $html);
    }

    #[Test]
    public function deletingNeedsCompletedUpdate(): void
    {
        $this->runUpdate();
        $html = $this->runUpdate(['csrf_token' => (string) $_SESSION['update_csrf'], 'action' => 'delete']);

        $this->assertStringContainsString('Bitte führe zuerst die Aktualisierung durch.', $html);
        $this->assertFileExists(__DIR__ . '/../../update.php');
    }

    #[Test]
    public function databaseWithoutPowerClanTablesPointsToInstaller(): void
    {
        $conn = TestDatabase::getConnection();
        foreach (['pc_config', 'pc_members', 'pc_news', 'pc_wars', 'pc_login_attempts'] as $table) {
            $conn->query('DROP TABLE IF EXISTS ' . $table);
        }

        $html = $this->runUpdate();

        $this->assertStringContainsString('keine PowerClan-Tabellen', $html);
        $this->assertStringContainsString('install.php', $html);
        $this->assertStringNotContainsString('id="pcUpdateStart"', $html);
    }
}
