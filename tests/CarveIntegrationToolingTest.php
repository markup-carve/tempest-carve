<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Carve\Ast\Enum\BlockExtensionForm;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\Matcher;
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

    private ?string $temporaryDirectory = null;

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if ($this->temporaryDirectory !== null) {
            rmdir($this->temporaryDirectory);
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
    public function testConvertCommandReportsLossesOnStandardError(): void
    {
        $file = $this->temporaryFile('loss', 'html');
        file_put_contents($file, "<p>a</p>\n<p>\u{e9}<iframe src=\"x\"></iframe></p>");

        [$code, $output, $errors] = $this->convert($file);
        self::assertSame(0, $code, $errors);
        self::assertSame("a\n\n\u{e9}\n", $output);
        self::assertStringContainsString($file . ':2:5  import-element-dropped  ', $errors);

        // The Markdown importer assesses every node, which is no loss.
        self::assertSame('', $this->convert($this->files . '/page.md')[2]);
    }

    /**
     * @return array{int, string, string}
     */
    private function convert(string $file): array
    {
        $process = proc_open(
            [PHP_BINARY, 'vendor/bin/tempest', 'carve:convert', $file],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__),
        );
        self::assertIsResource($process);
        $output = (string)stream_get_contents($pipes[1]);
        $errors = (string)stream_get_contents($pipes[2]);

        return [proc_close($process), $output, $errors];
    }

    #[Test]
    public function testFmtCommandNamesEachFileItCannotFormatAndContinues(): void
    {
        // The engine refuses two extensions of one name in every format call.
        $extension = new ExtensionDefinition('tests.twice', '1', matcher: new Matcher(BlockExtensionForm::Fence, 'twice'));
        $this->container->config(new CarveConfig(extensions: [$extension, $extension]));
        $directory = $this->temporaryDirectory = sys_get_temp_dir() . '/tempest-carve-fmt-' . bin2hex(random_bytes(6));
        mkdir($directory);
        foreach (['a', 'b'] as $name) {
            $file = $this->temporaryFiles[] = $directory . '/' . $name . '.crv';
            file_put_contents($file, "# T\n");
        }

        $this->console->call('carve:fmt ' . $directory . ' --write')
            ->assertError()
            ->assertContains('a.crv] could not be formatted: ')
            ->assertContains('b.crv] could not be formatted: ');

        self::assertSame("# T\n", file_get_contents($directory . '/a.crv'));
    }

    #[Test]
    public function testConvertCommandNamesOnlyKnownPositions(): void
    {
        $file = $this->temporaryFile('denied', 'md');
        file_put_contents($file, "Title\n\n[doc](file:notes)\n");
        self::assertStringContainsString($file . '  import-destination-denied  ', $this->convert($file)[2]);

        // Markdown ends a line at a lone carriage return, which Carve positions do not.
        file_put_contents($file, "Title\r\r~~~php test\rsource\r~~~\r");
        self::assertStringContainsString($file . ':3  ', $this->convert($file)[2]);
    }

    #[Test]
    public function testConvertCommandEscapesControlCharactersOfTheDocument(): void
    {
        $file = $this->temporaryFile('escape', 'html');
        file_put_contents($file, "<p on\x1b]0;x\x07=x>a</p>");

        $errors = $this->convert($file)[2];
        self::assertStringContainsString('\\x1B]0;x\\x07', $errors);
        self::assertStringNotContainsString("\x1b", $errors);
    }

    #[Test]
    public function testFmtCommandSkipsAnUnreadableDirectory(): void
    {
        $directory = $this->temporaryDirectory = sys_get_temp_dir() . '/tempest-carve-dir-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $locked = $directory . '/locked';
        mkdir($locked, 0);
        if (is_readable($locked)) {
            rmdir($locked);
            self::markTestSkipped('The user reads every directory.');
        }
        $file = $this->temporaryFiles[] = $directory . '/z.crv';
        file_put_contents($file, "# T\n");

        try {
            $this->console->call('carve:fmt ' . $directory . ' --write')
                ->assertError()
                ->assertContains('locked]: not readable');
        } finally {
            rmdir($locked);
        }

        self::assertSame("= T\n", file_get_contents($file));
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
