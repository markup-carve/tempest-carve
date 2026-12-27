<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Tempest\CarveConfig;
use MarkupCarve\Tempest\CarveProfile;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\Mapper\CarveContent;
use PHPUnit\Framework\Attributes\Test;
use Tempest\Validation\Validator;
use Tests\Fixtures\Post;
use function Tempest\Mapper\map;

final class CarveIntegrationToolingTest extends IntegrationTestCase
{
    private string $files = __DIR__ . '/Fixtures/files';

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    private function temporaryFile(string $name, string $extension): string
    {
        return $this->temporaryFiles[] = sys_get_temp_dir() . '/tempest-carve-' . $name . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
    }

    #[Test]
    public function testRenderCommandPrintsEachFormat(): void
    {
        $this->console->call('carve:render ' . $this->files . '/table.crv')
            ->assertSuccess()
            ->assertContains('<h1>Title</h1>');
        $this->console->call('carve:render ' . $this->files . '/table.crv --format=markdown')
            ->assertSuccess()
            ->assertContains('Title');
        $this->console->call('carve:render ' . $this->files . '/table.crv --format=pdf')
            ->assertError()
            ->assertContains('Unknown format [pdf]');
        $this->console->call('carve:render ' . $this->files . '/missing.crv')
            ->assertError()
            ->assertContains('is not readable');
    }

    #[Test]
    public function testRenderCommandWritesToAFile(): void
    {
        $target = $this->temporaryFile('render', 'html');

        $this->console->call('carve:render ' . $this->files . '/table.crv --output=' . $target)->assertSuccess();

        self::assertStringContainsString('<h1>Title</h1>', (string)file_get_contents($target));
    }

    #[Test]
    public function testLintCommandReportsFindings(): void
    {
        $this->console->call('carve:lint ' . $this->files . '/habit.crv')
            ->assertError()
            ->assertContains('habit.crv:3:6  markdown-strong-double-star')
            ->assertContains('1 Carve problem(s) found.');
        $this->console->call('carve:lint ' . $this->files . '/table.crv')
            ->assertSuccess()
            ->assertContains('No Carve problems found.');
        $this->console->call('carve:lint ' . $this->files)
            ->assertError()
            ->assertContains('habit.crv');
    }

    #[Test]
    public function testLintCommandFollowsIncludesBelowARoot(): void
    {
        $root = __DIR__ . '/Fixtures/includes';

        // C2-N-085 reports an unresolved include without a resolver.
        $this->console->call('carve:lint ' . $root . '/main.crv')->assertError();
        $this->console->call('carve:lint ' . $root . '/main.crv --include-root=' . $root)
            ->assertError()
            ->assertContains('part.crv:1:1  markdown-strong-double-star');
        $this->console->call('carve:lint ' . $root . '/main.crv --include-root=' . $root . '/missing')
            ->assertError()
            ->assertContains('is not a directory');
    }

    #[Test]
    public function testLintCommandReportsAnIncludedFileOfTheDirectoryOnce(): void
    {
        $root = __DIR__ . '/Fixtures/includes';

        $this->console->call('carve:lint ' . $root . ' --include-root=' . $root)
            ->assertError()
            ->assertContains('/part.crv:1:1  markdown-strong-double-star')
            ->assertContains('1 Carve problem(s) found.');
    }

    #[Test]
    public function testFmtCommandPrintsChecksAndAlignsTables(): void
    {
        $this->console->call('carve:fmt ' . $this->files . '/table.crv --align-tables')
            ->assertSuccess()
            ->assertContains("|= a  |= bb |\n| ccc | d   |");
        $this->console->call('carve:fmt ' . $this->files . '/table.crv --check')
            // U-055 fixture now uses canonical header cells.
            ->assertSuccess();
        $this->console->call('carve:fmt ' . $this->files . '/native-table.crv --check')->assertSuccess();
        $this->console->call('carve:fmt ' . $this->files . '/native-table.crv --check --align-tables')
            ->assertError()
            ->assertContains('native-table.crv is not formatted');
        $this->console->call('carve:fmt ' . $this->files . '/table.crv --check --write')->assertInvalid();
    }

    #[Test]
    public function testFmtCommandRewritesFilesInPlace(): void
    {
        $file = $this->temporaryFile('fmt', 'crv');
        file_put_contents($file, "# T\n\ntext  \n");

        $this->console->call('carve:fmt ' . $file . ' --write')->assertSuccess();

        // C2-W-100 writes the 0.2 canonical heading marker.
        self::assertSame("= T\n\ntext\n", file_get_contents($file));
    }

    #[Test]
    public function testConvertCommandImportsMarkdownAndHtml(): void
    {
        $this->console->call('carve:convert ' . $this->files . '/page.md')
            ->assertSuccess()
            ->assertContains('*Bold*');
        $this->console->call('carve:convert ' . $this->files . '/page.html')
            ->assertSuccess()
            ->assertContains('*Bold*');
        $this->console->call('carve:convert ' . $this->files . '/table.crv')
            ->assertInvalid()
            ->assertContains('Cannot tell the input format');
        $this->console->call('carve:convert ' . $this->files . '/table.crv --from=markdown')->assertSuccess();
    }

    #[Test]
    public function testCommandsUseTheConfiguredRenderer(): void
    {
        $this->container->config(new CarveConfig(extensions: [['type' => 'wikilinks', 'url_template' => '/w/{page}']]));
        $file = $this->temporaryFile('wiki', 'crv');
        file_put_contents($file, ":wiki[Tiger Facts]\n");

        $this->console->call('carve:render ' . $file)
            ->assertSuccess()
            ->assertContains('href="/w/tiger-facts"');
    }

    #[Test]
    public function testInitializerBuildsExtensionsConfiguredByName(): void
    {
        $this->container->config(new CarveConfig(
            // C2-H-131 moves heading ids to an option; C2-X-002 accepts 0.2 extension definitions.
            headingIds: 'lower',
            extensions: ['mermaid'],
            cacheEnabled: true,
        ));
        $this->cache->fake();

        $renderer = $this->container->get(CarveRenderer::class);

        self::assertStringContainsString('class="mermaid"', $renderer->render("```mermaid\ngraph TD\n```\n"));
        self::assertStringContainsString('id="alpha"', $renderer->render('# Alpha'));
    }

    #[Test]
    public function testCasterAndSerializerRoundTripCarveContent(): void
    {
        $post = map(['title' => 'Hello', 'body' => "# Hi\n\n/there/"])->to(Post::class);
        self::assertInstanceOf(Post::class, $post);

        self::assertInstanceOf(CarveContent::class, $post->body);
        self::assertSame("# Hi\n\n/there/", $post->body->source);
        self::assertStringContainsString('<em>there</em>', (string)$post->body);
        self::assertSame(['title' => 'Hello', 'body' => "# Hi\n\n/there/"], map($post)->toArray());
    }

    #[Test]
    public function testCarveContentRendersThroughANamedRenderer(): void
    {
        $this->container->config(new CarveConfig(namedRenderers: [
            'comment' => new CarveConfig(profile: CarveProfile::Minimal),
        ]));

        $post = map(['title' => 'Hello', 'body' => "# Heading\n\n/text/"])->to(Post::class);
        self::assertInstanceOf(Post::class, $post);

        self::assertStringContainsString('<h1>Heading</h1>', $post->body->html());
        self::assertStringNotContainsString('<h1>', $post->body->html('comment'));
    }

    #[Test]
    public function testValidCarveRuleRunsThroughTheValidator(): void
    {
        $validator = $this->container->get(Validator::class);

        self::assertSame([], $validator->validateValuesForClass(Post::class, ['title' => 'x', 'body' => '/fine/']));

        $failures = $validator->validateValuesForClass(Post::class, ['title' => 'x', 'body' => "**bold**\n"]);
        self::assertArrayHasKey('body', $failures);
        self::assertStringContainsString(
            // C2-W-103 supplies the 0.2 catalog wording.
            'literal text in Carve',
            $validator->getErrorMessage($failures['body'][0]),
        );
    }
}
