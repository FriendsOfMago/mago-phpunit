<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MethodFields;
use Mago\Sdk\Analyzer\Metadata\TypeMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Span;
use MagoPHPUnit\Internal\Declaration\ClassLikeRanges;
use MagoPHPUnit\Internal\Text\CodeMask;
use MagoPHPUnit\Internal\Type\Comparisons;
use MagoPHPUnit\Internal\Type\Types;

use function array_map;
use function count;
use function in_array;
use function preg_match;
use function preg_quote;
use function strcasecmp;
use function substr;

use const PREG_OFFSET_CAPTURE;
use const PREG_UNMATCHED_AS_NULL;

/**
 * Drops the argument report for a value documented as `X|MockObject` and passed where `X` is expected.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class MockUnionArgumentFilter implements IssueFilterHook
{
    private const MOCK_OBJECT = 'PHPUnit\Framework\MockObject\MockObject';

    /**
     * Members skipped when the passed union is checked. Mago reports a `null`
     * member separately as `possibly-null-argument`.
     */
    private const SKIPPED = [self::MOCK_OBJECT, 'null'];

    /**
     * Matches the expected and the passed type in the message of Mago's report.
     */
    private const MESSAGE = '/expected `(?<expected>[^`]+)`, but possibly received `(?<received>[^`]+)`\.$/';

    /**
     * The brackets that keep a `|` inside a member of a printed union, such as a generic, a shape or a callable.
     */
    private const BRACKETS = '<>{}()[]';

    private const CLASS_NAME = '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+$/';

    /**
     * Matches an argument that is only a variable, or a property or a method call on `$this`, `self`, `static` or `parent`.
     */
    private const DECLARED = '/^(?:
        \$(?!this\b)(?<variable>[\w\x80-\xff]+)
        | (?:\$this\s*->|(?:self|static|(?<parent>parent))\s*::)\s*(?:
            (?<method>[\w\x80-\xff]+)\s*(?<list>\((?:[^()]++|(?&list))*+\))
            | \$?(?<property>[\w\x80-\xff]+)
        )
    )\s*$/xi';

    /**
     * Filters `possibly-invalid-argument` reports.
     */
    public function getCodes(): array
    {
        return ['possibly-invalid-argument'];
    }

    /**
     * Removes the report when `MockObject` is the only member that doesn't fit.
     *
     * Tests document mocks as `X|MockObject`, from before PHP had intersection
     * types. Drupal core's `UnitTestCase` helpers return them that way too. At
     * runtime the value is both. phpstan-phpunit treats the union as
     * `X&MockObject` in a docblock, and as a plain union in a native type.
     * Mago checks each half on its own and reports the `MockObject` half as a
     * possibly invalid argument.
     *
     * The report is removed when every other member of the passed union is
     * the expected type or a class that fits it. A `null` member is ignored.
     * The report stays for any other member that doesn't fit, and for a
     * native union.
     */
    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];
        if (preg_match(self::MESSAGE, $context->issue->message, $matches) !== 1) {
            return IssueFilterDecision::Keep;
        }

        $received = Types::unionMembers($matches['received'], brackets: self::BRACKETS);
        if (!in_array(self::MOCK_OBJECT, $received, strict: true)) {
            return IssueFilterDecision::Keep;
        }

        $expected = Types::unionMembers($matches['expected'], brackets: self::BRACKETS);
        $types = new Comparisons($context->types, $context->codebase);
        $others = 0;
        foreach ($received as $member) {
            if (in_array($member, self::SKIPPED, strict: true)) {
                continue;
            }

            if (!self::fits($types, $member, $expected)) {
                return IssueFilterDecision::Keep;
            }

            $others++;
        }

        return $others > 0 && !self::isNativeUnion($context) ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }

    /**
     * Whether one member of the passed union is a member of the expected
     * type, or a class that fits one of its classes.
     *
     * @param list<string> $expected
     */
    private static function fits(Comparisons $types, string $member, array $expected): bool
    {
        if (in_array($member, $expected, strict: true)) {
            return true;
        }

        if (preg_match(self::CLASS_NAME, $member) !== 1) {
            return false;
        }

        foreach ($expected as $class) {
            if (
                preg_match(self::CLASS_NAME, $class) === 1
                && $types->isContainedBy(Type::namedObject($member), Type::namedObject($class))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the argument is declared with a native union that has `MockObject` as a member.
     *
     * A mock of any class can be assigned to a native `X|MockObject`, so the
     * report is correct there. A docblock type takes precedence over the
     * native type, the same as in PHPStan. Only a parameter of the method,
     * and a property or a method call on `$this`, `self`, `static` or
     * `parent` are looked up. Any other argument, such as a local variable,
     * counts as documented.
     */
    private static function isNativeUnion(IssueFilterContext $context): bool
    {
        $span = $context->issue->annotations[0]->span ?? null;
        if ($span === null) {
            return false;
        }

        $matches = [];
        $argument = CodeMask::fragment(substr($context->contents, $span->start, $span->length()));
        if (preg_match(self::DECLARED, $argument, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }

        $codebase = $context->codebase;
        $scope = ClassLikeRanges::classAt($codebase, $context->contents, $span);
        $class = $matches['parent'] === null ? $scope?->name : $scope?->directParentClass;
        if ($class === null) {
            return false;
        }

        $declared = match (true) {
            $matches['property'] !== null => $codebase->getDeclaringProperty($class, '$' . $matches['property'])?->type,
            $matches['method'] !== null => self::returned($codebase, $class, $matches['method']),
            default => self::parameter($context, $class, $span, '$' . $matches['variable']),
        };

        return $declared !== null && !$declared->fromDocblock && self::hasMockMember($declared->type);
    }

    /**
     * The return type of the method, from a docblock when there's one.
     *
     * PHPStan inherits the `@return` tag of a parent class, an interface or a
     * trait. Mago doesn't add an inherited tag to a method with a native
     * return type, so every declaration of the method is checked.
     */
    private static function returned(Codebase $codebase, string $class, string $method): ?TypeMetadata
    {
        $declarations = $codebase->getMultipleDeclaringMethods(array_map(
            static fn(string $name): MemberIdentifier => new MemberIdentifier($name, $method),
            [$class, ...$codebase->getClassAncestors($class), ...($codebase->getClassLike($class)?->usedTraits ?? [])],
        ));
        foreach ($declarations as $declaration) {
            if ($declaration?->returnType?->fromDocblock === true) {
                return $declaration->returnType;
            }
        }

        return $declarations[0]?->returnType ?? null;
    }

    /**
     * The type of the parameter with that name, from the class's method around the span.
     *
     * Returns null when the variable is used before the span, other than in a
     * call or a property read on it, such as `$mock->method('send')`. Any other
     * use may be an assignment, an inline `@var` tag or a closure's parameter
     * with the same name, so the variable may have another type.
     */
    private static function parameter(
        IssueFilterContext $context,
        string $class,
        Span $span,
        string $name,
    ): ?TypeMetadata {
        $fields = MethodFields::LOCATIONS | MethodFields::PARAMETERS;
        foreach ($context->codebase->findMethods(class: $class, fields: $fields, declaredOnly: true) as $method) {
            $body = $method->location?->span;
            if ($body === null || $span->start < $body->start || $span->end > $body->end) {
                continue;
            }

            foreach ($method->parameters ?? [] as $parameter) {
                if ($parameter->name !== $name) {
                    continue;
                }

                $found = [];
                $mention = '/(?<!::)' . preg_quote($name, delimiter: '/') . '(?![\w\x80-\xff]|\s*\??->)/';
                $after = $parameter->nameLocation->span->end;
                preg_match($mention, $context->contents, $found, PREG_OFFSET_CAPTURE, $after);

                return ($found[0][1] ?? null) === $span->start ? $parameter->type : null;
            }
        }

        return null;
    }

    /**
     * Whether the type is a union with a plain `MockObject` as one of its members.
     */
    private static function hasMockMember(?Type $type): bool
    {
        $atomics = $type->atomicTypes ?? [];
        if (count($atomics) < 2) {
            return false;
        }

        foreach ($atomics as $atomic) {
            if (
                $atomic instanceof NamedObjectType
                && ($atomic->intersections ?? []) === []
                && strcasecmp($atomic->name, self::MOCK_OBJECT) === 0
            ) {
                return true;
            }
        }

        return false;
    }
}
