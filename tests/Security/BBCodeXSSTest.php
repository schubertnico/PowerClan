<?php

declare(strict_types=1);

namespace PowerClan\Tests\Security;

use DOMDocument;
use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regressionstests für gespeichertes XSS über BB-Codes in news_replace()
 * (Befunde H3/B01 aus dem Audit von PowerClan 2.3).
 *
 * Jede Ausgabe wird als HTML geparst: Es darf kein Element mit Event-Handler,
 * kein Link mit fremdem Schema und kein eingeschleustes Attribut entstehen.
 */
class BBCodeXSSTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function attackProvider(): array
    {
        return [
            // H3: Attribut-Ausbruch über [url=…] (Audit 04-news.mjs)
            'H3 url= Attribut-Ausbruch' => ['[url=x"] onmouseover=alert(document.domain) y=z]Fahr mit der Maus hierher[/url]'],
            // B01: Attribut-Ausbruch über [url]…[/url] (Audit sicherheit.mjs, alert 902/903)
            'B01 url Inhalt mit "]' => ['[url]x"] onmouseover=alert(902) style=display:block;padding:40px a=[/url]'],
            'B01 Variante 903' => ['[url]x"] onmouseover=alert(903) style=display:block;padding:40px a=[/url]'],
            'javascript im url-Inhalt' => ['[url]javascript:alert(document.domain)[/url]'],
            'javascript im url-Ziel' => ['[url=javascript:alert(1)]Klick[/url]'],
            'javascript mit Anführungszeichen' => ['[url="javascript:alert(1)"]Klick[/url]'],
            'javascript in Großbuchstaben' => ['[URL=JaVaScRiPt:alert(1)]Klick[/URL]'],
            'javascript mit Leerzeichen' => ['[url= javascript:alert(1)]Klick[/url]'],
            'javascript als Entity' => ['[url=&#106;avascript:alert(1)]Klick[/url]'],
            'data-URL' => ['[url=data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==]x[/url]'],
            'vbscript' => ['[url=vbscript:msgbox(1)]x[/url]'],
            'Anführungszeichen hinter gültiger Adresse' => ['[url=https://example.org/"onmouseover="alert(1)]x[/url]'],
            'Ausbruch mit Leerzeichen und Anführungszeichen' => ['[url=http://example.org" onmouseover="alert(1)]x[/url]'],
            'Ausbruch in Anführungszeichen' => ['[url="http://example.org" onmouseover="alert(1)"]x[/url]'],
            'einfache Anführungszeichen' => ["[url='http://example.org' onmouseover='alert(1)']x[/url]"],
            'spitze Klammern im Ziel' => ['[url=https://example.org/<script>alert(1)</script>]x[/url]'],
            'Backtick im Ziel' => ['[url=https://example.org/`onmouseover=alert(1)`]x[/url]'],
            'email= Attribut-Ausbruch' => ['[email=x@y.org" onmouseover=alert(1) a="]Mail[/email]'],
            'email mit Skript' => ['[email]<script>alert(1)</script>[/email]'],
            'email mit javascript' => ['[email=javascript:alert(1)//@example.org]Mail[/email]'],
            'Skript im Linktext' => ['[url=https://example.org]<script>alert(1)</script>[/url]'],
            'Bild mit onerror' => ['<img src=x onerror=alert(1)>'],
            'Skript zwischen Tags' => ['[b]<script>alert(1)</script>[/b]'],
            'verschachtelte Links' => ['[url=https://a.org]a [url=javascript:alert(1)]b[/url] c[/url]'],
            'Link im url-Inhalt' => ['[url][url=javascript:alert(1)]x[/url][/url]'],
            'Zeilenumbruch im Ziel' => ["[url=https://example.org/\" \nonmouseover=alert(1)]x[/url]"],
        ];
    }

    #[Test]
    #[DataProvider('attackProvider')]
    public function attackProducesNoActiveMarkup(string $input): void
    {
        $html = news_replace($input);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertDoesNotMatchRegularExpression('/<[^>]+\son\w+\s*=/i', $html, 'Event-Handler in einem Tag');
        $this->assertDoesNotMatchRegularExpression('/<[^>]+\]=/', $html, 'eingeschleustes Attribut');

        foreach ($this->elements($html) as $element) {
            $this->assertContains($element->tagName, ['a', 'b', 'u', 'i', 'br'], 'unerwartetes Element');
            foreach ($element->attributes ?? [] as $attribute) {
                $this->assertContains($attribute->name, ['href', 'target', 'rel'], 'unerwartetes Attribut ' . $attribute->name);
                if ($attribute->name === 'href') {
                    $this->assertMatchesRegularExpression('~^(https?://|mailto:)~i', $attribute->value);
                    $this->assertStringNotContainsString('"', $attribute->value);
                }
            }
        }
    }

    #[Test]
    public function auditVectorsStayPlainText(): void
    {
        // Genau die beiden Muster aus dem Audit bleiben vollständig als Text stehen.
        $this->assertSame(
            '[url=x&quot;] onmouseover=alert(document.domain) y=z]Fahr mit der Maus hierher[/url]',
            news_replace('[url=x"] onmouseover=alert(document.domain) y=z]Fahr mit der Maus hierher[/url]')
        );
        $this->assertSame(
            '[url]x&quot;] onmouseover=alert(902) style=display:block;padding:40px a=[/url]',
            news_replace('[url]x"] onmouseover=alert(902) style=display:block;padding:40px a=[/url]')
        );
    }

    #[Test]
    public function quoteInValidUrlIsNeverRestored(): void
    {
        // Früher machte news_replace() aus &quot;] wieder "] – das darf nie mehr passieren.
        $html = news_replace('Text "] mit [b]fett[/b] und [url="https://example.org"]Link[/url] "]');

        $this->assertStringNotContainsString('"]', $html);
        $this->assertStringContainsString('&quot;]', $html);
        $this->assertStringContainsString('<a href="https://example.org" target="_blank" rel="noopener noreferrer">Link</a>', $html);
    }

    #[Test]
    public function linksAlwaysGetNoopener(): void
    {
        $html = news_replace('[url]https://example.org[/url] [url=http://example.com]x[/url] [url]www.example.net[/url]');

        $this->assertSame(3, substr_count($html, 'rel="noopener noreferrer"'));
        $this->assertSame(3, substr_count($html, 'target="_blank"'));
    }

    /**
     * @return list<DOMElement>
     */
    private function elements(string $html): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('root');
        $this->assertInstanceOf(DOMElement::class, $root);
        $elements = [];
        foreach ($root->getElementsByTagName('*') as $element) {
            $elements[] = $element;
        }

        return $elements;
    }
}
