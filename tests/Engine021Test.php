<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use MarkupCarve\Carve\Extension\CodeGroup;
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

    #[Test]
    public function testConfiguredAriaCodeGroupRemainAvailable(): void
    {
        $config = new CarveConfig(renderers: ['carve.codeGroup' => ['standard' => ['mode' => 'aria']]]);
        $extension = (new ExtensionFactory())->create('code_group');
        $renderer = new CarveRenderer($config, extensions: [$extension]);

        self::assertStringContainsString(
            'role="tablist"',
            $renderer->render("::: code-group\n```php A\na\n```\n:::\n"),
        );
    }

    #[Test]
    public function testAriaCodeGroupKeepsItsConfiguredWrapperClass(): void
    {
        $config = new CarveConfig(renderers: ['carve.codeGroup' => ['standard' => ['mode' => 'aria']]]);
        $extension = (new ExtensionFactory())->create(['type' => 'code_group', 'wrapper_class' => 'my-wrap']);
        $renderer = new CarveRenderer($config, extensions: [$extension]);

        $html = $renderer->render("::: code-group\n```php A\na\n```\n:::\n");
        self::assertStringContainsString('role="tablist"', $html);
        self::assertStringContainsString('class="my-wrap"', $html);
    }

    #[Test]
    public function testUnknownUrlPolicyKeysAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CarveRenderer::safe(new CarveConfig(urlPolicy: ['dney' => ['https']]))->render('[x](https://example.com)');
    }

    #[Test]
    public function testAriaModeKeepsDirectBundleOptionsAndHighlighter(): void
    {
        $config = new CarveConfig(renderers: ['carve.codeGroup' => ['standard' => ['mode' => 'aria']]]);
        $extension = CodeGroup::bundle(
            wrapperClass: 'direct-wrap',
            highlighter: static fn (string $code, ?string $language): string => '<b>custom</b>',
        );
        $renderer = new CarveRenderer($config, extensions: [$extension]);

        $html = $renderer->render("::: code-group\n```php A\na\n```\n:::\n");
        self::assertStringContainsString('role="tablist"', $html);
        self::assertStringContainsString('class="direct-wrap"', $html);
        self::assertStringContainsString('<b>custom</b>', $html);
    }
}
