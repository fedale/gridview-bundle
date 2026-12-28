<?php

namespace Fedale\GridviewBundle\UiSettings;

/**
 * The rows per page of a grid whose user picks no other size.
 */
final class PageSizeUiSetting extends IntUiSetting implements UiSettingApplierInterface
{
    public const MAX = 500;

    public function __construct()
    {
        parent::__construct('page_size', 'pagination.defaultPageSize', 1, self::MAX);
    }

    public function apply(array $options, mixed $value): array
    {
        $options['pagination']['defaultPageSize'] = $value;
        // The cap is there for hand-crafted query strings: left below the size
        // chosen here, it would cut the page without a word.
        $options['pagination']['maxPageSize'] = max($value, $options['pagination']['maxPageSize'] ?? 0);

        return $options;
    }
}
