<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\Visibility;
use MagoPHPUnit\Analyzer\Support\KnownHierarchy;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use MagoPHPUnit\Internal\Text\CodeMask;

use function implode;
use function preg_match;
use function strtolower;

/**
 * Checks `$property::get` and `$property::set` hook names configured on a double.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class PropertyHookCheck
{
    /**
     * PHPUnit's `$property::get` and `$property::set` syntax for property hooks.
     */
    private const SYNTAX = '/^(\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)::(get|set)$/iD';

    private function __construct() {}

    /**
     * The property name and the hook of a `$property::get` or `$property::set` name, or null.
     *
     * @return array{string, 'get'|'set'}|null
     */
    public static function parse(string $method): ?array
    {
        $matches = [];
        if (preg_match(self::SYNTAX, $method, $matches) !== 1) {
            return null;
        }

        return [$matches[1], strtolower($matches[2]) === 'get' ? 'get' : 'set'];
    }

    /**
     * Why PHPUnit can't configure the property hook on a double of the classes, or null.
     *
     * @param non-empty-list<string> $classes
     * @param 'get'|'set' $hook
     */
    public static function problem(
        NodeAnalysisContext $context,
        array $classes,
        string $property,
        string $hook,
    ): ?string {
        $type = implode('&', $classes);
        $message = null;
        foreach (DoubledProperties::declaring($context->codebase, $classes, $property) as $found) {
            foreach ($found as $index => $metadata) {
                if ($metadata === null) {
                    continue;
                }

                $reason = self::reason($context, $classes[$index], $metadata, $hook, $type);
                if ($reason === null) {
                    return null;
                }

                $message ??= $reason;
            }
        }

        if (!KnownHierarchy::areComplete($context->codebase, $classes)) {
            return null;
        }

        return $message ?? "The property `{$property}` doesn't exist on `{$type}`.";
    }

    /**
     * Why PHPUnit can't replace the property's `get` or `set` hook in a double of the class, or null.
     *
     * @param 'get'|'set' $hook
     */
    private static function reason(
        NodeAnalysisContext $context,
        string $class,
        PropertyMetadata $property,
        string $hook,
        string $type,
    ): ?string {
        $name = $property->name;
        $modifier = match (true) {
            $property->flags->contains(MetadataFlags::STATIC) => 'static',
            $property->flags->contains(MetadataFlags::FINAL) => 'final',
            $property->readVisibility === Visibility::Private => 'private',
            $property->readVisibility === Visibility::Protected => 'protected',
            default => null,
        };
        if ($modifier !== null) {
            return "The property `{$name}` of `{$type}` is {$modifier}, so PHPUnit can't replace its `{$hook}` hook in a double.";
        }

        $declared = [$property, ...DoubledProperties::inParents($context->codebase, $class, $name)];
        $requested = self::hookState($declared, $hook);
        $other = self::hookState($declared, $hook === 'get' ? 'set' : 'get');
        if ($requested === null && $other === null) {
            return self::doublesPlainProperty($context, $property)
                ? null
                : "The property `{$name}` of `{$type}` doesn't have hooks, so PHPUnit can't replace its `{$hook}` hook in a double.";
        }

        if ($requested !== null) {
            return $requested === 'final'
                ? "The `{$hook}` hook of the property `{$name}` of `{$type}` is final, so PHPUnit can't replace it in a double."
                : null;
        }

        return $other === 'open' && self::generatesOtherHook($context, $declared)
            ? null
            : "The property `{$name}` of `{$type}` doesn't have a `{$hook}` hook.";
    }

    /**
     * Whether the hook is final, open or not declared, over the class and its parents.
     *
     * @param non-empty-list<PropertyMetadata> $declared
     * @param 'get'|'set' $hook
     *
     * @return 'final'|'open'|null
     */
    private static function hookState(array $declared, string $hook): ?string
    {
        $backed = self::backed($declared);
        $state = null;
        foreach ($declared as $index => $property) {
            $found = $property->hooks[$hook] ?? null;
            if ($found === null) {
                continue;
            }

            // PHP doesn't pass a parent's abstract hook down to a backed property.
            if ($index > 0 && $backed && $found->abstract) {
                continue;
            }

            if ($found->flags->contains(MetadataFlags::FINAL)) {
                return 'final';
            }

            $state = 'open';
        }

        return $state;
    }

    /**
     * Whether PHPUnit generates the hook that's missing from the property.
     *
     * @param non-empty-list<PropertyMetadata> $declared
     */
    private static function generatesOtherHook(NodeAnalysisContext $context, array $declared): bool
    {
        return match (PHPUnitFeatures::otherPropertyHookRule($context->codebase)) {
            'all' => true,
            'backed' => self::backed($declared),
            'none' => false,
        };
    }

    /**
     * Whether the class or one of its parents declares the property with a backing value.
     *
     * PHP keeps the backing value of a parent's property when a child declares it again with hooks.
     *
     * @param non-empty-list<PropertyMetadata> $declared
     */
    private static function backed(array $declared): bool
    {
        foreach ($declared as $property) {
            if (!$property->flags->contains(MetadataFlags::VIRTUAL_PROPERTY)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a plain property without hooks can be doubled with `doubleProperties()`.
     */
    private static function doublesPlainProperty(NodeAnalysisContext $context, PropertyMetadata $property): bool
    {
        return (
            PHPUnitFeatures::doublesPlainProperties($context->codebase)
            && !$property->flags->contains(MetadataFlags::READONLY)
            && $property->declaredType !== null
            && preg_match('/->\s*doubleProperties\s*\(/i', CodeMask::code($context->source->contents)) === 1
        );
    }
}
