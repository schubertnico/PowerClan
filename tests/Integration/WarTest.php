<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for war management (admin pages and helpers)
 */
class WarTest extends PageTestCase
{
    private string $adminPath;
    private int $adminId;
    private string $screenDir;

    /** @var list<string> */
    private array $tempFiles = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Screenshots nie im echten images/wars/ anlegen oder löschen
        if (!defined('PC_WAR_SCREEN_DIR')) {
            define('PC_WAR_SCREEN_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pc_war_screens_' . getmypid());
        }
    }

    public static function tearDownAfterClass(): void
    {
        $dir = (string) constant('PC_WAR_SCREEN_DIR');
        if (is_dir($dir) && (glob($dir . '/*') ?: []) === []) {
            rmdir($dir);
        }
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../admin/bbcode.inc.php';
        require_once __DIR__ . '/../../admin/wars.inc.php';

        $this->adminPath = __DIR__ . '/../../admin/';
        $this->adminId = $this->createAdmin(['nick' => 'WarAdmin', 'email' => 'waradmin@test.com']);
        $this->screenDir = pc_war_screen_dir();
        if (!is_dir($this->screenDir)) {
            mkdir($this->screenDir, 0777, true);
        }
        foreach (glob($this->screenDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach (glob($this->screenDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        $_FILES = [];
        unset($_SERVER['CONTENT_LENGTH']);
        parent::tearDown();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function fetchWar(int $warId): array
    {
        global $conn;
        $stmt = $conn->prepare('SELECT * FROM pc_wars WHERE id = ?');
        $stmt->bind_param('i', $warId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $this->assertIsArray($row);

        return $row;
    }

    /**
     * POST-Daten, wie der Browser sie für einen gespeicherten Clanwar unverändert sendet.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function postFromRow(array $row, array $changes = []): array
    {
        return array_merge([
            'enemy' => $row['enemy'],
            'enemy_tag' => $row['enemy_tag'],
            'homepage' => $row['homepage'],
            'league' => $row['league'],
            'war_date' => date('Y-m-d', (int) $row['time']),
            'war_time' => date('H:i', (int) $row['time']),
            'map1' => $row['map1'],
            'map2' => $row['map2'],
            'map3' => $row['map3'],
            'res1' => $row['res1'],
            'res2' => $row['res2'],
            'res3' => $row['res3'],
            'report' => $row['report'],
            'csrf_token' => $this->setupCsrfToken(),
        ], $changes);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveWar(int $warId, array $post): string
    {
        return $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId,
            ['warid' => (string) $warId, 'editwar' => 'YES'],
            $post
        );
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function addWar(array $changes = []): string
    {
        return $this->renderAdminPage(
            $this->adminPath . 'addwar.php',
            $this->adminId,
            ['addwar' => 'YES'],
            array_merge([
                'enemy' => 'Kieler Kraken',
                'enemy_tag' => 'KK',
                'homepage' => 'https://kraken.example.org',
                'league' => 'Liga',
                'war_date' => '2026-10-03',
                'war_time' => '20:15',
                'map1' => 'de_mirage',
                'map2' => '',
                'map3' => '',
                'res1' => '',
                'res2' => '',
                'res3' => '',
                'report' => '',
                'csrf_token' => $this->setupCsrfToken(),
            ], $changes)
        );
    }

    private function makeImage(string $type, string $suffix = ''): string
    {
        $image = imagecreatetruecolor(8, 6);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 90, 160));
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pc_war_test_' . uniqid() . '.' . ($suffix !== '' ? $suffix : $type);
        match ($type) {
            'jpg' => imagejpeg($image, $path),
            'png' => imagepng($image, $path),
            'webp' => imagewebp($image, $path),
            'gif' => imagegif($image, $path),
        };
        $this->tempFiles[] = $path;

        return $path;
    }

    // =========================================================================
    // Database basics
    // =========================================================================

    #[Test]
    public function canCreateWar(): void
    {
        $warId = $this->createWar([
            'enemy' => 'Enemy Clan',
            'enemy_tag' => 'EC',
            'homepage' => 'https://enemy.com',
            'league' => 'Liga',
            'map1' => 'de_dust2',
            'map2' => 'de_inferno',
        ]);

        $war = $this->fetchWar($warId);
        $this->assertSame('Enemy Clan', $war['enemy']);
        $this->assertSame('EC', $war['enemy_tag']);
        $this->assertSame('Liga', $war['league']);
    }

    #[Test]
    public function warsCanBeOrderedByTime(): void
    {
        global $conn;

        $this->createWar(['enemy' => 'Past', 'time' => time() - 86400]);
        $this->createWar(['enemy' => 'Future', 'time' => time() + 86400]);

        $first = $conn->query('SELECT enemy FROM pc_wars ORDER BY time DESC')->fetch_assoc();
        $this->assertSame('Future', $first['enemy']);
    }

    // =========================================================================
    // Formular: Vorgaben und IDs
    // =========================================================================

    #[Test]
    public function addFormHasDefaultsAndStableIds(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addwar.php', $this->adminId);

        $this->assertStringContainsString('Clanwar hinzufügen', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertMatchesRegularExpression('/id="war_date"[^>]*type="date"[^>]*value="' . date('Y-m-d') . '"/', $html);
        $this->assertMatchesRegularExpression('/id="war_time"[^>]*type="time"[^>]*value="20:00"/', $html);
        foreach (['enemy', 'enemy_tag', 'homepage', 'league', 'map1', 'map2', 'map3', 'res1', 'res2', 'res3', 'screen1', 'screen2', 'screen3', 'report', 'pcWarSubmit', 'pcBbBold', 'pcBbLink'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html, "ID #{$id} fehlt");
        }
        foreach (['Freundschaftsspiel', 'Training', 'Liga', 'Turnier'] as $league) {
            $this->assertStringContainsString('<option value="' . $league . '"', $html);
        }
        $this->assertStringNotContainsString('ESPL', $html);
        // Homepage und Map 2 sind optional
        $this->assertDoesNotMatchRegularExpression('/id="homepage"[^>]*required/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="map2"[^>]*required/', $html);
    }

    #[Test]
    public function fileButtonsAreGermanLabelsPointingToHiddenInputs(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addwar.php', $this->adminId);

        for ($i = 1; $i <= 3; $i++) {
            $this->assertMatchesRegularExpression('/<input id="screen' . $i . '" name="screen' . $i . '" type="file" class="visually-hidden[^"]*"/', $html);
            $this->assertMatchesRegularExpression('/<label for="screen' . $i . '"[^>]*class="btn[^"]*"[^>]*>Datei auswählen<\/label>/', $html);
            // genau ein Label je Dateifeld, damit die Aufnahme auf den Knopf zeigt
            $this->assertSame(1, substr_count($html, 'for="screen' . $i . '"'));
            $this->assertStringContainsString('id="pcScreenName' . $i . '"', $html);
        }
        $this->assertStringContainsString('accept="image/jpeg,image/png,image/webp"', $html);
        $this->assertStringContainsString('JPG, PNG oder WebP', $html);
    }

    // =========================================================================
    // H6/M9: Datum und Uhrzeit
    // =========================================================================

    #[Test]
    public function editFormShowsStoredDateTimeAndLeague(): void
    {
        $time = mktime(19, 10, 37, 5, 1, 2019);
        $warId = $this->createWar(['time' => $time, 'league' => 'ESL Meisterschaft']);

        $html = $this->renderAdminPage($this->adminPath . 'editwar.php', $this->adminId, ['warid' => (string) $warId]);

        $this->assertStringContainsString('Clanwar bearbeiten', $html);
        $this->assertMatchesRegularExpression('/id="war_date"[^>]*value="2019-05-01"/', $html);
        $this->assertMatchesRegularExpression('/id="war_time"[^>]*value="19:10"/', $html);
        $this->assertStringContainsString('<option value="ESL Meisterschaft" selected>', $html);
        $this->assertStringContainsString('steht nicht mehr in der Ligenliste', $html);
    }

    #[Test]
    public function savingUnchangedKeepsDateTimeAndLeague(): void
    {
        $time = mktime(19, 10, 37, 5, 1, 2019);
        $warId = $this->createWar(['time' => $time, 'league' => 'ESL Meisterschaft', 'res1' => '16:3', 'res2' => '16:5']);

        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId)));

        $this->assertStringContainsString('Der Clanwar wurde gespeichert.', $html);
        $war = $this->fetchWar($warId);
        $this->assertSame($time, (int) $war['time'], 'Zeitpunkt muss auf die Sekunde erhalten bleiben');
        $this->assertSame('ESL Meisterschaft', $war['league']);
        $this->assertSame('16:3', $war['res1']);
    }

    #[Test]
    public function changedTimeIsSaved(): void
    {
        $warId = $this->createWar(['time' => mktime(19, 10, 37, 5, 1, 2019)]);

        $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['war_date' => '2018-12-24', 'war_time' => '21:47']));

        $this->assertSame(mktime(21, 47, 0, 12, 24, 2018), (int) $this->fetchWar($warId)['time']);
    }

    #[Test]
    public function pastWarWithoutHomepageAndMap2CanBeAdded(): void
    {
        global $conn;

        $html = $this->addWar(['war_date' => '2019-03-03', 'war_time' => '18:05', 'homepage' => '', 'map2' => '']);

        $this->assertStringContainsString('wurde angelegt', $html);
        $row = $conn->query("SELECT * FROM pc_wars WHERE enemy = 'Kieler Kraken'")->fetch_assoc();
        $this->assertIsArray($row);
        $this->assertSame(mktime(18, 5, 0, 3, 3, 2019), (int) $row['time']);
        $this->assertSame('', $row['homepage']);
        $this->assertSame('', $row['map2']);
    }

    #[Test]
    public function invalidDatesAreRejected(): void
    {
        global $conn;

        $this->assertStringContainsString('Bitte gib ein gültiges Datum an.', $this->addWar(['war_date' => '2026-02-31']));
        $this->assertStringContainsString('zwischen 1970 und 2099', $this->addWar(['war_date' => '2100-01-01']));
        $this->assertStringContainsString('gültige Uhrzeit', $this->addWar(['war_time' => '24:00']));
        $this->assertSame(0, (int) $conn->query('SELECT COUNT(*) AS n FROM pc_wars')->fetch_assoc()['n']);
    }

    #[Test]
    public function formKeepsInputAfterError(): void
    {
        $html = $this->addWar(['enemy' => '', 'map1' => 'de_nuke', 'report' => 'Bericht <b>bleibt</b>']);

        $this->assertStringContainsString('Bitte gib den Namen des Gegners ein.', $html);
        $this->assertStringContainsString('class="alert alert-danger"', $html);
        $this->assertStringContainsString('value="de_nuke"', $html);
        $this->assertStringContainsString('Bericht &lt;b&gt;bleibt&lt;/b&gt;', $html);
    }

    // =========================================================================
    // M10: Ligen
    // =========================================================================

    #[Test]
    public function leagueOptionsKeepStoredLeague(): void
    {
        $this->assertSame(['Freundschaftsspiel', 'Training', 'Liga', 'Turnier'], pc_war_league_options(''));
        $this->assertSame(['Freundschaftsspiel', 'Training', 'Liga', 'Turnier', 'Clanbase'], pc_war_league_options('Clanbase'));
        $this->assertSame(['Freundschaftsspiel', 'Training', 'Liga', 'Turnier'], pc_war_league_options('Liga'));
    }

    #[Test]
    public function leagueMustComeFromListOrStoredValue(): void
    {
        global $conn;

        $this->assertStringContainsString('Bitte wähle eine Liga aus der Liste.', $this->addWar(['league' => 'ESPL']));
        $this->assertSame(0, (int) $conn->query('SELECT COUNT(*) AS n FROM pc_wars')->fetch_assoc()['n']);

        $warId = $this->createWar(['league' => 'Liga']);
        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['league' => 'Clanbase']));
        $this->assertStringContainsString('Bitte wähle eine Liga aus der Liste.', $html);
        $this->assertSame('Liga', $this->fetchWar($warId)['league']);
    }

    #[Test]
    public function leaguesFromConfigurationAreOffered(): void
    {
        global $conn;
        $conn->query("UPDATE pc_config SET leagues = 'Nordliga\nPokal' WHERE id = 1");

        $html = $this->renderAdminPage($this->adminPath . 'addwar.php', $this->adminId);
        $conn->query("UPDATE pc_config SET leagues = 'Freundschaftsspiel\nTraining\nLiga\nTurnier' WHERE id = 1");

        $this->assertStringContainsString('<option value="Nordliga"', $html);
        $this->assertStringContainsString('<option value="Pokal"', $html);
        $this->assertStringNotContainsString('<option value="Training"', $html);
    }

    // =========================================================================
    // M5: Ergebnisse
    // =========================================================================

    #[Test]
    public function resultFormatIsValidated(): void
    {
        $warId = $this->createWar(['map1' => 'de_dust2', 'map2' => 'de_nuke']);
        $row = $this->fetchWar($warId);

        $html = $this->saveWar($warId, $this->postFromRow($row, ['res1' => '16-14', 'enemy' => 'Nicht gespeichert']));
        $this->assertStringContainsString('<li>Ergebnis Map 1: Ergebnis bitte als eigene:gegnerische Runden, zum Beispiel 13:11.</li>', $html);
        $this->assertMatchesRegularExpression('/id="res1"[^>]*class="form-control is-invalid"[^>]*value="16-14"/', $html);
        $this->assertSame('', $this->fetchWar($warId)['res1']);
        $this->assertNotSame('Nicht gespeichert', $this->fetchWar($warId)['enemy']);

        $this->saveWar($warId, $this->postFromRow($row, ['res1' => ' 13 : 11 ', 'res2' => '']));
        $war = $this->fetchWar($warId);
        $this->assertSame('13:11', $war['res1']);
        $this->assertSame('', $war['res2']);
    }

    #[Test]
    public function resultWithoutMapNameIsRejected(): void
    {
        $warId = $this->createWar(['map3' => '']);

        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['res3' => '10:5']));

        $this->assertStringContainsString('Ein Ergebnis braucht einen Map-Namen', $html);
        $this->assertSame('', $this->fetchWar($warId)['res3']);
    }

    #[Test]
    public function readFormNormalizesAndCollectsErrors(): void
    {
        $input = pc_war_read_form([
            'enemy' => ' Fischkopp Five ',
            'enemy_tag' => 'FK5',
            'homepage' => '',
            'league' => 'Training',
            'war_date' => '2025-07-14',
            'war_time' => '9:05',
            'map1' => 'de_inferno',
            'res1' => '16:10',
            'res2' => '7:7',
        ], null);

        $this->assertSame([], array_diff_key($input['errors'], ['res2' => true]));
        $this->assertArrayHasKey('res2', $input['errors'], 'Ergebnis für Map 2 ohne Map-Namen');
        $this->assertSame('Fischkopp Five', $input['values']['enemy']);
        $this->assertSame('09:05', $input['values']['war_time']);
        $this->assertSame(mktime(9, 5, 0, 7, 14, 2025), $input['time']);
    }

    #[Test]
    public function warResultCountsOnlyMapsWithNameAndValidResult(): void
    {
        $this->assertSame('won', pc_war_result(['map1' => 'a', 'res1' => '16:10', 'map2' => 'b', 'res2' => '13:16'])['status']);
        $this->assertSame('open', pc_war_result(['map1' => 'a', 'res1' => '16-14'])['status']);
        $this->assertSame(16, pc_war_result(['map1' => 'a', 'res1' => '16:10', 'map3' => '', 'res3' => '10:0'])['own']);
    }

    // =========================================================================
    // M3: Homepage
    // =========================================================================

    #[Test]
    public function homepageMustBeHttpOrHttps(): void
    {
        global $conn;

        $html = $this->addWar(['homepage' => 'javascript:alert(document.domain)']);
        $this->assertStringContainsString('http:// oder https://', $html);
        $this->assertSame(0, (int) $conn->query('SELECT COUNT(*) AS n FROM pc_wars')->fetch_assoc()['n']);

        $warId = $this->createWar(['homepage' => 'https://old.example.org']);
        $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['homepage' => 'data:text/html,x']));
        $this->assertSame('https://old.example.org', $this->fetchWar($warId)['homepage']);

        $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['homepage' => '']));
        $this->assertSame('', $this->fetchWar($warId)['homepage']);
    }

    // =========================================================================
    // M2/M17/M18: Screenshots
    // =========================================================================

    #[Test]
    public function imageTypeIsDetectedByContent(): void
    {
        $this->assertSame('jpg', pc_war_image_type($this->makeImage('jpg')));
        $this->assertSame('png', pc_war_image_type($this->makeImage('png')));
        $this->assertSame('webp', pc_war_image_type($this->makeImage('webp')));
        // PNG mit falscher Endung wird als PNG erkannt und später als .png abgelegt
        $this->assertSame('png', pc_war_image_type($this->makeImage('png', 'jpg')));
        // GIF ist kein erlaubter Screenshot-Typ
        $this->assertNull(pc_war_image_type($this->makeImage('gif')));

        $php = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pc_war_test_' . uniqid() . '.jpg';
        file_put_contents($php, '<?php phpinfo(); ?>');
        $this->tempFiles[] = $php;
        $this->assertNull(pc_war_image_type($php), 'PHP-Datei mit Endung .jpg darf nicht durchgehen');

        $fake = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pc_war_test_' . uniqid() . '.jpg';
        file_put_contents($fake, "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>");
        $this->tempFiles[] = $fake;
        $this->assertNull(pc_war_image_type($fake), 'Nur ein JPEG-Kopf ohne Bild reicht nicht');

        $this->assertNull(pc_war_image_type($this->screenDir . '/gibt-es-nicht.jpg'));
    }

    #[Test]
    public function uploadErrorCodesHaveClearMessages(): void
    {
        $limit = pc_format_bytes(pc_war_upload_limit());
        $this->assertNull(pc_war_upload_error(UPLOAD_ERR_OK, 1));
        $this->assertNull(pc_war_upload_error(UPLOAD_ERR_NO_FILE, 1));
        $this->assertStringContainsString('Map 2 ist größer als ' . $limit, (string) pc_war_upload_error(UPLOAD_ERR_INI_SIZE, 2));
        $this->assertStringContainsString('größer als', (string) pc_war_upload_error(UPLOAD_ERR_FORM_SIZE, 1));
        $this->assertStringContainsString('nur teilweise', (string) pc_war_upload_error(UPLOAD_ERR_PARTIAL, 3));
        $this->assertStringContainsString('Fehlercode 7', (string) pc_war_upload_error(UPLOAD_ERR_CANT_WRITE, 1));
    }

    #[Test]
    public function checkUploadRequiresRealUpload(): void
    {
        $this->assertSame('none', pc_war_check_upload(null, 1)['status']);
        $this->assertSame('none', pc_war_check_upload(['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => ''], 1)['status']);
        $this->assertSame('error', pc_war_check_upload(['error' => [0], 'tmp_name' => ['x']], 1)['status']);

        // Eine vorhandene Datei, die nicht per HTTP hochgeladen wurde, wird abgewiesen
        $local = pc_war_check_upload(['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->makeImage('jpg'), 'name' => 'x.jpg'], 1);
        $this->assertSame('error', $local['status']);
        $this->assertStringContainsString('kam nicht vollständig an', $local['message']);
    }

    #[Test]
    public function uploadLimitIsTheSmallerIniValue(): void
    {
        $upload = pc_ini_bytes('upload_max_filesize');
        $post = pc_ini_bytes('post_max_size');
        $expected = min(array_filter([$upload, $post], static fn (int $b): bool => $b > 0) ?: [0]);

        $this->assertSame($expected, pc_war_upload_limit());
        $this->assertStringContainsString(pc_format_bytes($post), pc_war_post_too_large_message());
    }

    #[Test]
    public function tooLargeUploadIsReportedAndNothingIsSaved(): void
    {
        $warId = $this->createWar(['enemy' => 'Unverändert']);
        $_FILES = ['screen2' => ['name' => 'riesig.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]];

        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['enemy' => 'Geändert']));

        $this->assertStringContainsString('Der Screenshot für Map 2 ist größer als ' . pc_format_bytes(pc_war_upload_limit()), $html);
        $this->assertSame('Unverändert', $this->fetchWar($warId)['enemy']);
    }

    #[Test]
    public function emptyPostAbovePostMaxSizeIsDetectedBeforeCsrfCheck(): void
    {
        $warId = $this->createWar(['enemy' => 'Riesenpost']);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_LENGTH'] = (string) (pc_ini_bytes('post_max_size') + 1);

        // Ohne CSRF-Token: csrf_check() würde eine Exception werfen
        $html = $this->renderAdminPage(
            $this->adminPath . 'editwar.php',
            $this->adminId,
            ['warid' => (string) $warId, 'editwar' => 'YES']
        );

        $this->assertStringContainsString('zusammen größer als', $html);
        $this->assertStringContainsString('Es wurde nichts gespeichert.', $html);
        $this->assertStringContainsString('id="pcWarSubmit"', $html, 'Formular bleibt sichtbar');
        $this->assertSame('Riesenpost', $this->fetchWar($warId)['enemy']);

        $html = $this->renderAdminPage($this->adminPath . 'addwar.php', $this->adminId, ['addwar' => 'YES']);
        $this->assertStringContainsString('zusammen größer als', $html);
    }

    #[Test]
    public function existingScreenshotIsPreviewedAndCanBeRemoved(): void
    {
        $warId = $this->createWar();
        $file = $warId . '_map1.jpg';
        copy($this->makeImage('jpg'), $this->screenDir . '/' . $file);
        $this->updateScreens($warId, $file, '', '');

        $html = $this->renderAdminPage($this->adminPath . 'editwar.php', $this->adminId, ['warid' => (string) $warId]);
        $this->assertStringContainsString('id="pcScreenPreview1"', $html);
        $this->assertStringContainsString('src="../images/wars/' . $file . '?v=', $html);
        $this->assertStringContainsString('id="pcScreenRemove1"', $html);
        $this->assertStringContainsString('Screenshot entfernen', $html);

        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['screen_remove' => ['1' => '1']]));

        $this->assertStringContainsString('Screenshot entfernt: Map 1.', $html);
        $this->assertFileDoesNotExist($this->screenDir . '/' . $file);
        $this->assertSame('', $this->fetchWar($warId)['screen1']);
        $this->assertStringNotContainsString('id="pcScreenPreview1"', $html);
    }

    #[Test]
    public function screenshotWithoutMapNameIsRejected(): void
    {
        $warId = $this->createWar(['map2' => 'de_nuke']);
        $file = $warId . '_map2.png';
        copy($this->makeImage('png'), $this->screenDir . '/' . $file);
        $this->updateScreens($warId, '', $file, '');

        $html = $this->saveWar($warId, $this->postFromRow($this->fetchWar($warId), ['map2' => '']));

        $this->assertStringContainsString('Map 2 hat einen Screenshot', $html);
        $this->assertSame('de_nuke', $this->fetchWar($warId)['map2']);
        $this->assertFileExists($this->screenDir . '/' . $file);
    }

    // =========================================================================
    // M13: Löschen räumt auf
    // =========================================================================

    #[Test]
    public function deletingWarRemovesItsScreenshotsOnly(): void
    {
        $warId = $this->createWar(['enemy' => 'Wegwerf']);
        copy($this->makeImage('jpg'), $this->screenDir . '/' . $warId . '_map1.jpg');
        copy($this->makeImage('png'), $this->screenDir . '/' . $warId . '_map2.png');
        $foreign = ($warId + 1000) . '_map1.jpg';
        copy($this->makeImage('jpg'), $this->screenDir . '/' . $foreign);
        $this->updateScreens($warId, $warId . '_map1.jpg', $warId . '_map2.png', '../' . $foreign);

        $html = $this->renderAdminPage($this->adminPath . 'delwar.php', $this->adminId, ['warid' => (string) $warId]);
        $this->assertStringContainsString('id="pcDeleteConfirm"', $html);
        $this->assertStringContainsString('Seine 3 Screenshots werden ebenfalls gelöscht.', $html);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delwar.php',
            $this->adminId,
            [],
            ['warid' => (string) $warId, 'delwar' => 'YES', 'csrf_token' => $this->setupCsrfToken()]
        );

        $this->assertStringContainsString('Der Clanwar wurde gelöscht. Die 2 Screenshots wurden ebenfalls gelöscht.', $html);
        $this->assertFileDoesNotExist($this->screenDir . '/' . $warId . '_map1.jpg');
        $this->assertFileDoesNotExist($this->screenDir . '/' . $warId . '_map2.png');
        $this->assertFileExists($this->screenDir . '/' . $foreign, 'Fremde Dateien bleiben unangetastet');
        global $conn;
        $this->assertSame(0, $conn->query("SELECT id FROM pc_wars WHERE id = {$warId}")->num_rows);
    }

    #[Test]
    public function screenNamesAreCheckedBeforeDeleting(): void
    {
        $this->assertTrue(pc_war_screen_name_ok(12, 1, '12_map1.jpg'));
        $this->assertTrue(pc_war_screen_name_ok(12, 3, '12_map3.webp'));
        $this->assertFalse(pc_war_screen_name_ok(12, 1, '12_map2.jpg'));
        $this->assertFalse(pc_war_screen_name_ok(12, 1, '112_map1.jpg'));
        $this->assertFalse(pc_war_screen_name_ok(12, 1, '../12_map1.jpg'));
        $this->assertFalse(pc_war_screen_name_ok(12, 1, '12_map1.php'));
        $this->assertFalse(pc_war_screen_name_ok(0, 1, '0_map1.jpg'));
    }

    // =========================================================================
    // N16: Liste „Clanwars verwalten“
    // =========================================================================

    #[Test]
    public function listShowsOutcomeFromWarResult(): void
    {
        $won = $this->createWar(['enemy' => 'Sieg', 'map1' => 'a', 'res1' => '16:10', 'map2' => 'b', 'res2' => '13:16']);
        $lost = $this->createWar(['enemy' => 'Niederlage', 'map1' => 'a', 'res1' => '5:16', 'map2' => '', 'res2' => '']);
        $draw = $this->createWar(['enemy' => 'Remis', 'map1' => 'a', 'res1' => '15:15']);
        $open = $this->createWar(['enemy' => 'Termin', 'time' => time() + 86400]);

        $html = $this->renderAdminPage($this->adminPath . 'choosewar.php', $this->adminId);

        $this->assertStringContainsString('Clanwars verwalten', $html);
        $this->assertMatchesRegularExpression('/id="pcWarRow' . $won . '".*?text-bg-success">Gewonnen<\/span>\s*<span[^>]*>29:26</s', $html);
        $this->assertMatchesRegularExpression('/id="pcWarRow' . $lost . '".*?text-bg-danger">Verloren</s', $html);
        $this->assertMatchesRegularExpression('/id="pcWarRow' . $draw . '".*?text-bg-warning">Unentschieden</s', $html);
        $this->assertMatchesRegularExpression('/id="pcWarRow' . $open . '".*?text-bg-secondary">Termin</s', $html);
        $this->assertStringContainsString('id="pcWarEdit' . $won . '"', $html);
        $this->assertStringContainsString('id="pcWarDelete' . $won . '"', $html);
        $this->assertStringNotContainsString('grünem Hintergrund', $html);
    }

    #[Test]
    public function listHidesActionsWithoutRights(): void
    {
        $warId = $this->createWar();
        $memberId = $this->createMember(['wars_edit' => 'YES']);

        $html = $this->renderAdminPage($this->adminPath . 'choosewar.php', $memberId);

        $this->assertStringContainsString('id="pcWarEdit' . $warId . '"', $html);
        $this->assertStringNotContainsString('id="pcWarDelete' . $warId . '"', $html);
        $this->assertStringNotContainsString('id="pcWarAdd"', $html);
    }

    #[Test]
    public function pagesDenyAccessWithoutRights(): void
    {
        $warId = $this->createWar();
        $memberId = $this->createMember();

        $this->assertStringContainsString('keinen Zugang', $this->renderAdminPage($this->adminPath . 'addwar.php', $memberId));
        $this->assertStringContainsString('keinen Zugang', $this->renderAdminPage($this->adminPath . 'editwar.php', $memberId, ['warid' => (string) $warId]));
        $this->assertStringContainsString('keinen Zugang', $this->renderAdminPage($this->adminPath . 'delwar.php', $memberId, ['warid' => (string) $warId]));
    }

    #[Test]
    public function missingWarIsReported(): void
    {
        $this->assertStringContainsString(
            'Der gewählte Clanwar existiert nicht.',
            $this->renderAdminPage($this->adminPath . 'editwar.php', $this->adminId, ['warid' => '99999'])
        );
        $this->assertStringContainsString(
            'Bitte wähle einen Clanwar aus.',
            $this->renderAdminPage($this->adminPath . 'editwar.php', $this->adminId)
        );
        $this->assertStringContainsString(
            'Der gewählte Clanwar existiert nicht.',
            $this->renderAdminPage($this->adminPath . 'delwar.php', $this->adminId, ['warid' => '99999'])
        );
    }

    private function updateScreens(int $warId, string $screen1, string $screen2, string $screen3): void
    {
        global $conn;
        $stmt = $conn->prepare('UPDATE pc_wars SET screen1 = ?, screen2 = ?, screen3 = ? WHERE id = ?');
        $stmt->bind_param('sssi', $screen1, $screen2, $screen3, $warId);
        $stmt->execute();
        $stmt->close();
    }
}
