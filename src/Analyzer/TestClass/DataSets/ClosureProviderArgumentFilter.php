<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function preg_match;

/**
 * Drops Mago's "less specific" argument reports for the closure of a `#[DataProviderClosure]` attribute.
 *
 * PHPUnit 13.5 documents the closure as `Closure(): iterable<array-key, array<mixed>>`.
 * Mago reports a generator declared `: iterable`, or a first-class callable
 * of a method declared `: array`, as less specific than that type. The data
 * sets of both may still be arrays. The data set checks report each data set
 * that isn't an array on its own line. Mago's `invalid-argument` and
 * `possibly-invalid-argument` reports stay.
 *
 * @internal
 */
final class ClosureProviderArgumentFilter implements IssueFilterHook
{
    /**
     * Matches the closure passed to the attribute in the message of Mago's report.
     */
    private const MESSAGE = '/ argument #1 of `PHPUnit\\\\Framework\\\\Attributes\\\\DataProviderClosure::__construct`: expected `[^`]+`, but provided type `\((?:pure-)?closure\(/';

    /**
     * Filters the reports of an argument type that's less specific than the parameter type.
     */
    public function getCodes(): array
    {
        return ['less-specific-argument', 'less-specific-nested-argument-type'];
    }

    /**
     * Removes the report when the attribute gets a closure.
     */
    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        return preg_match(self::MESSAGE, $context->issue->message) === 1
            ? IssueFilterDecision::Remove
            : IssueFilterDecision::Keep;
    }
}
