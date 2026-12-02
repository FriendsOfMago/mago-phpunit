<?php

class PlainHelper
{
    public function testUnrelated(mixed $value): void
    {
        $this->assertSame(null, $value);
        self::assertEquals(true, $value);
    }
}

class CrossFileTestCaseChild extends ExternalBaseTestCase
{
    public function testExternalParentStillChecked(mixed $value): void
    {
        // @mago-expect lint:phpunit/use-specific-assertions
        $this->assertSame(null, $value);
    }
}
