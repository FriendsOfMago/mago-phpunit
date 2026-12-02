<?php

class PlainHelper
{
    public function testUnrelated(int $value): void
    {
        $this->assertEquals(1, $value);
        self::assertNotEquals('x', $value);
    }
}

class CrossFileTestCaseChild extends ExternalBaseTestCase
{
    public function testExternalParentStillChecked(int $value): void
    {
        // @mago-expect lint:phpunit/strict-assertions
        $this->assertEquals(1, $value);
    }
}
