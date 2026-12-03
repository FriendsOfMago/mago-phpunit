<?php

class PlainHelper
{
    public function testUnrelated(): void {}
}

interface SomeContract
{
    public function testContract(): void;
}

class CrossFileTestCaseChild extends ExternalBaseTestCase
{
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testExternalParentStillChecked(): void {}
}

trait SharedTestTrait
{
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testInTrait(): void {}
}
