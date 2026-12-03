<?php

/**
 * @file
 * Property hook names (`$prop::get` and `$prop::set`) on PHPUnit doubles,
 * split by PHPUnit major version.
 */

declare(strict_types=1);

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

    public string $backedGetOnly = 'a' {
        get => $this->backedGetOnly;
    }

    public string $backedSetOnly = 'a' {
        set => $value;
    }

    public string $virtualSetOnly {
        set {}
    }

    final public string $sealedProp {
        get => 'a';
    }

    public string $finalGet {
        final get => 'a';
        set {}
    }

    public string $finalGetOnly {
        final get => 'a';
    }

    private string $hiddenProp {
        get => 'a';
    }

    public string $plain = 'a';
}

class HookedRecordChild extends HookedRecord {}

class BackingParent
{
    public string $over = 'a';

    private string $hiddenOver = 'a';

    public function hiddenOver(): string
    {
        return $this->hiddenOver;
    }
}

class BackingChild extends BackingParent
{
    public string $over {
        get => 'x';
    }

    public string $hiddenOver {
        get => 'x';
    }
}

class InheritedHooksParent
{
    public string $both = 'a' {
        get => $this->both;
        set => $value;
    }

    public string $virtualBoth {
        get => 'v';
        set {}
    }

    public string $getOnly = 'a' {
        get => $this->getOnly;
    }
}

class InheritedHooksChild extends InheritedHooksParent
{
    public string $both {
        get => 'x';
    }

    public string $virtualBoth {
        get => 'x';
    }

    public string $getOnly = 'b' {
        set => $value;
    }
}

class InheritedHooksPlain extends InheritedHooksParent
{
    public string $getOnly = 'b';
    public string $virtualBoth = 'z';
}

class InheritedFinalParent
{
    public string $finalGet = 'a' {
        final get => $this->finalGet;
        set => $value;
    }
}

class InheritedFinalChild extends InheritedFinalParent
{
    public string $finalGet = 'b' {
        set => $value;
    }
}

interface HookedContract
{
    public string $title { get; }
}

interface HookedContractChild extends HookedContract
{
    public string $title { set; }
}

abstract class HookedContractAbstract implements HookedContractChild {}

class HookedContractPlain implements HookedContract
{
    public string $title = 'a';
}

abstract class AbstractHooksParent
{
    abstract public string $both { get; set; }
}

class AbstractHooksPlain extends AbstractHooksParent
{
    public string $both = 'a';
}

class AbstractHooksGetOnly extends AbstractHooksParent
{
    public string $both = 'a' {
        get => $this->both;
    }
}

class CaseTwins
{
    public string $pair {
        get => 'a';
    }

    public string $PAIR {
        set {}
    }
}

class CaseTwinsParent
{
    public string $Name {
        get => 'a';
    }
}

class CaseTwinsChild extends CaseTwinsParent
{
    public string $name {
        get => 'a';
        set {}
    }
}

class CaseTwinsPlain
{
    public string $pair = 'a';

    public string $PAIR {
        get => 'a';
    }
}

class CaseTwinsClosed
{
    final public string $pair {
        get => 'a';
    }

    private string $PAIR {
        get => 'a';
    }

    public function pair(): string
    {
        return $this->PAIR;
    }
}

// Corpus: PHPUnit 10 and earlier.
final class MockPropertyHooksUnsupportedTest extends TestCase
{
    public function testHookNamesAreRejectedOnPhpunit10(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$both::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$both::set');
    }
}

// Corpus: PHPUnit 11 and later.
final class MockPropertyHooksTest extends TestCase
{
    public function testDeclaredHooks(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$both::get');
        $stub->method('$both::set');
        $stub->method('$getOnly::get');
        $stub->method('$backedGetOnly::get');
        $stub->method('$backedSetOnly::set');
        $stub->method('$virtualSetOnly::set');
        $stub->method('$finalGet::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$sealedProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGet::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGetOnly::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$finalGetOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$hiddenProp::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$plain::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$PLAIN::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$missing::get');

        $child = $this->createStub(HookedRecordChild::class);
        $child->method('$both::get');
        $child->method('$BOTH::get');
        $child->method('$Both::SET');

        $contract = $this->createStub(HookedContract::class);
        $contract->method('$title::get');
        $contract->method('$TITLE::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$missing::get');
    }

    public function testInheritedHooks(): void
    {
        $child = $this->createStub(InheritedHooksChild::class);
        $child->method('$both::set');
        $child->method('$virtualBoth::set');
        $child->method('$getOnly::get');

        $plain = $this->createStub(InheritedHooksPlain::class);
        $plain->method('$getOnly::get');
        $plain->method('$virtualBoth::get');
        $plain->method('$virtualBoth::set');

        $contract = $this->createStub(HookedContractChild::class);
        $contract->method('$title::get');
        $contract->method('$title::set');

        $abstractContract = $this->createStub(HookedContractAbstract::class);
        $abstractContract->method('$title::get');
        $abstractContract->method('$title::set');

        $plainContract = $this->createStub(HookedContractPlain::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $plainContract->method('$title::get');

        $abstractPlain = $this->createStub(AbstractHooksPlain::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $abstractPlain->method('$both::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $abstractPlain->method('$both::set');

        $abstractGetOnly = $this->createStub(AbstractHooksGetOnly::class);
        $abstractGetOnly->method('$both::get');
    }

    /**
     * PHPUnit lowercases the hook names, so a name can be meant for any property that matches without case.
     */
    public function testPropertiesThatDifferInCase(): void
    {
        $twins = $this->createStub(CaseTwins::class);
        $twins->method('$pair::get');
        $twins->method('$pair::set');
        $twins->method('$PAIR::get');
        $twins->method('$Pair::get');
        $twins->method('$Pair::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $twins->method('$pairs::get');

        $child = $this->createStub(CaseTwinsChild::class);
        $child->method('$Name::set');
        $child->method('$name::set');

        $plain = $this->createStub(CaseTwinsPlain::class);
        $plain->method('$pair::get');

        $closed = $this->createStub(CaseTwinsClosed::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $closed->method('$pair::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $closed->method('$PAIR::get');
    }
}

// Corpus: PHPUnit 11 only.
final class MockPropertyHooksDeclaredOnlyTest extends TestCase
{
    public function testUndeclaredHooksAreRejectedOnPhpunit11(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$getOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$backedGetOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$backedSetOnly::get');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$title::set');

        $override = $this->createStub(BackingChild::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $override->method('$over::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $override->method('$hiddenOver::set');

        $plain = $this->createStub(InheritedHooksPlain::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $plain->method('$getOnly::set');

        $abstractGetOnly = $this->createStub(AbstractHooksGetOnly::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $abstractGetOnly->method('$both::set');
    }
}

// Corpus: PHPUnit 12 and later.
final class MockPropertyHooksBackedOtherHookTest extends TestCase
{
    public function testBackedOtherHooksAreGenerated(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$backedGetOnly::set');
        $stub->method('$backedSetOnly::get');

        $override = $this->createStub(BackingChild::class);
        $override->method('$over::set');

        $plain = $this->createStub(InheritedHooksPlain::class);
        $plain->method('$getOnly::set');

        $abstractGetOnly = $this->createStub(AbstractHooksGetOnly::class);
        $abstractGetOnly->method('$both::set');
    }
}

// Corpus: PHPUnit 12 only.
final class MockPropertyHooksVirtualRejectedTest extends TestCase
{
    public function testVirtualOtherHooksAreRejectedOnPhpunit12(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$getOnly::set');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $contract->method('$title::set');

        $override = $this->createStub(BackingChild::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $override->method('$hiddenOver::set');
    }
}

// Corpus: PHPUnit 13 and later.
final class MockPropertyHooksVirtualGeneratedTest extends TestCase
{
    public function testVirtualOtherHooksAreGeneratedOnPhpunit13(): void
    {
        $stub = $this->createStub(HookedRecord::class);
        $stub->method('$getOnly::set');
        $stub->method('$virtualSetOnly::get');

        $contract = $this->createStub(HookedContract::class);
        $contract->method('$title::set');

        $override = $this->createStub(BackingChild::class);
        $override->method('$hiddenOver::set');

        $finalChild = $this->createStub(InheritedFinalChild::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $finalChild->method('$finalGet::get');
    }
}
