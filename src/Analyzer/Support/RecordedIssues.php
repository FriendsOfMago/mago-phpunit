<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Support;

use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;

/**
 * Issues kept by a reporter instead of being reported.
 *
 * @internal
 */
final class RecordedIssues
{
    /**
     * @var list<array{Level, string, Issue}>
     */
    public array $issues = [];

    /**
     * Keeps the issue with its level and code.
     */
    public function add(Level $level, string $code, Issue $issue): void
    {
        $this->issues[] = [$level, $code, $issue];
    }
}
