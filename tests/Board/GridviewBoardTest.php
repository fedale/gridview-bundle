<?php

namespace Fedale\GridviewBundle\Tests\Board;

use Fedale\GridviewBundle\Board\LaneSummary;
use Fedale\GridviewBundle\Column\ColumnFactory;
use Fedale\GridviewBundle\Contract\DataProviderInterface;
use Fedale\GridviewBundle\Contract\SearchModelInterface;
use Fedale\GridviewBundle\DataProvider\DataSourceDataProviderFactory;
use Fedale\GridviewBundle\DataSource\FilterCriterion;
use Fedale\GridviewBundle\DataSource\FilterOperator;
use Fedale\GridviewBundle\Filter\Criteria\FilterCriteriaBuilderRegistry;
use Fedale\GridviewBundle\Form\SearchForm;
use Fedale\GridviewBundle\Grid\Gridview;
use Fedale\GridviewBundle\Grid\GridviewBuilder;
use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;
use Fedale\GridviewBundle\I18n\GridviewI18nCatalog;
use Fedale\GridviewBundle\Pagination\Pagination;
use Fedale\GridviewBundle\Pagination\Strategy\NumericStrategy;
use Fedale\GridviewBundle\Pagination\Strategy\PaginatorStrategyRegistry;
use Fedale\GridviewBundle\Service\GridviewService;
use Fedale\GridviewBundle\Sort\Sort;
use Fedale\GridviewBundle\Tests\Fixtures\InMemoryGridDataSource;
use Fedale\GridviewBundle\Tests\Fixtures\SummarizingGridDataSource;
use Fedale\GridviewBundle\Theme\ThemeRegistry;
use Fedale\GridviewBundle\Twig\GridviewI18nExtension;
use Fedale\GridviewBundle\Twig\OptionsExtension;
use Fedale\GridviewBundle\Twig\PaginationExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\StringLoaderExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The board renderer end to end: the queries each lane sends to the source, and
 * the bundle's real templates.
 */
class GridviewBoardTest extends TestCase
{
    private const DEALS = [
        ['id' => 'a1', 'name' => 'Oslo lamps', 'stage' => 'new', 'amount' => 30],
        ['id' => 'b2', 'name' => 'Bergen desks', 'stage' => 'new', 'amount' => 10],
        ['id' => 'c3', 'name' => 'Turin chairs', 'stage' => 'won', 'amount' => 50],
        ['id' => 'd4', 'name' => 'Paris sofas', 'stage' => 'new', 'amount' => 20],
        ['id' => 'e5', 'name' => 'Lost cause', 'stage' => null, 'amount' => 5],
    ];

    private const BOARD = [
        'laneField' => 'stage',
        'laneSize' => 2,
        'titleField' => 'name',
        'lanes' => [
            ['value' => 'new', 'label' => 'New'],
            ['value' => 'meeting', 'label' => 'Meeting'],
            ['value' => 'won', 'label' => 'Won & done', 'tone' => 'success'],
        ],
    ];

    /**
     * @param array<string, mixed> $renderer
     */
    private function grid(string $uri, ?InMemoryGridDataSource $source, array $renderer = ['default' => 'board', 'map' => ['board' => self::BOARD, 'table' => []]]): Gridview
    {
        $request = Request::create($uri);
        $request->attributes->set('_route', 'deals');
        $stack = new RequestStack();
        $stack->push($request);
        $sort = new Sort($stack, $this->createStub(RouterInterface::class));
        $pagination = new Pagination($stack);

        $entityProvider = $this->createMock(DataProviderInterface::class);
        $entityProvider->method('getSort')->willReturn($sort);
        $entityProvider->method('getPagination')->willReturn($pagination);

        $service = new GridviewService($this->twig($request));
        $formFactory = Forms::createFormFactoryBuilder()->addExtension(new HttpFoundationExtension())->getFormFactory();
        $service->setSearchForm(new SearchForm($formFactory, $stack));
        $service->setRequest($stack);
        $service->setDataProvider($entityProvider);
        $service->setPaginatorStrategyRegistry(new PaginatorStrategyRegistry([new NumericStrategy()]));

        $builder = new GridviewBuilder(
            $service,
            new GridviewConfigRegistry([]),
            new ColumnFactory(),
            new ThemeRegistry([]),
            new ServiceLocator([]),
            null,
            new ServiceLocator([]),
            new DataSourceDataProviderFactory(new EventDispatcher(), $stack, new FilterCriteriaBuilderRegistry(), $sort, $pagination, $this->createStub(SearchModelInterface::class)),
        );

        return $builder
            ->setId('deals')
            ->setSearchModel($this->createStub(SearchModelInterface::class))
            ->setDataProvider($source === null ? ['model' => 'App\\Entity\\Deal'] : ['dataSource' => $source, 'model' => ['object' => 'deal']])
            ->setColumns([
                ['attribute' => 'name', 'filter' => ['type' => 'text']],
                ['attribute' => 'stage'],
                ['attribute' => 'amount', 'filter' => ['type' => 'number']],
            ])
            ->setOptions(['display' => ['renderer' => $renderer]])
            ->renderGridview();
    }

    /** The bundle's templates; `page.html.twig` stands for the host page and draws the data region and the footer blocks. */
    private function twig(Request $request): Environment
    {
        $files = new FilesystemLoader();
        $files->addPath(__DIR__ . '/../../templates', 'FedaleGridview');
        $page = "{{ gridview_include(gridview, 'dataview') }}|{{ gridview_include(gridview, 'pagination') }}{{ gridview_include(gridview, 'pageSize') }}|{{ gridview_include(gridview, 'resultsSummary') }}";
        $twig = new Environment(new ChainLoader([new ArrayLoader(['page.html.twig' => $page, 'blank.html.twig' => '']), $files]), ['strict_variables' => true]);

        $routes = new RouteCollection();
        $routes->add('deals', new Route('/deals'));
        $twig->addExtension(new RoutingExtension(new UrlGenerator($routes, new RequestContext())));
        $translator = new Translator('en');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../translations/GridviewBundle.en.yaml', 'en', 'GridviewBundle');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new GridviewI18nExtension(new GridviewI18nCatalog($translator, [])));
        $twig->addExtension(new StringLoaderExtension());
        $twig->addExtension(new OptionsExtension());
        $twig->addExtension(new PaginationExtension(new PaginatorStrategyRegistry([new NumericStrategy()])));
        $twig->addGlobal('app', ['request' => $request]);

        return $twig;
    }

    /** @return list<string> the texts the CSS class holds, in page order */
    private function texts(string $html, string $class): array
    {
        preg_match_all('#<(\w+)[^>]*class="' . $class . '[^"]*"[^>]*>(.*?)</\1>#s', $html, $found);

        return array_map(static fn(string $text): string => trim(html_entity_decode(strip_tags($text))), $found[2]);
    }

    public function testEveryLaneReadsItsOwnCards(): void
    {
        $source = new InMemoryGridDataSource(self::DEALS);
        $html = (string) $this->grid('/deals?sort=amount', $source)->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['New', 'Meeting', 'Won & done'], $this->texts($html, 'gv-lane__title'));
        $this->assertSame(['3', '0', '1'], $this->texts($html, 'gv-lane__count'));
        // Two at a time in a lane, sorted as the grid is.
        $this->assertSame(['Bergen desks', 'Paris sofas', 'Turin chairs'], $this->texts($html, 'gv-card__title'));
        $this->assertStringContainsString('gv-badge--tone-success', $html);
        $this->assertStringNotContainsString('gv-card__field" data-col-key="stage"', $html, 'the lane already says it');
        $this->assertStringContainsString('data-col-key="stage"', $html, 'the export reads the columns on screen');

        // An empty lane is not read.
        $this->assertSame(['count', 'count', 'fetch', 'count', 'count', 'fetch'], array_column($source->calls, 0));
        $this->assertEquals([new FilterCriterion('stage', FilterOperator::Eq, 'won')], $source->lastQuery('fetch')->criteria);
        $this->assertSame([0, 2], [$source->lastQuery('fetch')->offset, $source->lastQuery('fetch')->limit]);
    }

    public function testFiltersApplyToTheLanesToo(): void
    {
        $source = new InMemoryGridDataSource(self::DEALS);
        $html = (string) $this->grid('/deals?fedaleForm[amount]=>15', $source)->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['2', '0', '1'], $this->texts($html, 'gv-lane__count'));
        $this->assertEquals(
            [new FilterCriterion('amount', FilterOperator::Gt, 15), new FilterCriterion('stage', FilterOperator::Eq, 'won')],
            $source->lastQuery('fetch')->criteria,
        );
        $this->assertStringNotContainsString('gv-board__outside', $html);
    }

    public function testRecordsInNoLaneAreCounted(): void
    {
        $gridview = $this->grid('/deals', new InMemoryGridDataSource(self::DEALS));
        $html = (string) $gridview->renderGrid('page.html.twig')->getContent();

        $this->assertSame(1, $gridview->getBoard()?->outside());
        $this->assertSame(['Not in any lane: 1'], $this->texts($html, 'gv-board__outside'));
    }

    public function testSummariesReplaceTheCountsAndBringTheTotals(): void
    {
        $source = new SummarizingGridDataSource(self::DEALS, ['new' => new LaneSummary(3, ['EUR 40', 'USD 20']), 'won' => new LaneSummary(1)]);
        $html = (string) $this->grid('/deals?fedaleForm[name]=o', $source)->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['count', 'summarize', 'fetch', 'fetch'], array_column($source->calls, 0));
        $this->assertEquals([new FilterCriterion('name', FilterOperator::Contains, 'o', true)], $source->lastQuery('summarize')->criteria);
        $this->assertSame(['3', '0', '1'], $this->texts($html, 'gv-lane__count'));
        $this->assertStringContainsString('<li>EUR 40</li><li>USD 20</li>', $html);
    }

    public function testLoadMoreCarriesTheStateOfTheGridAndAnswersWithTheNextCards(): void
    {
        $html = (string) $this->grid('/deals?sort=amount&fedaleForm[amount]=>5', new InMemoryGridDataSource(self::DEALS))->renderGrid('page.html.twig')->getContent();

        $this->assertSame(1, preg_match_all('/data-gv-next-url="([^"]+)"/', $html, $urls), 'only the lane with more cards has the button');
        $url = html_entity_decode($urls[1][0]);

        $fragment = (string) $this->grid($url, new InMemoryGridDataSource(self::DEALS))->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['Oslo lamps'], $this->texts($fragment, 'gv-card__title'));
        $this->assertStringNotContainsString('gv-lane__more', $fragment);
        $this->assertStringNotContainsString('gv-board', $fragment, 'a fragment, not the page');
    }

    public function testTheFirstPageOfALaneIsTheWholeLane(): void
    {
        $renderer = $this->movable();
        $html = (string) $this->grid('/deals?page=3&fedaleForm[name]=o', new InMemoryGridDataSource(self::DEALS), $renderer)->renderGrid('page.html.twig')->getContent();
        preg_match_all('/data-gv-lane-url="([^"]+)"/', $html, $urls);
        $this->assertCount(3, $urls[1]);

        $source = new SummarizingGridDataSource(self::DEALS, ['new' => new LaneSummary(3, ['EUR 40', 'USD 20'])]);
        $lane = (string) $this->grid(html_entity_decode($urls[1][0]), $source, $renderer)->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['3'], $this->texts($lane, 'gv-lane__count'));
        $this->assertStringContainsString('<li>EUR 40</li><li>USD 20</li>', $lane);
        $this->assertSame(['Oslo lamps', 'Paris sofas'], $this->texts($lane, 'gv-card__title'));
        $this->assertStringContainsString('gv-lane__more', $lane);
        $this->assertStringContainsString('id="gv-lane-', $lane);
        $this->assertStringNotContainsString('gv-board-area', $lane, 'a fragment, not the page');
        $this->assertEquals([new FilterCriterion('name', FilterOperator::Contains, 'o', true)], $source->lastQuery('summarize')->criteria);

        // It takes the place of the lane it was asked for, whose heading it names.
        $won = (string) $this->grid(html_entity_decode($urls[1][2]), new InMemoryGridDataSource(self::DEALS), $renderer)->renderGrid('page.html.twig')->getContent();
        preg_match_all('/aria-labelledby="([^"]+)"/', $html, $ids);
        $this->assertStringContainsString('aria-labelledby="' . $ids[1][2] . '"', $won);
    }

    public function testTheCardsStayPutUnlessTheHostTakesMoves(): void
    {
        $still = (string) $this->grid('/deals', new InMemoryGridDataSource(self::DEALS))->renderGrid('page.html.twig')->getContent();
        foreach (['draggable', 'gv-card__move', 'data-gv-lane-url', 'dragover', 'gv-board__refusal'] as $part) {
            $this->assertStringNotContainsString($part, $still);
        }

        $html = (string) $this->grid('/deals', new InMemoryGridDataSource(self::DEALS), $this->movable())->renderGrid('page.html.twig')->getContent();
        $this->assertStringContainsString('data-gridview-board-move-url-value="/deals/move"', $html);
        $this->assertStringContainsString('data-gridview-board-token-value="abc"', $html);
        $this->assertSame(3, preg_match_all('/data-gv-card="([^"]+)" draggable="true"/', $html, $cards));
        $this->assertSame(['a1', 'b2', 'c3'], $cards[1]);
        $this->assertSame(3, substr_count($html, 'class="gv-card__move"'));
    }

    public function testACardWithoutAnIdentifierStaysPut(): void
    {
        $source = new InMemoryGridDataSource([['name' => 'Oslo lamps', 'stage' => 'new', 'amount' => 30]]);
        $html = (string) $this->grid('/deals', $source, $this->movable())->renderGrid('page.html.twig')->getContent();

        $this->assertSame(['Oslo lamps'], $this->texts($html, 'gv-card__title'));
        $this->assertStringNotContainsString('data-gv-card', $html);
        $this->assertStringNotContainsString('gv-card__move', $html);
    }

    public function testATemplateOfTheHostGetsTheMoveButtonToo(): void
    {
        $html = (string) $this->grid('/deals', new InMemoryGridDataSource(self::DEALS), $this->movable(['template' => 'blank.html.twig']))->renderGrid('page.html.twig')->getContent();

        $this->assertStringNotContainsString('gv-card__title', $html);
        $this->assertSame(3, substr_count($html, 'class="gv-card__move"'));
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed> the options of a board whose cards move
     */
    private function movable(array $more = []): array
    {
        return ['default' => 'board', 'map' => ['board' => self::BOARD + ['move' => ['url' => '/deals/move', 'token' => 'abc']] + $more, 'table' => []]];
    }

    public function testALaneTheBoardDoesNotHaveIsNotFound(): void
    {
        $source = new InMemoryGridDataSource(self::DEALS);
        try {
            $this->grid('/deals?_lane=lost', $source)->renderGrid('page.html.twig');
            $this->fail('The lane was read.');
        } catch (NotFoundHttpException) {
            $this->assertSame([], $source->calls);
        }
    }

    public function testAPageFarPastTheEndHasNoCards(): void
    {
        $source = new InMemoryGridDataSource(self::DEALS);
        $html = (string) $this->grid('/deals?_lane=new&page=' . \PHP_INT_MAX, $source)->renderGrid('page.html.twig')->getContent();

        $this->assertStringNotContainsString('gv-card', $html);
        $this->assertNull($source->lastQuery('fetch'));
    }

    public function testThePagerGivesWayToTheTotal(): void
    {
        $gridview = $this->grid('/deals', new InMemoryGridDataSource(self::DEALS));
        [, $pager, $summary] = explode('|', (string) $gridview->renderGrid('page.html.twig')->getContent());

        $this->assertSame('', trim($pager));
        $this->assertSame('5 results', trim(strip_tags($summary)));
        $this->assertSame(5, $gridview->getDataProvider()->getPagination()->getTotalCount());
    }

    public function testTheTableStaysOneClickAway(): void
    {
        $source = new InMemoryGridDataSource(self::DEALS);
        $gridview = $this->grid('/deals?view=table&_lane=new', $source);
        $this->assertSame(['board', 'table'], $gridview->getRenderers());

        $gridview->renderGrid('blank.html.twig');

        $this->assertSame('table', $gridview->getRenderer());
        $this->assertNull($gridview->getBoard());
        $this->assertSame([], $source->lastQuery('fetch')->criteria);
    }

    public function testAGridThatCannotBeReadByLaneFallsBack(): void
    {
        $gridview = $this->grid('/deals?view=board', null);
        $this->assertSame(['table'], $gridview->getRenderers());
        $this->assertSame('table', $gridview->getRenderer());

        $alone = $this->grid('/deals', null, ['default' => 'board', 'map' => ['board' => self::BOARD]]);
        $this->assertSame([], $alone->getRenderers());
        $this->assertSame('table', $alone->getRenderer());
    }

    public function testASourceThatIsDownShowsTheErrorOfAnyGrid(): void
    {
        $source = new class(self::DEALS) extends InMemoryGridDataSource {
            public function count(\Fedale\GridviewBundle\DataSource\GridQuery $query): int
            {
                throw new \RuntimeException('The database is down.');
            }
        };
        $gridview = $this->grid('/deals', $source);
        $html = (string) $gridview->renderGrid('page.html.twig')->getContent();

        $this->assertTrue($gridview->dataLoadFailed);
        $this->assertStringContainsString('gv-data-error', $html);
        $this->assertStringNotContainsString('gv-lane', $html);
    }

    public function testABoardWithoutLanesIsAMistakeNotAnEmptyGrid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('needs "laneField"');

        $this->grid('/deals', new InMemoryGridDataSource(self::DEALS), ['default' => 'board', 'map' => ['board' => []]])->renderGrid('page.html.twig');
    }
}
