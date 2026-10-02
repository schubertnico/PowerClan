<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for news management (admin pages)
 */
class NewsTest extends PageTestCase
{
    private string $adminPath;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminPath = __DIR__ . '/../../admin/';
        $this->adminId = $this->createAdmin(['nick' => 'Deichgraf', 'email' => 'deichgraf@test.com']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchNews(int $newsId): ?array
    {
        global $conn;
        $stmt = $conn->prepare('SELECT * FROM pc_news WHERE id = ?');
        $stmt->bind_param('i', $newsId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row;
    }

    private function countNews(): int
    {
        global $conn;

        return (int) $conn->query('SELECT COUNT(*) AS n FROM pc_news')->fetch_assoc()['n'];
    }

    /**
     * @param array<string, string> $post
     */
    private function addNews(array $post, ?int $asMember = null): string
    {
        return $this->renderAdminPage(
            $this->adminPath . 'addnews.php',
            $asMember ?? $this->adminId,
            ['addnews' => 'YES'],
            $post + ['csrf_token' => $this->setupCsrfToken()]
        );
    }

    // =========================================================================
    // Database basics
    // =========================================================================

    #[Test]
    public function newsCanBeOrderedByTime(): void
    {
        global $conn;

        $this->createNews(['title' => 'Old News', 'time' => time() - 3600]);
        $this->createNews(['title' => 'New News', 'time' => time()]);

        $first = $conn->query('SELECT title FROM pc_news ORDER BY time DESC')->fetch_assoc();
        $this->assertSame('New News', $first['title']);
    }

    #[Test]
    public function newsTextEscapesHtml(): void
    {
        $processed = news_replace('<script>alert("xss")</script>');

        $this->assertStringNotContainsString('<script>', $processed);
        $this->assertStringContainsString('&lt;script&gt;', $processed);
    }

    // =========================================================================
    // News hinzufügen
    // =========================================================================

    #[Test]
    public function addFormHasStableIdsAndOneSharedScript(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'addnews.php', $this->adminId);

        $this->assertStringContainsString('News hinzufügen', $html);
        foreach (['title', 'text', 'pcNewsSubmit', 'pcBbBold', 'pcBbItalic', 'pcBbUnderline', 'pcBbLink', 'pcBbEmail'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html, "ID #{$id} fehlt");
        }
        $this->assertStringContainsString('data-pc-target="text"', $html);
        $this->assertSame(1, substr_count($html, "closest('[data-pc-bb]')"), 'BB-Skript genau einmal');
        $this->assertStringContainsString('window.pcBbReady ||', $html, 'Klick-Handler meldet sich nur einmal an');
        $this->assertStringContainsString('field.focus()', $html, 'Fokus zurück ins Textfeld');
        $this->assertStringNotContainsString('onclick=', $html);
        $this->assertStringNotContainsString('editiere', $html);
    }

    #[Test]
    public function newsIsPublishedWithAuthor(): void
    {
        $before = time();
        $html = $this->addNews(['title' => 'Trainingsabend am Freitag', 'text' => 'Wir treffen uns um [b]20 Uhr[/b].']);

        $this->assertStringContainsString('Die News wurde veröffentlicht.', $html);
        $this->assertStringContainsString('class="alert alert-success"', $html);
        global $conn;
        $row = $conn->query("SELECT * FROM pc_news WHERE title = 'Trainingsabend am Freitag'")->fetch_assoc();
        $this->assertIsArray($row);
        $this->assertSame($this->adminId, (int) $row['userid']);
        $this->assertSame('Deichgraf', $row['nick']);
        $this->assertSame('Wir treffen uns um [b]20 Uhr[/b].', $row['text']);
        $this->assertGreaterThanOrEqual($before, (int) $row['time']);
        $this->assertStringContainsString('../index.php#news' . $row['id'], $html);
    }

    #[Test]
    public function emptyFieldsKeepInputAndShowMessages(): void
    {
        $html = $this->addNews(['title' => 'Nur ein Titel', 'text' => '   ']);

        $this->assertStringContainsString('Bitte gib einen Text ein.', $html);
        $this->assertStringContainsString('class="alert alert-danger"', $html);
        $this->assertStringContainsString('value="Nur ein Titel"', $html);
        $this->assertSame(0, $this->countNews());

        $html = $this->addNews(['title' => '', 'text' => '']);
        $this->assertStringContainsString('Bitte gib einen Titel ein.', $html);
        $this->assertStringContainsString('Bitte gib einen Text ein.', $html);
    }

    #[Test]
    public function tooLongTitleIsRejectedInsteadOfServerError(): void
    {
        $html = $this->addNews(['title' => str_repeat('ä', 151), 'text' => 'Text']);

        $this->assertStringContainsString('höchstens 150 Zeichen', $html);
        $this->assertSame(0, $this->countNews());

        $html = $this->addNews(['title' => str_repeat('ä', 150), 'text' => 'Text']);
        $this->assertStringContainsString('Die News wurde veröffentlicht.', $html);
    }

    #[Test]
    public function addingNeedsRight(): void
    {
        $memberId = $this->createMember();

        $html = $this->addNews(['title' => 'Verboten', 'text' => 'Text'], $memberId);

        $this->assertStringContainsString('keinen Zugang', $html);
        $this->assertSame(0, $this->countNews());
    }

    // =========================================================================
    // News bearbeiten
    // =========================================================================

    #[Test]
    public function editFormShowsNewsAndAuthor(): void
    {
        $newsId = $this->createNews(['title' => 'Alter Titel', 'text' => 'Alter <Text>', 'nick' => 'Sturmmöwe']);

        $html = $this->renderAdminPage($this->adminPath . 'editnews.php', $this->adminId, ['newsid' => (string) $newsId]);

        $this->assertStringContainsString('News bearbeiten', $html);
        $this->assertStringContainsString('value="Alter Titel"', $html);
        $this->assertStringContainsString('Alter &lt;Text&gt;', $html);
        $this->assertStringContainsString('Sturmmöwe', $html);
        $this->assertStringContainsString('id="pcNewsSubmit"', $html);
        $this->assertStringContainsString('id="pcBbLink"', $html);
    }

    #[Test]
    public function editingKeepsDateAndAuthor(): void
    {
        $time = time() - 86400 * 30;
        $newsId = $this->createNews(['title' => 'Alt', 'text' => 'Alt', 'time' => $time, 'nick' => 'Sturmmöwe', 'userid' => 77]);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId, 'editnews' => 'YES'],
            ['title' => 'Neu', 'text' => 'Neuer Text', 'csrf_token' => $this->setupCsrfToken()]
        );

        $this->assertStringContainsString('Die News wurde gespeichert.', $html);
        $row = $this->fetchNews($newsId);
        $this->assertSame('Neu', $row['title']);
        $this->assertSame('Neuer Text', $row['text']);
        $this->assertSame($time, (int) $row['time']);
        $this->assertSame('Sturmmöwe', $row['nick']);
        $this->assertSame(77, (int) $row['userid']);
    }

    #[Test]
    public function editingRejectsEmptyTitleAndKeepsOldData(): void
    {
        $newsId = $this->createNews(['title' => 'Bleibt', 'text' => 'Bleibt auch']);

        $html = $this->renderAdminPage(
            $this->adminPath . 'editnews.php',
            $this->adminId,
            ['newsid' => (string) $newsId, 'editnews' => 'YES'],
            ['title' => '', 'text' => 'Geändert', 'csrf_token' => $this->setupCsrfToken()]
        );

        $this->assertStringContainsString('Bitte gib einen Titel ein.', $html);
        $this->assertStringContainsString('Geändert', $html, 'Eingabe bleibt im Formular');
        $this->assertSame('Bleibt', $this->fetchNews($newsId)['title']);
    }

    #[Test]
    public function authorMayEditOwnNewsOthersMayNot(): void
    {
        $authorId = $this->createMember(['nick' => 'Autor']);
        $otherId = $this->createMember(['nick' => 'Fremder']);
        $newsId = $this->createNews(['userid' => $authorId, 'title' => 'Eigene News']);

        $html = $this->renderAdminPage($this->adminPath . 'editnews.php', $authorId, ['newsid' => (string) $newsId]);
        $this->assertStringContainsString('value="Eigene News"', $html);

        $html = $this->renderAdminPage($this->adminPath . 'editnews.php', $otherId, ['newsid' => (string) $newsId]);
        $this->assertStringContainsString('keinen Zugang', $html);
    }

    #[Test]
    public function missingNewsIsReported(): void
    {
        $this->assertStringContainsString(
            'Die gewählte News existiert nicht.',
            $this->renderAdminPage($this->adminPath . 'editnews.php', $this->adminId, ['newsid' => '99999'])
        );
        $this->assertStringContainsString(
            'Bitte wähle eine News aus.',
            $this->renderAdminPage($this->adminPath . 'delnews.php', $this->adminId)
        );
    }

    // =========================================================================
    // News löschen
    // =========================================================================

    #[Test]
    public function deleteAsksInSingularAndDeletes(): void
    {
        $newsId = $this->createNews(['title' => 'Weg damit']);

        $html = $this->renderAdminPage($this->adminPath . 'delnews.php', $this->adminId, ['newsid' => (string) $newsId]);
        $this->assertStringContainsString('Soll die News <strong>„Weg damit“</strong>', $html);
        $this->assertStringContainsString('id="pcDeleteConfirm"', $html);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delnews.php',
            $this->adminId,
            [],
            ['newsid' => (string) $newsId, 'delnews' => 'YES', 'csrf_token' => $this->setupCsrfToken()]
        );
        $this->assertStringContainsString('Die News wurde gelöscht.', $html);
        $this->assertNull($this->fetchNews($newsId));
    }

    #[Test]
    public function deletingNeedsRight(): void
    {
        $newsId = $this->createNews();
        $memberId = $this->createMember(['news_edit' => 'YES']);

        $html = $this->renderAdminPage(
            $this->adminPath . 'delnews.php',
            $memberId,
            [],
            ['newsid' => (string) $newsId, 'delnews' => 'YES', 'csrf_token' => $this->setupCsrfToken()]
        );

        $this->assertStringContainsString('keinen Zugang', $html);
        $this->assertNotNull($this->fetchNews($newsId));
    }

    // =========================================================================
    // News verwalten
    // =========================================================================

    #[Test]
    public function listHasStableIdsAndNoMailtoLinks(): void
    {
        $newsId = $this->createNews(['title' => 'In der Liste', 'email' => 'geheim@example.org']);

        $html = $this->renderAdminPage($this->adminPath . 'choosenews.php', $this->adminId);

        $this->assertStringContainsString('News verwalten', $html);
        $this->assertStringContainsString('In der Liste', $html);
        $this->assertStringContainsString('id="pcNewsEdit' . $newsId . '"', $html);
        $this->assertStringContainsString('id="pcNewsDelete' . $newsId . '"', $html);
        $this->assertStringContainsString('>Bearbeiten</a>', $html);
        $this->assertStringNotContainsString('mailto:', $html);
        $this->assertStringNotContainsString('Editieren', $html);
    }

    #[Test]
    public function listShowsOnlyAllowedActions(): void
    {
        $authorId = $this->createMember();
        $own = $this->createNews(['userid' => $authorId]);
        $foreign = $this->createNews(['userid' => $this->adminId]);

        $html = $this->renderAdminPage($this->adminPath . 'choosenews.php', $authorId);

        $this->assertStringContainsString('id="pcNewsEdit' . $own . '"', $html);
        $this->assertStringNotContainsString('id="pcNewsEdit' . $foreign . '"', $html);
        $this->assertStringNotContainsString('id="pcNewsDelete', $html);
        $this->assertStringNotContainsString('id="pcNewsAdd"', $html);
    }

    #[Test]
    public function emptyListShowsHint(): void
    {
        $html = $this->renderAdminPage($this->adminPath . 'choosenews.php', $this->adminId);

        $this->assertStringContainsString('Noch keine News vorhanden.', $html);
    }
}
