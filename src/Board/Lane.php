<?php

namespace Fedale\GridviewBundle\Board;

use Doctrine\Common\Collections\ArrayCollection;
use Fedale\GridviewBundle\Row\Row;

/**
 * A lane with one page of its cards, as the board template draws it.
 */
final class Lane
{
    /**
     * @param int                       $count    the records of the lane, on screen or not
     * @param list<string>              $totals
     * @param ArrayCollection<int, Row> $rows
     * @param int                       $page     1-based
     * @param int                       $position its place among the lanes, from 1
     */
    public function __construct(
        public readonly LaneDefinition $definition,
        public readonly int $count,
        public readonly array $totals,
        public readonly ArrayCollection $rows,
        public readonly int $page,
        public readonly int $size,
        public readonly int $position = 1,
    ) {
    }

    /** The page after this one, null when this is the last. */
    public function nextPage(): ?int
    {
        return $this->page < intdiv($this->count + $this->size - 1, $this->size) ? $this->page + 1 : null;
    }
}
