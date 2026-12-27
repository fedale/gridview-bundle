<?php

namespace Fedale\GridviewBundle\Board;

/**
 * What a data source knows about a whole lane, beyond the cards on screen.
 */
final class LaneSummary
{
    /**
     * @param list<string> $totals ready to show, one per line. The bundle never
     *                             adds them up: amounts in two currencies are two totals
     */
    public function __construct(
        public readonly int $count,
        public readonly array $totals = [],
    ) {
    }
}
