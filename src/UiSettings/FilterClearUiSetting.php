<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;

/**
 * How an active filter is removed, for the columns that don't say it themselves.
 */
final class FilterClearUiSetting extends ChoiceUiSetting implements UiSettingApplierInterface
{
    private const CHIPS = '{filterChips}';

    public function __construct()
    {
        parent::__construct('filter_clear', 'behavior.filterControls.clear', ['header', 'input', 'chip', 'none']);
    }

    public function apply(array $options, mixed $value): array
    {
        $options['behavior']['filterControls']['clear'] = $value;

        // The chips are drawn by a token no default layout has: without it the
        // filters would be left with no way to clear them.
        if ($value === 'chip') {
            $layout = array_replace(GridviewConfigRegistry::LAYOUT_DEFAULTS, $options['display']['layout'] ?? []);
            $regions = implode(' ', array_filter($layout, 'is_string'));
            if (!str_contains($regions, self::CHIPS)) {
                $options['display']['layout']['header'] = trim($layout['header'] . ' ' . self::CHIPS);
            }
        }

        return $options;
    }
}
