<?php

namespace Fedale\GridviewBundle\Column\Config;

use Fedale\GridviewBundle\Column\Type\ColumnType;

class PhoneColumn extends AbstractColumnConfig
{
    protected static function columnType(): ColumnType
    {
        return ColumnType::Phone;
    }

    /**
     * The row fields each part is read from (dot paths allowed). The number
     * defaults to the column's attribute.
     */
    public function fields(?string $callingCode = null, ?string $countryCode = null, ?string $number = null): static
    {
        return $this->format(['fields' => array_filter(
            compact('number', 'callingCode', 'countryCode'),
            static fn(?string $path) => $path !== null,
        )]);
    }
}
