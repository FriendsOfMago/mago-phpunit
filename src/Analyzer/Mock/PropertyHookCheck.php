<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type\Visibility;
use MagoPHPUnit\Internal\Text\CodeMask;

use function implode;
use function preg_match;
use function strtolower;

/**
 * Checks `$property::get` and `$property::set` hook names configured on a double.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 */
final class PropertyHookCheck
{
    /**
     * PHPUnit's `$property::get` and `$property::set` syntax for property hooks.
     */
    private const SYNTAX = '/^(\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)::(get|set)$/i';

    private function __construct() {}

    /**
     * Whether the configured name uses PHPUnit's property-hook syntax.
     */
    public static function matches(string $method): bool
    {
        return preg_match(self::SYNTAX, $method) === 1;
    }

    /**
     * Why PHPUnit can't configure the property hook on a double of the classes, or null.
     *
     * @param non-empty-list<string> $classes
     */
    public static function problem(NodeAnalysisContext $context, array $classes, string $method): ?string
    {
        $matches = [];
        if (preg_match(self::SYNTAX, $method, $matches) !== 1) {
            return null;
        }

        $propertyName = $matches[1];
        $hook = strtolower($matches[2]);
        $codebase = $context->codebase;
        $identifiers = [];
        foreach ($classes as $class) {
            $identifiers[] = new MemberIdentifier($class, $propertyName);
        }

        $declared = null;
        foreach ($codebase->getMultipleDeclaringProperties($identifiers) as $property) {
            if ($property === null) {
                continue;
            }

            $declared = self::reason($context, $property, $hook);
            if ($declared === null) {
                return null;
            }
        }

        foreach ($codebase->getMultipleClassLikes($classes) as $class) {
            if ($class === null || $class->hasIncompleteHierarchy()) {
                return null;
            }
        }

        $type = implode('&', $classes);

        return match ($declared) {
            null => "The property `{$propertyName}` doesn't exist on `{$type}`.",
            'not hooked'
                => "The property `{$propertyName}` of `{$type}` has no hooks, so PHPUnit can't replace `{$method}` in a double.",
            default => "The property hook `{$method}` of `{$type}` is {$declared}, so PHPUnit can't replace it in a double.",
        };
    }

    /**
     * Why PHPUnit can't replace a property's `get` or `set` hook in a double, or null.
     */
    private static function reason(NodeAnalysisContext $context, PropertyMetadata $property, string $hook): ?string
    {
        return match (true) {
            $property->flags->contains(MetadataFlags::STATIC) => 'static',
            $property->flags->contains(MetadataFlags::FINAL) => 'final',
            $property->readVisibility === Visibility::Private => 'private',
            $property->readVisibility === Visibility::Protected => 'protected',
            $property->hooks === [] => self::doublesPlainProperty($context, $property) ? null : 'not hooked',
            default => self::supportsHook($property, $hook) ? null : 'final',
        };
    }

    /**
     * Whether a plain property without hooks can be doubled via `doubleProperties()`.
     */
    private static function doublesPlainProperty(NodeAnalysisContext $context, PropertyMetadata $property): bool
    {
        return (
            !$property->flags->contains(MetadataFlags::READONLY)
            && $property->declaredType !== null
            && preg_match('/->\s*doubleProperties\s*\(/i', CodeMask::code($context->source->contents)) === 1
        );
    }

    /**
     * Whether PHPUnit generates the requested `get` or `set` hook for a hooked property.
     */
    private static function supportsHook(PropertyMetadata $property, string $hook): bool
    {
        $requestedHook = $property->hooks[$hook] ?? null;
        $otherHook = $property->hooks[$hook === 'get' ? 'set' : 'get'] ?? null;

        return $requestedHook !== null
            ? !$requestedHook->flags->contains(MetadataFlags::FINAL)
            : $otherHook !== null && !$otherHook->flags->contains(MetadataFlags::FINAL);
    }
}
