<?php

namespace Fedale\GridviewBundle\UiSettings;

/**
 * A setting that does more than write one option as it is: it turns the stored
 * value into another one, or touches several options at once (the page size and
 * its cap, a token inside a layout region).
 *
 * The resolver calls apply() instead of writing the value at optionPath(),
 * which such a setting still answers with the main option it changes.
 */
interface UiSettingApplierInterface extends UiSettingInterface
{
    /**
     * @param array<string, mixed> $options the grid's options (`display`, `behavior`, `integration`),
     *                                      plus `pagination`: the data provider's page sizes
     *
     * @return array<string, mixed> the options, the setting applied
     */
    public function apply(array $options, mixed $value): array;
}
