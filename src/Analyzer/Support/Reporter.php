<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Support;

use Mago\Sdk\Analyzer\LifecycleContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Internal\Text\Utf8Issue;

use function array_slice;

/**
 * Reports check and hook findings on the current lifecycle context.
 *
 * @internal
 */
final class Reporter
{
    /**
     * @param ?string $file The file of an issue placed by a span alone. It's
     *   needed after the analysis, where there isn't a current file.
     * @param ?RecordedIssues $recorded Where the issues are kept instead of
     *   being reported, or null to report them.
     */
    public function __construct(
        private readonly LifecycleContext $context,
        private readonly ?string $file = null,
        public readonly ?RecordedIssues $recorded = null,
    ) {}

    /**
     * Reports the issue as an error.
     */
    public function error(string $code, Issue $issue): void
    {
        $this->emit(Level::Error, $code, $issue);
    }

    /**
     * Reports the issue as a warning.
     */
    public function warning(string $code, Issue $issue): void
    {
        $this->emit(Level::Warning, $code, $issue);
    }

    /**
     * Reports the issue, or keeps it when the issues are recorded.
     */
    private function emit(Level $level, string $code, Issue $issue): void
    {
        $issue = $this->file === null ? $issue : self::inFile($issue, $this->file);
        if ($this->recorded !== null) {
            $this->recorded->add($level, $code, $issue);

            return;
        }

        self::report($this->context, $level, $code, $issue);
    }

    /**
     * The issue with the file set on each of its annotations that doesn't have one.
     */
    private static function inFile(Issue $issue, string $file): Issue
    {
        $primary = $issue->annotations[0];
        $placed = Issue::at(
            $issue->message,
            new SourceLocation($primary->file ?? $file, $primary->span),
            $primary->message,
        );
        foreach ($issue->notes as $note) {
            $placed = $placed->withNote($note);
        }

        foreach (array_slice($issue->annotations, offset: 1) as $annotation) {
            $placed = $placed->withSecondaryLocation(
                new SourceLocation($annotation->file ?? $file, $annotation->span),
                $annotation->message,
            );
        }

        foreach ($issue->edits as $edit) {
            $placed = $placed->withEdit($edit);
        }

        $placed = $issue->help === null ? $placed : $placed->withHelp($issue->help);

        return $issue->link === null ? $placed : $placed->withLink($issue->link);
    }

    /**
     * Reports the issue with its text made valid UTF-8.
     *
     * Every analyzer issue of the extension goes through here. Mago stops the
     * whole analysis on an issue with text that isn't valid UTF-8.
     */
    public static function report(LifecycleContext $context, Level $level, string $code, Issue $issue): void
    {
        $context->report($level, $code, Utf8Issue::valid($issue));
    }

    /**
     * Builds an issue with an optional help text.
     *
     * @param Span|SourceLocation $where A node span in the current file, or a
     *   metadata location, which has its own file.
     */
    public static function issue(string $message, Span|SourceLocation $where, ?string $help = null): Issue
    {
        $issue = $where instanceof Span ? Issue::new($message, $where) : Issue::at($message, $where);

        return $help === null ? $issue : $issue->withHelp($help);
    }
}
