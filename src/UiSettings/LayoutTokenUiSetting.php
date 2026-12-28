<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\GridviewBundle\Grid\GridviewConfigRegistry;

/**
 * Shows or hides one control of the grid: "no" takes its token out of the layout,
 * "yes" leaves the layout as the code wrote it. Where a control goes stays the
 * code's choice, so "yes" adds nothing to a layout without the token.
 *
 * It hides, it does not forbid: a grid without its export menu still answers at
 * the export URL.
 */
final class LayoutTokenUiSetting extends BoolUiSetting implements UiSettingApplierInterface
{
    public function __construct(string $key, private readonly string $token)
    {
        parent::__construct($key, 'display.layout');
    }

    public function apply(array $options, mixed $value): array
    {
        if ($value !== false) {
            return $options;
        }

        // The options may carry some regions only: Gridview::setOptions() fills
        // in the others later, tokens included. Start from the same defaults.
        $layout = array_replace(GridviewConfigRegistry::LAYOUT_DEFAULTS, $options['display']['layout'] ?? []);
        // A token may carry a width: `{globalSearch 40%}`.
        $pattern = sprintf('/\{\s*%s(\s[^{}]*)?\}\s*/', preg_quote($this->token, '/'));
        foreach ($layout as $region => $tokens) {
            if (\is_string($tokens)) {
                $layout[$region] = trim((string) preg_replace($pattern, '', $tokens));
            }
        }
        $options['display']['layout'] = $layout;

        return $options;
    }
}
