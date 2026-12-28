<?php

namespace Fedale\GridviewBundle\Tests\UiSettings;

use Fedale\GridviewBundle\Column\ColumnFactory;
use Fedale\GridviewBundle\Contract\DataProviderInterface;
use Fedale\GridviewBundle\Form\SearchForm;
use Fedale\GridviewBundle\Grid\Gridview;
use Fedale\GridviewBundle\Grid\GridviewBuilder;
use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;
use Fedale\GridviewBundle\Service\GridviewService;
use Fedale\GridviewBundle\Tests\Support\CreatesUiSettingsResolver;
use Fedale\GridviewBundle\Theme\ThemeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/**
 * The scope and the pinned values a grid is built with.
 */
class PinnedUiSettingsTest extends TestCase
{
    use CreatesUiSettingsResolver;

    private const KEYS = ['page_size', 'show_thead', 'renderer'];

    public function testTheGridsIdIsItsScope(): void
    {
        $gridview = $this->builder(['grid:pet' => ['page_size' => '40', 'show_thead' => '0']])->setId('pet')->renderGridview();

        self::assertSame(40, self::pageSize($gridview));
        self::assertFalse($gridview->getOptions()['display']['showThead']);
        // The page sizes go to the data provider, not among the grid's options.
        self::assertArrayNotHasKey('pagination', $gridview->getOptions());
    }

    public function testGridsMayShareAScope(): void
    {
        $gridview = $this->builder(['grid:pet' => ['page_size' => '40'], 'grid:pet__board' => ['page_size' => '60']])
            ->setId('pet__board')
            ->setUiSettingsScope('pet')
            ->renderGridview();

        self::assertSame(40, self::pageSize($gridview));
    }

    public function testANullScopeOptsOutOfTheGlobalSettingsToo(): void
    {
        $gridview = $this->builder(['global' => ['page_size' => '40', 'show_thead' => '0']])
            ->setId('log')
            ->setUiSettingsScope(null)
            ->renderGridview();

        self::assertSame(15, self::pageSize($gridview));
        self::assertTrue($gridview->getOptions()['display']['showThead']);
    }

    public function testAPinnedValueWinsOverTheStoredOnes(): void
    {
        $gridview = $this->builder(['grid:pet' => ['page_size' => '40', 'show_thead' => '0']])
            ->setId('pet')
            ->setPinnedUiSettings(['page_size' => 100])
            ->renderGridview();

        self::assertSame(100, self::pageSize($gridview));
        // What is not pinned still comes from the scope.
        self::assertFalse($gridview->getOptions()['display']['showThead']);
    }

    public function testAPinnedValueTheGridCannotHonourGivesWay(): void
    {
        $gridview = $this->builder(['grid:pet' => ['renderer' => 'card']])
            ->setId('pet')
            ->setOptions(['display' => ['renderer' => ['map' => ['table' => [], 'card' => []]]]])
            ->setPinnedUiSettings(['renderer' => 'board'])
            ->renderGridview();

        self::assertSame('card', $gridview->getOptions()['display']['renderer']['default']);
    }

    public function testAnUnknownPinnedSettingIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"page_sise"');

        $this->builder([])->setId('pet')->setPinnedUiSettings(['page_sise' => 10])->renderGridview();
    }

    public function testResetForgetsTheScopeAndThePinnedValues(): void
    {
        $builder = $this->builder(['global' => ['page_size' => '40']]);
        $builder->setId('log')->setUiSettingsScope(null)->setPinnedUiSettings(['page_size' => 100]);

        $builder->reset();

        self::assertSame(40, self::pageSize($builder->setId('pet')->setDataProvider(['model' => 'App\\Entity\\Pet'])->renderGridview()));
    }

    /**
     * @param array<string, array<string, string>> $stored scope => key => stored value
     */
    private function builder(array $stored): GridviewBuilder
    {
        $service = new GridviewService($this->createMock(Environment::class));
        $service->setSearchForm(new SearchForm(Forms::createFormFactory(), new RequestStack()));
        $service->setDataProvider($this->createMock(DataProviderInterface::class));

        return (new GridviewBuilder(
            $service,
            new GridviewConfigRegistry([]),
            new ColumnFactory(),
            new ThemeRegistry([]),
            new ServiceLocator([]),
            $this->resolver([0 => $stored], keys: self::KEYS),
        ))->setDataProvider(['model' => 'App\\Entity\\Pet', 'pagination' => ['defaultPageSize' => 15]]);
    }

    private static function pageSize(Gridview $gridview): int
    {
        $options = (new \ReflectionProperty(Gridview::class, 'dataProviderOptions'))->getValue($gridview);

        return $options['pagination']['defaultPageSize'];
    }
}
