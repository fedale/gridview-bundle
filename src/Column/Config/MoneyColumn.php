<?php

namespace Fedale\GridviewBundle\Column\Config;

use Fedale\GridviewBundle\Column\Type\ColumnType;

class MoneyColumn extends AbstractColumnConfig
{
    protected static function columnType(): ColumnType
    {
        return ColumnType::Money;
    }

    /** ISO 4217 currency code, e.g. 'EUR' (default) or 'USD'. */
    public function currency(string $currency): static
    {
        return $this->format(['currency' => $currency]);
    }

    /**
     * Reads each row's currency from this field (dot paths allowed) instead of
     * using one currency for the whole column; currency() becomes the fallback
     * for a row whose code is empty.
     */
    public function currencyField(string $path): static
    {
        return $this->format(['fields' => ['currency' => $path]]);
    }

    public function decimals(int $decimals): static
    {
        return $this->format(['decimals' => $decimals]);
    }
}
