<?php

namespace Fedale\GridviewBundle\Column\Type;

/**
 * A column type whose value is a number, for an export that has numbers to write.
 * Optional: a type that does not implement it is exported as the text it draws.
 */
interface NumericTypeInterface
{
    /** The number of a raw value, or null when only the text drawn for it says it all. */
    public function toNumber(mixed $value): int|float|null;
}
