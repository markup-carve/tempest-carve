<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use MarkupCarve\Carve\Extension\ExtensionProvider;
use MarkupCarve\Carve\Extension\Name;
use MarkupCarve\Carve\Extension\TabsMode;

/**
 * Retains host code-group options when the renderer selects a different mode.
 *
 * @phpstan-import-type OptionValue from \MarkupCarve\Carve\Extension\Name
 *
 * @internal
 */
final readonly class ConfiguredCodeGroup implements ExtensionProvider
{
    /**
     * @param array<string, OptionValue> $options
     * @param \MarkupCarve\Carve\Extension\TabsMode|null $mode
     */
    public function __construct(private array $options, private ?TabsMode $mode = null)
    {
    }

    public function withMode(TabsMode $mode): self
    {
        return new self($this->options, $mode);
    }

    /**
     * @return array<\MarkupCarve\Carve\Extension\ExtensionDefinition>
     */
    public function definitions(): array
    {
        $options = $this->options;
        if ($this->mode !== null) {
            $options['mode'] = $this->mode->value;
        }

        return Name::CodeGroup->create($options)->definitions();
    }
}
