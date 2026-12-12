<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Extension\Bundle;
use MarkupCarve\Carve\Extension\CodeGroup;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\Output\Element;
use MarkupCarve\Carve\Extension\Output\Text;
use MarkupCarve\Carve\Extension\SmartQuotes;
use MarkupCarve\Carve\Extension\Tabs;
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

    #[Test]
    public function testCodeGroupModeKeepsCustomStaticRenderer(): void
    {
        $definition = CodeGroup::bundle()->definitions()[0]->withBuildTimeRenderer(
            static fn (): Element => new Element('p', [], [new Text('custom-static')]),
        );
        $config = new CarveConfig(mode: 'static', renderers: ['carve.codeGroup' => ['standard' => ['mode' => 'aria']]]);
        $renderer = new CarveRenderer($config, extensions: [new Bundle([$definition])]);

        self::assertStringContainsString('<p>custom-static</p>', $renderer->render("::: code-group\n```php A\na\n```\n:::\n"));
    }

    #[Test]
    public function testTabsModeKeepsCustomStaticRenderer(): void
    {
        $definitions = Tabs::bundle()->definitions();
        $definitions[1] = $definitions[1]->withBuildTimeRenderer(
            static fn (): Element => new Element('p', [], [new Text('custom-static-tabs')]),
        );
        $config = new CarveConfig(mode: 'static', renderers: ['carve.tabs' => ['standard' => ['mode' => 'aria']]]);
        $renderer = new CarveRenderer($config, extensions: [new Bundle($definitions)]);

        self::assertStringContainsString(
            '<p>custom-static-tabs</p>',
            $renderer->render(":::: tabs\n::: tab \"One\"\nA\n:::\n::::\n"),
        );
    }

    #[Test]
    public function testDocumentTransformKeepsSmartQuoteMetadata(): void
    {
        $quotes = SmartQuotes::bundle(closeSingleQuote: '☀')->definitions()[0];
        $definition = new ExtensionDefinition(
            $quotes->name,
            $quotes->version,
            quotes: $quotes->quotes,
            documentTransform: static fn (Document $view): Document => $view,
            apostrophe: $quotes->apostrophe,
        );

        self::assertStringContainsString('don☀t', (new CarveRenderer(extensions: [$definition]))->render("don't\n"));
    }

    #[Test]
    public function testConfiguredRendererWorksInStaticMode(): void
    {
        $config = new CarveConfig(mode: 'static', renderers: ['carve.toc' => static fn (): string => '<nav>custom</nav>']);
        $extension = (new ExtensionFactory())->create('table_of_contents');

        self::assertStringContainsString('<nav>custom</nav>', (new CarveRenderer($config, extensions: [$extension]))->render("= A\n\n== B\n"));
    }

    #[Test]
    public function testConfiguredParentRendererAppliesToItsExtensionRows(): void
    {
        $config = new CarveConfig(renderers: ['carve.codeCallouts' => static fn (): string => '<p>custom</p>']);
        $extension = (new ExtensionFactory())->create('code_callouts');
        $html = (new CarveRenderer($config, extensions: [$extension]))->render("```php\nx <1>\n```\n\n<1> Item\n");

        self::assertSame(2, substr_count($html, '<p>custom</p>'));
    }

    #[Test]
    public function testExactRendererSelectionWinsOverParentRow(): void
    {
        $config = new CarveConfig(renderers: [
            'carve.codeCallouts' => static fn (): string => '<p>custom</p>',
            'carve.codeCallouts.code' => 'standard',
        ]);
        $extension = (new ExtensionFactory())->create('code_callouts');
        $html = (new CarveRenderer($config, extensions: [$extension]))->render("```php\nx <1>\n```\n\n<1> Item\n");

        self::assertSame(1, substr_count($html, '<p>custom</p>'));
        self::assertStringContainsString('class="callout"', $html);
    }
}
