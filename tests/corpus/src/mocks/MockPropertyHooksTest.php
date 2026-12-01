<?php

/**
 * @file
 * Property hook names (`$prop::get` and `$prop::set`) on PHPUnit 12+ doubles.
 */

declare(strict_types=1);

// Corpus: PHPUnit 12 and later.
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

    final public string $sealedProp {
        get => 'a';
    }

    public string $finalGet {
        final get => 'a';
        set {}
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

final class MockPropertyHooksTest extends TestCase
{
    public function testHookedProperties(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$both::get');
        $stub->method('$both::set');
        $stub->method('$getOnly::get');
        $stub->method('$getOnly::set');
        $stub->method('$finalGet::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$sealedProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGet::get');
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
        $contract->method('$title::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$missing::get');
    }
}
