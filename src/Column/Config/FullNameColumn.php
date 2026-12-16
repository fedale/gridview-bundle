<?php

namespace Fedale\GridviewBundle\Column\Config;

use Fedale\GridviewBundle\Column\Type\ColumnType;

class FullNameColumn extends AbstractColumnConfig
{
    protected static function columnType(): ColumnType
    {
        return ColumnType::FullName;
    }

    /**
     * The row fields each part is read from (dot paths allowed). Without a
     * mapping the parts are read from the attribute's own array value.
     */
    public function fields(?string $first = null, ?string $last = null, ?string $middle = null): static
    {
        return $this->format(['fields' => array_filter(
            ['first' => $first, 'middle' => $middle, 'last' => $last],
            static fn(?string $path) => $path !== null,
        )]);
    }

    /** "Lovelace, Ada" instead of "Ada Lovelace". */
    public function lastFirst(): static
    {
        return $this->format(['order' => 'lastFirst']);
    }
}
