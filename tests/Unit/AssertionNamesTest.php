<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\Linter\AssertionNames;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

use function str_starts_with;
use function strtolower;

#[CoversClass(AssertionNames::class)]
final class AssertionNamesTest extends TestCase
{
    /**
     * Every public method of the installed `Assert` is an assertion or a helper.
     */
    public function testEveryPublicAssertMethodIsListed(): void
    {
        foreach ((new ReflectionClass(Assert::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $name = strtolower($method->getName());
            $list = str_starts_with($name, 'assert') ? AssertionNames::ASSERTIONS : AssertionNames::HELPERS;

            self::assertArrayHasKey($name, $list);
        }
    }

    /**
     * Every non-private method of the installed `TestCase` is listed.
     */
    public function testEveryNonPrivateTestCaseMethodIsListed(): void
    {
        foreach ((new ReflectionClass(TestCase::class))->getMethods() as $method) {
            if ($method->isPrivate()) {
                continue;
            }

            self::assertArrayHasKey(strtolower($method->getName()), AssertionNames::TEST_CASE_METHODS);
        }
    }
}
