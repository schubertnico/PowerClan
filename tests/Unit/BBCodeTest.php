<?php

declare(strict_types=1);

namespace PowerClan\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Darstellung von News- und Berichtstexten mit BB-Codes (news_replace(), seit 2.4).
 */
class BBCodeTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function formattingProvider(): array
    {
        return [
            'fett' => ['[b]fett[/b]', '<b>fett</b>'],
            'unterstrichen' => ['[u]unter[/u]', '<u>unter</u>'],
            'kursiv' => ['[i]schräg[/i]', '<i>schräg</i>'],
            'Großbuchstaben (N8)' => ['[B]fett[/B]', '<b>fett</b>'],
            'gemischt groß/klein' => ['[B]fett[/b] [i]kursiv[/I]', '<b>fett</b> <i>kursiv</i>'],
            'verschachtelt' => ['[b][u]beides[/u][/b]', '<b><u>beides</u></b>'],
            'gleiche Tags verschachtelt' => ['[b]a [b]b[/b] c[/b]', '<b>a <b>b</b> c</b>'],
            'überkreuzt wird sauber verschachtelt' => ['[b]x[i]y[/b]z[/i]', '<b>x<i>y</i></b><i>z</i>'],
            'leeres Paar' => ['[b][/b]', '<b></b>'],
        ];
    }

    #[Test]
    #[DataProvider('formattingProvider')]
    public function formattingTagsArePaired(string $input, string $expected): void
    {
        $this->assertSame($expected, news_replace($input));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unpairedProvider(): array
    {
        return [
            // M4: ein vergessenes [/b] darf nichts dahinter fett machen
            'offenes b' => ['[b]Ich vergesse das Ende', '[b]Ich vergesse das Ende'],
            'offenes u' => ['Text [u]ohne Ende', 'Text [u]ohne Ende'],
            'offenes i' => ['[i]ohne Ende', '[i]ohne Ende'],
            'einzelnes Endtag' => ['nur Ende[/b]', 'nur Ende[/b]'],
            'Endtag vor Anfang' => ['[/b]falsch[b]', '[/b]falsch[b]'],
            'ein Paar, ein Rest' => ['[b]a[/b] [b]b', '<b>a</b> [b]b'],
            'unbekannte Tags' => ['[img]x[/img] [quote]y[/quote]', '[img]x[/img] [quote]y[/quote]'],
        ];
    }

    #[Test]
    #[DataProvider('unpairedProvider')]
    public function unpairedTagsStayText(string $input, string $expected): void
    {
        $this->assertSame($expected, news_replace($input));
    }

    #[Test]
    public function outputIsAlwaysBalanced(): void
    {
        $inputs = [
            '[b][i][u]x[/b]y[/i]z[/u]',
            '[b]a[i]b[u]c[/b]d[/u]e[/i]',
            '[u][u][u]x[/u]',
            '[i]a[/b][/i][b]',
            '[b]Fett mit [url=https://example.org]Link [i]kursiv[/b] Ende[/url] danach[/i]',
        ];
        foreach ($inputs as $input) {
            $html = news_replace($input);
            foreach (['b', 'i', 'u', 'a'] as $tag) {
                $this->assertSame(
                    preg_match_all('/<' . $tag . '[\s>]/', $html),
                    substr_count($html, '</' . $tag . '>'),
                    $tag . ' in ' . $input . ' => ' . $html
                );
            }
            $this->assertTrue($this->isWellNested($html), $input . ' => ' . $html);
        }
    }

    #[Test]
    public function urlTagCreatesLink(): void
    {
        $this->assertSame(
            '<a href="https://example.org/pfad?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">https://example.org/pfad?a=1&amp;b=2</a>',
            news_replace('[url]https://example.org/pfad?a=1&b=2[/url]')
        );
    }

    #[Test]
    public function urlWithWwwKeepsWwwInLinkText(): void
    {
        // N8: [url]www.…[/url] zeigt „www.“ weiterhin an
        $this->assertSame(
            '<a href="https://www.example.org" target="_blank" rel="noopener noreferrer">www.example.org</a>',
            news_replace('[url]www.example.org[/url]')
        );
        $this->assertStringContainsString('href="https://www.example.org/team"', news_replace('[url=www.example.org/team]Team[/url]'));
    }

    #[Test]
    public function urlWithLabelAndQuotes(): void
    {
        $expected = '<a href="https://example.org" target="_blank" rel="noopener noreferrer">Unsere Seite</a>';
        $this->assertSame($expected, news_replace('[url=https://example.org]Unsere Seite[/url]'));
        $this->assertSame($expected, news_replace('[url="https://example.org"]Unsere Seite[/url]'));
        $this->assertSame($expected, news_replace("[url='https://example.org']Unsere Seite[/url]"));
        $this->assertSame($expected, news_replace('[URL=https://example.org]Unsere Seite[/URL]'));
    }

    #[Test]
    public function urlLabelMayContainFormatting(): void
    {
        $this->assertSame(
            '<a href="https://example.org" target="_blank" rel="noopener noreferrer">Seite <b>fett</b></a>',
            news_replace('[url=https://example.org]Seite [b]fett[/b][/url]')
        );
        // Unpaariges [b] im Linktext bleibt Text und reicht nicht aus dem Link heraus
        $this->assertSame(
            '<a href="https://example.org" target="_blank" rel="noopener noreferrer">[b]Seite</a> danach[/b]',
            news_replace('[url=https://example.org][b]Seite[/url] danach[/b]')
        );
    }

    #[Test]
    public function boldAroundLinkWorks(): void
    {
        $this->assertSame(
            '<b>Siehe <a href="https://example.org" target="_blank" rel="noopener noreferrer">hier</a>!</b>',
            news_replace('[b]Siehe [url=https://example.org]hier[/url]![/b]')
        );
    }

    #[Test]
    public function emptyLabelShowsTarget(): void
    {
        $this->assertSame(
            '<a href="https://example.org" target="_blank" rel="noopener noreferrer">https://example.org</a>',
            news_replace('[url=https://example.org][/url]')
        );
    }

    #[Test]
    public function invalidUrlTargetsStayText(): void
    {
        foreach (['[url]ftp://example.org[/url]', '[url]example[/url]', '[url=/relativ]x[/url]', '[url=]x[/url]', '[url]https://[/url]'] as $input) {
            $this->assertStringNotContainsString('<a', news_replace($input), $input);
        }
    }

    #[Test]
    public function nestedLinksAreNotNested(): void
    {
        $html = news_replace('[url=https://a.org]a [url=https://b.org]b[/url] c[/url]');

        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringStartsWith('[url=https://a.org]a <a href="https://b.org"', $html);
    }

    #[Test]
    public function emailTags(): void
    {
        $this->assertSame('<a href="mailto:clan@example.org">clan@example.org</a>', news_replace('[email]clan@example.org[/email]'));
        $this->assertSame('<a href="mailto:clan@example.org">Schreib uns</a>', news_replace('[email=clan@example.org]Schreib uns[/email]'));
        $this->assertSame('<a href="mailto:clan@example.org">Mail</a>', news_replace('[EMAIL=mailto:clan@example.org]Mail[/EMAIL]'));
    }

    #[Test]
    public function invalidEmailsStayText(): void
    {
        foreach (['[email]keine-adresse[/email]', '[email=a?cc=b@example.org]x[/email]', '[email=a@b]x[/email]'] as $input) {
            $this->assertStringNotContainsString('<a', news_replace($input), $input);
        }
    }

    #[Test]
    public function mixedTagsAcrossLinkTypes(): void
    {
        $html = news_replace('[email=a@example.org]Mail [url=https://example.org]x[/url][/email]');

        // Kein Link im Link: der E-Mail-Tag bleibt Text, der innere Link entsteht
        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringContainsString('<a href="https://example.org"', $html);
    }

    #[Test]
    public function newlinesBecomeBreaks(): void
    {
        $this->assertSame("Zeile 1<br />\nZeile 2", news_replace("Zeile 1\nZeile 2"));
        $this->assertSame("<b>a<br />\nb</b>", news_replace("[b]a\nb[/b]"));
    }

    #[Test]
    public function htmlIsEscaped(): void
    {
        $this->assertSame('&lt;b&gt;kein Fett&lt;/b&gt; &amp; &quot;Zitat&quot;', news_replace('<b>kein Fett</b> & "Zitat"'));
    }

    #[Test]
    public function invalidUtf8DoesNotSwallowText(): void
    {
        $html = news_replace("Hallo \xC3 Welt [b]fett[/b]");

        $this->assertStringContainsString('Hallo', $html);
        $this->assertStringContainsString('<b>fett</b>', $html);
    }

    private function isWellNested(string $html): bool
    {
        preg_match_all('~<(/?)(a|b|i|u)\b[^>]*>~', $html, $matches, PREG_SET_ORDER);
        $stack = [];
        foreach ($matches as $match) {
            if ($match[1] === '') {
                $stack[] = $match[2];
            } elseif (array_pop($stack) !== $match[2]) {
                return false;
            }
        }

        return $stack === [];
    }
}
