<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use Closure;
use Composer\InstalledVersions;
use InvalidArgumentException;
use MarkupCarve\Carve\Ast\Node as TypedNode;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\CarveRenderError;
use MarkupCarve\Carve\Diagnostics\Channel;
use MarkupCarve\Carve\Diagnostics\Diagnostic;
use MarkupCarve\Carve\Extension\Bundle;
use MarkupCarve\Carve\Extension\DocumentTransform;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\ExtensionProvider;
use MarkupCarve\Carve\Extension\Output\OutputNode;
use MarkupCarve\Carve\Extension\Output\Raw;
use MarkupCarve\Carve\Extension\RenderHost;
use MarkupCarve\Carve\Extension\Tabs;
use MarkupCarve\Carve\Extension\TabsMode;
use MarkupCarve\Carve\Import\ImportResult;
use MarkupCarve\Carve\Include\IncludeDependency;
use MarkupCarve\Carve\Include\IncludeRequest;
use MarkupCarve\Carve\Include\IncludeResolver;
use MarkupCarve\Carve\Include\IncludeResponse;
use MarkupCarve\Carve\Option\HeadingIds;
use MarkupCarve\Carve\Option\ImportFormat;
use MarkupCarve\Carve\Option\Includes;
use MarkupCarve\Carve\Option\OptionDefault;
use MarkupCarve\Carve\Option\PhpImport;
use MarkupCarve\Carve\Option\Renderers;
use MarkupCarve\Carve\Option\RenderMode;
use MarkupCarve\Carve\Option\RenderProfile;
use MarkupCarve\Carve\Option\SoftBreak;
use MarkupCarve\Carve\Option\StandardRenderer;
use MarkupCarve\Carve\Option\UrlPolicy;
use MarkupCarve\Carve\Options;
use MarkupCarve\Carve\Output\WriterRegistry;
use MarkupCarve\Carve\RenderResult;
use MarkupCarve\Tempest\Highlight\TempestHighlightExtension;
use MarkupCarve\Tempest\Internal\DiagnosticPositions;
use MarkupCarve\Tempest\Internal\OutputFormat;
use Tempest\Cache\Cache;
use Throwable;
use UnexpectedValueException;

final class CarveRenderer
{
    /**
     * @var string
     */
    private const CACHE_SCHEMA = '5';

    /**
     * @var list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider>
     */
    private array $extensions;

    /**
     * @var array<string, self>
     */
    private array $namedRenderers;

    /**
     * @var array<int, string>
     */
    private array $extensionKeys;

    private readonly WriterRegistry $writers;

    private readonly string $configurationFingerprint;

    private string $idPrefix;

    /**
     * @param \MarkupCarve\Tempest\CarveConfig $config
     * @param \Tempest\Cache\Cache|null $cache
     * @param iterable<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider>|null $extensions Null
     *   takes them from the configuration, which then must not name an extension class.
     * @param array<string, self> $namedRenderers
     * @param \MarkupCarve\Carve\Include\IncludeResolver|null $includeResolver
     * @param array<int, string> $extensionKeys
     */
    public function __construct(
        private readonly CarveConfig $config = new CarveConfig(),
        private readonly ?Cache $cache = null,
        ?iterable $extensions = null,
        array $namedRenderers = [],
        private readonly ?IncludeResolver $includeResolver = null,
        array $extensionKeys = [],
    ) {
        if ($extensions === null) {
            [$extensions, $extensionKeys] = (new ExtensionFactory())->resolve($config->extensions);
        }
        $this->extensions = array_values([...$extensions]);
        $this->namedRenderers = $namedRenderers;
        $this->extensionKeys = $extensionKeys;
        $this->writers = Carve::writers();
        foreach ($config->writers as $writer) {
            $this->writers->register($writer);
        }
        $this->configurationFingerprint = $this->configurationFingerprint();
        $this->idPrefix = $config->idPrefix;
        // Unknown lint rule ids and a bad id prefix fail at startup, like unknown extension names.
        new Options(rules: $config->lintRules, idPrefix: $config->idPrefix);
    }

    /**
     * @param \MarkupCarve\Tempest\CarveConfig|null $config
     * @param \Tempest\Cache\Cache|null $cache
     * @param iterable<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider>|null $extensions Null
     *   takes them from the configuration, which then must not name an extension class.
     * @param array<string, self> $namedRenderers
     * @param \MarkupCarve\Carve\Include\IncludeResolver|null $includeResolver
     */
    public static function safe(
        ?CarveConfig $config = null,
        ?Cache $cache = null,
        ?iterable $extensions = null,
        array $namedRenderers = [],
        ?IncludeResolver $includeResolver = null,
    ): self {
        return new self($config ?? new CarveConfig(), $cache, $extensions, $namedRenderers, $includeResolver);
    }

    /**
     * `$idPrefix` goes in front of every id and in-page link of the HTML; give each text of a page its own. Null takes
     * the configured one.
     */
    public function render(string $source, CarveProfile|string|null $profile = null, ?string $idPrefix = null): string
    {
        return $this->renderHtml($source, $profile, $idPrefix);
    }

    public function renderHtml(string $source, CarveProfile|string|null $profile = null, ?string $idPrefix = null): string
    {
        return $this->renderOutput(OutputFormat::Html, $source, $profile, $idPrefix ?? $this->idPrefix);
    }

    public function renderMarkdown(string $source, CarveProfile|string|null $profile = null): string
    {
        return $this->renderOutput(OutputFormat::Markdown, $source, $profile);
    }

    public function renderPlainText(string $source, CarveProfile|string|null $profile = null): string
    {
        return $this->renderOutput(OutputFormat::Plain, $source, $profile);
    }

    public function renderAnsi(string $source, CarveProfile|string|null $profile = null): string
    {
        return $this->renderOutput(OutputFormat::Ansi, $source, $profile);
    }

    public function named(string $name): self
    {
        return $this->namedRenderers[$name]
            ?? throw new InvalidArgumentException(sprintf('Unknown Carve renderer %s.', $name));
    }

    /**
     * A renderer that uses the prefix where a call gives none, its named renderers included.
     */
    public function withIdPrefix(string $idPrefix): self
    {
        $renderer = clone $this;
        $renderer->idPrefix = $idPrefix;
        foreach ($this->namedRenderers as $name => $named) {
            $renderer->namedRenderers[$name] = $named->withIdPrefix($idPrefix);
        }

        return $renderer;
    }

    public function renderIncluded(
        string $source,
        ?IncludeOptions $options = null,
        CarveProfile|string|null $profile = null,
        ?string $idPrefix = null,
    ): IncludeRenderResult {
        if ($this->includeResolver === null) {
            throw new InvalidArgumentException('No Carve include resolver is configured.');
        }
        $options ??= new IncludeOptions();
        $idPrefix ??= $this->idPrefix;
        if ($options->resolverCallLimit < 0 || $options->resolverCallLimit > 1000) {
            throw new InvalidArgumentException('The include resolverCallLimit must be between 0 and 1000, the maximum Carve allows per document.');
        }
        $keyProvider = $this->cache !== null && $this->config->cacheEnabled && $this->includeResolver instanceof IncludeCacheKeyProvider
            ? $this->includeResolver
            : null;
        $resolverKeyBefore = $keyProvider?->includeCacheKey([]);
        $includeSources = [];
        $resolver = $this->capturingResolver($this->includeResolver, $includeSources);
        $includes = new Includes($resolver, $options->currentPath, $options->depthLimit, $options->byteBudget, $options->warningLimit, $options->resolverCallLimit);
        $engineOptions = $this->options($profile, $includes, idPrefix: $idPrefix);
        $parsed = Carve::parseWithDiagnostics($source, new Options(
            extensions: $this->htmlExtensions(),
            headingIds: HeadingIds::from($this->config->headingIds),
            includes: $includes,
        ));
        $dependencies = array_values(array_map(
            static fn (IncludeDependency $entry): array => [
                'target' => $entry->file ?? $entry->path,
                'resolved' => $entry->read,
            ],
            Carve::includeDependencies($parsed->tree),
        ));
        $render = fn (): RenderResult => $this->renderEngine($parsed->tree, $engineOptions);
        $renderResult = null;
        if ($this->cache !== null && $keyProvider !== null) {
            $resolverKeyAfter = $keyProvider->includeCacheKey($dependencies);
            if ($resolverKeyBefore === $resolverKeyAfter) {
                $context = json_encode([
                    self::CACHE_SCHEMA, $this->configurationFingerprint, $resolverKeyAfter,
                    $dependencies, $options, $profile instanceof CarveProfile ? $profile->value : $profile, bin2hex($idPrefix),
                ], JSON_THROW_ON_ERROR);
                $key = 'tempest-carve.include.' . hash('sha256', $context . "\0" . $source);
                $cached = $this->cache->resolve($key, $render, $this->config->cacheExpiration);
                if ($cached instanceof RenderResult) {
                    $renderResult = $cached;
                } else {
                    $this->cache->remove($key);
                }
            }
        }
        $renderResult ??= $render();
        $positions = new DiagnosticPositions($source, $includeSources);

        return new IncludeRenderResult(
            $renderResult->html,
            array_values(array_map(
                fn (Diagnostic $d): array => $this->diagnosticArray($d, $positions),
                [...$parsed->diagnostics, ...$renderResult->diagnostics],
            )),
            $dependencies,
            $parsed->suppressedDiagnostics + $renderResult->suppressedDiagnostics,
        );
    }

    public function renderWithReport(
        string $source,
        bool $strictLosses = false,
        int $maxRenderLosses = 100,
        CarveProfile|string|null $profile = null,
        ?string $idPrefix = null,
    ): RenderReport {
        $maxRenderLosses = max(0, $maxRenderLosses);
        $options = $this->options(
            $profile,
            strictLosses: $strictLosses,
            maxLosses: $strictLosses ? OptionDefault::Unset : PHP_INT_MAX,
            idPrefix: $idPrefix ?? $this->idPrefix,
        );
        $result = $this->renderEngine($source, $options);
        $positions = new DiagnosticPositions($source);
        $parse = [];
        $violations = [];
        $losses = [];
        $totalLosses = 0;
        foreach ($result->diagnostics as $diagnostic) {
            if ($diagnostic->channel !== Channel::RenderLoss) {
                $parse[] = $this->diagnosticArray($diagnostic, $positions);

                continue;
            }
            $violation = str_starts_with($diagnostic->code->value, 'profile-');
            $retained = $totalLosses++ < $maxRenderLosses;
            if (!$violation && !$retained) {
                continue;
            }
            $row = $this->diagnosticArray($diagnostic, $positions);
            if ($violation) {
                $violations[] = $row;
            }
            if ($retained) {
                $losses[] = $row;
            }
        }

        return new RenderReport($result->html, $parse, $violations, $losses, $totalLosses, $totalLosses > $maxRenderLosses);
    }

    /**
     * @return list<\MarkupCarve\Tempest\LintFinding>
     */
    public function lint(string $source): array
    {
        return $this->lintFindings(Carve::lint($source, $this->lintOptions()), $source);
    }

    /**
     * @param string $source
     * @param string|null $sourcePath
     * @param \MarkupCarve\Carve\Include\IncludeResolver|null $resolver
     *
     * @throws \InvalidArgumentException
     *
     * @return list<\MarkupCarve\Tempest\LintFinding>
     */
    public function lintIncluded(
        string $source,
        ?string $sourcePath = null,
        ?IncludeResolver $resolver = null,
    ): array {
        $resolver ??= $this->includeResolver
            ?? throw new InvalidArgumentException('No Carve include resolver is configured.');
        $includeSources = [];
        $options = $this->lintOptions(includes: new Includes($this->capturingResolver($resolver, $includeSources), $sourcePath));

        return $this->lintFindings(Carve::lint($source, $options), $source, $includeSources);
    }

    private function lintOptions(?Includes $includes = null): Options
    {
        return new Options(
            extensions: $this->extensions,
            headingIds: HeadingIds::from($this->config->headingIds),
            includes: $includes ?? OptionDefault::Unset,
            rules: $this->config->lintRules,
        );
    }

    public function format(string $source, bool $alignTables = false): string
    {
        return Carve::format($source, new Options(alignTables: $alignTables, extensions: $this->extensions));
    }

    /**
     * Reads GitHub Flavored Markdown, as the 0.1 importer did; the engine's `markdown` format is CommonMark only.
     */
    public function fromMarkdown(string $source): string
    {
        return $this->import($source, ImportFormat::Gfm)->source;
    }

    public function fromHtml(string $source): string
    {
        return $this->import($source, ImportFormat::Html)->source;
    }

    /**
     * The converted source with the importer's diagnostics: `render-loss` entries name dropped or changed content, and a
     * Markdown import also assesses every node it read.
     */
    public function import(string $source, ImportFormat $format): ImportResult
    {
        return Carve::importDocument($source, host: new PhpImport($format));
    }

    private function renderOutput(OutputFormat $output, string $source, CarveProfile|string|null $profile, string $idPrefix = ''): string
    {
        $render = function () use ($output, $source, $profile, $idPrefix): string {
            $options = $this->options($profile, idPrefix: $idPrefix);
            if ($output === OutputFormat::Html) {
                return $this->renderEngine($source, $options)->html;
            }
            $target = $output === OutputFormat::Plain
                ? ($this->writers->has('text') ? 'text' : 'plain')
                : $output->value;
            if (!$this->writers->has($target)) {
                throw new InvalidArgumentException(sprintf('%s writer not available yet in Carve.', ucfirst($target)));
            }

            $writerOptions = $target === 'text' ? $options : new Options(
                profile: $options->profile,
                extensions: $this->extensions,
                smartTypography: $this->config->smartTypography,
                urlPolicy: $this->urlPolicy(),
                headingShift: $target === 'markdown' ? $options->headingShift : OptionDefault::Unset,
            );

            return Carve::writeTo($target, Carve::parse($source, new Options(
                extensions: $this->extensions,
                headingIds: HeadingIds::from($this->config->headingIds),
            )), $writerOptions, $this->writers);
        };
        if (!$this->config->cacheEnabled || $this->cache === null) {
            return $render();
        }
        $key = $this->cacheKey($output, $source, $profile, $idPrefix);
        $value = $this->cache->resolve($key, $render, $this->config->cacheExpiration);
        if (is_string($value)) {
            return $value;
        }
        $this->cache->remove($key);
        $value = $this->cache->resolve($key, $render, $this->config->cacheExpiration);
        if (!is_string($value)) {
            throw new UnexpectedValueException('The configured Tempest cache did not return a string render result.');
        }

        return $value;
    }

    /**
     * @param \MarkupCarve\Carve\Ast\Node\Document|string $source
     * @param \MarkupCarve\Carve\Options $options
     *
     * @throws \MarkupCarve\Carve\CarveRenderError
     */
    private function renderEngine(Document|string $source, Options $options): RenderResult
    {
        [, $transforms] = self::orderedExtensions($this->htmlExtensions());
        $result = Carve::renderWithDocumentTransforms($source, $transforms, $options);
        if ($options->strictLosses) {
            $losses = array_values(array_filter($result->diagnostics, static fn (Diagnostic $d): bool => $d->channel === Channel::RenderLoss));
            if ($losses !== []) {
                throw new CarveRenderError($losses);
            }
        }

        return $result;
    }

    /**
     * Keep the provider's direct Carve path while this renderer uses the code hook.
     *
     * @return list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider>
     */
    private function htmlExtensions(): array
    {
        return array_values(array_filter(
            $this->extensions,
            static fn (ExtensionDefinition|ExtensionProvider $extension): bool => !$extension instanceof TempestHighlightExtension,
        ));
    }

    /**
     * @param array<mixed> $extensions
     *
     * @return array{array<\MarkupCarve\Carve\Extension\ExtensionDefinition>, array<\MarkupCarve\Carve\Extension\DocumentTransform>}
     */
    private static function orderedExtensions(array $extensions): array
    {
        $definitions = [];
        $transforms = [];
        foreach ($extensions as $extension) {
            $entries = $extension instanceof ExtensionProvider ? $extension->definitions() : [$extension];
            foreach ($entries as $entry) {
                if (!$entry instanceof ExtensionDefinition) {
                    continue;
                }
                if ($entry->documentTransform !== null) {
                    $transforms[] = new DocumentTransform($entry->name, $entry->documentTransform);
                    $entry = new ExtensionDefinition(
                        $entry->name,
                        $entry->version,
                        $entry->slots,
                        $entry->matcher,
                        $entry->parent,
                        $entry->transform,
                        $entry->renderer,
                        $entry->buildTimeRenderer,
                        $entry->semanticKeys,
                        $entry->quotes,
                        exporters: $entry->exporters,
                        apostrophe: $entry->apostrophe,
                        trustedRaw: $entry->trustedRaw,
                    );
                }
                $definitions[] = $entry;
            }
            if ($extension instanceof Bundle) {
                array_push($transforms, ...$extension->transforms());
            }
        }

        return [$definitions, $transforms];
    }

    private function options(
        CarveProfile|string|null $profile,
        ?Includes $includes = null,
        bool $strictLosses = false,
        OptionDefault|int $maxLosses = OptionDefault::Unset,
        string $idPrefix = '',
    ): Options {
        $codeBlockRenderer = null;
        $headingShift = 0;
        foreach ($this->extensions as $extension) {
            if ($extension instanceof TempestHighlightExtension) {
                $codeBlockRenderer = $extension->renderCodeBlock(...);
            }
            if ($extension instanceof HeadingShiftExtension) {
                $headingShift = min(5, $headingShift + $extension->shift);
            }
        }
        [$definitions] = self::orderedExtensions($this->htmlExtensions());
        $codeGroupRenderer = $this->config->renderers['carve.codeGroup'] ?? null;
        if (is_array($codeGroupRenderer)) {
            if (!isset($codeGroupRenderer['standard']['mode']) || count($codeGroupRenderer['standard']) !== 1) {
                throw new InvalidArgumentException('Unsupported renderer options for carve.codeGroup.');
            }
            $mode = TabsMode::from($codeGroupRenderer['standard']['mode']);
            foreach ($definitions as $index => $definition) {
                if ($definition->name === 'carve.codeGroup') {
                    $definitions[$index] = CodeGroupMode::apply($definition, $mode);
                }
            }
        }
        $definitions = $this->configuredDefinitions(array_values($definitions));
        $renderers = [];
        foreach ($definitions as $extension) {
            if (($extension->name === 'carve.toc' || $extension->name === 'carve.tocPlacement') && $extension->renderer === null) {
                $renderers[$extension->name] = new StandardRenderer();
            }
        }
        foreach ($this->config->renderers as $name => $renderer) {
            if (($name === 'carve.tabs' || $name === 'carve.codeGroup') && is_array($renderer)) {
                continue;
            }
            if (is_array($renderer)) {
                throw new InvalidArgumentException('Unsupported renderer options for ' . $name . '. Configure its typed extension bundle.');
            }
            if ($renderer === 'standard') {
                $renderers[$name] = new StandardRenderer();
            } elseif ($renderer instanceof Closure) {
                continue;
            } else {
                throw new InvalidArgumentException('Unsupported renderer for ' . $name . '. Configure its typed extension bundle.');
            }
        }

        return new Options(
            profile: RenderProfile::from($profile instanceof CarveProfile ? $profile->value : ($profile ?? $this->config->profileName())),
            smartTypography: $this->config->smartTypography,
            softBreak: SoftBreak::from($this->config->softBreakMode),
            sourceLines: $this->config->sourceLines,
            headingIds: HeadingIds::from($this->config->headingIds),
            mode: RenderMode::from($this->config->mode),
            sections: $this->config->sections,
            rawHtml: $this->config->rawHtml,
            extensions: $definitions,
            includes: $includes,
            urlPolicy: $this->urlPolicy(),
            codeBlockRenderer: $codeBlockRenderer,
            headingShift: $headingShift,
            renderers: new Renderers($renderers),
            strictLosses: $strictLosses,
            maxLosses: $maxLosses,
            idPrefix: $idPrefix,
            symbols: $this->config->symbols,
            labels: $this->config->labels ?? OptionDefault::Unset,
            roundtrip: $this->config->roundtrip,
        );
    }

    /**
     * @param list<\MarkupCarve\Carve\Extension\ExtensionDefinition> $definitions
     *
     * @throws \InvalidArgumentException
     *
     * @return list<\MarkupCarve\Carve\Extension\ExtensionDefinition>
     */
    private function configuredDefinitions(array $definitions): array
    {
        foreach (['carve.tabs'] as $name) {
            $options = $this->config->renderers[$name] ?? null;
            if (!is_array($options)) {
                continue;
            }
            if (!isset($options['standard']['mode']) || count($options['standard']) !== 1) {
                throw new InvalidArgumentException('Unsupported renderer options for ' . $name . '.');
            }
            $mode = TabsMode::from($options['standard']['mode']);
            $replacement = [];
            $bundle = Tabs::bundle($mode);
            foreach ($bundle->definitions() as $definition) {
                $replacement[$definition->name] = $definition;
            }
            foreach ($definitions as $index => $definition) {
                $modeDefinition = $replacement[$definition->name] ?? null;
                if ($modeDefinition?->renderer !== null) {
                    $definitions[$index] = $definition->withRenderer($modeDefinition->renderer);
                }
            }
        }
        foreach ($definitions as $index => $definition) {
            $renderer = $this->configuredRenderer($definition->name);
            if ($renderer instanceof Closure) {
                $definitions[$index] = self::withCustomRenderer($definition, $renderer);
            }
        }

        return $definitions;
    }

    private function configuredRenderer(string $name): ?Closure
    {
        if (array_key_exists($name, $this->config->renderers)) {
            $exact = $this->config->renderers[$name];

            return $exact instanceof Closure ? $exact : null;
        }
        foreach ($this->config->renderers as $row => $renderer) {
            if ($renderer instanceof Closure && str_starts_with($name, $row . '.')) {
                return $renderer;
            }
        }

        return null;
    }

    private static function withCustomRenderer(ExtensionDefinition $definition, Closure $renderer): ExtensionDefinition
    {
        $output = static function (TypedNode $node, RenderHost $host) use ($renderer): OutputNode {
            $rendered = $renderer($node, $host);
            if ($rendered instanceof OutputNode) {
                return $rendered;
            }
            if (is_string($rendered)) {
                return new Raw($rendered);
            }

            throw new InvalidArgumentException('A configured Carve renderer must return HTML or structured output.');
        };

        return new ExtensionDefinition(
            $definition->name,
            $definition->version,
            $definition->slots,
            $definition->matcher,
            $definition->parent,
            $definition->transform,
            $output,
            $output,
            $definition->semanticKeys,
            $definition->quotes,
            $definition->documentTransform,
            $definition->exporters,
            $definition->apostrophe,
            trustedRaw: true,
        );
    }

    private function urlPolicy(): UrlPolicy
    {
        foreach (array_keys($this->config->urlPolicy) as $key) {
            if ($key !== 'allow' && $key !== 'deny') {
                throw new InvalidArgumentException('Unknown URL policy option ' . $key . '.');
            }
        }

        return new UrlPolicy(
            allow: $this->urlSchemes('allow'),
            deny: $this->urlSchemes('deny'),
        );
    }

    /**
     * @throws \InvalidArgumentException
     *
     * @return list<string>|null
     */
    private function urlSchemes(string $key): ?array
    {
        $schemes = $this->config->urlPolicy[$key] ?? null;
        if ($schemes === null) {
            return null;
        }
        if (!is_array($schemes) || !array_is_list($schemes)) {
            throw new InvalidArgumentException('URL policy ' . $key . ' must be a list of schemes.');
        }
        foreach ($schemes as $scheme) {
            if (!is_string($scheme)) {
                throw new InvalidArgumentException('URL policy ' . $key . ' must contain only scheme names.');
            }
        }

        return $schemes;
    }

    /**
     * @param \MarkupCarve\Carve\Include\IncludeResolver $resolver
     * @param array<string, string> $sources
     */
    private function capturingResolver(IncludeResolver $resolver, array &$sources): IncludeResolver
    {
        $capture = static function (string $id, string $text) use (&$sources): void {
            $sources[$id] = $text;
        };

        return new class ($resolver, $capture) implements IncludeResolver {
            public function __construct(private readonly IncludeResolver $resolver, private readonly Closure $capture)
            {
            }

            public function resolve(IncludeRequest $request): IncludeResponse
            {
                $result = $this->resolver->resolve($request);
                if ($result->id !== null && $result->text !== null) {
                    ($this->capture)($result->id, $result->text);
                }

                return $result;
            }
        };
    }

    /**
     * @param array<\MarkupCarve\Carve\Diagnostics\Diagnostic> $diagnostics
     * @param string $source
     * @param array<string, string> $sources
     *
     * @return list<\MarkupCarve\Tempest\LintFinding>
     */
    private function lintFindings(array $diagnostics, string $source, array $sources = []): array
    {
        $positions = new DiagnosticPositions($source, $sources);

        return array_values(array_map(static function (Diagnostic $d) use ($positions): LintFinding {
            $position = $positions->of($d);

            return new LintFinding($d->code->value, $d->message, $d->file, $position[0], $position[1], $d);
        }, $diagnostics));
    }

    /**
     * @return array<string, mixed>
     */
    private function diagnosticArray(Diagnostic $diagnostic, DiagnosticPositions $positions): array
    {
        [$line, $column] = $positions->of($diagnostic);
        $nodeType = null;
        if ($diagnostic->code->value === 'destination-denied') {
            $nodeType = 'inline';
        } elseif (
            $diagnostic->code->value === 'profile-construct-degraded'
            && preg_match('/: ([a-z_]+)\.$/', $diagnostic->message, $match) === 1
        ) {
            $nodeType = $match[1];
        }

        return $diagnostic->jsonSerialize() + [
            'category' => str_starts_with($diagnostic->code->value, 'include-') ? 'include' : 'reference',
            'line' => $line,
            'column' => $column,
            'nodeType' => $nodeType,
        ];
    }

    private function cacheKey(OutputFormat $output, string $source, CarveProfile|string|null $profile, string $idPrefix): string
    {
        $configuration = json_encode([
            self::CACHE_SCHEMA, $output->value, $this->configurationFingerprint,
            $profile instanceof CarveProfile ? $profile->value : $profile, bin2hex($idPrefix),
        ], JSON_THROW_ON_ERROR);

        return 'tempest-carve.' . hash('sha256', $configuration . "\0" . $source);
    }

    private function configurationFingerprint(): string
    {
        $extensions = [];
        foreach ($this->extensions as $index => $extension) {
            $extensions[] = $this->extensionKeys[$index] ?? $this->objectFingerprint($extension);
        }
        $writers = [];
        foreach ($this->config->writers as $writer) {
            $writers[] = $this->objectFingerprint($writer);
        }
        $renderers = [];
        foreach ($this->config->renderers as $name => $renderer) {
            $renderers[$name] = $renderer instanceof Closure ? $this->objectFingerprint($renderer) : $renderer;
        }
        $configuration = json_encode([
            InstalledVersions::getReference('markup-carve/carve-php'),
            $this->config->profileName(), $this->config->smartTypography, $this->config->softBreakMode, $this->config->sourceLines,
            $this->config->headingIds, $this->config->mode, $this->config->sections,
            $this->config->rawHtml, $this->config->urlPolicy, $extensions, $writers, $renderers,
            $this->config->cacheKeySalt, $this->config->symbols, $this->config->labels, $this->config->roundtrip,
        ], JSON_THROW_ON_ERROR);

        return hash('sha256', $configuration);
    }

    private function objectFingerprint(object $object): string
    {
        try {
            return hash('sha256', serialize($object));
        } catch (Throwable $exception) {
            if ($this->config->cacheEnabled && $this->config->cacheKeySalt === '') {
                throw new UnexpectedValueException(sprintf(
                    'Cannot fingerprint %s for caching; configure cacheKeySalt explicitly.',
                    $object::class,
                ), previous: $exception);
            }

            return $object::class;
        }
    }
}
