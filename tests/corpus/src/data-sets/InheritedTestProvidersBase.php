<?php

/**
 * @file
 * A test class whose tests are run with the providers of its subclasses in another file.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

abstract class InheritedTestProvidersBase extends TestCase
{
    #[DataProvider('otherFileRows')]
    public function testOtherFile(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
