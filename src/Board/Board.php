<?php

namespace Fedale\GridviewBundle\Board;

use Doctrine\Common\Collections\ArrayCollection;
use Fedale\GridviewBundle\Row\Row;

/**
 * A grid's rows laid out in lanes.
 */
final class Board
{
    /**
     * @param list<Lane> $lanes
     * @param int        $total the records the grid's filters keep, in a lane or not
     */
    public function __construct(
        public readonly array $lanes,
        public readonly int $total,
    ) {
    }

    /**
     * The records that belong to no lane: no value in the lane field, or one the
     * board doesn't list. The template says how many, so none goes missing silently.
     */
    public function outside(): int
    {
        $inside = array_sum(array_map(static fn(Lane $lane): int => $lane->count, $this->lanes));

        // Counted by separate queries: a record deleted in between must not give -1.
        return max(0, $this->total - $inside);
    }

    /**
     * Every card on screen, lane after lane.
     *
     * @return ArrayCollection<int, Row>
     */
    public function rows(): ArrayCollection
    {
        $rows = [];
        foreach ($this->lanes as $lane) {
            array_push($rows, ...array_values($lane->rows->toArray()));
        }

        return new ArrayCollection($rows);
    }
}
