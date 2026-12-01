<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Prophecy;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_diff;
use function array_map;
use function strtolower;

/**
 * Builds and reads the `MethodProphecy` type of a call that sets up a
 * prophesized method.
 *
 * The type gets two parameters: the prophesized classes and the method
 * name, such as `MethodProphecy<Foo, 'send'>`. `MethodProphecy` isn't
 * generic, but Mago keeps the parameters through its `$this` returns and in
 * variables. So the method of a later call, such as `$send->willReturn(true)`,
 * is read from the receiver type.
 *
 * @internal
 */
final class MethodProphecyType
{
    private function __construct() {}

    /**
     * The type of a call on the receiver that sets up the named method.
     *
     * Mago passes one `ObjectProphecy` as the receiver. A call on a bare
     * prophecy, such as `ObjectProphecy<object>`, gets a plain
     * `MethodProphecy`. Its method can't be checked, so the parameters would
     * only show up in Mago's messages about the value.
     *
     * @param list<non-empty-string> $prophesized The classes of the prophecy, from ProphesizedMethod::classes().
     * @param non-empty-string $name The method name, in any case.
     */
    public static function of(?Type $receiver, array $prophesized, string $name): Type
    {
        $atomic = $receiver?->atomicTypes[0] ?? null;
        $classes =
            $atomic instanceof NamedObjectType && $atomic->name === ProphesizedMethod::OBJECT_PROPHECY
                ? $atomic->parameters[0] ?? null
                : null;
        $known = array_diff(array_map(strtolower(...), $prophesized), ['object']);

        return $classes === null || $known === []
            ? Type::namedObject(ProphesizedMethod::METHOD_PROPHECY)
            : Type::namedObject(ProphesizedMethod::METHOD_PROPHECY, $classes, Type::literalString($name));
    }

    /**
     * The `ObjectProphecy` type and the method name from the type parameters, or null.
     *
     * It's null when the type doesn't have the parameters, or has them for
     * more than one method.
     *
     * Mago keeps `MethodProphecy<Foo, 'send'>|MethodProphecy<Foo, 'find'>`
     * as two members, so a variable set on two branches isn't checked.
     *
     * @return array{Type, non-empty-string}|null
     */
    public static function setUpBy(?Type $type): ?array
    {
        $found = null;
        foreach ($type->atomicTypes ?? [] as $atomic) {
            if (!$atomic instanceof NamedObjectType || $atomic->name !== ProphesizedMethod::METHOD_PROPHECY) {
                continue;
            }

            $classes = $atomic->parameters[0] ?? null;
            $name = (string) ($atomic->parameters[1] ?? null)?->getLiteralString();
            if ($found !== null || $classes === null || $name === '') {
                return null;
            }

            $found = [Type::namedObject(ProphesizedMethod::OBJECT_PROPHECY, $classes), $name];
        }

        return $found;
    }
}
