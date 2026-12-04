<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\TestWith as With;
use PHPUnit\Framework\TestCase;

/**
 * @file
 * PHPUnit can't call a method with a required parameter without a data provider or a dependency.
 */
class FileCache extends AbstractCache
{
    public function test($id): bool
    {
        return $id !== '';
    }

    public function testConnection(string $host, int $port): bool
    {
        return $host !== '' && $port > 0;
    }
}

final class RequiredParametersTest extends TestCase
{
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCreate(): int
    {
        return 1;
    }

    // @mago-expect lint:phpunit/prefer-test-attribute
    #[Depends('testCreate')]
    public function testUse(int $id): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    #[DataProvider('rows')]
    public function testProvidedRows(int $value): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    #[DataProviderExternal(RowSource::class, 'rows')]
    public function testExternalRows(int $value): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    #[DataProviderClosure(self::rows(...))]
    public function testClosureRows(int $value): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    #[With([1])]
    public function testAliasedWith(int $value): void {}

    /**
     * @dataProvider rows
     */
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testTaggedRows(int $value): void {}

    /**
     * @testWith [1]
     */
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testTaggedWith(int $value): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testOptional(int $value = 1): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testVariadic(int ...$values): void {}

    public function testWithoutValues(int $value): void {}

    public static function rows(): iterable
    {
        yield [1];
    }
}

abstract class RequiredParametersTestCase extends TestCase
{
    // The class that implements the method can add the data provider.
    // @mago-expect lint:phpunit/prefer-test-attribute
    abstract public function testContract(array $data): void;
}
