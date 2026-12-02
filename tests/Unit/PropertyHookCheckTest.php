<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyHookMetadata;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\Mock\PropertyHookCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyHookCheck::class)]
final class PropertyHookCheckTest extends TestCase
{
    /**
     * Recognizes PHPUnit's `$property::get` and `$property::set` hook names.
     */
    public function testMatches(): void
    {
        self::assertTrue(PropertyHookCheck::matches('$name::get'));
        self::assertTrue(PropertyHookCheck::matches('$name::set'));
        self::assertTrue(PropertyHookCheck::matches('$name::GET'));
        self::assertFalse(PropertyHookCheck::matches('name::get'));
        self::assertFalse(PropertyHookCheck::matches('$name::other'));
        self::assertFalse(PropertyHookCheck::matches('findAll'));
    }

    /**
     * PHPUnit 11.5 (`'none'`) accepts only declared non-final hooks.
     */
    public function testDeclaredOnlyRule(): void
    {
        $both = self::property([
            'get' => self::hook('get'),
            'set' => self::hook('set'),
        ], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $virtualGetOnly = self::property(['get' => self::hook('get')], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $backedGetOnly = self::property(['get' => self::hook('get')]);
        $backedSetOnly = self::property(['set' => self::hook('set')]);
        $finalGet = self::property([
            'get' => self::hook('get', flags: MetadataFlags::FINAL),
            'set' => self::hook('set'),
        ]);

        self::assertNull(PropertyHookCheck::hookProblem($both, 'get', 'none'));
        self::assertNull(PropertyHookCheck::hookProblem($both, 'set', 'none'));
        self::assertNull(PropertyHookCheck::hookProblem($virtualGetOnly, 'get', 'none'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($virtualGetOnly, 'set', 'none'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($backedGetOnly, 'set', 'none'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($backedSetOnly, 'get', 'none'));
        self::assertSame('final', PropertyHookCheck::hookProblem($finalGet, 'get', 'none'));
        self::assertNull(PropertyHookCheck::hookProblem($finalGet, 'set', 'none'));
    }

    /**
     * PHPUnit 12.5 (`'backed'`) generates the other hook only for backed properties
     * whose declared hook isn't final or abstract.
     */
    public function testBackedOtherHookRule(): void
    {
        $virtualGetOnly = self::property(['get' => self::hook('get')], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $virtualSetOnly = self::property(['set' => self::hook('set')], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $abstractGetOnly = self::property(['get' => self::abstractHook('get')]);
        $backedGetOnly = self::property(['get' => self::hook('get')]);
        $backedSetOnly = self::property(['set' => self::hook('set')]);
        $backedFinalGetOnly = self::property(['get' => self::hook('get', flags: MetadataFlags::FINAL)]);

        self::assertSame('missing hook', PropertyHookCheck::hookProblem($virtualGetOnly, 'set', 'backed'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($virtualSetOnly, 'get', 'backed'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($abstractGetOnly, 'set', 'backed'));
        self::assertNull(PropertyHookCheck::hookProblem($backedGetOnly, 'set', 'backed'));
        self::assertNull(PropertyHookCheck::hookProblem($backedSetOnly, 'get', 'backed'));
        self::assertSame('final', PropertyHookCheck::hookProblem($backedFinalGetOnly, 'get', 'backed'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($backedFinalGetOnly, 'set', 'backed'));
    }

    /**
     * PHPUnit 13 (`'all'`) generates the other hook for both backed and virtual
     * properties, unless the declared hook itself is final.
     */
    public function testAllOtherHookRule(): void
    {
        $virtualGetOnly = self::property(['get' => self::hook('get')], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $virtualSetOnly = self::property(['set' => self::hook('set')], flags: MetadataFlags::VIRTUAL_PROPERTY);
        $abstractGetOnly = self::property(['get' => self::abstractHook('get')]);
        $backedGetOnly = self::property(['get' => self::hook('get')]);
        $finalGetOnly = self::property(['get' => self::hook(
            'get',
            flags: MetadataFlags::FINAL,
        )], flags: MetadataFlags::VIRTUAL_PROPERTY);

        self::assertNull(PropertyHookCheck::hookProblem($virtualGetOnly, 'set', 'all'));
        self::assertNull(PropertyHookCheck::hookProblem($virtualSetOnly, 'get', 'all'));
        self::assertNull(PropertyHookCheck::hookProblem($abstractGetOnly, 'set', 'all'));
        self::assertNull(PropertyHookCheck::hookProblem($backedGetOnly, 'set', 'all'));
        self::assertSame('final', PropertyHookCheck::hookProblem($finalGetOnly, 'get', 'all'));
        self::assertSame('missing hook', PropertyHookCheck::hookProblem($finalGetOnly, 'set', 'all'));
    }

    /**
     * Builds a concrete property hook fixture.
     */
    private static function hook(string $name, int $flags = 0): PropertyHookMetadata
    {
        return new PropertyHookMetadata(
            name: $name,
            location: new SourceLocation('test.php', new Span(0, 1)),
            flags: new MetadataFlags($flags),
            parameter: null,
            returnsByReference: false,
            abstract: false,
            attributes: [],
            returnType: null,
            hasDocblock: false,
        );
    }

    /**
     * Builds an abstract property hook fixture (e.g. on an interface).
     */
    private static function abstractHook(string $name): PropertyHookMetadata
    {
        return new PropertyHookMetadata(
            name: $name,
            location: new SourceLocation('test.php', new Span(0, 1)),
            flags: new MetadataFlags(0),
            parameter: null,
            returnsByReference: false,
            abstract: true,
            attributes: [],
            returnType: null,
            hasDocblock: false,
        );
    }

    /**
     * Builds a public property fixture with the given hooks and flags.
     *
     * @param array<string, PropertyHookMetadata> $hooks
     */
    private static function property(array $hooks, int $flags = 0): PropertyMetadata
    {
        return new PropertyMetadata(
            name: '$value',
            location: null,
            nameLocation: null,
            readVisibility: Visibility::Public,
            writeVisibility: Visibility::Public,
            declaredType: null,
            type: null,
            writeType: null,
            defaultType: null,
            attributes: [],
            flags: new MetadataFlags($flags),
            hooks: $hooks,
            availableVersions: [],
        );
    }
}
