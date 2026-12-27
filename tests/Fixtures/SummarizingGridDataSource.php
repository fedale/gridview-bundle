<?php

namespace Fedale\GridviewBundle\Tests\Fixtures;

use Fedale\GridviewBundle\Board\LaneSummary;
use Fedale\GridviewBundle\Contract\LaneSummaryInterface;
use Fedale\GridviewBundle\DataSource\GridQuery;

/**
 * The in-memory source, with the summaries of the lanes given to it.
 */
class SummarizingGridDataSource extends InMemoryGridDataSource implements LaneSummaryInterface
{
    /**
     * @param list<array<string, mixed>>    $rows
     * @param array<array-key, LaneSummary> $summaries
     */
    public function __construct(array $rows, private array $summaries)
    {
        parent::__construct($rows);
    }

    public function summarizeLanes(GridQuery $query, string $laneField, array $lanes): array
    {
        $this->calls[] = ['summarize', $query];

        return $this->summaries;
    }
}
