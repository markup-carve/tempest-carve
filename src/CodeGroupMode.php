<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use Closure;
use InvalidArgumentException;
use MarkupCarve\Carve\Extension\ClosureRenderer;
use MarkupCarve\Carve\Extension\CodeGroup;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\TabsMode;
use MarkupCarve\Carve\Extension\TrustedRawRenderer;
use ReflectionFunction;
use ReflectionProperty;

/**
 * Reconfigure a published engine code-group bundle without losing its host options.
 * The engine exposes no mode-copy method, so read its renderer's bound configuration.
 *
 * @internal
 */
final class CodeGroupMode
{
    public static function apply(ExtensionDefinition $definition, TabsMode $mode): ExtensionDefinition
    {
        $renderer = $definition->renderer;
        if ($renderer instanceof TrustedRawRenderer) {
            $renderer = $renderer->renderer;
        }
        if (!$renderer instanceof ClosureRenderer) {
            throw new InvalidArgumentException('Cannot change the mode of a custom code group renderer.');
        }
        $callback = (new ReflectionProperty($renderer, 'callback'))->getValue($renderer);
        if (!$callback instanceof Closure) {
            throw new InvalidArgumentException('Cannot read the code group renderer.');
        }
        $group = (new ReflectionFunction($callback))->getClosureThis();
        if (!$group instanceof CodeGroup) {
            throw new InvalidArgumentException('Cannot change the mode of a custom code group renderer.');
        }

        $replacement = CodeGroup::bundle(
            $mode,
            self::string($group, 'wrapperClass'),
            self::string($group, 'panelClass'),
            self::string($group, 'labelClass'),
            self::string($group, 'radioClass'),
            self::string($group, 'idPrefix'),
            self::nullableString($group, 'groupLabel'),
            self::nullableClosure($group, 'highlighter'),
        )->definitions()[0];
        if ($replacement->renderer === null) {
            throw new InvalidArgumentException('Code group mode has no renderer.');
        }

        return $definition->withRenderer($replacement->renderer);
    }

    private static function string(CodeGroup $group, string $field): string
    {
        $value = (new ReflectionProperty($group, $field))->getValue($group);
        if (!is_string($value)) {
            throw new InvalidArgumentException('Invalid code group ' . $field . '.');
        }

        return $value;
    }

    private static function nullableString(CodeGroup $group, string $field): ?string
    {
        $value = (new ReflectionProperty($group, $field))->getValue($group);
        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException('Invalid code group ' . $field . '.');
        }

        return $value;
    }

    private static function nullableClosure(CodeGroup $group, string $field): ?Closure
    {
        $value = (new ReflectionProperty($group, $field))->getValue($group);
        if ($value !== null && !$value instanceof Closure) {
            throw new InvalidArgumentException('Invalid code group ' . $field . '.');
        }

        return $value;
    }
}
