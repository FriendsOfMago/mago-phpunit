<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer;

use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use MagoPHPUnit\Analyzer\Assertion\AssertCountHook;
use MagoPHPUnit\Analyzer\Assertion\AssertionFunctionHook;
use MagoPHPUnit\Analyzer\Assertion\AssertionFunctionProvider;
use MagoPHPUnit\Analyzer\Assertion\AssertionProvider;
use MagoPHPUnit\Analyzer\Assertion\RedundantAssertionHook;
use MagoPHPUnit\Analyzer\Mock\IntersectionDoubleHook;
use MagoPHPUnit\Analyzer\Mock\IntersectionMockProvider;
use MagoPHPUnit\Analyzer\Mock\MockBuilderMethodsHook;
use MagoPHPUnit\Analyzer\Mock\MockCallOrder;
use MagoPHPUnit\Analyzer\Mock\MockerNarrowing;
use MagoPHPUnit\Analyzer\Mock\MockerTypeProvider;
use MagoPHPUnit\Analyzer\Mock\MockMethodHook;
use MagoPHPUnit\Analyzer\Mock\MockReturnHook;
use MagoPHPUnit\Analyzer\Mock\MockUnionArgumentFilter;
use MagoPHPUnit\Analyzer\Mock\MockUnionProvider;
use MagoPHPUnit\Analyzer\Mock\PlainMockCallHook;
use MagoPHPUnit\Analyzer\Mock\TraitDoubleProvider;
use MagoPHPUnit\Analyzer\Prophecy\BareProphecyArgumentFilter;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyCallProvider;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyDoubleHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyReturnArgumentHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyReturnHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecySetUpHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyThisOutProvider;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyTokenHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyTypeTokenHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyUnionHook;
use MagoPHPUnit\Analyzer\Prophecy\ProphecyYieldHook;
use MagoPHPUnit\Analyzer\TestClass\DataSets\ClosureProviderArgumentFilter;
use MagoPHPUnit\Analyzer\TestClass\DataSets\OtherFileProviderCheck;
use MagoPHPUnit\Analyzer\TestClass\TestClassHook;

use function array_keys;

/**
 * Registers the extension's providers, filters and hooks with the analyzer.
 *
 * @internal
 */
final class PHPUnitPlugin implements Plugin
{
    private const TEST_CASE = 'PHPUnit\Framework\TestCase';

    private const ATTRIBUTES = 'PHPUnit\Framework\Attributes\\';

    /**
     * Returns the plugin's identifier, name and description.
     */
    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(
            identifier: 'phpunit',
            name: 'PHPUnit',
            description: 'Narrows the assertions left untagged by PHPUnit, types intersection mocks, mock unions and Prophecy calls, checks the arguments and return values of Prophecy calls and the classes and methods Prophecy cannot double, and reports invalid data providers, mocked methods that do not exist, mock return values that do not fit the return type of the method, missing parent setUp() calls, invalid covers and assertions that always pass.',
        );
    }

    /**
     * Registers the providers, filters and hooks.
     *
     * The providers add types and narrowing that are missing from the PHPUnit
     * and Prophecy declarations. The hooks report mistakes in tests that
     * PHPUnit only finds when the tests run.
     */
    public function register(PluginRegistry $registry): void
    {
        $registry->enableProviderMemoization();
        $assertions = new AssertionProvider();
        $registry->registerMethodAssertionProvider($assertions);
        $registry->registerFunctionAssertionProvider(new AssertionFunctionProvider($assertions));
        $registry->registerMethodReturnTypeProvider(new IntersectionMockProvider());
        $registry->registerMethodCallAnalysisHook(new IntersectionDoubleHook());
        $registry->registerMethodReturnTypeProvider(new TraitDoubleProvider());
        $registry->registerMethodReturnTypeProvider(new MockUnionProvider());
        $registry->registerMethodReturnTypeProvider(new MockerTypeProvider());
        $registry->registerMethodAssertionProvider(new MockerNarrowing());
        $registry->registerIssueFilterHook(new MockUnionArgumentFilter());
        $registry->registerIssueFilterHook(new UncheckedExceptionFilter());
        $registry->registerIssueFilterHook(new LifecycleTagFilter());
        $registry->registerMethodCallAnalysisHook(new MockMethodHook());
        $registry->registerMethodCallAnalysisHook(new MockReturnHook());
        $registry->registerMethodCallAnalysisHook(new MockCallOrder());
        $registry->registerMethodCallAnalysisHook(new MockBuilderMethodsHook());
        $registry->registerMethodCallAnalysisHook(new AssertCountHook());
        $registry->registerMethodCallAnalysisHook(new PlainMockCallHook('expects'));
        $registry->registerMethodCallAnalysisHook(new PlainMockCallHook('method'));
        foreach (array_keys(RedundantAssertionHook::METHODS) as $method) {
            $registry->registerMethodCallAnalysisHook(new RedundantAssertionHook($method));
        }

        $registry->registerNodeAnalysisHook(new AssertionFunctionHook());

        $registry->registerClassLikeAnalysisHook(new TestClassHook());
        $registry->registerAfterAnalysisHook(new OtherFileProviderCheck());
        $registry->registerIssueFilterHook(new ClosureProviderArgumentFilter());

        $registry->registerMethodReturnTypeProvider(new ProphecyCallProvider());
        $registry->registerNodeAnalysisHook(new ProphecyUnionHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyReturnHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyReturnArgumentHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyYieldHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyDoubleHook());
        $registry->registerMethodCallAnalysisHook(new ProphecySetUpHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyTypeTokenHook());
        $registry->registerMethodCallAnalysisHook(new ProphecyTokenHook());
        $registry->registerIssueFilterHook(new BareProphecyArgumentFilter());
        $thisOut = new ProphecyThisOutProvider();
        $registry->registerMethodReturnTypeProvider($thisOut);
        $registry->registerMethodAssertionProvider($thisOut);

        self::registerLifecycleMethods($registry);
    }

    /**
     * Registers the methods run by PHPUnit around each test.
     *
     * PHPUnit runs `setUp()`, `assertPreConditions()` and the `#[Before]`
     * and `#[PreCondition]` methods before each test, so the properties set
     * there count as initialized. The hook methods count as used, so a
     * private or protected one in a final class isn't reported as
     * `unused-method`.
     *
     * PHPUnit 13.1 and earlier fail the test on a private hook method, since
     * they can't call it. These registrations don't take a visibility, so a
     * private hook method of the test class itself counts on every version.
     * The `#[BeforeClass]` and `#[AfterClass]` methods aren't registered.
     * PHPUnit only calls public ones. A public method isn't reported as
     * unused.
     */
    private static function registerLifecycleMethods(PluginRegistry $registry): void
    {
        foreach (['setUp', 'assertPreConditions'] as $method) {
            $registry->registerClassInitializer(self::TEST_CASE, method: $method);
        }

        foreach (['Before', 'PreCondition'] as $hook) {
            $registry->registerAttributedClassInitializer(self::TEST_CASE, attribute: self::ATTRIBUTES . $hook);
        }

        foreach (['Before', 'After', 'PreCondition', 'PostCondition'] as $hook) {
            $registry->registerAttributedEntryPoint(self::TEST_CASE, attribute: self::ATTRIBUTES . $hook);
        }
    }
}
