<?php

class FooTest extends \PHPUnit\Framework\TestCase {
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function test_something_works(): void {}
}
