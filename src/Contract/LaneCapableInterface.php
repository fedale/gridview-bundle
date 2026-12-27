<?php

namespace Fedale\GridviewBundle\Contract;

use Fedale\GridviewBundle\Board\Board;
use Fedale\GridviewBundle\Board\BoardConfig;
use Fedale\GridviewBundle\Board\Lane;
use Fedale\GridviewBundle\Board\LaneDefinition;

/**
 * Opt-in capability for a data provider that can read a grid lane by lane, which
 * the `board` renderer needs: one page of rows would show whatever lanes those
 * rows happen to have. A grid whose provider doesn't implement it never offers
 * the board and falls back to its other renderers.
 *
 * Both methods apply the filters, the search and the sort of the grid.
 */
interface LaneCapableInterface
{
    /** Every lane with its first page. */
    public function getBoard(BoardConfig $config): Board;

    /** One lane, at a page of it (1-based; the first with its totals); a page past the last has no rows. */
    public function getLane(BoardConfig $config, LaneDefinition $lane, int $page): Lane;
}
