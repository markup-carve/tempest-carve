<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\CarveOptionError;
use MarkupCarve\Carve\Options;
use MarkupCarve\Tempest\CarveConfig;
use MarkupCarve\Tempest\CarveProfile;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\Mapper\CarveContent;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tempest\Cache\GenericCache;
use Tests\Fixtures\DatabaseIncludeResolver;

final class IdPrefixTest extends IntegrationTestCase
{
    /**
     * @var string
     */
    private const SOURCE = <<<'CARVE'
        = Title

        Text[^a] and </#Title>.

        {#own}
        == Own

        ::: warning "Careful"
        Body
        :::

        ::: tabs
        ::: tab "One"
        First
        :::
        ::: tab "Two"
        Second
        :::
        :::

        {#code}
        ``` php
        echo 1;
        ```

        [^a]: Note
        CARVE;

    #[Test]
    public function testTwoTextsOnOnePageShareNoId(): void
    {
        $renderer = new CarveRenderer(new CarveConfig(extensions: ['tabs', 'table_of_contents', 'tempest_highlight']));

        self::assertNotSame([], self::duplicateIds($renderer->render(self::SOURCE) . $renderer->render(self::SOURCE)));

        $page = $renderer->render(self::SOURCE, idPrefix: 'a-') . $renderer->render(self::SOURCE, idPrefix: 'b-');
        self::assertReferencesResolve($page);
        foreach (['Title', 'own', 'fn1', 'fnref1', 'tabs-1-0', 'code'] as $id) {
            self::assertStringContainsString(' id="a-' . $id . '"', $page);
            self::assertStringContainsString(' id="b-' . $id . '"', $page);
        }
    }

    #[Test]
    public function testComponentTakesAnIdPrefix(): void
    {
        $page = $this->view->render(
            '<x-carve :content="$document" id-prefix="a-" /><x-carve :content="$document" :id-prefix="$prefix" />',
            document: self::SOURCE,
            prefix: 'b-',
        );

        self::assertReferencesResolve($page);
        self::assertStringContainsString(' id="a-Title"', $page);
        self::assertStringContainsString(' id="b-Title"', $page);
        self::assertStringNotContainsString('id-prefix', $page);
        self::assertStringContainsString(
            CarveRenderer::safe()->render(self::SOURCE),
            $this->view->render('<x-carve :content="$document" />', document: self::SOURCE),
        );
    }

    #[Test]
    public function testComponentIgnoresAPageVariableOfTheSameName(): void
    {
        $html = $this->view->render('<x-carve content="= Title" /><x-carve content="= Title" id-prefix="" />', idPrefix: 'page-');

        self::assertSame(2, substr_count($html, ' id="Title"'));
    }

    #[Test]
    public function testEveryHtmlMethodTakesThePrefixOfTheCallOrTheConfiguration(): void
    {
        $plain = new CarveRenderer(includeResolver: new DatabaseIncludeResolver());
        $configured = new CarveRenderer(new CarveConfig(idPrefix: 'p-'), includeResolver: new DatabaseIncludeResolver());
        $expected = Carve::render(self::SOURCE, new Options(idPrefix: 'p-'));

        foreach ([[$plain, 'p-'], [$plain->withIdPrefix('p-'), null], [$configured, null]] as [$renderer, $prefix]) {
            self::assertSame($expected, $renderer->render(self::SOURCE, idPrefix: $prefix));
            self::assertSame($expected, $renderer->renderHtml(self::SOURCE, idPrefix: $prefix));
            self::assertSame($expected, $renderer->renderWithReport(self::SOURCE, idPrefix: $prefix)->html);
            self::assertSame($expected, $renderer->renderIncluded(self::SOURCE, idPrefix: $prefix)->html);
        }
        self::assertSame($plain->render(self::SOURCE), $configured->render(self::SOURCE, idPrefix: ''));
        self::assertSame($plain->render(self::SOURCE), $plain->withIdPrefix('p-')->withIdPrefix('')->render(self::SOURCE));
    }

    #[Test]
    public function testWithIdPrefixReachesNamedRenderers(): void
    {
        $renderer = new CarveRenderer(namedRenderers: ['short' => new CarveRenderer(new CarveConfig(profile: CarveProfile::Article))]);

        self::assertStringContainsString(' id="p-Title"', $renderer->withIdPrefix('p-')->named('short')->render('= Title'));
        self::assertStringContainsString(' id="Title"', $renderer->named('short')->render('= Title'));
    }

    #[Test]
    public function testModelPropertyTakesAnIdPrefix(): void
    {
        $content = new CarveContent('= Title');

        self::assertStringContainsString(' id="Title"', $content->html());
        self::assertStringContainsString(' id="a-Title"', $content->html(idPrefix: 'a-'));
        self::assertStringContainsString(' id="b-Title"', $content->html(idPrefix: 'b-'));
        self::assertStringContainsString(' id="Title"', $content->html());
    }

    #[Test]
    public function testThePrefixIsPartOfTheCacheKey(): void
    {
        $adapter = new ArrayAdapter();
        $renderer = new CarveRenderer(new CarveConfig(cacheEnabled: true), new GenericCache($adapter), includeResolver: new DatabaseIncludeResolver());

        foreach (['', 'a-', 'b-', 'a-'] as $prefix) {
            self::assertStringContainsString(' id="' . $prefix . 'Title"', $renderer->render('= Title', idPrefix: $prefix));
            self::assertStringContainsString(' id="' . $prefix . 'Title"', $renderer->withIdPrefix($prefix)->render('= Title'));
            self::assertStringContainsString(' id="' . $prefix . 'Title"', $renderer->renderIncluded('= Title', idPrefix: $prefix)->html);
        }
        self::assertCount(6, $adapter->getValues());
    }

    #[Test]
    public function testThePrefixLeavesTheOtherOutputsUnchanged(): void
    {
        $plain = CarveRenderer::safe();
        $prefixed = CarveRenderer::safe(new CarveConfig(idPrefix: 'a-'));

        self::assertSame($plain->renderMarkdown(self::SOURCE), $prefixed->renderMarkdown(self::SOURCE));
        self::assertSame($plain->renderPlainText(self::SOURCE), $prefixed->renderPlainText(self::SOURCE));
        self::assertSame($plain->renderAnsi(self::SOURCE), $prefixed->renderAnsi(self::SOURCE));
    }

    #[Test]
    public function testAnInvalidPrefixInTheConfigurationFailsAtStartup(): void
    {
        $this->expectException(CarveOptionError::class);
        $this->expectExceptionMessage('idPrefix');

        new CarveRenderer(new CarveConfig(idPrefix: 'a b'));
    }

    #[Test]
    public function testAnInvalidPrefixOfACallIsRefused(): void
    {
        $this->expectException(CarveOptionError::class);
        $this->expectExceptionMessage('idPrefix');

        CarveRenderer::safe()->render('= Title', idPrefix: 'a b');
    }

    #[Test]
    public function testAPrefixThatIsNoTextIsRefusedTheSameWayWithACache(): void
    {
        $cached = new CarveRenderer(new CarveConfig(cacheEnabled: true), new GenericCache(new ArrayAdapter()));
        $refused = 0;
        foreach ([$cached->render(...), (new CarveContent('= Title'))->html(...)] as $render) {
            try {
                $render(...($refused === 0 ? ['= Title'] : []), idPrefix: "\xff");
            } catch (CarveOptionError) {
                $refused++;
            }
        }

        self::assertSame(2, $refused);
    }

    /**
     * @return list<string>
     */
    private static function duplicateIds(string $html): array
    {
        preg_match_all('/ id="([^"]*)"/', $html, $ids);

        return array_keys(array_filter(array_count_values($ids[1]), static fn (int $count): bool => $count > 1));
    }

    private static function assertReferencesResolve(string $html): void
    {
        self::assertSame([], self::duplicateIds($html));
        preg_match_all('/ id="([^"]*)"/', $html, $ids);
        preg_match_all('/ (?:href="#|for="|aria-labelledby="|aria-controls="|aria-describedby=")([^"]+)"/', $html, $references);
        self::assertNotSame([], $references[1]);
        self::assertSame([], array_values(array_diff($references[1], $ids[1])));
    }
}
