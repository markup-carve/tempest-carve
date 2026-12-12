<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Tempest\CarveConfig;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\ExtensionFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Engine021Test extends TestCase
{
    #[Test]
    public function testTheHostRendersTheNewArrowContract(): void
    {
        $source = "a <=> b\n\n---> <--- <---> ===> <=== <===>\n";

        self::assertSame(
            "<p>a &lt;=&gt; b</p>\n<p>⟶ ⟵ ⟷ ⟹ ⟸ ⟺</p>",
            CarveRenderer::safe()->render($source),
        );
    }

    #[Test]
    public function testConfiguredAriaTabsRemainAvailable(): void
    {
        $config = new CarveConfig(renderers: ['carve.tabs' => ['standard' => ['mode' => 'aria']]]);
        $extension = (new ExtensionFactory())->create('tabs');
        $renderer = new CarveRenderer($config, extensions: [$extension]);

        self::assertStringContainsString(
            'role="tablist"',
            $renderer->render(":::: tabs\n::: tab \"One\"\nA\n:::\n::::\n"),
        );
    }
}
