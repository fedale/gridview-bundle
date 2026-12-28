<?php

namespace Fedale\GridviewBundle\Tests\UiSettings;

use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;
use Fedale\GridviewBundle\Grid\Options\GridOptionsValidator;
use Fedale\GridviewBundle\Tests\Support\CreatesUiSettingsResolver;
use Fedale\GridviewBundle\Tests\Support\InMemoryScopedStore;
use Fedale\GridviewBundle\UiSettings\BuiltInUiSettings;
use Fedale\GridviewBundle\UiSettings\UiSettingsResolver;
use Fedale\SettingBundle\Exception\SettingValidationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class BuiltInUiSettingsTest extends TestCase
{
    use CreatesUiSettingsResolver;

    /**
     * What each setting writes, from the string it is stored as.
     *
     * @return iterable<string, array{string, string, string, mixed}>
     */
    public function storedValues(): iterable
    {
        yield 'page_size' => ['page_size', '30', 'pagination.defaultPageSize', 30];
        yield 'page_sizes, sorted, each once' => ['page_sizes', '50, 10,25,10', 'pagination.pageSizeOptions', [10, 25, 50]];
        yield 'pagination_mode' => ['pagination_mode', 'infinite', 'behavior.pagination.mode', 'infinite'];
        yield 'page_select off' => ['page_select', '0', 'behavior.pagination.pageSelect', false];
        yield 'page_select_from' => ['page_select_from', '4', 'behavior.pagination.pageSelectThreshold', 4];
        yield 'show_thead off' => ['show_thead', '0', 'display.showThead', false];
        yield 'responsive' => ['responsive', '1', 'behavior.responsive', true];
        yield 'reorder_columns' => ['reorder_columns', '1', 'behavior.reorderColumns', true];
        yield 'filters_in_header off' => ['filters_in_header', '0', 'behavior.filterControls.inHeader', false];
        yield 'filter_auto_bar on' => ['filter_auto_bar', 'on', 'behavior.filterControls.autoBar', true];
        yield 'filter_auto_bar off' => ['filter_auto_bar', 'off', 'behavior.filterControls.autoBar', false];
        yield 'filter_auto_bar auto' => ['filter_auto_bar', 'auto', 'behavior.filterControls.autoBar', null];
        yield 'filter_inline_clear' => ['filter_inline_clear', '1', 'behavior.filterControls.inlineClear', true];
        yield 'filter_clear' => ['filter_clear', 'none', 'behavior.filterControls.clear', 'none'];
        yield 'filter_choices_from zero' => ['filter_choices_from', '0', 'behavior.filterControls.choiceControlsThreshold', 0];
        yield 'use_turbo off' => ['use_turbo', '0', 'behavior.useTurbo', false];
        yield 'max_query_length' => ['max_query_length', '6000', 'behavior.maxQueryLength', 6000];
        yield 'show_summary off' => ['show_summary', '0', 'display.layout.footer', '{pagination} {pageSize}'];
        yield 'show_page_size off' => ['show_page_size', '0', 'display.layout.footer', '{resultsSummary} {pagination}'];
        yield 'show_title off' => ['show_title', '0', 'display.layout.header', '{toolbar}'];
        yield 'show_search off' => ['show_search', '0', 'display.layout.toolbar', '{filterSubmit}'];
        yield 'show_search on' => ['show_search', '1', 'display.layout.toolbar', '{globalSearch} {filterSubmit}'];
    }

    /**
     * @dataProvider storedValues
     */
    public function testAStoredValueReachesItsOption(string $key, string $stored, string $path, mixed $expected): void
    {
        $registry = new GridviewConfigRegistry([]);
        $options = $registry->resolveOptions('post') + ['pagination' => $registry->resolveDataProviderPagination('post')];

        $applied = $this->resolver([0 => ['global' => [$key => $stored]]], keys: [$key])->apply('post', $options);

        $value = $applied;
        foreach (explode('.', $path) as $segment) {
            self::assertIsArray($value);
            self::assertArrayHasKey($segment, $value);
            $value = $value[$segment];
        }
        self::assertSame($expected, $value);

        // Strict mode checks the options after the settings: they must pass it.
        unset($applied['pagination']);
        self::assertSame([], (new GridOptionsValidator())->validate($applied));
    }

    public function testNoOnAGridWinsOverYesForAllOfThem(): void
    {
        $resolver = $this->resolver([0 => [
            'global' => ['reorder_columns' => '1'],
            'grid:post' => ['reorder_columns' => '0'],
        ]], keys: ['reorder_columns']);

        self::assertFalse($resolver->apply('post', [])['behavior']['reorderColumns']);
        self::assertTrue($resolver->apply('category', [])['behavior']['reorderColumns']);
    }

    public function testAControlShownOnAGridComesBackWhenHiddenForAllOfThem(): void
    {
        $options = ['display' => ['layout' => ['toolbar' => '{globalSearch 40%} {spacer} {export}']]];
        $resolver = $this->resolver([0 => [
            'global' => ['show_export' => '0', 'show_search' => '0'],
            'grid:post' => ['show_export' => '1'],
        ]], keys: ['show_export', 'show_search']);

        self::assertSame('{spacer} {export}', $resolver->apply('post', $options)['display']['layout']['toolbar']);
        self::assertSame('{spacer}', $resolver->apply('category', $options)['display']['layout']['toolbar']);
    }

    public function testHidingAControlKeepsTheRegionsTheOptionsLeaveOut(): void
    {
        // As a controller passes them: one region only, the others at their default.
        $options = ['display' => ['layout' => ['toolbar' => '{export}']]];

        $layout = $this->resolver([0 => ['global' => ['show_page_size' => '0']]], keys: ['show_page_size'])
            ->apply('post', $options)['display']['layout'];

        self::assertSame('{resultsSummary} {pagination}', $layout['footer']);
        self::assertSame('{export}', $layout['toolbar']);
        self::assertSame(GridviewConfigRegistry::LAYOUT_DEFAULTS['shell'], $layout['shell']);
    }

    public function testClearingByChipShowsTheChipsOnce(): void
    {
        $resolver = $this->resolver([0 => ['global' => ['filter_clear' => 'chip']]], keys: ['filter_clear']);
        $placed = ['display' => ['layout' => ['toolbar' => '{filterChips} {export}']]];

        self::assertSame('{heading} {toolbar} {filterChips}', $resolver->apply('post', [])['display']['layout']['header']);
        self::assertSame($placed['display'], $resolver->apply('post', $placed)['display']);
    }

    public function testAPageSizeOverTheCapRaisesIt(): void
    {
        $resolver = $this->resolver([0 => ['global' => ['page_size' => '200']]], keys: ['page_size']);

        self::assertSame(
            ['defaultPageSize' => 200, 'maxPageSize' => 200],
            $resolver->apply('post', ['pagination' => ['defaultPageSize' => 20, 'maxPageSize' => 100]])['pagination'],
        );
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public function invalidValues(): iterable
    {
        yield 'no rows' => ['page_size', 0];
        yield 'too many rows' => ['page_size', 501];
        yield 'not a number' => ['page_size', 'many'];
        yield 'a size of zero' => ['page_sizes', '0, 10'];
        yield 'a size too large' => ['page_sizes', '10, 501'];
        yield 'not a list' => ['page_sizes', '10; 25'];
        yield 'a trailing comma' => ['page_sizes', '10, 25,'];
        yield 'too many sizes' => ['page_sizes', '1,2,3,4,5,6,7,8,9,10,11'];
        yield 'an unknown mode' => ['pagination_mode', 'cursor'];
    }

    /**
     * @dataProvider invalidValues
     */
    public function testAnInvalidValueIsRefusedOnSaveAndSkippedWhenStored(string $key, mixed $value): void
    {
        $options = ['pagination' => ['defaultPageSize' => 20], 'behavior' => ['pagination' => ['mode' => 'numeric']]];

        self::assertSame($options, $this->resolver([0 => ['grid:post' => [$key => (string) $value]]], keys: [$key])->apply('post', $options));

        $this->expectException(SettingValidationException::class);
        $this->resolver([], keys: [$key])->save(UiSettingsResolver::GLOBAL_SCOPE, [$key => $value]);
    }

    public function testNoIsStoredAndEmptyInherits(): void
    {
        $store = new InMemoryScopedStore([]);
        $resolver = $this->resolver([], 0, $store, ['page_select', 'page_size']);

        $resolver->save(UiSettingsResolver::GLOBAL_SCOPE, ['page_select' => false, 'page_size' => 50]);
        self::assertSame(['page_select' => false, 'page_size' => 50], $resolver->values(UiSettingsResolver::GLOBAL_SCOPE));

        $resolver->save(UiSettingsResolver::GLOBAL_SCOPE, ['page_select' => null, 'page_size' => null]);
        self::assertSame([], $resolver->values(UiSettingsResolver::GLOBAL_SCOPE));
    }

    public function testEverySettingAnswersToItsKeyAndIsTranslated(): void
    {
        foreach (['en', 'it'] as $locale) {
            $catalog = Yaml::parseFile(sprintf('%s/../../translations/GridviewBundle.%s.yaml', __DIR__, $locale));
            foreach (array_keys(BuiltInUiSettings::all()) as $key) {
                $setting = self::setting($key);
                self::assertSame($key, $setting->key());
                foreach (array_filter([$setting->label(), $setting->help(), ...array_keys($setting->choicesFor(null))]) as $text) {
                    self::assertArrayHasKey($text, $catalog, $locale);
                }
            }
        }
    }
}
