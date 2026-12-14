<?php

namespace App\Tests\Unit;

use App\Support\Excerpt;
use App\Support\HtmlSanitizer;
use App\Support\QueryParams;
use App\Support\Text;
use App\Support\UrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SupportTest extends TestCase
{
    public function testExcerptDecodesEntitiesAndStripsTags(): void
    {
        self::assertSame(
            'Dia Sim, Dia Não? Custa só R$ 2,50, também & mais.',
            Excerpt::make('<p>Dia Sim, Dia N&#227;o? Custa s&#243; R$ 2,50, tamb&#233;m &amp; mais.</p>', 300),
        );
    }

    public function testExcerptIsTruncatedByCharacters(): void
    {
        self::assertSame('Não', Excerpt::make('<b>N&#227;o</b>ta', 3));
        self::assertSame('', Excerpt::make(null, 10));
    }

    public function testExcerptIsCappedAtTheStorageLength(): void
    {
        self::assertSame(Excerpt::STORAGE_LENGTH, mb_strlen((string) Excerpt::forStorage('<p>'.str_repeat('a', 1000).'</p>')));
        self::assertGreaterThanOrEqual(300, Excerpt::STORAGE_LENGTH);
        self::assertNull(Excerpt::forStorage('<div><img src="x.jpg"></div>'));
    }

    /** Muitos feeds codificam duas vezes, então decodificar uma só não basta. */
    public function testDoubleEncodedEntities(): void
    {
        self::assertSame('Sobre Flow e a crise climática', Text::decodeEntities('Sobre Flow e a crise clim&amp;aacute;tica'));
        self::assertSame('D&D: Honra entre ladrões', Text::decodeEntities('D&amp;D: Honra entre ladr&#245;es'));
        self::assertSame('climática', Excerpt::make('<p>clim&amp;aacute;tica</p>', 50));
        self::assertSame('AT&T & Cia', Text::decodeEntities('AT&T & Cia'));
        self::assertSame('', Text::decodeEntities(null));
    }

    public function testPlainTrimsAndNullsEmptyFields(): void
    {
        self::assertSame('Edney "InterNey" Souza', Text::plain('  Edney &quot;InterNey&quot; Souza '));
        self::assertNull(Text::plain('   '));
        self::assertNull(Text::plain('&#32;'));
        self::assertNull(Text::plain(null));
    }

    public function testSanitizerRemovesScriptsAndHandlers(): void
    {
        $clean = HtmlSanitizer::sanitize('<p onclick="x()">Hi</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>');

        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringContainsString('href="#"', $clean);
        self::assertStringContainsString('<p>Hi</p>', $clean);
    }

    public function testSanitizerNeutralizesCdata(): void
    {
        self::assertSame('a]]]]><![CDATA[>b', HtmlSanitizer::sanitize('a]]>b'));
    }

    #[DataProvider('urls')]
    public function testUrlValidator(string $url, bool $valid): void
    {
        self::assertSame($valid, UrlValidator::validate($url)['valid']);
    }

    public static function urls(): iterable
    {
        foreach (['https://example.com/feed', 'http://blog.example.com'] as $url) {
            yield "aceita {$url}" => [$url, true];
        }

        foreach ([
            '', 'garbage', 'ftp://example.com', 'http://localhost', 'http://127.0.0.1/x', 'http://192.168.1.1', 'http://10.0.0.5',
            'http://[::1]/x', 'http://[0:0:0:0:0:0:0:1]/', 'http://[fe80::1]/', 'http://[fc00::1]/', 'http://2130706433/',
            'http://0177.0.0.1/', 'http://0x7f.0.0.1/', 'http://169.254.169.254/latest/meta-data/', 'http://0.0.0.0/',
        ] as $url) {
            yield "recusa {$url}" => [$url, false];
        }
    }

    public function testQueryParamsTrimAndTurnBlankIntoNull(): void
    {
        self::assertSame(
            ['search' => 'bolo', 'tag' => null],
            QueryParams::all(Request::create("/?search=+bolo+&tag=%20%E2%80%8B&lista[]=x")),
        );
    }
}
