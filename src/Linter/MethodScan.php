<?php

declare(strict_types=1);

namespace MagoPHPUnit\Linter;

use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_filter;
use function array_key_exists;
use function array_values;
use function stripos;
use function strtolower;

/**
 * Finds the assertion calls and direct methods of a class-like once for all the rules that ask.
 *
 * Mago sends a whole file in one request. The worker runs every active rule
 * on a class or trait before it moves to the next node, and passes the same
 * file and node objects to each rule. So the file's pre-scans and the answers
 * per class-like and method are kept for the last file, and the rules share them.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class MethodScan
{
    /**
     * The scan shared by the rules of this worker.
     */
    private static ?self $shared = null;

    /**
     * The last file.
     */
    private ?SourceFile $file = null;

    /**
     * Whether the last file has the text `assert`, which starts the name of
     * every assertion.
     */
    private bool $assertions = false;

    /**
     * Whether the last file has the text `test`, which every test method
     * needs in its name, a `#[Test]` attribute or a `@test` tag.
     */
    private bool $tests = false;

    /**
     * Whether the last file has the text `extends`, which every non-trait
     * test case needs on its class declaration.
     */
    private bool $extends = false;

    /**
     * The name mentions of the last file, or null before a class-like is searched.
     */
    private ?NameMentions $mentions = null;

    /**
     * The call index of the last file, or null before a method body is searched.
     */
    private ?CallIndex $index = null;

    /**
     * The direct methods of each checked class-like of the last file when it can be a test case, keyed by node id.
     *
     * @var array<int, list<Node>>
     */
    private array $methodsByClass = [];

    /**
     * Whether each checked method of the last file is a test, keyed by node id.
     *
     * @var array<int, bool>
     */
    private array $testsByMethod = [];

    /**
     * The assertion and helper calls of each checked method of the last file, keyed by node id.
     *
     * @var array<int, list<AssertionCall>>
     */
    private array $callsByMethod = [];

    /**
     * The scan shared by every rule of this worker.
     */
    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    /**
     * The direct methods of a trait or of a class with an `extends` clause, found once per class-like.
     *
     * A file without the text `extends` doesn't have a class with a parent, so its classes aren't read.
     *
     * @return list<Node>
     */
    public function testCaseMethods(SourceFile $file, Node $classLike): array
    {
        // `file()` runs first, for a trait too. It drops the answers cached for the previous file.
        if (!$this->file($file)->extends && $classLike->kind === NodeKind::Class_) {
            return [];
        }

        return $this->methodsByClass[$classLike->id] ??= self::ownMethods($file, $classLike);
    }

    /**
     * The assertion calls in test methods of a trait or subclass, or an empty list.
     *
     * @return list<AssertionCall>
     */
    public function assertionsInTest(SourceFile $file, Node $classLike): array
    {
        if (!$this->file($file)->assertions || !$this->tests) {
            return [];
        }

        $found = [];
        foreach ($this->methodsWithMentions($file, $classLike) as $method) {
            // The calls are looked up first. Most methods don't have any, and
            // the test check reads more nodes than a lookup without a mention.
            $calls = self::assertionsOnly($this->calls($file, $method));
            if ($calls === [] || !($this->testsByMethod[$method->id] ??= TestMethods::isTest($file, $method))) {
                continue;
            }

            foreach ($calls as $call) {
                $found[] = $call;
            }
        }

        return $found;
    }

    /**
     * The assertion and helper calls in each test method of a trait or subclass, or an empty list.
     *
     * @return list<array{Node, list<AssertionCall>}>
     */
    public function callsInTest(SourceFile $file, Node $classLike): array
    {
        if (!$this->file($file)->tests) {
            return [];
        }

        $found = [];
        foreach ($this->methodsWithMentions($file, $classLike) as $method) {
            $calls = $this->calls($file, $method);
            if ($calls === [] || !($this->testsByMethod[$method->id] ??= TestMethods::isTest($file, $method))) {
                continue;
            }

            $found[] = [$method, $calls];
        }

        return $found;
    }

    /**
     * The assertion calls in any method of a trait or subclass, or an empty list.
     *
     * @return list<AssertionCall>
     */
    public function assertionsInMethod(SourceFile $file, Node $classLike): array
    {
        if (!$this->file($file)->assertions) {
            return [];
        }

        $found = [];
        foreach ($this->methodsWithMentions($file, $classLike) as $method) {
            foreach (self::assertionsOnly($this->calls($file, $method)) as $call) {
                $found[] = $call;
            }
        }

        return $found;
    }

    /**
     * Reads the text of a new file once, and forgets the cached answers of the previous file.
     *
     * The worker passes one file object for every node of a request.
     *
     * @return $this
     */
    private function file(SourceFile $file): self
    {
        if ($this->file !== $file) {
            $this->file = $file;
            $this->assertions = stripos($file->contents, needle: 'assert') !== false;
            $this->tests = stripos($file->contents, needle: 'test') !== false;
            $this->extends = stripos($file->contents, needle: 'extends') !== false;
            $this->mentions = null;
            $this->index = null;
            $this->methodsByClass = [];
            $this->testsByMethod = [];
            $this->callsByMethod = [];
        }

        return $this;
    }

    /**
     * The direct methods of a class-like that can be a test case and mentions an assertion or helper.
     *
     * @return list<Node>
     */
    private function methodsWithMentions(SourceFile $file, Node $classLike): array
    {
        $this->mentions ??= new NameMentions($file->contents);
        if (!$this->mentions->within($classLike->span)) {
            return [];
        }

        return $this->testCaseMethods($file, $classLike);
    }

    /**
     * The assertion and helper calls in the method's body, found once per method.
     *
     * @return list<AssertionCall>
     */
    private function calls(SourceFile $file, Node $method): array
    {
        if (array_key_exists($method->id, $this->callsByMethod)) {
            return $this->callsByMethod[$method->id];
        }

        // A method without a mention doesn't have a call, so its nodes
        // aren't read.
        $this->mentions ??= new NameMentions($file->contents);
        if (!$this->mentions->within($method->span)) {
            return $this->callsByMethod[$method->id] = [];
        }

        $body = $file->getFirstDescendant($method, NodeKind::MethodBody);
        if ($body === null) {
            return $this->callsByMethod[$method->id] = [];
        }

        $this->index ??= new CallIndex($file, $this->mentions);
        $names = [AssertionNames::ASSERTIONS, AssertionNames::HELPERS];
        $calls = [];
        foreach ($this->index->callsIn($file, $body) as [$node, $operator]) {
            $call = TestMethods::call($file, $node, $operator, $names);
            if ($call !== null) {
                $calls[] = $call;
            }
        }

        return $this->callsByMethod[$method->id] = $calls;
    }

    /**
     * Reads the method nodes of a trait or class, or returns an empty list for a class without an `extends` node.
     *
     * @return list<Node>
     */
    private static function ownMethods(SourceFile $file, Node $classLike): array
    {
        if ($classLike->kind !== NodeKind::Trait && $classLike->kind !== NodeKind::Class_) {
            return [];
        }

        $children = $file->getChildren($classLike);
        if ($classLike->kind === NodeKind::Class_) {
            $extends = false;
            foreach ($children as $child) {
                if ($child->kind !== NodeKind::Extends) {
                    continue;
                }

                $extends = true;
                break;
            }

            if (!$extends) {
                return [];
            }
        }

        // Only direct members are read. A method of an anonymous class in a
        // method body belongs to that class.
        $methods = [];
        foreach ($children as $member) {
            $method = $member->kind === NodeKind::ClassLikeMember ? $file->getChildren($member)[0] ?? null : null;
            if ($method?->kind === NodeKind::Method) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /**
     * The calls to an assertion, without the helpers.
     *
     * @param list<AssertionCall> $calls
     *
     * @return list<AssertionCall>
     */
    private static function assertionsOnly(array $calls): array
    {
        return array_values(array_filter($calls, static fn(AssertionCall $call): bool => array_key_exists(
            strtolower($call->name),
            AssertionNames::ASSERTIONS,
        )));
    }
}
