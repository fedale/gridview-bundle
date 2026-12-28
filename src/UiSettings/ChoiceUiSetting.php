<?php

namespace Fedale\GridviewBundle\UiSettings;

/**
 * An option that takes one of a fixed list of names. A choice is labelled by the
 * `ui_settings.<key>.<name>` key.
 */
class ChoiceUiSetting extends AbstractUiSetting
{
    /**
     * @param list<string> $names
     */
    public function __construct(
        private readonly string $key,
        private readonly string $optionPath,
        private readonly array $names,
        private readonly bool $hasHelp = false,
    ) {
    }

    public function key(): string
    {
        return $this->key;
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
        $choices = [];
        foreach ($this->names as $name) {
            $choices[sprintf('ui_settings.%s.%s', $this->key, $name)] = $name;
        }

        return $choices;
    }
}
