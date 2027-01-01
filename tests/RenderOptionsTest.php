<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Option\Labels;
use MarkupCarve\Carve\Options;
use MarkupCarve\Tempest\CarveConfig;
use MarkupCarve\Tempest\CarveRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tempest\Cache\GenericCache;

final class RenderOptionsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, \MarkupCarve\Tempest\CarveConfig, \MarkupCarve\Carve\Options, string}>
     */
    public static function options(): iterable
    {
        $symbols = ['star' => '★'];
        $labels = new Labels(admonitionWarning: 'Warnung');

        yield 'symbols' => ['a :star: b', new CarveConfig(symbols: $symbols, cacheEnabled: true), new Options(symbols: $symbols), 'a ★ b'];
        yield 'labels' => ["::: warning\nx\n:::", new CarveConfig(labels: $labels, cacheEnabled: true), new Options(labels: $labels), 'Warnung'];
        yield 'roundtrip' => ["---\ntitle: Hi\n---\n\nx", new CarveConfig(roundtrip: true, cacheEnabled: true), new Options(roundtrip: true), '<template'];
    }

    #[Test]
    #[DataProvider('options')]
    public function testPassesARenderOptionToTheEngine(string $source, CarveConfig $config, Options $options, string $expected): void
    {
        $cache = new GenericCache(new ArrayAdapter());
        $plain = (new CarveRenderer(new CarveConfig(cacheEnabled: true), $cache))->render($source);
        $html = (new CarveRenderer($config, $cache))->render($source);

        self::assertSame(Carve::render($source), $plain);
        self::assertSame(Carve::render($source, $options), $html);
        self::assertStringNotContainsString($expected, $plain);
        self::assertStringContainsString($expected, $html);
    }
}
