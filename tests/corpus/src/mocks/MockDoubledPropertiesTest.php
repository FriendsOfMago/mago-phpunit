<?php

/**
 * @file
 * Plain properties configured through `doubleProperties()` on PHPUnit 13.
 */

declare(strict_types=1);

// Corpus: PHPUnit 13 and later.
namespace Corpus;

use PHPUnit\Framework\TestCase;

final class MockDoubledPropertiesTest extends TestCase
{
    public function testDoubledPlainProperty(): void
    {
        $stub = $this->getStubBuilder(HookedRecord::class)->doubleProperties(['plain'])->getStub();
        $stub->method('$plain::get');
        $stub->method('$plain::set');
        $stub->method('$PLAIN::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$sealedProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$missing::get');
    }
}
