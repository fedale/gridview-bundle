<?php

namespace Fedale\GridviewBundle\Contract;

/**
 * A column that can tell the number behind a cell drawn for a reader.
 *
 * An exporter whose format has numbers (Excel) asks here instead of reading the
 * text: "1.234" is a thousand and more in Italian and one and a bit in English,
 * and "00184" is a postal code. Kept out of {@see ColumnInterface} so that a host
 * column implementing that one needs nothing new.
 */
interface NumericCellInterface
{
    /** The number the cell stands for, or null to export what it draws: a text, no value, a number hidden on purpose. */
    public function getCellNumber(mixed $model, int $index): int|float|null;
}
