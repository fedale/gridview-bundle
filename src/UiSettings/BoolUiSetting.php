<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\SettingBundle\Scoped\SettingType;

/**
 * An option that is on or off. Offered as a choice of "yes" and "no" rather than
 * as a checkbox, which could not say "inherit".
 *
 * The label and the help are the `ui_settings.<key>.label` and `.help` keys.
 */
class BoolUiSetting extends AbstractUiSetting
{
    public function __construct(
        private readonly string $key,
        private readonly string $optionPath,
        private readonly bool $hasHelp = false,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function type(): SettingType
    {
        return SettingType::Bool;
    }

    public function optionPath(): string
    {
        return $this->optionPath;
    }

    public function label(): string
    {
        return sprintf('ui_settings.%s.label', $this->key);
    }

    public function help(): ?string
    {
        return $this->hasHelp ? sprintf('ui_settings.%s.help', $this->key) : null;
    }

    public function choicesFor(?GridDescriptor $grid): array
    {
        return ['ui_settings.yes' => true, 'ui_settings.no' => false];
    }
}
