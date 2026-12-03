<?php

/**
 * @file
 * A file with only a trait. The rule runs alone on this folder. The trait's methods are read from
 * this file, not from a class of the file checked before it.
 */

trait SharedTrialTests
{
    private int $count = 0;

    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testFromTrait(): void {}
}
