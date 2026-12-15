<?php

namespace App\Tests\Unit;

use App\Support\SiteMatcher;
use PHPUnit\Framework\TestCase;

final class SiteMatcherTest extends TestCase
{
    public function testHostIgnoresSchemeWwwPortAndCase(): void
    {
        foreach (['https://www.Example.com/blog', 'http://example.com:8080', 'example.com', 'https://example.com./'] as $url) {
            self::assertSame('example.com', SiteMatcher::host($url), $url);
        }

        self::assertNull(SiteMatcher::host(''));
        self::assertNull(SiteMatcher::host('https://'));
    }

    public function testASingleSiteOnTheHostMatchesAnyPage(): void
    {
        $sites = [1 => 'https://outro.com', 2 => 'https://example.com/blog'];

        self::assertSame(2, SiteMatcher::best($sites, 'https://www.example.com/sobre'));
        self::assertNull(SiteMatcher::best($sites, 'https://nada.com/'));
        self::assertNull(SiteMatcher::best($sites, 'https://exemplo.com.example.com/'));
    }

    public function testSitesSharingAHostUseTheLongestPath(): void
    {
        $sites = [1 => 'https://example.com', 2 => 'https://example.com/ana/', 3 => 'https://example.com/ana-maria'];

        self::assertSame(2, SiteMatcher::best($sites, 'https://example.com/ana/post-1'));
        self::assertSame(3, SiteMatcher::best($sites, 'https://example.com/ana-maria'));
        self::assertSame(1, SiteMatcher::best($sites, 'https://example.com/bruno'));
        self::assertNull(SiteMatcher::best([2 => 'https://example.com/ana', 3 => 'https://example.com/bia'], 'https://example.com/'));
    }
}
