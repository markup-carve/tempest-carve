<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest\Highlight;

use MarkupCarve\Carve\Ast\Enum\BlockExtensionForm;
use MarkupCarve\Carve\Ast\Node as TypedNode;
use MarkupCarve\Carve\Ast\Node\BlockExtension;
use MarkupCarve\Carve\Ast\Node\CodeBlock;
use MarkupCarve\Carve\Ast\Value\BlockExtensionPayloadItem;
use MarkupCarve\Carve\Ast\Value\BlockExtensionSource;
use MarkupCarve\Carve\Ast\Value\JsonValue;
use MarkupCarve\Carve\Extension\AttributeMode;
use MarkupCarve\Carve\Extension\Claim;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\ExtensionProvider;
use MarkupCarve\Carve\Extension\Matcher;
use MarkupCarve\Carve\Extension\Output\Attribute;
use MarkupCarve\Carve\Extension\Output\Element;
use MarkupCarve\Carve\Extension\Output\Raw;
use MarkupCarve\Carve\Extension\RenderHost;
use MarkupCarve\TempestHighlight\CarveLanguage;
use Tempest\Highlight\Highlighter;

final class TempestHighlightExtension implements ExtensionProvider
{
    private ?Highlighter $highlighter;

    public function __construct(?Highlighter $highlighter = null)
    {
        $this->highlighter = $highlighter;
    }

    public function definitions(): array
    {
        // Keep the provider's direct Carve use; CarveRenderer uses the code block hook.
        $definitions = [];
        foreach (array_unique($this->highlighter()->getSupportedLanguageNames()) as $language) {
            $language = strtolower($language);
            if (preg_match('/^[a-z][a-z0-9_-]*$/', $language) !== 1) {
                continue;
            }
            $definitions[] = new ExtensionDefinition(
                'tempest.highlight.' . $language,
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
                        'tempest.highlight.' . $language,
                        [$fence->withAttrs(null)],
                        '1',
                        props: new JsonValue(json_encode(['language' => $language, 'code' => $fence->value], JSON_THROW_ON_ERROR)),
                        payload: [new BlockExtensionPayloadItem('text/plain', new JsonValue(json_encode($fence->value, JSON_THROW_ON_ERROR)))],
                        attrs: $fence->attrs,
                        source: $claim->source,
                    );
                },
                renderer: function (TypedNode $node, RenderHost $host) use ($language): Element {
                    $fence = $node instanceof BlockExtension ? $node->fallback[0] ?? null : null;
                    $code = $fence instanceof CodeBlock ? $fence->value : '';
                    $attrs = $host->attributes($node, AttributeMode::Block);
                    $title = $fence instanceof CodeBlock ? $fence->title : null;
                    if ($title !== null && self::attribute($node->attrs?->keyValues, 'title') === null) {
                        // The engine writes a fence title before the authored attributes.
                        array_unshift($attrs, new Attribute('title', $host->plainText($title)));
                    }

                    return new Element('pre', $attrs, [new Element('code', [new Attribute('class', 'language-' . $language)], [new Raw($this->highlighter()->parse($code, $language))])]);
                },
                trustedRaw: true,
            );
        }

        return $definitions;
    }

    public function renderCodeBlock(CodeBlock $node, string $defaultHtml): ?string
    {
        $syntax = $node->syntax;
        if (!is_string($syntax) || $syntax === '') {
            return null;
        }
        $language = strtolower($syntax);
        if (!in_array($language, array_map('strtolower', $this->highlighter()->getSupportedLanguageNames()), true)) {
            return null;
        }
        if (preg_match('~\A(<pre\b[^>]*><code\b[^>]*>).*?(</code></pre>)\z~s', $defaultHtml, $parts) !== 1) {
            return null;
        }

        $attrs = $node->attrs;
        $numbered = in_array('line-numbers', $attrs->classes ?? [], true);
        $startValue = self::attribute($attrs?->keyValues, 'data-line-start');
        $validStart = is_string($startValue) && preg_match('/\A[1-9][0-9]*\z/', $startValue) === 1;
        $start = $validStart ? $startValue : '1';
        $code = $node->value;
        $lineCount = substr_count($code, "\n") + (str_ends_with($code, "\n") ? 0 : 1);
        $manualGutter = $numbered && (
            self::compareDecimal($start, (string)PHP_INT_MAX) > 0
            || (int)$start > PHP_INT_MAX - max(0, $lineCount - 1)
        );
        $highlighter = $this->highlighter();
        if ($numbered && !$manualGutter) {
            $highlighter = $highlighter->withGutter((int)$start);
        }

        $html = $highlighter->parse($code, $language);
        $selected = self::selectedLines(self::attribute($attrs?->keyValues, 'data-highlight'), $lineCount);
        if ($selected !== [] || $manualGutter) {
            $html = self::decorateLines($html, $selected, $manualGutter ? $start : null);
        }

        return $parts[1] . $html . $parts[2];
    }

    /**
     * @param list<array{string, string}>|null $pairs
     * @param string $name
     */
    private static function attribute(?array $pairs, string $name): ?string
    {
        foreach ($pairs ?? [] as [$key, $value]) {
            if ($key === $name) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<int, true>
     */
    private static function selectedLines(?string $value, int $lineCount): array
    {
        if ($value === null || preg_match('/\A[1-9][0-9]*(?:-[1-9][0-9]*)?(?:,[1-9][0-9]*(?:-[1-9][0-9]*)?)*\z/', $value) !== 1) {
            return [];
        }
        $ranges = [];
        foreach (explode(',', $value) as $item) {
            $bounds = explode('-', $item);
            $first = $bounds[0];
            $last = $bounds[1] ?? $first;
            if (self::compareDecimal($first, $last) > 0) {
                return [];
            }
            $ranges[] = [$first, $last];
        }
        $selected = [];
        foreach ($ranges as [$first, $last]) {
            if (self::compareDecimal($first, (string)$lineCount) > 0) {
                continue;
            }
            $end = self::compareDecimal($last, (string)$lineCount) > 0 ? $lineCount : (int)$last;
            for ($line = (int)$first; $line <= $end; $line++) {
                $selected[$line] = true;
            }
        }

        return $selected;
    }

    private static function compareDecimal(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private static function nextDecimal(string $value): string
    {
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            if ($value[$i] !== '9') {
                $value[$i] = strtr($value[$i], '012345678', '123456789');

                return $value;
            }
            $value[$i] = '0';
        }

        return '1' . $value;
    }

    /**
     * Preserve Tempest token spans even when one crosses a line end.
     *
     * @param string $html
     * @param array<int, true> $selected
     * @param string|null $manualStart
     */
    private static function decorateLines(string $html, array $selected, ?string $manualStart): string
    {
        $prefix = $html;
        $tail = '';
        if ($manualStart === null && $selected !== []) {
            $offset = 0;
            for ($line = 0, $last = max(array_keys($selected)); $line < $last; $line++) {
                $next = strpos($html, "\n", $offset);
                if ($next === false) {
                    break;
                }
                $offset = $next + 1;
            }
            if ($line === $last) {
                $prefix = substr($html, 0, $offset);
                $tail = substr($html, $offset);
            }
        }
        $tokens = preg_split('~(</?span\b[^>]*>|\n)~', $prefix, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($tokens === false) {
            return $html;
        }
        $out = '';
        $open = [];
        $current = '';
        $line = 1;
        foreach ($tokens as $token) {
            if ($token === "\n") {
                $out .= self::decorateLine($current . str_repeat('</span>', count($open)), $line, $selected, $manualStart) . "\n";
                $current = implode('', $open);
                $line++;
                if ($manualStart !== null) {
                    $manualStart = self::nextDecimal($manualStart);
                }
            } elseif (str_starts_with($token, '<span')) {
                $open[] = $token;
                $current .= $token;
            } elseif ($token === '</span>') {
                array_pop($open);
                $current .= $token;
            } else {
                $current .= $token;
            }
        }
        if ($tail !== '') {
            return $out . $current . $tail;
        }
        if ($current !== '' || $html === '') {
            $out .= self::decorateLine($current, $line, $selected, $manualStart);
        }

        return $out;
    }

    /**
     * @param string $html
     * @param int $line
     * @param array<int, true> $selected
     * @param string|null $manualStart
     */
    private static function decorateLine(string $html, int $line, array $selected, ?string $manualStart): string
    {
        if ($manualStart !== null) {
            $html = '<span class="hl-gutter">' . $manualStart . '</span>' . $html;
        }
        if (isset($selected[$line])) {
            return '<span class="hl-line-highlighted" style="display:inline-block;width:100%;background:rgb(255 213 0 / 18%)">' . $html . '</span>';
        }

        return $html;
    }

    private function highlighter(): Highlighter
    {
        if ($this->highlighter === null) {
            $this->highlighter = new Highlighter();
            if (class_exists(CarveLanguage::class)) {
                $this->highlighter->addLanguage(new CarveLanguage());
            }
        }

        return $this->highlighter;
    }
}
