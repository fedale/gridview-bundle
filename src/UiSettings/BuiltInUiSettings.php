<?php

namespace Fedale\GridviewBundle\UiSettings;

/**
 * The settings the bundle ships, by key. The host picks the ones it offers with
 * `fedale_gridview.ui_settings`; only the renderer is on by default, so that an
 * upgrade never adds fields to a modal the host already gives its users.
 */
final class BuiltInUiSettings
{
    public const DEFAULTS = ['renderer'];

    /**
     * @return array<string, array{class-string<UiSettingInterface>, list<mixed>}> key => class and constructor arguments
     */
    public static function all(): array
    {
        $filters = 'behavior.filterControls.';
        $pagination = 'behavior.pagination.';

        return [
            'page_size'             => [PageSizeUiSetting::class, []],
            'page_sizes'            => [PageSizesUiSetting::class, []],
            'pagination_mode'       => [ChoiceUiSetting::class, ['pagination_mode', $pagination . 'mode', ['numeric', 'infinite'], true]],
            'page_select'           => [BoolUiSetting::class, ['page_select', $pagination . 'pageSelect']],
            'page_select_from'      => [IntUiSetting::class, ['page_select_from', $pagination . 'pageSelectThreshold', 2, 1000]],
            'renderer'              => [RendererUiSetting::class, []],
            'show_thead'            => [BoolUiSetting::class, ['show_thead', 'display.showThead']],
            'responsive'            => [BoolUiSetting::class, ['responsive', 'behavior.responsive', true]],
            'reorder_columns'       => [BoolUiSetting::class, ['reorder_columns', 'behavior.reorderColumns']],
            'filters_in_header'     => [BoolUiSetting::class, ['filters_in_header', $filters . 'inHeader']],
            'filter_auto_bar'       => [FilterAutoBarUiSetting::class, []],
            'filter_inline_clear'   => [BoolUiSetting::class, ['filter_inline_clear', $filters . 'inlineClear']],
            'filter_clear'          => [FilterClearUiSetting::class, []],
            'filter_choices_from'   => [IntUiSetting::class, ['filter_choices_from', $filters . 'choiceControlsThreshold', 0, 1000, true]],
            'show_title'            => [LayoutTokenUiSetting::class, ['show_title', 'heading']],
            'show_search'           => [LayoutTokenUiSetting::class, ['show_search', 'globalSearch']],
            'show_saved_searches'   => [LayoutTokenUiSetting::class, ['show_saved_searches', 'savedSearch']],
            'show_columns_menu'     => [LayoutTokenUiSetting::class, ['show_columns_menu', 'columnVisibility']],
            'show_export'           => [LayoutTokenUiSetting::class, ['show_export', 'export']],
            'show_summary'          => [LayoutTokenUiSetting::class, ['show_summary', 'resultsSummary']],
            'show_page_size'        => [LayoutTokenUiSetting::class, ['show_page_size', 'pageSize']],
            'use_turbo'             => [BoolUiSetting::class, ['use_turbo', 'behavior.useTurbo', true]],
            'max_query_length'      => [IntUiSetting::class, ['max_query_length', 'behavior.maxQueryLength', 1000, 8000, true]],
        ];
    }
}
