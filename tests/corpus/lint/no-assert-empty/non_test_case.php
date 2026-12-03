<?php

class PlainHelper
{
    public function check(array $values): void
    {
        $this->assertEmpty($values);
        self::assertNotEmpty($values);
    }
}

class CrossFileTestCaseChild extends ExternalBaseTestCase
{
    public function check(array $values): void
    {
        // @mago-expect lint:phpunit/no-assert-empty
        $this->assertEmpty($values);
    }
}
