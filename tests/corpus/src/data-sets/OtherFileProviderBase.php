<?php

/**
 * @file
 * Providers inherited by OtherFileProvidersTest from another file.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/**
 * Tests run in the classes that use the trait.
 */
trait OtherFileTraitTests
{
    #[DataProviderExternal(OtherFileMoreRows::class, 'traitTestRows')]
    public function testFromTrait(int $number): void {}

    /**
     * The provider is declared in the class that uses the trait, where it's checked once.
     */
    #[DataProvider('usingClassRows')]
    public function testUsingClassProvider(int $number): void {}
}

/**
 * A test run in each subclass of the class that uses the trait.
 */
trait OtherFileParentTraitTests
{
    #[DataProvider('parentTraitRows')]
    public function testFromParentTrait(int $number): void {}
}

/**
 * Used by a subclass whose parent declares the provider, and by the class that declares the provider by name.
 */
trait OtherFileSubTraitTests
{
    #[DataProvider('subTraitRows')]
    public function testSubTrait(int $number): void {}

    #[DataProviderExternal(OtherFileExternalUserTest::class, 'externalUserRows')]
    public function testExternalUser(int $number): void {}
}

/**
 * Used by a class whose docblock names the provider, and by a trait that declares the provider.
 */
trait OtherFileNamedTraitTests
{
    #[DataProvider('docblockNamedRows')]
    public function testDocblockNamed(int $number): void {}

    #[DataProvider('outerTraitRows')]
    public function testOuterTrait(int $number): void {}
}

abstract class OtherFileProviderBase extends TestCase
{
    public static function parentRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [
            [1, 'one'],
            ['two', 'two'],
        ];
    }

    /**
     * @return list<array<int, mixed>>
     */
    public static function builtRows(): array
    {
        return self::build();
    }

    /**
     * @return list<array<int, mixed>>
     */
    private static function build(): array
    {
        return [['not checked', 'built']];
    }
}
