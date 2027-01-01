<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use MarkupCarve\Carve\Option\Labels;
use MarkupCarve\Carve\Option\Rules;
use Tempest\DateTime\Duration;

final readonly class CarveConfig
{
    /**
     * @param list<\MarkupCarve\Carve\Extension\ExtensionDefinition|\MarkupCarve\Carve\Extension\ExtensionProvider|\MarkupCarve\Carve\Extension\Name|string|array<string, mixed>> $extensions
     * @param list<\MarkupCarve\Carve\Output\OutputWriter> $writers
     * @param string $cacheKeySalt
     * @param string|null $cacheStore
     * @param \Tempest\DateTime\Duration|null $cacheExpiration
     * @param bool $cacheEnabled
     * @param \MarkupCarve\Tempest\CarveProfile|string $profile
     * @param bool $smartTypography
     * @param string $softBreakMode
     * @param bool $sourceLines
     * @param string $headingIds
     * @param string $mode
     * @param bool $sections
     * @param bool $rawHtml
     * @param array<string, mixed> $urlPolicy
     * @param array<string, self> $namedRenderers
     * @param class-string<\MarkupCarve\Carve\Include\IncludeResolver>|null $includeResolver
     * @param array<string, 'standard'|\Closure|array{standard: array<string, string>}> $renderers
     * @param \MarkupCarve\Carve\Option\Rules|array<string, \MarkupCarve\Carve\Option\RuleState> $lintRules
     * @param string $idPrefix Text before every id in the HTML and every link to one, so several texts can share a page.
     * @param array<string, string> $symbols Trusted HTML for each `:name:`, written unescaped.
     * @param \MarkupCarve\Carve\Option\Labels|null $labels
     * @param bool $roundtrip Write what HTML import reads back, such as frontmatter in a `<template>`.
     */
    public function __construct(
        public CarveProfile|string $profile = CarveProfile::Full,
        public bool $smartTypography = true,
        public bool $sourceLines = false,
        public string $headingIds = 'keep-case',
        public string $mode = 'interactive',
        public bool $sections = true,
        public bool $rawHtml = false,
        public array $urlPolicy = [],
        public array $extensions = [],
        public array $writers = [],
        public bool $cacheEnabled = false,
        public ?Duration $cacheExpiration = null,
        public ?string $cacheStore = null,
        public string $cacheKeySalt = '',
        public array $namedRenderers = [],
        public ?string $includeResolver = null,
        public string $softBreakMode = 'newline',
        public array $renderers = [],
        public Rules|array $lintRules = [],
        public string $idPrefix = '',
        public array $symbols = [],
        public ?Labels $labels = null,
        public bool $roundtrip = false,
    ) {
    }

    public function profileName(): string
    {
        return $this->profile instanceof CarveProfile ? $this->profile->value : $this->profile;
    }
}
