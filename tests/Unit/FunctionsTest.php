<?php

declare(strict_types=1);

namespace PowerClan\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for functions.inc.php
 */
class FunctionsTest extends TestCase
{
    protected static bool $functionsLoaded = false;

    protected function setUp(): void
    {
        if (!self::$functionsLoaded) {
            require_once __DIR__ . '/../../functions.inc.php';
            self::$functionsLoaded = true;
        }
    }

    // =========================================================================
    // validate_email() Tests
    // =========================================================================

    #[Test]
    public function validateEmailWithValidEmail(): void
    {
        $this->assertTrue(validate_email('test@example.com'));
        $this->assertTrue(validate_email('user.name@domain.org'));
        $this->assertTrue(validate_email('user+tag@example.co.uk'));
    }

    #[Test]
    public function validateEmailWithInvalidEmail(): void
    {
        $this->assertFalse(validate_email('invalid'));
        $this->assertFalse(validate_email('invalid@'));
        $this->assertFalse(validate_email('@domain.com'));
        $this->assertFalse(validate_email('user@.com'));
        $this->assertFalse(validate_email('user@domain'));
    }

    #[Test]
    public function validateEmailWithEmptyString(): void
    {
        $this->assertFalse(validate_email(''));
        $this->assertFalse(validate_email('   '));
    }

    // =========================================================================
    // e() Tests - HTML Escaping
    // =========================================================================

    #[Test]
    public function eEscapesHtmlSpecialCharacters(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
        $this->assertSame('&lt;img src=x onerror=alert(1)&gt;', e('<img src=x onerror=alert(1)>'));
    }

    #[Test]
    public function eEscapesQuotes(): void
    {
        $this->assertSame('&quot;quoted&quot;', e('"quoted"'));
        $this->assertSame('&#039;single&#039;', e("'single'"));
    }

    #[Test]
    public function eEscapesAmpersand(): void
    {
        $this->assertSame('&amp;amp;', e('&amp;'));
        $this->assertSame('foo &amp; bar', e('foo & bar'));
    }

    #[Test]
    public function eHandlesNormalStrings(): void
    {
        $this->assertSame('Hello World', e('Hello World'));
        $this->assertSame('Test 123', e('Test 123'));
        $this->assertSame('', e(''));
    }

    #[Test]
    public function eConvertsNonStrings(): void
    {
        $this->assertSame('123', e(123));
        $this->assertSame('45.67', e(45.67));
        $this->assertSame('', e(null));
    }

    // =========================================================================
    // news_replace() Tests - BBCode Conversion
    // =========================================================================

    #[Test]
    public function newsReplaceConvertsBoldTag(): void
    {
        $result = news_replace('[b]bold text[/b]');
        $this->assertStringContainsString('<b>bold text</b>', $result);
    }

    #[Test]
    public function newsReplaceConvertsUnderlineTag(): void
    {
        $result = news_replace('[u]underlined[/u]');
        $this->assertStringContainsString('<u>underlined</u>', $result);
    }

    #[Test]
    public function newsReplaceConvertsItalicTag(): void
    {
        $result = news_replace('[i]italic[/i]');
        $this->assertStringContainsString('<i>italic</i>', $result);
    }

    #[Test]
    public function newsReplaceConvertsUrlTag(): void
    {
        $result = news_replace('[url]https://example.com[/url]');
        $this->assertStringContainsString('href="https://example.com"', $result);
        $this->assertStringContainsString('target="_blank"', $result);
        $this->assertStringContainsString('rel="noopener noreferrer"', $result);
    }

    #[Test]
    public function newsReplaceConvertsUrlWithLabel(): void
    {
        $result = news_replace('[url=https://example.com]Click Here[/url]');
        $this->assertStringContainsString('href="https://example.com"', $result);
        $this->assertStringContainsString('>Click Here</a>', $result);
    }

    #[Test]
    public function newsReplaceConvertsEmailTag(): void
    {
        $result = news_replace('[email]test@example.com[/email]');
        $this->assertStringContainsString('href="mailto:test@example.com"', $result);
    }

    #[Test]
    public function newsReplaceConvertsEmailWithLabel(): void
    {
        $result = news_replace('[email=test@example.com]Contact Us[/email]');
        $this->assertStringContainsString('href="mailto:test@example.com"', $result);
        $this->assertStringContainsString('>Contact Us</a>', $result);
    }

    #[Test]
    public function newsReplaceConvertsNewlines(): void
    {
        $result = news_replace("Line 1\nLine 2");
        $this->assertStringContainsString('<br', $result);
    }

    #[Test]
    public function newsReplaceEscapesXss(): void
    {
        $result = news_replace('<script>alert("xss")</script>');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    #[Test]
    public function newsReplaceHandlesNestedTags(): void
    {
        $result = news_replace('[b][u]bold and underlined[/u][/b]');
        $this->assertStringContainsString('<b><u>bold and underlined</u></b>', $result);
    }

    // =========================================================================
    // default_error() Tests
    // =========================================================================

    #[Test]
    public function defaultErrorOutputsErrorMessage(): void
    {
        global $errortablebg;
        $errortablebg = '#FF0000';

        ob_start();
        default_error('http://example.com', 'Test Error');
        $output = ob_get_clean();

        $this->assertStringContainsString('Test Error', $output);
        $this->assertStringContainsString('href="http://example.com"', $output);
    }

    #[Test]
    public function defaultErrorEscapesXssInUrl(): void
    {
        global $errortablebg;
        $errortablebg = '#FF0000';

        ob_start();
        default_error('javascript:alert(1)', 'Click me');
        $output = ob_get_clean();

        // URL should be escaped
        $this->assertStringNotContainsString('javascript:alert', $output);
    }

    #[Test]
    public function defaultErrorEscapesXssInMessage(): void
    {
        global $errortablebg;
        $errortablebg = '#FF0000';

        ob_start();
        default_error('http://example.com', '<script>alert(1)</script>');
        $output = ob_get_clean();

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringContainsString('&lt;script&gt;', $output);
    }

    #[Test]
    public function defaultErrorBlocksDataAndPaddedJavascriptUrls(): void
    {
        foreach (['data:text/html,x', ' javascript:alert(1)', 'VBScript:x'] as $url) {
            ob_start();
            default_error($url, 'Fehler');
            $output = (string) ob_get_clean();
            $this->assertStringContainsString('href="#"', $output, $url);
        }
    }

    // =========================================================================
    // pc_render_war_map_cell() – gleiche Regel wie pc_war_result() (B02/M5)
    // =========================================================================

    #[Test]
    public function mapCellShowsBadgeForNamedMapWithValidResult(): void
    {
        $endres = [0, 0];
        $cell = pc_render_war_map_cell('de_dust2', '', '16:10', $endres);

        $this->assertStringContainsString('de_dust2', $cell);
        $this->assertStringContainsString('class="pc-result pc-result-won" aria-label="Gewonnen" title="Gewonnen">16:10</span>', $cell);
        $this->assertSame([16, 10], $endres);
    }

    #[Test]
    public function mapCellLabelsDrawAndLoss(): void
    {
        $endres = [0, 0];
        $this->assertStringContainsString('pc-result-draw', pc_render_war_map_cell('a', null, '8:8', $endres));
        $this->assertStringContainsString('pc-result-lost', pc_render_war_map_cell('b', null, ' 3 : 13 ', $endres));
        $this->assertSame([11, 21], $endres);
    }

    #[Test]
    public function mapCellWithoutValidResultShowsNoBadge(): void
    {
        $endres = [0, 0];
        // B04: „16-14“ wurde früher als 16:0 gewertet
        foreach (['16-14', 'W', '16:', ':5', '1000:1', ''] as $raw) {
            $cell = pc_render_war_map_cell('de_inferno', null, $raw, $endres);
            $this->assertStringNotContainsString('pc-result', $cell, $raw);
        }
        $this->assertSame([0, 0], $endres);
    }

    #[Test]
    public function mapCellWithoutMapNameIgnoresResult(): void
    {
        $endres = [0, 0];
        $cell = pc_render_war_map_cell('', null, '13:2', $endres);

        $this->assertStringNotContainsString('pc-result', $cell);
        $this->assertStringContainsString('—', $cell);
        $this->assertSame([0, 0], $endres);
    }

    #[Test]
    public function mapCellLinksScreenshotSafely(): void
    {
        $endres = [0, 0];
        $cell = pc_render_war_map_cell('<b>Map</b>', '7_map1.jpg', '', $endres);
        $this->assertStringContainsString('href="showpic.php?path=images/wars/7_map1.jpg"', $cell);
        $this->assertStringContainsString('&lt;b&gt;Map&lt;/b&gt;', $cell);

        $cell = pc_render_war_map_cell('', '7_map"2.jpg', '', $endres);
        $this->assertStringContainsString('images/wars/7_map%222.jpg', $cell);
        $this->assertStringContainsString('>Screenshot</a>', $cell);
    }

    // =========================================================================
    // Fehlerseiten, Größenangaben, Adressprüfung
    // =========================================================================

    #[Test]
    public function errorPageThrowsOnCli(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Datenbank nicht erreichbar: Bitte später erneut versuchen.');

        pc_error_page(503, 'Datenbank nicht erreichbar', 'Bitte später erneut versuchen.');
    }

    #[Test]
    public function iniBytesAndFormat(): void
    {
        $this->assertSame((int) ini_parse_quantity((string) ini_get('post_max_size')), pc_ini_bytes('post_max_size'));
        $this->assertSame('50 MB', pc_format_bytes(50 * 1024 * 1024));
        $this->assertSame('1,5 MB', pc_format_bytes(1572864));
        $this->assertSame('2 KB', pc_format_bytes(2048));
        $this->assertSame('100 Byte', pc_format_bytes(100));
    }

    #[Test]
    public function postTooLargeDetectsDiscardedPost(): void
    {
        $server = $_SERVER;
        $post = $_POST;
        $files = $_FILES;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [];
            $_FILES = [];
            $_SERVER['CONTENT_LENGTH'] = (string) (pc_ini_bytes('post_max_size') + 1);
            $this->assertSame(pc_ini_bytes('post_max_size') > 0, pc_post_too_large());

            $_SERVER['CONTENT_LENGTH'] = '10';
            $this->assertFalse(pc_post_too_large());

            $_SERVER['CONTENT_LENGTH'] = (string) (pc_ini_bytes('post_max_size') + 1);
            $_POST = ['csrf_token' => 'x'];
            $this->assertFalse(pc_post_too_large());

            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_POST = [];
            $this->assertFalse(pc_post_too_large());
        } finally {
            $_SERVER = $server;
            $_POST = $post;
            $_FILES = $files;
        }
    }

    #[Test]
    public function validUrlRejectsHtmlBreakingCharacters(): void
    {
        $this->assertTrue(pc_valid_url('https://example.org/pfad?a=1&b=2'));
        $this->assertTrue(pc_valid_url(' http://example.org '));
        foreach ([
            'https://example.org/"onmouseover="alert(1)', 'https://example.org/<x>', 'https://example.org/`x`',
            'https://example.org/a\\b', "https://example.org/\tx", 'javascript:alert(1)', 'ftp://example.org',
            'data:text/html,x', '//example.org', '',
        ] as $url) {
            $this->assertFalse(pc_valid_url($url), $url);
        }
    }

    #[Test]
    public function eSubstitutesInvalidUtf8(): void
    {
        $this->assertSame("a\u{FFFD}b", e("a\xC3b"));
    }

    #[Test]
    public function sameHostRefererOnlyForOwnHost(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['HTTP_HOST'] = 'clan.example:8761';
            $_SERVER['HTTP_REFERER'] = 'http://clan.example:8761/admin/editwar.php?warid=3';
            $this->assertSame('/admin/editwar.php?warid=3', pc_same_host_referer());
            $_SERVER['HTTP_REFERER'] = 'https://evil.example/admin/editwar.php';
            $this->assertSame('', pc_same_host_referer());
            unset($_SERVER['HTTP_REFERER']);
            $this->assertSame('', pc_same_host_referer());
        } finally {
            $_SERVER = $server;
        }
    }
}
