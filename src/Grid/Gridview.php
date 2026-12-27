<?php

namespace Fedale\GridviewBundle\Grid;

use Doctrine\Common\Collections\ArrayCollection;
use Fedale\GridviewBundle\Board\Board;
use Fedale\GridviewBundle\Board\BoardConfig;
use Fedale\GridviewBundle\Column\AbstractColumn;
use Fedale\GridviewBundle\Column\CheckboxColumn;
use Fedale\GridviewBundle\Column\ColumnFactory;
use Fedale\GridviewBundle\Column\Config\ColumnConfigInterface;
use Fedale\GridviewBundle\Column\DataColumn;
use Fedale\GridviewBundle\Contract\AggregatableInterface;
use Fedale\GridviewBundle\Contract\ChildCountResolverInterface;
use Fedale\GridviewBundle\Contract\ColumnAwareDataProviderInterface;
use Fedale\GridviewBundle\Contract\ColumnInterface;
use Fedale\GridviewBundle\Contract\DataProviderInterface;
use Fedale\GridviewBundle\Contract\GridviewInterface;
use Fedale\GridviewBundle\Contract\GroupingCapableInterface;
use Fedale\GridviewBundle\Contract\LaneCapableInterface;
use Fedale\GridviewBundle\Contract\PaginationConfiguringInterface;
use Fedale\GridviewBundle\Contract\ScopeVerifiableInterface;
use Fedale\GridviewBundle\Contract\SearchFormInterface;
use Fedale\GridviewBundle\Contract\SearchModelInterface;
use Fedale\GridviewBundle\Filter\FilterDefaultNormalizer;
use Fedale\GridviewBundle\Filter\FilterType;
use Fedale\GridviewBundle\Grid\State\GridviewUrlState;
use Fedale\GridviewBundle\Profiler\GridviewProfile;
use Fedale\GridviewBundle\Row\Row;
use Fedale\GridviewBundle\Service\GridviewService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * @phpstan-import-type ColumnSpec from \Fedale\GridviewBundle\Column\ColumnFactory
 */
class Gridview implements GridviewInterface
{
    private ArrayCollection $columns;
    private DataProviderInterface $dataProvider;
    private GridviewUrlState $urlState;
    private Environment $twig;
    private SearchFormInterface $searchForm;
    private ?array $dataProviderOptions = null;
    private array $defaultFilterParams = [];
    private bool $dataProviderInitialized = false;

    /**
     * The filters the grid registered, keyed by request param key:
     * [filter type, attribute]. Handed to a provider that applies the filters
     * itself ({@see ColumnAwareDataProviderInterface}); an entity grid never
     * reads it, its filters go through `search.map` or the repository.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private array $filterSpecs = [];

    /**
     * Filters dropped because no search model was set: without one a filter is
     * never added to the form, silently. Recorded so the builder can refuse a
     * grid that would otherwise lose its filters without a word.
     *
     * @var list<string>
     */
    private array $filtersSkippedForMissingSearchModel = [];

    /** Whether the request's global search term has reached the data provider. */
    private bool $globalSearchApplied = false;
    private ?GroupingConfig $groupingConfig = null;

    /** @var array<int, ColumnInterface>|null */
    private ?array $childColumns = null;

    /**
     * Resolved footer summaries, keyed by the same column key the table sections
     * use (`attribute` or `col<index>`), each already rendered to a string/Markup.
     * Empty when no column declares a footer. Populated by renderGrid().
     *
     * @var array<string, \Twig\Markup|string>|null
     */
    private ?array $footerSummaries = null;

    /** The rows by lane, when renderGrid() drew the `board` renderer. */
    private ?Board $board = null;

    protected ?string $key = null;
    protected ?string $id = null;
    protected string $prefix = 'grid_';
    protected static int $counter = 0;

    public string $emptyCell = '&nbsp;';

    public array $attr = [];
    public array $containerAttr = [];
    public array $headerAttr = [];
    public array $filterAttr = [];
    public array $rowAttr = [];
    public $rowOptions = [];

    /** Active framework theme name (e.g. 'default', 'bootstrap5'). */
    public string $theme = 'default';

    /**
     * Pre-resolved class map (class key => concrete classes) for the active
     * theme, injected by the builder from the ThemeRegistry. Templates read it
     * via {@see cls()}.
     *
     * @var array<string, string>
     */
    private array $classMap = [];

    public ?SearchModelInterface $searchModel = null;

    /**
     * True when {@see renderGrid()} caught a failure while the data provider was
     * fetching rows (e.g. an HTTP-backed provider whose endpoint is down or
     * returns 4xx/5xx). The page still renders; the grid body shows an
     * explanatory message instead of rows. See the empty-state templates.
     */
    public bool $dataLoadFailed = false;

    /**
     * Human-readable detail of the data-load failure, exposed only in debug
     * (Twig debug mode). Null in production, where a generic message is shown.
     */
    public ?string $dataErrorDetail = null;

    /**
     * `display` / `behavior` / `integration` are a readability grouping only —
     * see GridviewConfigRegistry — there is no semantic significance to the
     * split beyond making the tree easier to scan.
     */
    protected array $options = [
        'display' => [
            'caption' => null,
            'title' => null,
            // Data-renderer configuration. `default` is the initial/active strategy
            // (picks sections/dataview/{renderer}.html.twig); `map` holds one entry
            // per available renderer, keyed by name, whose value is that renderer's
            // option bag (e.g. template, min, gap). The runtime {viewSwitcher} offers
            // exactly the map keys — more than one entry surfaces it; empty/single =
            // single-view grid (the table strategy is the fallback). Built-in
            // renderers: 'table' (default), 'list', 'card', 'board' (see BoardConfig).
            'renderer' => [
                'default' => 'table',
                'map'     => [],
            ],
            'emptyText' => 'No records found',
            // Shown in the grid body when the data provider fails to load rows,
            // in place of the rows. Source-as-key, localized like emptyText.
            'dataErrorText' => 'The data could not be loaded.',
            'showThead' => true,
            'showTfoot' => true,
            'addLabel' => 'Add',
            // Full-page CRUD wrapper template; ex `crud.pageTemplate`.
            'crudTemplate' => null,
            // Single source of truth — see GridviewConfigRegistry::LAYOUT_DEFAULTS.
            'layout' => GridviewConfigRegistry::LAYOUT_DEFAULTS,
        ],
        'behavior' => [
            'useTurbo' => true,
            'globalSearch' => [],
            'formName' => 'fedaleForm',
            'maxQueryLength' => 4000,
            // 'modal' | 'page' | 'custom'; ex `crud.mode`.
            'crudMode' => 'modal',
            'filterControls' => [
                // Render the per-column filters in the header (the funnel icon plus
                // the filter <thead> row). When false neither is emitted at all.
                'inHeader' => true,
                'inlineClear' => false,
                // Filter-bar auto-population. null → derived from the active renderer:
                // ON for non-table views (list/card have no header filters), OFF for
                // table. Explicit true/false overrides. See getFilterBarColumns().
                'autoBar' => null,
                // Default clear mode(s) for all columns that don't specify filter.clear
                // explicitly. Accepts the same format as filter.clear (string, array,
                // or extended form). When null, the default is ['header'] plus 'input'
                // if inlineClear is true (retro-compatible). Set to 'none' to hide all
                // clear affordances by default (per-column specs still override).
                'clear' => null,
                // Multi/relation filters: hide the search box and the
                // select/deselect/invert toolbar when a column has fewer than this
                // many options. Overridable per column via filter.options.controls_threshold.
                'choiceControlsThreshold' => 20,
            ],
            'pagination' => [
                'pageSelect' => true,
                'pageSelectThreshold' => 10,
            ],
            'reorderColumns' => false,
            'responsive' => false,
            'restriction' => false,
            // Row grouping: parent rows that expand to reveal a relation's
            // records as child rows. See GroupingConfig for the accepted keys
            // (enabled, mode, relation, columns, label, childKey, limit). Empty
            // = ungrouped. Only takes effect when the data provider can resolve
            // children (implements GroupingCapableInterface).
            'grouping' => [],
        ],
        'integration' => [
            // Full route name for the list action, driving the filter form
            // action plus sort/pagination links. It is the narrow, more powerful
            // form of routeNames['index']: it takes a complete route name (even
            // from another prefix), whereas the routeNames map only appends a
            // suffix to the controller's own prefix. Wins when both are set.
            'routeName' => null,
            'addRoute' => null,
        ],
    ];

    public function __construct(
        private GridviewService $gridviewService,
        private ColumnFactory $columnFactory,
    ) {
        $this->columns = new ArrayCollection();
        $this->twig = $this->gridviewService->getEnvironment();
        $this->searchForm = $this->gridviewService->getSearchForm();
        $this->dataProvider = $this->gridviewService->getDataProvider();
    }

    public function getKey(): string
    {
        if ($this->key === null) {
            // Prefer the stable, per-grid id (entity short name by default) so the
            // key is unique and reproducible across requests. Fall back to the
            // positional counter only for grids built without an id — a bare
            // counter collides between single-grid pages (every page's first grid
            // is "grid_0"), which leaks column-visibility state across grids.
            $this->key = $this->id ?? ($this->prefix . static::$counter++);
        }

        return $this->key;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getColumns(): ArrayCollection
    {
        return $this->columns;
    }

    /**
     * Columns to render in the data region (header, body, footer, filter row and
     * the "Columns" toggle): registered columns active in the `index` context AND
     * taking part in the requested view. Columns inactive in `index` only stay in
     * {@see getColumns()} (filterable, exportable, editable in forms) but produce
     * no cell.
     *
     * $view defaults to the ACTIVE renderer, so every section of one render —
     * thead, tbody, tfoot, the filter row, the card/list items — sees the same
     * list without asking for it. Pass a name to inspect another view.
     */
    public function getIndexColumns(?string $view = null): ArrayCollection
    {
        $view ??= $this->getRenderer();

        // Re-index to contiguous 0..n keys so the per-column `data-col` used by
        // the visibility/reorder JS (derived from the preserved keys here and
        // from loop.index0 in thead/tbody) stays aligned across sections.
        return new ArrayCollection(array_values(
            $this->columns->filter(
                // The per-view axis lives on AbstractColumn, not the interface: a
                // column implementing ColumnInterface directly takes part in every
                // view, as it did before the axis existed.
                static fn(ColumnInterface $c) => $c->isActiveIn('index')
                    && (!$c instanceof AbstractColumn || $c->isActiveInView($view))
            )->toArray()
        ));
    }

    public function addColumn(ColumnInterface $column): void
    {
        $this->columns->add($column);
    }

    /**
     * Size-variant class for the CRUD modal dialog (`modal.dialog.sm|md|lg|xl`),
     * chosen from the number of columns active in `create`/`update` — the
     * fields the add/edit form actually renders. Resolved once here (rather
     * than per add/edit/clone request) because `_modal.html.twig` renders the
     * modal shell a single time per grid, shared by every CRUD request for it.
     */
    public function crudModalSizeClass(): string
    {
        $fieldCount = $this->columns
            ->filter(static fn (ColumnInterface $c) => $c->isActiveIn('create') || $c->isActiveIn('update'))
            ->count();

        $size = match (true) {
            $fieldCount <= 4  => 'sm',
            $fieldCount <= 8  => 'md',
            $fieldCount <= 14 => 'lg',
            default           => 'xl',
        };

        return $this->cls('modal.dialog.' . $size);
    }

    /**
     * Resolved grouping configuration, built once from the `behavior.grouping`
     * option and the grid's entity (the parent class the relation hangs off).
     */
    public function getGroupingConfig(): GroupingConfig
    {
        return $this->groupingConfig ??= GroupingConfig::fromArray(
            $this->options['behavior']['grouping'] ?? [],
            $this->getDataClass(),
        );
    }

    /**
     * Whether this grid renders grouped parent/child rows: grouping is enabled
     * AND the data provider can actually resolve children. A provider without
     * the capability degrades to a plain, ungrouped grid.
     */
    public function isGrouped(): bool
    {
        if (!$this->getGroupingConfig()->isEnabled()) {
            return false;
        }

        return $this->dataProvider instanceof GroupingCapableInterface
            && $this->dataProvider->getChildResolver() !== null;
    }

    /**
     * The columns used to render each child row's sub-table, built from the
     * grouping `columns` specs through the same factory as the main columns.
     *
     * @return array<int, ColumnInterface>
     */
    public function getChildColumns(): array
    {
        if ($this->childColumns !== null) {
            return $this->childColumns;
        }

        $this->childColumns = [];
        foreach ($this->getGroupingConfig()->getChildColumns() as $key => $spec) {
            $column = $this->columnFactory->create($spec, $this, $key);
            $column->setGridview($this);
            // Child columns render in a nested sub-table; they are display-only,
            // so never sortable against the parent grid's Sort (a child header
            // sharing an attribute name would otherwise emit a parent sort link).
            $column->setSortable(false);
            $this->childColumns[] = $column;
        }

        return $this->childColumns;
    }

    /**
     * Per-column footer summaries for the current render, keyed by column key
     * (`attribute` or `col<index>`) — the same key the table footer template uses
     * to place each cell. Empty until renderGrid() has fetched the page data.
     *
     * @return array<string, \Twig\Markup|string>
     */
    public function getFooterSummaries(): array
    {
        return $this->footerSummaries ?? [];
    }

    /**
     * Resolve every column's footer cell. Dataset-scope aggregates are batched
     * into a single provider query (when the provider supports it); everything
     * else — page scope, custom closures, literal labels, or aggregates that
     * can't be expressed in the query — is resolved from the current page's rows.
     *
     * @param iterable<Row> $models
     */
    private function computeFooterSummaries(iterable $models): void
    {
        $columns = [];
        foreach ($this->getIndexColumns() as $i => $column) {
            if ($column instanceof AbstractColumn && $column->hasFooter()) {
                $columns[$column->getAttribute() ?? ('col' . $i)] = $column;
            }
        }

        if ($columns === []) {
            $this->footerSummaries = [];

            return;
        }

        $rows = \is_array($models) ? $models : iterator_to_array($models, false);

        // Batch every dataset-scope aggregate into one provider query.
        $aggregates = [];
        $aliasByKey = [];
        if ($this->dataProvider instanceof AggregatableInterface) {
            $rootAlias   = $this->dataProvider->getRootAlias();
            $expressions = [];
            foreach ($columns as $key => $column) {
                if (!$column instanceof DataColumn) {
                    continue;
                }
                $expr = $column->footerDatasetExpression($rootAlias);
                if ($expr === null) {
                    continue;
                }
                $alias = 'gvagg_' . \count($expressions);
                $expressions[$alias] = $expr;
                $aliasByKey[$key]    = $alias;
            }

            if ($expressions !== []) {
                $aggregates = $this->dataProvider->aggregate($expressions);
            }
        }

        $summaries = [];
        foreach ($columns as $key => $column) {
            $datasetValue = isset($aliasByKey[$key]) ? ($aggregates[$aliasByKey[$key]] ?? null) : null;
            $summaries[$key] = $column->renderFooter($datasetValue, $rows);
        }

        $this->footerSummaries = $summaries;
    }

    public function getDataProvider(): DataProviderInterface
    {
        return $this->dataProvider;
    }

    /** The Twig environment backing the grid, e.g. for columns rendering a cell template. */
    public function getTwig(): Environment
    {
        return $this->twig;
    }

    public function setDataProvider(DataProviderInterface $dataProvider): static
    {
        $this->dataProvider = $dataProvider;

        return $this;
    }

    public function setDataProviderOptions(array $dataProviderOptions): void
    {
        // Deferred: prepareModels() runs in initializeDataProvider() so that
        // filter defaults declared in setColumns() are known regardless of the
        // setDataProvider()/setColumns() call order.
        $this->dataProviderOptions = $dataProviderOptions;

        // First point at which `search.fields` is readable, and still before
        // initializeDataProvider() consumes the filter defaults.
        $this->registerSearchFields();
    }

    /**
     * The entity FQCN backing this grid (the data provider `model` option),
     * used as the data_class for generated CRUD forms and grouping. Null when
     * unset, or when `model` is a non-string provider config array (e.g. the
     * HTTP endpoint description JsonDataProvider consumes) — such a grid has no
     * entity class. The `model` option is `string|array` by contract, see
     * {@see \Fedale\GridviewBundle\Contract\DataProviderInterface::prepareModels()}.
     */
    public function getDataClass(): ?string
    {
        $model = $this->dataProviderOptions['model'] ?? null;

        return is_string($model) ? $model : null;
    }

    /**
     * All rows matching the current filters/sort, unpaginated (for export).
     *
     * @return iterable<Row>
     */
    public function getExportRows(): iterable
    {
        $this->initializeDataProvider();

        // The export carries the grid's query string, global search included:
        // without this the file ignored the search box the list honored.
        $request = $this->gridviewService->getRequest();
        if ($request !== null) {
            $this->applyGlobalSearch($request);
        }

        return $this->dataProvider->getAllData();
    }

    /**
     * Hands the request's global search term (`_q` under the form name) to the
     * data provider, once: EntityDataProvider::applyGlobalSearch() adds a
     * condition on every call, and both the list and the export reach here.
     */
    private function applyGlobalSearch(Request $request): void
    {
        $globalFields = $this->options['behavior']['globalSearch'];
        if ($this->globalSearchApplied || empty($globalFields)) {
            return;
        }

        $q = trim($request->query->all($this->options['behavior']['formName'])['_q'] ?? '');
        if ($q !== '') {
            $this->dataProvider->applyGlobalSearch($globalFields, $q);
            $this->globalSearchApplied = true;
        }
    }

    /**
     * Columns to export: those flagged `exportable`, or — when none is flagged —
     * the data columns the grid shows (structural and action columns excluded,
     * and so are the ones inactive in `index`: a field that exists only for the
     * CRUD form or the detail view — a slug, a rich-text body, an upload — has no
     * business in the file of a grid that never displays it. Flag it
     * `exportable` to put it back).
     *
     * $uiKeys is the ordered list of column keys the page reported for this
     * export (see {@see applyUiColumnState()}); null exports the whole set, as a
     * request that carries no column state does.
     *
     * @param list<string>|null $uiKeys
     *
     * @return ColumnInterface[]
     */
    public function getExportColumns(?array $uiKeys = null): array
    {
        $columns = $this->columns->toArray();

        $flagged = array_values(array_filter($columns, static fn($c) => $c->isExportable()));
        $selected = $flagged !== [] ? $flagged : array_values(array_filter(
            $columns,
            static fn($c) => $c->isToggleable()
                && $c->getAttribute() !== null
                && $c->isVisible()
                && $c->isActiveIn('index')
        ));

        return $uiKeys === null ? $selected : $this->applyUiColumnState($selected, $uiKeys);
    }

    /**
     * Reduce and reorder the export set to the columns the grid is actually
     * showing. Column visibility and reordering are client-side only, so without
     * the keys the page reports, a file exported from a grid with three columns
     * hidden and two moved would still carry every column in declaration order.
     *
     * The rule is per column, not per list: a column that CAN appear in the index
     * is exported only when the page reports it, in the reported order; a column
     * that never appears there — exportable but not rendered, say an internal
     * code meant for the file alone — has no key to be reported under, so it is
     * kept and appended after the reported ones.
     *
     * @param ColumnInterface[] $columns
     * @param list<string>      $uiKeys
     *
     * @return ColumnInterface[]
     */
    private function applyUiColumnState(array $columns, array $uiKeys): array
    {
        $reportable = [];
        foreach ($this->columns as $column) {
            $attribute = $column->getAttribute();
            if ($attribute !== null && $column->isActiveIn('index')) {
                $reportable[$attribute] = true;
            }
        }

        $onScreen = [];
        $offScreen = [];
        foreach ($columns as $column) {
            $attribute = $column->getAttribute();
            if ($attribute !== null && isset($reportable[$attribute])) {
                $onScreen[$attribute] = $column;
                continue;
            }
            $offScreen[] = $column;
        }

        $ordered = [];
        foreach ($uiKeys as $key) {
            if (isset($onScreen[$key])) {
                $ordered[] = $onScreen[$key];
                // A key repeated by the page (card/list items repeat their field
                // keys) must not duplicate the column in the file.
                unset($onScreen[$key]);
            }
        }

        return [...$ordered, ...$offScreen];
    }

    private function initializeDataProvider(): void
    {
        if ($this->dataProviderInitialized) {
            return;
        }
        $this->dataProviderInitialized = true;

        // Forward the configured form param name so the provider reads the request
        // filters under it (e.g. a global `formName: myform` override) instead of
        // the default 'fedaleForm'. Must precede setDefaultParams()/prepareModels(),
        // which both key off the form param name.
        $this->dataProvider->setFormName($this->options['behavior']['formName']);

        if ($this->defaultFilterParams !== []) {
            $this->dataProvider->setDefaultParams($this->defaultFilterParams);
        }

        if ($this->dataProviderOptions === null) {
            return;
        }

        // Forwarded before prepareModels() so the fallback QueryBuilder (used for
        // entities whose repository has no search()) is built with the right
        // alias and declarative filters.
        if (!empty($this->dataProviderOptions['alias'])) {
            $this->dataProvider->setAlias($this->dataProviderOptions['alias']);
        }
        // Declarative filter map, mirroring `sort`: an attribute-keyed `search.map`
        // (its twin is `sort.map`).
        $searchMap = $this->dataProviderOptions['search']['map'] ?? [];
        if (!empty($searchMap)) {
            $this->dataProvider->setSearchFields($searchMap);
        }
        // Appliers this grid brings for filter types the shared registry does not
        // know — a facet resolved by a lookup the query itself cannot join, say.
        // Declared here rather than registered into the registry from a
        // controller: see SearchForm::setAppliers() for why that distinction is
        // load-bearing under a worker runtime.
        $searchAppliers = $this->dataProviderOptions['search']['appliers'] ?? [];
        if (!empty($searchAppliers)) {
            $this->searchForm->setAppliers($searchAppliers);
        }
        if (!empty($this->dataProviderOptions['eager']) && method_exists($this->dataProvider, 'setEagerRelations')) {
            $this->dataProvider->setEagerRelations($this->dataProviderOptions['eager']);
        }

        // A provider that applies the filters itself gets them from the
        // columns, so a data-source grid needs no `search.map`.
        if ($this->dataProvider instanceof ColumnAwareDataProviderInterface) {
            $this->dataProvider->setFilterSpecs($this->filterSpecs);
        }

        $this->dataProvider->prepareModels($this->dataProviderOptions['model']);

        // Sort config is grouped under `sort`: `map` (attribute definitions),
        // `default` (initial order) and `multiSort` (multi-column toggle).
        $sortOptions = $this->dataProviderOptions['sort'] ?? [];
        if (!empty($sortOptions['map'])) {
            $this->dataProvider->getSort()->setAttributes($sortOptions['map']);
        } elseif ($this->dataProvider instanceof ColumnAwareDataProviderInterface) {
            // No DQL to map to: the sortable columns sort on their own
            // attribute, which is what the provider passes on to its source.
            $this->dataProvider->getSort()->setAttributes($this->sortableAttributes());
        }
        if (!empty($sortOptions['default'])) {
            $this->dataProvider->getSort()->setDefaultSort($sortOptions['default']);
        }
        if (!empty($sortOptions['multiSort'])) {
            $this->dataProvider->getSort()->setEnableMultiSort(true);
        }
        if (!empty($this->dataProviderOptions['pagination'])) {
            $this->dataProvider->getPagination()->setAttributes($this->dataProviderOptions['pagination']);
        }
        if (!empty($this->dataProviderOptions['ignoredAttributes'])) {
            $this->dataProvider->setIgnoredAttributes($this->dataProviderOptions['ignoredAttributes']);
        }

        // Pin sort/pagination/filter links to an explicit list route so the grid
        // renders correctly even when handled by a different route (e.g. a CRUD
        // POST returning a Turbo Stream). Falls back to the current _route.
        if (!empty($this->options['integration']['routeName'])) {
            $this->dataProvider->getPagination()->setRoute($this->options['integration']['routeName']);
        }
    }

    /**
     * @return list<string>
     */
    private function sortableAttributes(): array
    {
        $attributes = [];
        foreach ($this->columns as $column) {
            if ($column instanceof DataColumn && $column->isSortable()) {
                $attributes[] = $column->getAttribute();
            }
        }

        return array_values(array_unique($attributes));
    }

    public function getDefaultFilterParams(): array
    {
        return $this->defaultFilterParams;
    }

    public function getSearchModel(): ?SearchModelInterface
    {
        return $this->searchModel;
    }

    public function setSearchModel(?SearchModelInterface $searchModel): static
    {
        $this->searchModel = $searchModel;

        return $this;
    }

    /**
     * @param array<int, string|ColumnSpec|ColumnConfigInterface> $columns
     */
    public function setColumns(array $columns): static
    {
        // Composite specs first: a virtual column contributes the fields it is
        // built from, so the loop below only ever sees ordinary columns.
        foreach (ColumnFactory::expand($columns) as $key => $spec) {
            $column = $this->columnFactory->create($spec, $this, $key);
            $column->setGridview($this);

            // Inactive columns are dropped here, before any wiring: they never
            // reach the grid, its filters, the export or the CRUD form. This is
            // the access-control switch (who may see a column), distinct from
            // `visible` which only hides a registered column with CSS.
            if (!$column->isActive()) {
                continue;
            }

            if ($column->isFilterable() && isset($column->filter)) {
                $this->registerColumnFilter((string) $column->getAttribute(), $column->filter);
            }

            $this->addColumn($column);
        }

        return $this;
    }

    /**
     * The request param key a filter is submitted under: the declared name
     * (column attribute or `search.fields` key) with dots replaced by
     * underscores, so `t.name` travels as `fedaleForm[t_name]`.
     *
     * Mirrored by {@see \Fedale\GridviewBundle\Contract\SearchFormInterface::addFilter()}
     * and by the `filter`/`filterBar` templates — change them together.
     */
    public static function filterParamKey(string $name): string
    {
        return str_replace('.', '_', $name);
    }

    /**
     * Normalizes a filter spec — a column's `filter` key or a `search.fields`
     * entry, which share the same shape — into the options array forwarded to
     * the Symfony filter type, recording any declared `default` under
     * $paramKey so the data provider can apply it to a bare request.
     *
     * @param array<string, mixed> $filterSpec
     *
     * @return array<string, mixed>
     */
    private function buildFilterOptions(string $paramKey, array $filterSpec): array
    {
        $options = $filterSpec['options'] ?? [];

        // Consumed at render time by the filter template (emitted as a
        // Stimulus value), not a Symfony form option — drop it so the
        // filter type's OptionsResolver doesn't reject it.
        unset($options['controls_threshold']);

        if (isset($filterSpec['clientOptions'])) {
            $options['client_options'] = $filterSpec['clientOptions'];
        }

        if (array_key_exists('default', $filterSpec)) {
            $default = FilterDefaultNormalizer::normalize($filterSpec['type'], $filterSpec['default'], $options);
            $options['data'] ??= $default;
            $this->defaultFilterParams[$paramKey] = $default;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $filter the column's filter spec
     */
    private function registerColumnFilter(string $attribute, array $filter): void
    {
        if (!isset($this->searchModel)) {
            $this->filtersSkippedForMissingSearchModel[] = $attribute;

            return;
        }

        $paramKey = self::filterParamKey($attribute);
        $options = $this->buildFilterOptions($paramKey, $filter);
        $this->searchForm->addFilter($attribute, $filter['type'], $options);
        $this->filterSpecs[$paramKey] = [(string) $filter['type'], $attribute];
    }

    /**
     * The filters dropped because the grid had no search model when they were
     * registered (column filters and `search.fields` alike).
     *
     * @return list<string>
     */
    public function getFiltersSkippedForMissingSearchModel(): array
    {
        return $this->filtersSkippedForMissingSearchModel;
    }

    /**
     * Registers the controls declared in `search.fields`: filters that have no
     * column of their own, typically rendered in a search box detached from the
     * grid. Its twin `search.map` says how a param becomes SQL; the two are
     * deliberately separate because they are not 1:1 — a `map` entry with no
     * field is a filter driven by the URL or by a saved search, and a field
     * with no `map` entry is applied by the repository's own search().
     *
     * Called from setDataProviderOptions() rather than setColumns() for two
     * reasons: GridviewBuilder only buffers the data provider config and pushes
     * it in renderGridview(), so $dataProviderOptions is still null while the
     * columns are built; and this is the last point before
     * initializeDataProvider() consumes $defaultFilterParams, so a `default`
     * declared here still reaches the data provider.
     *
     * A column always wins over a `search.fields` entry of the same name. The
     * guard below makes that precedence hold whatever the call order, since
     * Form::add() replaces rather than rejects — which also makes the migration
     * path safe: declare the field, deploy, verify, then drop the column.
     */
    private function registerSearchFields(): void
    {
        if (!isset($this->searchModel)) {
            foreach (array_keys($this->dataProviderOptions['search']['fields'] ?? []) as $name) {
                $this->filtersSkippedForMissingSearchModel[] = (string) $name;
            }

            return;
        }

        foreach ($this->dataProviderOptions['search']['fields'] ?? [] as $name => $spec) {
            $name = (string) $name;
            $spec = \is_array($spec) ? $spec : ['type' => $spec];
            $spec['type'] = $this->resolveFilterType($spec['type'] ?? null, $name);

            $paramKey = self::filterParamKey($name);
            if ($this->searchForm->getModelType()->has($paramKey)) {
                continue;
            }

            $this->searchForm->addFilter($name, $spec['type'], $this->buildFilterOptions($paramKey, $spec));
            $this->filterSpecs[$paramKey] = [$spec['type'], $name];
        }
    }

    /**
     * Validates a `search.fields` type up front: addFilter() builds the form
     * type class name by string concatenation, so an unknown type would
     * otherwise surface as a "class not found" fatal.
     */
    private function resolveFilterType(mixed $type, string $name): string
    {
        if ($type instanceof FilterType) {
            return $type->value;
        }

        if (\is_string($type) && FilterType::tryFrom($type) !== null) {
            return $type;
        }

        throw new \InvalidArgumentException(sprintf(
            'Gridview "%s": search field "%s" declares filter type "%s", which is unknown. Available types: %s.',
            $this->getId() ?? '?',
            $name,
            \is_scalar($type) ? (string) $type : get_debug_type($type),
            implode(', ', array_column(FilterType::cases(), 'value')),
        ));
    }

    public function setOptions(array $options): void
    {
        if (isset($options['display']['layout'])) {
            $options['display']['layout'] = array_replace(
                $this->options['display']['layout'] ?? [],
                $options['display']['layout']
            );
        }
        if (isset($options['display']['renderer'])) {
            // A scalar renderer (e.g. `renderer: 'card'`) is shorthand for the
            // active strategy; normalize it into the {default, map} structure so
            // it merges instead of overwriting the whole renderer config.
            if (!is_array($options['display']['renderer'])) {
                $options['display']['renderer'] = ['default' => $options['display']['renderer']];
            }
            // Keep the `default` when a controller supplies only `map`; the `map`
            // itself is replaced wholesale (the controller owns the renderer set).
            $options['display']['renderer'] = array_replace(
                $this->options['display']['renderer'] ?? [],
                $options['display']['renderer']
            );
        }
        if (isset($options['display'])) {
            $this->options['display'] = array_replace($this->options['display'], $options['display']);
            unset($options['display']);
        }

        if (isset($options['behavior']['filterControls'])) {
            $options['behavior']['filterControls'] = array_replace(
                $this->options['behavior']['filterControls'] ?? [],
                $options['behavior']['filterControls']
            );
        }
        if (isset($options['behavior']['pagination'])) {
            $options['behavior']['pagination'] = array_replace(
                $this->options['behavior']['pagination'] ?? [],
                $options['behavior']['pagination']
            );
        }
        if (isset($options['behavior'])) {
            $this->options['behavior'] = array_replace($this->options['behavior'], $options['behavior']);
            unset($options['behavior']);
        }

        if (isset($options['integration'])) {
            $this->options['integration'] = array_replace($this->options['integration'], $options['integration']);
        }
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Inject the pre-resolved class map for the active theme (called by the
     * builder from the ThemeRegistry).
     *
     * @param array<string, string> $classMap
     */
    public function setClassMap(array $classMap): void
    {
        $this->classMap = $classMap;
    }

    /**
     * Resolve a presentational class key (e.g. 'btn.primary') to the active
     * theme's CSS classes, optionally appending extra literal classes/hooks.
     * Used in templates as `{{ gridview.cls('btn.primary') }}`.
     */
    public function cls(string $key, string $extra = ''): string
    {
        $classes = $this->classMap[$key] ?? '';

        return $extra !== '' ? trim($classes . ' ' . $extra) : $classes;
    }

    public function setAttributes(array $attributes): void
    {
        $this->rowAttr = $attributes['row'] ?? [];
        $this->containerAttr = $attributes['container'] ?? [];
        $this->headerAttr = $attributes['header'] ?? [];
        $this->filterAttr = $attributes['filter'] ?? [];

        unset($attributes['row'], $attributes['container'], $attributes['header'], $attributes['filter']);

        $this->attr = $attributes;
    }

    public function getUrlState(): GridviewUrlState
    {
        return $this->urlState;
    }

    /**
     * Active "chip" filters to render outside the table: one entry per index
     * column that opted into the `chip` clear mode AND currently has an applied
     * filter. Consumed by the `filterChips` layout section; the chip's close
     * button reuses the generic `gridview-filter#clearFilter` Stimulus action.
     *
     * @return list<array{field: string, label: ?string, display: ?string, icon: ?string}>
     */
    public function activeFilterChips(): array
    {
        $applied = $this->urlState->getFilters();
        $chips   = [];

        // Every index column, NOT just the ones the active view renders: a filter
        // stays applied in a view that hides its column, so its chip must stay
        // reachable — it is then the only affordance left to clear that filter.
        foreach ($this->columns as $column) {
            if (!$column instanceof DataColumn || !$column->isActiveIn('index')) {
                continue;
            }
            if (!$column->isFilterable() || empty($column->filter)) {
                continue;
            }

            $clear = $column->getFilterClear();
            if (!\in_array('chip', $clear['mode'], true)) {
                continue;
            }

            $field = self::filterParamKey((string) $column->getAttribute());
            if (!\array_key_exists($field, $applied)) {
                continue;
            }

            // Best-effort human value: scalars are shown as-is; complex filters
            // (range/relation arrays) render the label only.
            $value   = $applied[$field];
            $display = \is_scalar($value) ? (string) $value : null;

            $chips[] = [
                'field'   => $field,
                'label'   => $column->getLabel(),
                'display' => $display,
                'icon'    => $clear['chipIcon'],
            ];
        }

        return $chips;
    }

    public function hasCheckboxColumn(): bool
    {
        return $this->columns->exists(fn($k, $col) => $col instanceof CheckboxColumn);
    }

    public function hasHiddenColumns(): bool
    {
        return $this->columns->exists(fn($k, $col) => !$col->isVisible());
    }

    /**
     * Columns to render in the filter bar, resolving the tri-state `filterBar`
     * flag against {@see isAutoBar()}:
     *   - filterBar === true  → always included (explicit opt-in);
     *   - filterBar === false → always excluded (explicit exclusion);
     *   - filterBar === null  → included only when autoBar is active AND the
     *                           column is filterable with a filter defined.
     *
     * @return array<int, \Fedale\GridviewBundle\Column\DataColumn>
     */
    public function getFilterBarColumns(): array
    {
        $autoBar = $this->isAutoBar();

        return $this->columns
            ->filter(
                fn($col) => $col instanceof \Fedale\GridviewBundle\Column\DataColumn
                    && (
                        $col->filterBar === true
                        || ($autoBar
                            && $col->filterBar !== false
                            && $col->isFilterable()
                            && !empty($col->filter))
                    )
            )
            ->toArray();
    }

    public function hasFilterBar(): bool
    {
        return !empty($this->getFilterBarColumns());
    }

    public function parseLayout(string $section): array
    {
        preg_match_all('/\{(\w+)(?:\s+[^}]+)?\}/', $this->resolveLayout($section), $matches);

        return $matches[1];
    }

    /**
     * Like parseLayout(), but also extracts an optional per-token width given
     * inline in the layout string, e.g. "{globalSearch 40%} {export 20%}".
     * The width sizes the layout slot; the rendered control keeps its natural
     * size inside it. Returns a list of ['token' => string, 'width' => ?string].
     *
     * @return array<int, array{token: string, width: ?string}>
     */
    public function layoutTokens(string $section): array
    {
        preg_match_all('/\{(\w+)(?:\s+([^}]+?))?\s*\}/', $this->resolveLayout($section), $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as $match) {
            $tokens[] = [
                'token' => $match[1],
                'width' => isset($match[2]) ? $this->normalizeWidth($match[2]) : null,
            ];
        }

        return $tokens;
    }

    private function resolveLayout(string $section): string
    {
        $layout = $this->options['display']['layout'][$section] ?? null;

        if ($layout === null && $section === 'dataview') {
            $tokens = [];
            if ($this->options['display']['showThead']) {
                $tokens[] = '{thead}';
            }
            $tokens[] = '{filter}';
            $tokens[] = '{tbody}';
            if ($this->options['display']['showTfoot']) {
                $tokens[] = '{tfoot}';
            }
            $layout = implode(' ', $tokens);
        }

        $layout = (string) $layout;

        // Switchable grids: ensure the toolbar carries the view switcher and the
        // header-less sort/filter affordances, without clobbering a custom
        // layout. Additive and idempotent — a token already present (with or
        // without an inline width) is left untouched, and each of these collapses
        // to nothing when not applicable, so the toolbar stays stable across a
        // runtime view switch (see docs/05_layout.md "Token dynamics per renderer").
        if ($section === 'toolbar' && \count($this->getRenderers()) > 1) {
            foreach (['viewSwitcher', 'sortBar', 'filterBar'] as $token) {
                if (str_contains($layout, '{' . $token . '}') || str_contains($layout, '{' . $token . ' ')) {
                    continue;
                }
                $layout = $token === 'viewSwitcher'
                    ? trim('{viewSwitcher} ' . $layout)
                    : trim($layout . ' {' . $token . '}');
            }
        }

        return $layout;
    }

    /** Validates an inline width spec, returning a safe CSS length or null. */
    private function normalizeWidth(string $raw): ?string
    {
        $raw = trim($raw);

        if (preg_match('/^\d+(?:\.\d+)?$/', $raw)) {
            return $raw . '%';
        }

        return preg_match('/^\d+(?:\.\d+)?(?:%|px|rem|em)$/', $raw) ? $raw : null;
    }

    public function layoutTemplate(string $token): string
    {
        return $this->options['display']['layout']['templates'][$token]
            ?? "@FedaleGridview/gridview/sections/{$token}.html.twig";
    }

    public function isSlot(string $token): bool
    {
        return isset($this->options['display']['layout']['slots'][$token]);
    }

    public function slotContent(string $token): string
    {
        return $this->options['display']['layout']['slots'][$token] ?? '';
    }

    /**
     * A token is a region (recursive container) when a layout key of that name
     * exists — even with a null/empty value. The reserved sub-maps
     * (`templates`/`slots`/`attrs`) are configuration, not regions. The engine
     * dispatch ({@see OptionsExtension::includeToken()}) uses this to decide
     * whether to recurse into children or render a leaf block template.
     */
    /**
     * The ACTIVE data region renderer strategy, selecting the dataview template
     * sections/dataview/{renderer}.html.twig. It is the `view` chosen via the URL
     * when that view is in the allowed {@see getRenderers()} set, else the
     * configured `renderer.default` (falling back to the first mapped renderer,
     * then 'table'). Falls back to the default before the URL state is built
     * (i.e. outside renderGrid()).
     */
    public function getRenderer(): string
    {
        $map = $this->options['display']['renderer']['map'] ?? [];
        $default = $this->options['display']['renderer']['default'] ?? (array_key_first($map) ?? 'table');

        if (isset($this->urlState)) {
            $requested = $this->urlState->getView();
            if ($requested !== null && \in_array($requested, $this->getRenderers(), true)) {
                return $requested;
            }
        }

        // A board as the default of a grid that can't be read by lane.
        if ($default === BoardConfig::RENDERER && !$this->dataProvider instanceof LaneCapableInterface) {
            return $this->getRenderers()[0] ?? 'table';
        }

        return $default;
    }

    /**
     * The views the user may switch between at runtime — the keys of the
     * configured `renderer.map`, in declaration order. The {viewSwitcher} shows a
     * button per entry when there is more than one; empty/single = single-view grid.
     *
     * The `board` is left out when the data provider can't read by lane.
     *
     * @return list<string>
     */
    public function getRenderers(): array
    {
        $names = array_map('strval', array_keys($this->options['display']['renderer']['map'] ?? []));

        return $this->dataProvider instanceof LaneCapableInterface
            ? $names
            : array_values(array_diff($names, [BoardConfig::RENDERER]));
    }

    /**
     * The per-renderer option bag (e.g. `template`, `min`, `gap`, `titleField`)
     * for the named renderer, or an empty array when the renderer is not mapped.
     *
     * @return array<string, mixed>
     */
    public function rendererOptions(string $name): array
    {
        return $this->options['display']['renderer']['map'][$name] ?? [];
    }

    /**
     * Whether the filter bar auto-includes every filterable column. Resolves the
     * `filterControls.autoBar` flag: an explicit bool wins, otherwise it is
     * derived from the active renderer (ON for non-table views, which have no
     * header filters; OFF for table).
     */
    public function isAutoBar(): bool
    {
        $flag = $this->options['behavior']['filterControls']['autoBar'] ?? null;

        return $flag ?? ($this->getRenderer() !== 'table');
    }

    public function isRegion(string $token): bool
    {
        if (in_array($token, ['templates', 'slots', 'attrs'], true)) {
            return false;
        }

        return array_key_exists($token, $this->options['display']['layout']);
    }

    /**
     * HTML attributes for a region/internal, applied by its wrapper template via
     * `gridview.regionAttr(T)`. The legacy fixed bags map to canonical region
     * names (container→shell, the table-level attr→dataview, header→the header
     * region, filter/row→the table strategy internals); any other region reads
     * from the `layout.attrs[T]` map, which also overrides the legacy bags.
     *
     * @return array<string, mixed>
     */
    public function regionAttr(string $region): array
    {
        $base = match ($region) {
            'shell'    => $this->containerAttr,
            'dataview' => $this->attr,
            'header'   => $this->headerAttr,
            'filter'   => $this->filterAttr,
            'row'      => $this->rowAttr,
            default    => [],
        };

        $extra = $this->options['display']['layout']['attrs'][$region] ?? [];

        return $extra !== [] ? array_replace($base, $extra) : $base;
    }

    public function renderGrid(string $view, array $parameters = []): Response
    {
        $this->initializeDataProvider();

        $request = $this->gridviewService->getRequest();

        if ($request === null) {
            throw new \LogicException(
                'Gridview::renderGrid() needs the request being served, and none is on the'
                . ' RequestStack. Rendering a grid outside a request (e.g. from a console'
                . ' command) is not supported.'
            );
        }

        // Lazy grouping: a single parent's children, fetched on demand. Handled
        // before pagination/sort/URL-state — the child sub-table doesn't need any
        // of it, and the main grid's own page isn't necessarily involved.
        if ($this->isGrouped() && $request->query->has('_children')) {
            return $this->renderGroupChildren($request->query->get('_children'));
        }

        $formName = $this->options['behavior']['formName'];

        $this->urlState = GridviewUrlState::fromRequest(
            $request,
            $formName,
            $this->dataProvider->getSort()->getSortParam(),
            $this->dataProvider->getPagination()->getPageParamName(),
            $this->dataProvider->getPagination()->getPageSizeParam()
        );

        $globalFields = $this->options['behavior']['globalSearch'];

        if (isset($this->searchModel)) {
            if (!empty($globalFields)) {
                $this->searchForm->addGlobalSearch();
            }
            $this->searchForm->getModelType()->handleRequest($request);
            $parameters['form'] = $this->searchForm->getModelType()->createView();
        }

        $this->applyGlobalSearch($request);

        // Read outside the try below: a misconfigured board is the developer's
        // mistake, not a data source that is down.
        $boardConfig = $this->getRenderer() === BoardConfig::RENDERER
            ? BoardConfig::fromArray($this->rendererOptions(BoardConfig::RENDERER))
            : null;

        if ($boardConfig !== null && $request->query->has('_lane')) {
            return $this->renderLane($boardConfig, $request->query->getString('_lane'));
        }

        // Let the active paginator strategy influence data fetching before getData()
        // (e.g. virtual scroll disabling paging). Pure-presentation strategies
        // (numeric, infinite) don't implement the capability and are left untouched.
        $paginationOptions = $this->options['behavior']['pagination'] ?? [];
        $strategy = $this->gridviewService->getPaginatorStrategyRegistry()
            ->get($paginationOptions['mode'] ?? 'numeric');
        if ($strategy instanceof PaginationConfiguringInterface) {
            $strategy->configurePagination($this->dataProvider->getPagination(), $paginationOptions);
        }

        try {
            if ($boardConfig !== null && $this->dataProvider instanceof LaneCapableInterface) {
                $this->board = $this->dataProvider->getBoard($boardConfig);
                $models = $this->board->rows();
            } else {
                $models = $this->dataProvider->getData();
                $this->computeFooterSummaries($models);
                if ($this->isGrouped()) {
                    $this->applyGrouping($models);
                }
            }
        } catch (\Throwable $e) {
            // A grid is a dataview embedded in a host page (menu, sidebar,
            // layout): a data-source failure must degrade the grid body, not
            // replace the whole page with an error. Fall back to an empty result
            // and flag the failure so the template shows an explanatory message.
            // The exception detail surfaces in the UI only in debug; it is
            // always logged (when a logger is available) so the failure stays
            // discoverable in production instead of being swallowed silently.
            $this->dataLoadFailed = true;
            $this->dataErrorDetail = $this->twig->isDebug()
                ? sprintf('%s: %s', (new \ReflectionClass($e))->getShortName(), $e->getMessage())
                : null;
            $this->gridviewService->getLogger()?->error('Gridview data provider failed to load rows.', [
                'grid' => $this->id,
                'exception' => $e,
            ]);

            $models = new ArrayCollection();
        }

        $parameters = array_merge($parameters, [
            'gridview' => $this,
            'columns' => $this->columns,
            'models' => $models,
            'pagination' => $this->dataProvider->getPagination(),
        ]);

        $this->recordProfile($request, $view, $parameters['models'], $parameters['pagination']);

        // Infinite scroll: rows-only Turbo Stream for ?_rows=1 (append rows + replace
        // the infinite section). The requested page already drives getData(), so the
        // models in $parameters are the next page's rows.
        if ($boardConfig === null && $this->options['behavior']['useTurbo'] && $request->query->getBoolean('_rows')) {
            return new Response(
                $this->twig->render('@FedaleGridview/gridview/sections/_rows_stream.html.twig', $parameters),
                Response::HTTP_OK,
                ['Content-Type' => 'text/vnd.turbo-stream.html'],
            );
        }

        $template = ($this->options['behavior']['useTurbo'] && $request->headers->has('Turbo-Frame'))
            ? '@FedaleGridview/gridview/_grid.html.twig'
            : $view;

        return new Response($this->twig->render($template, $parameters));
    }

    /**
     * One lane as an HTML fragment, answering the `?_lane=` request of the
     * gridview-board controller: its next cards or, at page 1, the whole lane,
     * which it reads again after a move. A fragment and not a Turbo Stream, like
     * `?_children=`, so a grid with useTurbo off has it too.
     */
    private function renderLane(BoardConfig $config, string $value): Response
    {
        $definition = $config->lane($value);
        if ($definition === null || !$this->dataProvider instanceof LaneCapableInterface) {
            throw new NotFoundHttpException(sprintf('The board has no lane "%s".', $value));
        }

        $page = $this->urlState->getPage();
        $template = $page === 1 ? '_lane' : '_cards';

        return new Response($this->twig->render('@FedaleGridview/gridview/sections/dataview/board/' . $template . '.html.twig', [
            'gridview' => $this,
            'columns' => $this->columns,
            'lane' => $this->dataProvider->getLane($config, $definition, $page),
        ]));
    }

    /** The rows by lane; null on the other renderers, and when the data failed to load. */
    public function getBoard(): ?Board
    {
        return $this->board;
    }

    /**
     * Renders a single parent's children as an HTML fragment, answering the
     * `?_children=<key>` request the lazy Stimulus controller fetches on first
     * expand. Reuses the grid's own route/action (no dedicated route), so it
     * inherits the same authorization guards as the index it's called from.
     * The key itself is still attacker-controlled, so it's checked against
     * the data provider's own row-level scope before being resolved (see
     * {@see ScopeVerifiableInterface}).
     */
    private function renderGroupChildren(string|int $key): Response
    {
        $config = $this->getGroupingConfig();

        // A raw key from the client must be checked against the same
        // filters/restrictions the main list query applies — otherwise a
        // caller could walk arbitrary ids and read children of parent rows
        // outside their scope (e.g. another tenant's), bypassing whatever
        // row-level restriction the data provider's repository enforces.
        if ($this->dataProvider instanceof ScopeVerifiableInterface
            && !$this->dataProvider->isKeyInScope($key, $config->getParentKey())) {
            throw new NotFoundHttpException();
        }

        $resolver = $this->dataProvider instanceof GroupingCapableInterface
            ? $this->dataProvider->getChildResolver()
            : null;

        $row = new Row(0, 0);
        $row->isParent = true;
        $row->children = $resolver?->resolveForParent($key, $config) ?? [];

        $html = $this->twig->render($config->getTemplate(), [
            'row' => $row,
            'gridview' => $this,
            'childColumns' => $this->getChildColumns(),
        ]);

        return new Response($html);
    }

    /**
     * Flag the page's rows as grouping parents and, in eager mode, attach their
     * children up front in a single resolver pass. Lazy mode leaves children
     * empty — they are fetched on demand when a parent is expanded.
     *
     * @param iterable<\Fedale\GridviewBundle\Row\Row> $models
     */
    private function applyGrouping(iterable $models): void
    {
        $config   = $this->getGroupingConfig();
        $resolver = $this->dataProvider instanceof GroupingCapableInterface
            ? $this->dataProvider->getChildResolver()
            : null;

        foreach ($models as $row) {
            $row->isParent = true;
        }

        if ($resolver === null) {
            return;
        }

        if (!$config->isEager()) {
            if ($resolver instanceof ChildCountResolverInterface) {
                $counts = $resolver->countForParents($models, $config);
                foreach ($models as $row) {
                    $key = $row->data[$config->getParentKey()] ?? null;
                    $row->childCount = $key !== null ? ($counts[$key] ?? 0) : 0;
                }
            }

            return;
        }

        $childMap = $resolver->resolveForParents($models, $config);
        foreach ($models as $row) {
            $key = $row->data[$config->getParentKey()] ?? null;
            $row->children = $key !== null ? ($childMap[$key] ?? []) : [];
        }
    }

    /**
     * Capture a serializable snapshot of this render for the WebProfiler. A no-op
     * unless the profiler is enabled (production builds no snapshot or DQL).
     */
    private function recordProfile(Request $request, string $view, iterable $models, $pagination): void
    {
        $registry = $this->gridviewService->getProfileRegistry();
        if ($registry === null || !$registry->isEnabled()) {
            return;
        }

        $useTurbo = (bool) ($this->options['behavior']['useTurbo'] ?? false);
        $responseType = match (true) {
            $useTurbo && $request->query->getBoolean('_rows') => '_rows stream',
            $useTurbo && $request->headers->has('Turbo-Frame') => '_grid frame',
            default => 'full page',
        };

        $provider = $this->dataProvider;
        $query = method_exists($provider, 'getDebugQuery')
            ? $provider->getDebugQuery()
            : ['dql' => null, 'sql' => null, 'params' => [], 'rootAlias' => null];
        $filterPath = method_exists($provider, 'getFilterPath') ? $provider->getFilterPath() : 'unknown';
        $rawParams = method_exists($provider, 'getParams') ? $provider->getParams() : [];

        $sort = $provider->getSort();
        $sortData = [
            'orders' => $sort->fetchOrders(),
            'urlSort' => $this->urlState->getSort(),
            'multiSort' => method_exists($sort, 'isMultiSortEnabled') ? $sort->isMultiSortEnabled() : null,
        ];

        $paginationData = [
            'mode' => $this->options['behavior']['pagination']['mode'] ?? 'numeric',
            'page' => $pagination->getCurrentPage(),
            'pageSize' => $pagination->getPageSize(),
            'offset' => $pagination->getOffset(),
            'totalCount' => $pagination->getTotalCount(),
            'pageCount' => $pagination->getPageCount(),
            'pageSizeOptions' => $pagination->getPageSizeOptions(),
        ];

        $columns = [];
        foreach ($this->columns as $column) {
            $columns[] = [
                'label' => $column->getLabel(),
                'attribute' => $column->getAttribute(),
                'type' => (new \ReflectionClass($column))->getShortName(),
                'activeIndex' => $column->isActiveIn('index'),
                'views' => $column instanceof AbstractColumn ? $column->getViews() : null,
                'hideInViews' => $column instanceof AbstractColumn ? $column->getHideInViews() : null,
                'sortable' => $column->isSortable(),
                'filterable' => $column->isFilterable(),
                'exportable' => $column->isExportable(),
                'visible' => $column->isVisible(),
                'editable' => $column->isEditable(),
                'filterBar' => $column instanceof DataColumn ? $column->filterBar : null,
            ];
        }

        $filterBarColumns = array_map(
            static fn(DataColumn $column): string => (string) $column->getAttribute(),
            $this->getFilterBarColumns(),
        );

        $registry->record(new GridviewProfile(
            key: $this->getKey(),
            id: $this->getId(),
            responseType: $responseType,
            route: $this->options['integration']['routeName'] ?? null,
            template: match ($responseType) {
                '_rows stream' => '@FedaleGridview/gridview/sections/_rows_stream.html.twig',
                '_grid frame' => '@FedaleGridview/gridview/_grid.html.twig',
                default => $view,
            },
            theme: $this->theme,
            options: $this->options,
            formName: (string) ($this->options['behavior']['formName'] ?? 'fedaleForm'),
            filterPath: $filterPath,
            globalSearch: $this->urlState->getGlobalSearch(),
            rawParams: $rawParams,
            filters: $this->urlState->getFilters(),
            query: $query,
            sort: $sortData,
            pagination: $paginationData,
            renderer: $this->getRenderer(),
            renderers: $this->getRenderers(),
            autoBar: $this->isAutoBar(),
            filterBarColumns: array_values($filterBarColumns),
            rowsOnPage: is_countable($models) ? count($models) : iterator_count($models),
            columns: $columns,
        ));
    }
}
