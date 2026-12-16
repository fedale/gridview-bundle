<?php

namespace Fedale\GridviewBundle\Column\Type;

use Fedale\GridviewBundle\Column\DataColumn;
use Fedale\GridviewBundle\Contract\ColumnInterface;

/**
 * Lets a column type compose its value from several fields of the row. Being
 * composite is a capability, not a branch of the type tree, so any type can opt
 * in: MoneyType stays a NumberType and only learns to read a per-row currency.
 *
 * The parts come from one of two places:
 *
 *  - `format.fields`, a map of part => row path (`['last' => 'lastName']`, dot
 *    paths allowed). The type's primary part, when it has one, falls back to the
 *    column's attribute, so a money column only maps its currency.
 *  - the column's attribute, when its value is an array (an embeddable, a JSON
 *    field), read by part name.
 *
 * Either way the raw value is a part => value map, which the type's format()
 * turns into one display value. An attribute that holds a plain scalar is
 * passed through unchanged, so a type keeps working on a pre-joined field.
 *
 * Expects the using class to extend {@see AbstractColumnType}.
 */
trait CompositeValueTrait
{
    /**
     * The parts this type composes, in display order.
     *
     * @return list<string>
     */
    abstract public function getCompositeParts(): array;

    /**
     * The part that falls back to the column's attribute when `format.fields`
     * doesn't map it, or null when every part must be mapped.
     */
    protected function primaryPart(): ?string
    {
        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function getRawValue(array $data, ColumnInterface $column): mixed
    {
        // Only a DataColumn carries format options; any other column reads its attribute.
        $fields = $column instanceof DataColumn ? ($column->getFormat()['fields'] ?? []) : [];
        if (!$column instanceof DataColumn || !\is_array($fields) || $fields === []) {
            $value = parent::getRawValue($data, $column);

            return \is_array($value) ? $this->pickParts($value) : $value;
        }

        $unknown = array_diff(array_keys($fields), $this->getCompositeParts());
        if ($unknown !== []) {
            throw new \InvalidArgumentException(sprintf('Column "%s" of type "%s" maps unknown part(s) "%s" in format.fields. Known parts: %s.', $column->getAttribute(), $this->getName(), implode('", "', $unknown), implode(', ', $this->getCompositeParts())));
        }

        $primary = $this->primaryPart();
        if ($primary !== null && !isset($fields[$primary])) {
            $fields[$primary] = $column->getAttribute();
        }

        $parts = [];
        foreach ($this->getCompositeParts() as $part) {
            $parts[$part] = isset($fields[$part]) ? $this->resolvePath($data, (string) $fields[$part]) : null;
        }

        return $parts;
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<string, mixed>
     */
    private function pickParts(array $value): array
    {
        $parts = [];
        foreach ($this->getCompositeParts() as $part) {
            $parts[$part] = $value[$part] ?? null;
        }

        return $parts;
    }

    /**
     * A part rendered as text: null and blank strings count as missing, so an
     * empty middle name or second street line leaves no gap behind.
     *
     * @param array<string, mixed> $parts
     */
    protected function partText(array $parts, string $part): string
    {
        $value = $parts[$part] ?? null;
        if ($value === null || \is_array($value) || (\is_object($value) && !$value instanceof \Stringable)) {
            return '';
        }

        return trim((string) $value);
    }
}
