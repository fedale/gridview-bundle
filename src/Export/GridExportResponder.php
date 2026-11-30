<?php

namespace Fedale\GridviewBundle\Export;

use Fedale\GridviewBundle\Grid\Gridview;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Answers an export request for a grid: picks the exporter from `?format=`,
 * honors the per-grid allow-list, narrows the columns to the ones the page
 * reported in `?cols=`, and returns the exporter's download.
 *
 * {@see \Fedale\GridviewBundle\Controller\AbstractGridController::export()}
 * goes through here, and so can a host that builds its grids at runtime
 * (a data-source grid with no grid controller), instead of copying the action.
 *
 * Stateless: the request is passed to each call and never kept, so the
 * service is safe to share across requests in a worker.
 */
class GridExportResponder
{
    public function __construct(private GridExporterRegistry $exporters)
    {
    }

    /**
     * The download for this request, or a 404 when `?format=` names no
     * offered exporter.
     *
     * @param list<string>|null $formats   allow-list of exporter keys; null or [] offers every exporter
     * @param bool              $followsUi whether `?cols=` narrows and orders the columns
     *
     * @throws NotFoundHttpException
     */
    public function respond(
        Request $request,
        Gridview $grid,
        string $filename,
        ?array $formats = null,
        bool $followsUi = true,
    ): Response {
        return $this->export($this->pick($request, $this->formats($formats)), $request, $grid, $filename, $followsUi);
    }

    /**
     * The download from an exporter already chosen by the caller — for a host
     * whose format list isn't an allow-list of registered keys (one computed
     * per user, say).
     */
    public function export(
        ExporterInterface $exporter,
        Request $request,
        Gridview $grid,
        string $filename,
        bool $followsUi = true,
    ): Response {
        return $exporter->export(
            $grid->getExportRows(),
            $grid->getExportColumns($followsUi ? $this->reportedColumns($request) : null),
            ['filename' => $filename],
        );
    }

    /**
     * The exporters a grid offers, in order: every registered one, or, given a
     * non-empty allow-list, the listed ones in the list's order. Unknown keys are
     * skipped, so an allow-list can name an exporter another app doesn't install.
     *
     * @param list<string>|null $allow
     *
     * @return list<ExporterInterface>
     */
    public function formats(?array $allow = null): array
    {
        $all = $this->exporters->all();
        if ($allow === null || $allow === []) {
            return array_values($all);
        }

        $picked = [];
        foreach ($allow as $key) {
            if (isset($all[$key])) {
                $picked[] = $all[$key];
            }
        }

        return $picked;
    }

    /**
     * The exporter `?format=` asks for among the offered ones. A format left out
     * of the menu must not be reachable by typing `?format=<key>` either.
     *
     * @param list<ExporterInterface> $offered
     *
     * @throws NotFoundHttpException
     */
    public function pick(Request $request, array $offered): ExporterInterface
    {
        // Read through all() so an array-shaped `format` is a 404, not a 500.
        $format = $request->query->all()['format'] ?? 'csv';
        if (\is_string($format)) {
            foreach ($offered as $exporter) {
                if ($exporter->getKey() === $format) {
                    return $exporter;
                }
            }
        }

        throw new NotFoundHttpException(sprintf('Unknown export format "%s".', \is_string($format) ? $format : get_debug_type($format)));
    }

    /**
     * The ordered column keys the page reported, or null when the request
     * carries none — an export link built by hand then exports the full
     * configured set.
     *
     * Unknown keys are harmless: {@see Gridview::getExportColumns()} matches them
     * against the grid's own columns and ignores the rest.
     *
     * @return list<string>|null
     */
    private function reportedColumns(Request $request): ?array
    {
        // Read through all() so an array-shaped `cols` cannot blow up the request.
        $cols = $request->query->all()['cols'] ?? null;
        if (!\is_string($cols) || trim($cols) === '') {
            return null;
        }

        $keys = array_values(array_filter(
            array_map('trim', explode(',', $cols)),
            static fn(string $key) => $key !== '',
        ));

        // All separators and no keys says nothing about the grid; treat it as the
        // absent parameter rather than as "export no columns".
        return $keys === [] ? null : $keys;
    }
}
