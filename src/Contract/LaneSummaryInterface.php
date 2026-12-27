<?php

namespace Fedale\GridviewBundle\Contract;

use Fedale\GridviewBundle\Board\LaneSummary;
use Fedale\GridviewBundle\DataSource\GridQuery;

/**
 * Opt-in capability for a {@see GridDataSourceInterface} that can count (and
 * total) every lane of a board in one query. Without it the board asks count()
 * once per lane and shows no totals.
 *
 * What to total is the source's own business: a grid tells it through its
 * `model`, which arrives untouched in {@see GridQuery::$source}.
 */
interface LaneSummaryInterface
{
    /**
     * @param GridQuery    $query     the grid's criteria and search, with no window and no lane
     * @param string       $laneField an attribute, to whitelist like any other (see {@see GridDataSourceInterface})
     * @param list<string> $lanes     the values of the lanes
     *
     * @return array<array-key, LaneSummary> by lane value; a lane left out holds no records
     */
    public function summarizeLanes(GridQuery $query, string $laneField, array $lanes): array;
}
