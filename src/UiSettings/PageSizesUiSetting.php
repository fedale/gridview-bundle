<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\SettingBundle\Scoped\SettingType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The page sizes the user may pick from, typed and stored as "10, 25, 50".
 */
final class PageSizesUiSetting extends AbstractUiSetting implements UiSettingApplierInterface
{
    public const MAX_SIZES = 10;

    public function key(): string
    {
        return 'page_sizes';
    }

    public function type(): SettingType
    {
        return SettingType::String;
    }

    public function optionPath(): string
    {
        return 'pagination.pageSizeOptions';
    }

    public function label(): string
    {
        return 'ui_settings.page_sizes.label';
    }

    public function help(): string
    {
        return 'ui_settings.page_sizes.help';
    }

    public function choicesFor(?GridDescriptor $grid): array
    {
        return [];
    }

    public function constraints(): array
    {
        if (!class_exists(Callback::class)) {
            return [];
        }

        return [new Callback(static function (mixed $value, ExecutionContextInterface $context): void {
            if (self::parse($value) === null) {
                $context->buildViolation('Enter up to {{ count }} numbers between 1 and {{ max }}, separated by commas.')
                    ->setParameter('{{ count }}', (string) self::MAX_SIZES)
                    ->setParameter('{{ max }}', (string) PageSizeUiSetting::MAX)
                    ->addViolation();
            }
        })];
    }

    public function isApplicable(mixed $value, mixed $context): bool
    {
        return self::parse($value) !== null;
    }

    public function apply(array $options, mixed $value): array
    {
        $options['pagination']['pageSizeOptions'] = self::parse($value) ?? [];

        return $options;
    }

    /**
     * @return non-empty-list<int>|null the sizes, sorted and each once; null when the text is not a list of them
     */
    private static function parse(mixed $value): ?array
    {
        if (!\is_string($value) || preg_match('/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/', $value) !== 1) {
            return null;
        }

        $sizes = array_values(array_unique(array_map('intval', explode(',', $value))));
        sort($sizes);
        if ($sizes[0] < 1 || max($sizes) > PageSizeUiSetting::MAX || \count($sizes) > self::MAX_SIZES) {
            return null;
        }

        return $sizes;
    }
}
