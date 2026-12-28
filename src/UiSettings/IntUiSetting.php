<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\SettingBundle\Scoped\SettingType;
use Symfony\Component\Validator\Constraints\Range;

/**
 * An option that is a whole number between two bounds, typed by the user.
 *
 * The bounds are checked on save when symfony/validator is installed, and always
 * at render time: a value out of them is skipped.
 */
class IntUiSetting extends AbstractUiSetting
{
    public function __construct(
        private readonly string $key,
        private readonly string $optionPath,
        public readonly int $min,
        public readonly int $max,
        private readonly bool $hasHelp = false,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function type(): SettingType
    {
        return SettingType::Int;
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
        return [];
    }

    public function constraints(): array
    {
        return class_exists(Range::class) ? [new Range(min: $this->min, max: $this->max)] : [];
    }

    public function isApplicable(mixed $value, mixed $context): bool
    {
        return \is_int($value) && $value >= $this->min && $value <= $this->max;
    }
}
