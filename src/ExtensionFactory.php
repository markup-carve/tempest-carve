<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use Closure;
use InvalidArgumentException;
use MarkupCarve\Carve\Ast\Enum\BlockExtensionForm;
use MarkupCarve\Carve\Ast\Node as TypedNode;
use MarkupCarve\Carve\Ast\Node\BlockExtension;
use MarkupCarve\Carve\Ast\Node\CodeBlock;
use MarkupCarve\Carve\Ast\Value\Attributes;
use MarkupCarve\Carve\Ast\Value\BlockExtensionPayloadItem;
use MarkupCarve\Carve\Ast\Value\BlockExtensionSource;
use MarkupCarve\Carve\Ast\Value\JsonValue;
use MarkupCarve\Carve\Extension\AttributeMode;
use MarkupCarve\Carve\Extension\Claim;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\ExtensionProvider;
use MarkupCarve\Carve\Extension\Matcher;
use MarkupCarve\Carve\Extension\Name;
use MarkupCarve\Carve\Extension\Output\Attribute;
use MarkupCarve\Carve\Extension\Output\Element;
use MarkupCarve\Carve\Extension\Output\Text;
use MarkupCarve\Carve\Extension\RenderHost;
use MarkupCarve\Carve\Extension\Wikilinks;
use MarkupCarve\Tempest\Highlight\TempestHighlightExtension;
use Tempest\Container\Container;

/**
 * @phpstan-type OptionValue scalar|null|array<array-key, OptionValue>
 */
final class ExtensionFactory
{
    /**
     * @param list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider|\MarkupCarve\Carve\Extension\Name|string|array<string, mixed>> $entries
     * @param \Tempest\Container\Container|null $container Needed only for entries that name an extension class.
     *
     * @throws \InvalidArgumentException
     *
     * @return array{list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider>, array<int, string>} The
     *   extensions and the cache fingerprints of those given as plain data.
     */
    public function resolve(array $entries, ?Container $container = null): array
    {
        $extensions = [];
        $keys = [];
        foreach ($entries as $index => $entry) {
            if ($entry instanceof ExtensionDefinition || $entry instanceof ExtensionProvider) {
                $extensions[] = $entry;
            } elseif (is_string($entry) && class_exists($entry)) {
                if ($container === null) {
                    throw new InvalidArgumentException(sprintf('Configured Carve extension %s needs the Tempest container. Get CarveRenderer from the container or pass the extension object.', $entry));
                }
                $resolved = $container->get($entry);
                if (!$resolved instanceof ExtensionDefinition && !$resolved instanceof ExtensionProvider) {
                    throw new InvalidArgumentException(sprintf('Configured Carve extension %s must be a definition or provider.', $entry));
                }
                $extensions[] = $resolved;
            } else {
                $extensions[] = $this->create($entry);
                $fingerprint = $this->fingerprint($entry);
                if ($fingerprint !== null) {
                    $keys[$index] = $fingerprint;
                }
            }
        }

        return [$extensions, $keys];
    }

    /**
     * @param \MarkupCarve\Carve\Extension\Name|array<string, mixed>|string $entry
     *
     * @throws \InvalidArgumentException
     */
    public function create(Name|array|string $entry): ExtensionDefinition|ExtensionProvider
    {
        $entry = self::plain($entry);
        $config = is_string($entry) ? ['type' => $entry] : $entry;
        $type = $config['type'] ?? null;
        if (!is_string($type) || $type === '') {
            throw new InvalidArgumentException('A Carve extension entry needs a string "type".');
        }
        unset($config['type']);
        if ($type === 'tempest_highlight') {
            $this->only($config, [], $type);

            return new TempestHighlightExtension();
        }
        if ($type === 'wikilinks') {
            $this->only($config, ['url_template', 'url_generator', 'css_class', 'new_window'], $type);
            $template = $config['url_template'] ?? null;
            $generator = $config['url_generator'] ?? null;
            $cssClass = $config['css_class'] ?? 'wikilink';
            $newWindow = $config['new_window'] ?? false;
            if ($template !== null && !is_string($template)) {
                throw new InvalidArgumentException('The wiki URL template must be a string.');
            }
            if ($generator !== null && !$generator instanceof Closure) {
                throw new InvalidArgumentException('The wiki URL generator must be a closure.');
            }
            if (!is_string($cssClass) || !is_bool($newWindow)) {
                throw new InvalidArgumentException('Wikilinks css_class must be a string and new_window a boolean.');
            }
            if ($generator === null && $template !== null) {
                $generator = static fn (string $page): string => str_replace('{page}', Wikilinks::slug($page), $template);
            }

            return Wikilinks::bundle($generator, $cssClass, $newWindow);
        }
        if ($type === 'mermaid' || $type === 'fenced_render' || ($type === 'plantuml' && array_key_exists('language', $config))) {
            $engineOptions = ['css_class', 'tag', 'content_mode', 'wrap_in_figure', 'figure_class', 'label'];
            if (array_intersect(array_keys($config), $engineOptions) !== []) {
                $engineEntry = $config + ['language' => $type === 'plantuml' ? 'plantuml' : 'mermaid'];
                $engineEntry['type'] = 'fenced_render';

                return $this->fromEngine($engineEntry);
            }
            $this->only($config, ['language'], $type);
            $language = $config['language'] ?? ($type === 'plantuml' ? 'plantuml' : 'mermaid');
            if (!is_string($language) || preg_match('/^[a-z][a-z0-9_-]*$/', $language) !== 1) {
                throw new InvalidArgumentException('The fenced render language must be a simple lowercase name.');
            }

            return new ExtensionDefinition(
                'tempest.fenced.' . $language,
                '1',
                matcher: new Matcher(BlockExtensionForm::Fence, $language),
                transform: static function (Claim $claim) use ($language): ?BlockExtension {
                    $fence = $claim->typedNode();
                    if (!$fence instanceof CodeBlock) {
                        return null;
                    }
                    if (!$claim->source instanceof BlockExtensionSource) {
                        return null;
                    }

                    return new BlockExtension(
                        [],
                        'tempest.fenced.' . $language,
                        [$fence->withAttrs(null)],
                        '1',
                        props: new JsonValue(json_encode(['body' => $fence->value], JSON_THROW_ON_ERROR)),
                        payload: [new BlockExtensionPayloadItem('text/plain', new JsonValue(json_encode($fence->value, JSON_THROW_ON_ERROR)))],
                        attrs: $fence->attrs,
                        source: $claim->source,
                    );
                },
                renderer: static function (TypedNode $node, RenderHost $host) use ($language): Element {
                    if (!$node instanceof BlockExtension) {
                        return new Element('pre', [new Attribute('class', $language)], []);
                    }
                    $fence = $node->fallback[0] ?? null;
                    $authored = $node->attrs;
                    $attrs = $host->attributes(
                        $node->withAttrs(new Attributes($authored?->id, [$language, ...$authored->classes ?? []], $authored?->keyValues)),
                        AttributeMode::Block,
                    );
                    $title = $node->source?->title;
                    $names = array_map(static fn (Attribute $attr): string => strtolower($attr->name), $attrs);
                    if ($title !== null && !in_array('title', $names, true)) {
                        $attrs[] = new Attribute('title', $title);
                    }
                    if (!in_array('role', $names, true)) {
                        $attrs[] = new Attribute('role', 'img');
                    }
                    if (array_intersect(['aria-label', 'aria-labelledby'], $names) === []) {
                        $attrs[] = new Attribute('aria-label', $language);
                    }

                    return new Element('pre', $attrs, [new Text($fence instanceof CodeBlock ? $fence->value : '')]);
                },
            );
        }

        try {
            return $this->fromEngine($entry);
        } catch (InvalidArgumentException $exception) {
            if (str_contains($exception->getMessage(), 'is not available yet')) {
                throw new InvalidArgumentException(sprintf('Unknown Carve extension "%s".', $type), 0, $exception);
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed>|string $entry
     *
     * @throws \InvalidArgumentException
     */
    private function fromEngine(array|string $entry): ExtensionDefinition|ExtensionProvider
    {
        if (is_array($entry)) {
            $options = [];
            foreach ($entry as $key => $value) {
                if (!$this->isPlainData($value)) {
                    throw new InvalidArgumentException('Carve extension options must contain only decoded data.');
                }
                $options[$key] = $value;
            }
            $entry = $options;
        }
        $definitions = (new EngineExtensionFactory())->create($entry);
        if (count($definitions) === 1) {
            return $definitions[0];
        }

        return new class ($definitions) implements ExtensionProvider {
            /**
             * @param list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider> $definitions
             */
            public function __construct(private readonly array $definitions)
            {
            }

            public function definitions(): array
            {
                $out = [];
                foreach ($this->definitions as $definition) {
                    if ($definition instanceof ExtensionProvider) {
                        array_push($out, ...$definition->definitions());
                    } else {
                        $out[] = $definition;
                    }
                }

                return $out;
            }
        };
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string> $allowed
     * @param string $type
     *
     * @throws \InvalidArgumentException
     */
    private function only(array $config, array $allowed, string $type): void
    {
        foreach (array_keys($config) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw new InvalidArgumentException(sprintf('Unknown option "%s" for Carve extension "%s".', $key, $type));
            }
        }
    }

    /**
     * @param \MarkupCarve\Carve\Extension\Name|array<string, mixed>|string $entry
     */
    public function fingerprint(Name|array|string $entry): ?string
    {
        $entry = self::plain($entry);
        if (!$this->isPlainData($entry)) {
            return null;
        }
        $encoded = json_encode($entry);

        return $encoded === false ? null : 'entry:' . hash('sha256', $encoded);
    }

    /**
     * @param \MarkupCarve\Carve\Extension\Name|array<string, mixed>|string $entry
     *
     * @return array<string, mixed>|string
     */
    private static function plain(Name|array|string $entry): array|string
    {
        if ($entry instanceof Name) {
            return $entry->value;
        }
        if (is_array($entry) && ($entry['type'] ?? null) instanceof Name) {
            $entry['type'] = $entry['type']->value;
        }

        return $entry;
    }

    /**
     * @phpstan-assert-if-true OptionValue $value
     */
    private function isPlainData(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!$this->isPlainData($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }
}
