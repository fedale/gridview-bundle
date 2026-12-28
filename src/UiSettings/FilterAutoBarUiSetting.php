<?php

namespace Fedale\GridviewBundle\UiSettings;

/**
 * Whether the filter bar fills itself. A choice of three rather than a yes/no:
 * "automatic" (on for the views without header filters) is a value of its own,
 * so that a grid can go back to it when the global scope says otherwise.
 */
final class FilterAutoBarUiSetting extends ChoiceUiSetting implements UiSettingApplierInterface
{
    public function __construct()
    {
        parent::__construct('filter_auto_bar', 'behavior.filterControls.autoBar', ['auto', 'on', 'off'], true);
    }

    public function apply(array $options, mixed $value): array
    {
        $options['behavior']['filterControls']['autoBar'] = match ($value) {
            'on' => true,
            'off' => false,
            default => null,
        };

        return $options;
    }
}
