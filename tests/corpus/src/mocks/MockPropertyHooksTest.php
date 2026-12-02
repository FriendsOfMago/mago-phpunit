<?php

/**
 * @file
 * Property hook names (`$prop::get` and `$prop::set`) on PHPUnit doubles,
 * split by PHPUnit major version.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\TestCase;

class HookedRecord
{
    public string $both {
        get => 'a';
        set {}
    }

    public string $getOnly {
        get => 'a';
    }

    public string $backedGetOnly = 'a' {
        get => $this->backedGetOnly;
    }

    public string $backedSetOnly = 'a' {
        set => $value;
    }

    public string $virtualSetOnly {
        set {}
    }

    final public string $sealedProp {
        get => 'a';
    }

    public string $finalGet {
        final get => 'a';
        set {}
    }

    public string $finalGetOnly {
        final get => 'a';
    }

    private string $hiddenProp {
        get => 'a';
    }

    public string $plain = 'a';
}

class HookedRecordChild extends HookedRecord {}

interface HookedContract
{
    public string $title { get; }
}

// Corpus: PHPUnit 10 and earlier.
final class MockPropertyHooksUnsupportedTest extends TestCase
{
    public function testHookNamesAreRejectedOnPhpunit10(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$both::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$both::set');
    }
}

// Corpus: PHPUnit 11 and later.
final class MockPropertyHooksTest extends TestCase
{
    public function testDeclaredHooks(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$both::get');
        $stub->method('$both::set');
        $stub->method('$getOnly::get');
        $stub->method('$backedGetOnly::get');
        $stub->method('$backedSetOnly::set');
        $stub->method('$virtualSetOnly::set');
        $stub->method('$finalGet::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$sealedProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGet::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGetOnly::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGetOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$hiddenProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$plain::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$missing::get');

        $child = $this->createStub(HookedRecordChild::class);
        $child->method('$both::get');

        $contract = $this->createStub(HookedContract::class);
        $contract->method('$title::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$missing::get');
    }
}

// Corpus: PHPUnit 11 only.
final class MockPropertyHooksDeclaredOnlyTest extends TestCase
{
    public function testUndeclaredHooksAreRejectedOnPhpunit11(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$getOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$backedGetOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$backedSetOnly::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$title::set');
    }
}

// Corpus: PHPUnit 12 and later.
final class MockPropertyHooksBackedOtherHookTest extends TestCase
{
    public function testBackedOtherHooksAreGenerated(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$backedGetOnly::set');
        $stub->method('$backedSetOnly::get');
    }
}

// Corpus: PHPUnit 12 only.
final class MockPropertyHooksVirtualRejectedTest extends TestCase
{
    public function testVirtualOtherHooksAreRejectedOnPhpunit12(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$getOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$title::set');
    }
}

// Corpus: PHPUnit 13 and later.
final class MockPropertyHooksVirtualGeneratedTest extends TestCase
{
    public function testVirtualOtherHooksAreGeneratedOnPhpunit13(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$getOnly::set');
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        $contract->method('$title::set');
    }
}
