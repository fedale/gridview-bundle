<?php

namespace Fedale\GridviewBundle\Grid\State;

use Fedale\GridviewBundle\Board\BoardConfig;
use Symfony\Component\HttpFoundation\Request;

class GridviewUrlState
{
    private array $filters      = [];
    private ?string $globalSearch = null;
    private ?string $sort         = null;
    private int $page         = 1;
    private ?int $pageSize     = null;
    private ?string $view         = null;

    /** Current route parameters (e.g. {id}), needed to regenerate its URL. */
    private array $routeParams  = [];

    private string $formName      = 'fedaleForm';
    private string $sortParam     = 'sort';
    private string $pageParam     = 'page';
    private string $pageSizeParam = 'per-page';
    private string $viewParam     = 'view';

    public static function fromRequest(
        Request $request,
        string $formName      = 'fedaleForm',
        string $sortParam     = 'sort',
        string $pageParam     = 'page',
        string $pageSizeParam = 'per-page',
        string $viewParam     = 'view',
    ): static {
        $state = new static();
        $state->formName      = $formName;
        $state->sortParam     = $sortParam;
        $state->pageParam     = $pageParam;
        $state->pageSizeParam = $pageSizeParam;
        $state->viewParam     = $viewParam;

        $formData = $request->query->all($formName);
        $state->globalSearch = $formData['_q'] ?? null;
        unset($formData['_q'], $formData['save'], $formData['_token']);
        // Range/relation filters submit as nested arrays (e.g. publishedAt[from|to]).
        // An array with only blank values (all fields left empty) must count as
        // "not set", same as a blank scalar — otherwise hasFilters() stays true
        // forever just because those inputs are always present in the query string.
        $isBlank = static function ($value) use (&$isBlank): bool {
            if (is_array($value)) {
                foreach ($value as $item) {
                    if (!$isBlank($item)) {
                        return false;
                    }
                }

                return true;
            }

            return $value === null || $value === '';
        };
        $state->filters = array_filter($formData, fn($v) => !$isBlank($v));

        $state->sort = $request->query->get($sortParam) ?: null;
        $state->page = max(1, (int) $request->query->get($pageParam, 1));
        $state->view = $request->query->get($viewParam) ?: null;

        $requestedSize = (int) $request->query->get($pageSizeParam, 0);
        $state->pageSize = $requestedSize > 0 ? $requestedSize : null;

        // Route parameters (e.g. {id}) that path() needs to regenerate the current URL.
        $routeParams = $request->attributes->get('_route_params', []);
        $state->routeParams = is_array($routeParams) ? $routeParams : [];

        return $state;
    }

    /**
     * The current route's own parameters (e.g. {object}), without any query
     * state: what path() needs to rebuild the list URL itself, as the filter
     * form action does.
     *
     * @return array<string, mixed>
     */
    public function getRouteParams(): array
    {
        return $this->routeParams;
    }

    /** All current parameters as an array (for Symfony path()) */
    public function toArray(): array
    {
        $params = $this->routeParams;

        $form = $this->filters;
        if ($this->globalSearch !== null && $this->globalSearch !== '') {
            $form['_q'] = $this->globalSearch;
        }
        if ($form) {
            $params[$this->formName] = $form;
        }
        if ($this->sort) {
            $params[$this->sortParam] = $this->sort;
        }
        if ($this->page > 1) {
            $params[$this->pageParam] = $this->page;
        }
        // Preserve the chosen page size across sort/page navigation.
        if ($this->pageSize !== null) {
            $params[$this->pageSizeParam] = $this->pageSize;
        }
        // Preserve the active view (renderer) across sort/filter/page navigation.
        if ($this->view !== null && $this->view !== '') {
            $params[$this->viewParam] = $this->view;
        }

        return $params;
    }

    /** Parameters for a sort link — resets the page */
    public function withSort(string $sortValue): array
    {
        return array_merge($this->toArray(), [
            $this->sortParam => $sortValue,
            $this->pageParam => null,
        ]);
    }

    /** Parameters for a page link — keeps sort and filters */
    public function withPage(int $page): array
    {
        return array_merge($this->toArray(), [$this->pageParam => $page]);
    }

    /**
     * Parameters for a lane of a board: the whole of it at page 1, its next cards
     * past that. The view is always named, so the answer is a lane even if the default view changes meanwhile.
     *
     * @return array<string, mixed>
     */
    public function withLane(string $lane, int $page): array
    {
        return array_merge($this->toArray(), [
            $this->viewParam => BoardConfig::RENDERER,
            $this->pageParam => $page,
            '_lane'          => $lane,
        ]);
    }

    /** Parameters for the page-size selector — resets the page */
    public function withPageSize(int $size): array
    {
        return array_merge($this->toArray(), [
            $this->pageSizeParam => $size,
            $this->pageParam     => null,
        ]);
    }

    /** Parameters for the view (renderer) switch — keeps sort/filters, resets the page */
    public function withView(string $view): array
    {
        return array_merge($this->toArray(), [
            $this->viewParam => $view,
            $this->pageParam => null,
        ]);
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function hasFilters(): bool
    {
        return $this->filters !== [];
    }

    public function getSort(): ?string
    {
        return $this->sort;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getGlobalSearch(): ?string
    {
        return $this->globalSearch;
    }

    public function getView(): ?string
    {
        return $this->view;
    }

    public function getPageSize(): ?int
    {
        return $this->pageSize;
    }

    public function getSortParam(): string
    {
        return $this->sortParam;
    }

    public function getPageSizeParam(): string
    {
        return $this->pageSizeParam;
    }

    public function getViewParam(): string
    {
        return $this->viewParam;
    }
}
