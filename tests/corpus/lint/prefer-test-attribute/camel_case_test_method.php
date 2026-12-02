<?php

class FooTest extends \PHPUnit\Framework\TestCase {
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testSomethingWorks(): void {}
}
