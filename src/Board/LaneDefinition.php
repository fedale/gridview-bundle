<?php

namespace Fedale\GridviewBundle\Board;

/**
 * One lane of a board as the grid declares it: the value its records hold in
 * the lane field, and how its heading looks.
 */
final class LaneDefinition
{
    public function __construct(
        public readonly string $value,
        public readonly string $label,
        public readonly ?string $tone = null,
    ) {
    }
}
