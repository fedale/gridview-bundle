<?php

namespace Fedale\GridviewBundle\Column\Config;

use Fedale\GridviewBundle\Column\Type\ColumnType;

class AddressColumn extends AbstractColumnConfig
{
    protected static function columnType(): ColumnType
    {
        return ColumnType::Address;
    }

    /**
     * The row fields each part is read from (dot paths allowed). Without a
     * mapping the parts are read from the attribute's own array value.
     */
    public function fields(
        ?string $street1 = null,
        ?string $street2 = null,
        ?string $city = null,
        ?string $state = null,
        ?string $postalCode = null,
        ?string $country = null,
    ): static {
        return $this->format(['fields' => array_filter(
            compact('street1', 'street2', 'city', 'state', 'postalCode', 'country'),
            static fn(?string $path) => $path !== null,
        )]);
    }

    /**
     * One `{part}` template per line, e.g. ['{street1}', '{city}, {state} {postalCode}'].
     *
     * @param list<string> $lines
     */
    public function lines(array $lines): static
    {
        return $this->format(['lines' => $lines]);
    }

    /** One line of the address per line of the cell. */
    public function multiline(bool $multiline = true): static
    {
        return $this->format(['multiline' => $multiline]);
    }

    public function separator(string $separator): static
    {
        return $this->format(['separator' => $separator]);
    }
}
