<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Konfiguration im Adminbereich (admin/editconfig.php)
 */
class ConfigTest extends PageTestCase
{
    private string $page;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->page = __DIR__ . '/../../admin/editconfig.php';
        $this->adminId = $this->createAdmin(['nick' => 'Chef', 'email' => 'chef@example.org']);
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS'], $_SERVER['SCRIPT_NAME']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS'], $_SERVER['SCRIPT_NAME']);
        parent::tearDown();
    }

    /**
     * Vollständige, gültige Formulardaten; einzelne Felder lassen sich überschreiben.
     *
     * @param array<string, string> $override
     * @return array<string, string>
     */
    private function validPost(array $override = []): array
    {
        return array_merge([
            'clanname' => 'Deichstürmer',
            'clantag' => 'DS',
            'url' => 'https://www.deichstuermer.example/',
            'mail_from' => 'clan@deichstuermer.example',
            'leagues' => "Freundschaftsspiel\nTraining\nLiga\nTurnier",
            'newslimit' => '5',
            'warlimit' => '3',
            'header' => 'header.pc',
            'footer' => 'footer.pc',
            'csrf_token' => $this->setupCsrfToken(),
        ], $override);
    }

    private function submit(array $post): string
    {
        return $this->renderAdminPage($this->page, $this->adminId, ['editconfig' => 'YES'], $post);
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        global $conn;

        return $conn->query('SELECT * FROM pc_config WHERE id = 1')->fetch_assoc();
    }

    #[Test]
    public function formHasNewFieldsAndNoServerpathOrColours(): void
    {
        $html = $this->renderAdminPage($this->page, $this->adminId);
        $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        foreach (['clanname', 'clantag', 'url', 'mail_from', 'leagues', 'newslimit', 'warlimit', 'header', 'footer', 'pcConfigSubmit'] as $id) {
            $this->assertNotNull($dom->getElementById($id), '#' . $id . ' fehlt');
        }
        $this->assertSame('textarea', strtolower((string) $dom->getElementById('leagues')?->tagName));
        $this->assertStringContainsString('Adresse der Clanseite', $html);
        $this->assertStringContainsString('News auf der Startseite', $html);
        $this->assertStringContainsString('Clanwars auf der Startseite', $html);
        $this->assertStringContainsString('sonst landen Mails im Spam', $html);
        foreach (['serverpath', 'Serverpfad', 'tablebg', 'clrwon', 'clrdraw', 'clrlost', 'Warstatusfarben', 'Newslimit', 'Warlimit', 'Clanpage-URL', 'editieren'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    #[Test]
    public function factoryConfigurationSavesWithoutServerpath(): void
    {
        global $conn;
        // Zustand direkt nach der Installation aus powerclan.sql (Serverpfad leer, Adresse leer)
        $conn->query("UPDATE pc_config SET clanname = 'PowerClan', clantag = 'PC', url = '', serverpath = '', header = 'header.pc', "
            . "footer = 'footer.pc', tablebg1 = '', clrwon = '', newslimit = 10, warlimit = 10 WHERE id = 1");
        $_SERVER['HTTP_HOST'] = 'localhost:8764';
        $_SERVER['SCRIPT_NAME'] = '/admin/editconfig.php';

        $form = HTMLDocument::createFromString($this->renderAdminPage($this->page, $this->adminId), LIBXML_NOERROR);
        $this->assertSame('http://localhost:8764/', $form->getElementById('url')?->getAttribute('value'));
        $this->assertStringContainsString('Vorschlag aus der aktuellen Adresse', (string) $form->getElementById('urlHelp')?->textContent);

        // Formular unverändert absenden
        $post = ['csrf_token' => $this->setupCsrfToken()];
        foreach ($form->querySelectorAll('form input[name], form textarea[name]') as $field) {
            $name = (string) $field->getAttribute('name');
            if ($name !== 'csrf_token') {
                $post[$name] = strtolower((string) $field->tagName) === 'textarea' ? (string) $field->textContent : (string) $field->getAttribute('value');
            }
        }
        $html = $this->submit($post);

        $this->assertStringContainsString('Die Konfiguration wurde gespeichert.', $html);
        $this->assertStringContainsString('alert-success', $html);
        $row = $this->config();
        $this->assertSame('http://localhost:8764/', $row['url']);
        $this->assertSame('', $row['serverpath']);
        $this->assertSame("Freundschaftsspiel\nTraining\nLiga\nTurnier", $row['leagues']);
    }

    #[Test]
    public function validConfigurationIsStored(): void
    {
        $html = $this->submit($this->validPost());

        $this->assertStringContainsString('Die Konfiguration wurde gespeichert.', $html);
        $row = $this->config();
        $this->assertSame('Deichstürmer', $row['clanname']);
        $this->assertSame('DS', $row['clantag']);
        $this->assertSame('https://www.deichstuermer.example/', $row['url']);
        $this->assertSame('clan@deichstuermer.example', $row['mail_from']);
        $this->assertSame(5, (int) $row['newslimit']);
        $this->assertSame(3, (int) $row['warlimit']);
        $this->assertSame('header.pc', $row['header']);
        $this->assertSame('footer.pc', $row['footer']);
        // Das Formular zeigt danach die gespeicherten Werte
        $this->assertStringContainsString('value="Deichstürmer"', $html);
    }

    #[Test]
    public function leaguesAreStoredOnePerLineWithoutDuplicates(): void
    {
        $this->submit($this->validPost(['leagues' => "  Nordliga \r\n\r\nPokal\nNordliga\n Freundschaftsspiel"]));

        $this->assertSame("Nordliga\nPokal\nFreundschaftsspiel", $this->config()['leagues']);
    }

    #[Test]
    public function emptyMailFromIsAllowed(): void
    {
        $html = $this->submit($this->validPost(['mail_from' => '']));

        $this->assertStringContainsString('Die Konfiguration wurde gespeichert.', $html);
        $this->assertSame('', $this->config()['mail_from']);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'Clanname leer' => [['clanname' => ''], 'Bitte gib den Clannamen an.'],
            'Clantag zu lang' => [['clantag' => 'ABCDEFGHIJK'], 'höchstens 10 Zeichen'],
            'Adresse ohne Schema' => [['url' => 'www.mein-clan.de'], 'Adresse der Clanseite vollständig'],
            'Adresse javascript' => [['url' => 'javascript:alert(1)'], 'Adresse der Clanseite vollständig'],
            'Absender ungültig' => [['mail_from' => 'kein-mail'], 'Die Absender-Adresse ist keine gültige E-Mail-Adresse.'],
            'keine Liga' => [['leagues' => "\n  \n"], 'mindestens eine Liga'],
            'News 0' => [['newslimit' => '0'], '„News auf der Startseite“ muss eine ganze Zahl zwischen 1 und 99 sein.'],
            'News Text' => [['newslimit' => 'abc'], '„News auf der Startseite“ muss eine ganze Zahl zwischen 1 und 99 sein.'],
            'News 100' => [['newslimit' => '100'], '„News auf der Startseite“ muss eine ganze Zahl zwischen 1 und 99 sein.'],
            'Clanwars leer' => [['warlimit' => ''], '„Clanwars auf der Startseite“ muss eine ganze Zahl zwischen 1 und 99 sein.'],
            'Clanwars negativ' => [['warlimit' => '-3'], '„Clanwars auf der Startseite“ muss eine ganze Zahl zwischen 1 und 99 sein.'],
            'Header fehlt' => [['header' => 'gibtsnicht.pc'], 'Die Header-Datei „gibtsnicht.pc“ gibt es im PowerClan-Ordner nicht.'],
            'Header PHP' => [['header' => 'index.php'], 'muss auf .pc, .html oder .htm enden'],
            'Header Pfad' => [['header' => '../header.pc'], 'bitte nur den Dateinamen angeben'],
            'Header leer' => [['header' => ''], 'Bitte gib eine Header-Datei an.'],
            'Footer Include' => [['footer' => 'footer.inc.php'], 'muss auf .pc, .html oder .htm enden'],
            'Footer Unterordner' => [['footer' => 'admin/footer.pc'], 'bitte nur den Dateinamen angeben'],
        ];
    }

    /**
     * @param array<string, string> $override
     */
    #[Test]
    #[DataProvider('invalidInputs')]
    public function invalidInputIsRejectedWithClearMessage(array $override, string $message): void
    {
        $before = $this->config();
        $post = $this->validPost($override);

        $html = $this->submit($post);

        $this->assertStringContainsString('Die Konfiguration wurde nicht gespeichert', $html);
        $this->assertStringContainsString(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $html);
        $this->assertStringNotContainsString('Die Konfiguration wurde gespeichert.', $html);
        $this->assertSame($before, $this->config(), 'Bei Fehlern bleibt die gespeicherte Konfiguration unverändert');
        // Eingaben bleiben im Formular stehen
        $this->assertStringContainsString('value="' . htmlspecialchars($post['clantag'], ENT_QUOTES, 'UTF-8') . '"', $html);
    }

    #[Test]
    public function htmlFooterInPowerClanFolderIsAccepted(): void
    {
        $html = $this->submit($this->validPost(['footer' => 'readme.html']));

        $this->assertStringContainsString('Die Konfiguration wurde gespeichert.', $html);
        $this->assertSame('readme.html', $this->config()['footer']);
    }

    #[Test]
    public function savedLimitsChangeTheStartpage(): void
    {
        $this->submit($this->validPost(['newslimit' => '1']));
        $this->createNews(['title' => 'Ältere News']);
        $this->createNews(['title' => 'Neueste News des Tages']);

        $this->loadSettingsWithoutReset();
        $html = $this->renderPage(__DIR__ . '/../../index.php');

        $this->assertStringContainsString('Neueste News des Tages', $html);
        $this->assertStringNotContainsString('Ältere News', $html);
    }

    #[Test]
    public function nonSuperadminHasNoAccess(): void
    {
        $memberId = $this->createMember(['nick' => 'NurNews', 'email' => 'news@example.org', 'news_add' => 'YES', 'member_edit' => 'YES']);

        $html = $this->renderAdminPage($this->page, $memberId);
        $this->assertStringContainsString('keinen Zugang', $html);
        $this->assertStringNotContainsString('id="pcConfigSubmit"', $html);

        $before = $this->config();
        $this->renderAdminPage($this->page, $memberId, ['editconfig' => 'YES'], $this->validPost());
        $this->assertSame($before, $this->config());
    }

    private function loadSettingsWithoutReset(): void
    {
        global $conn, $settings;
        $settings = $conn->query('SELECT * FROM pc_config WHERE id = 1')->fetch_assoc();
    }
}
