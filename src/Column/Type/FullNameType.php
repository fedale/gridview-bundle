<?php

namespace Fedale\GridviewBundle\Column\Type;

use Fedale\GridviewBundle\Contract\ColumnInterface;

/**
 * A person's name, composed from first, middle and last name (see
 * {@see CompositeValueTrait} for where the parts come from). Options: `order`,
 * `firstLast` (the default: "Ada King Lovelace") or `lastFirst` ("Lovelace,
 * Ada King", for lists sorted by surname).
 *
 * Display only: the parts live in separate fields, so the type infers no filter
 * and no control. Use a VirtualColumn to edit them, and a sort map or
 * globalSearch to sort and search on them.
 */
class FullNameType extends AbstractColumnType
{
    use CompositeValueTrait;

    public const ORDERS = ['firstLast', 'lastFirst'];

    public function getName(): string
    {
        return 'fullName';
    }

    public function getCompositeParts(): array
    {
        return ['first', 'middle', 'last'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultOptions(): array
    {
        return ['order' => 'firstLast'];
    }

    /**
     * @param array<string, mixed> $options
     */
    public function format(mixed $value, array $options, ColumnInterface $column): mixed
    {
        if (!\is_array($value)) {
            return $value ?? '';
        }

        $given = implode(' ', array_filter([$this->partText($value, 'first'), $this->partText($value, 'middle')], static fn(string $p) => $p !== ''));
        $last = $this->partText($value, 'last');

        if (($options['order'] ?? 'firstLast') === 'lastFirst') {
            return implode(', ', array_filter([$last, $given], static fn(string $p) => $p !== ''));
        }

        return trim($given . ' ' . $last);
    }

    public function inferFilterType(): ?string
    {
        return null;
    }

    public function inferControlType(): ?string
    {
        return null;
    }
}
