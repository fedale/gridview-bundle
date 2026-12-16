<?php

namespace Fedale\GridviewBundle\Column\Type;

use Fedale\GridviewBundle\Contract\ColumnInterface;

/**
 * A phone number stored in parts: the number, its international calling code
 * (39, +39) and the ISO country code (IT). Renders "+39 06 1234567" as a tel:
 * link dialable from abroad. See {@see CompositeValueTrait} for where the parts
 * come from; the number falls back to the column's attribute, so a column on
 * `phone` only maps the calling code.
 *
 * The country code is shown, in brackets, only when there's no calling code to
 * dial with: mapping one to the other needs a numbering-plan library the bundle
 * doesn't depend on. Options: `showCountry` (default true) hides it.
 *
 * Display only, like every composite type: no inferred filter or control. A
 * phone number held in one field is a `tel` column.
 */
class PhoneType extends TelType
{
    use CompositeValueTrait;

    /**
     * Calling codes whose numbers keep their leading zero after the code
     * (+39 06…): Italy and San Marino, where the zero is part of the number.
     */
    private const KEEP_LEADING_ZERO = ['39', '378'];

    public function getName(): string
    {
        return 'phone';
    }

    public function getParent(): ?string
    {
        return 'tel';
    }

    public function getCompositeParts(): array
    {
        return ['number', 'callingCode', 'countryCode'];
    }

    protected function primaryPart(): ?string
    {
        return 'number';
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultOptions(): array
    {
        return ['showCountry' => true];
    }

    /**
     * @param array<string, mixed> $options
     */
    public function format(mixed $value, array $options, ColumnInterface $column): mixed
    {
        if (!\is_array($value)) {
            return $value ?? '';
        }

        $number = $this->partText($value, 'number');
        if ($number === '') {
            return '';
        }

        $callingCode = ltrim($this->partText($value, 'callingCode'), '+0');
        if ($callingCode !== '') {
            // A national trunk prefix is not dialled after the calling code
            // (+44 20…, not +44 020…).
            $national = \in_array($callingCode, self::KEEP_LEADING_ZERO, true) ? $number : ltrim($number, '0');

            return sprintf('+%s %s', $callingCode, $national);
        }

        $country = strtoupper($this->partText($value, 'countryCode'));

        return ($options['showCountry'] ?? true) && $country !== '' ? sprintf('%s (%s)', $number, $country) : $number;
    }

    protected function hrefFor(string $value): string
    {
        // Only what a dialler reads: the leading plus and the digits, without
        // the bracketed country code.
        $number = (string) preg_replace('/\s*\([A-Z]{2}\)$/', '', $value);

        return 'tel:' . preg_replace('/(?!^\+)[^0-9]/', '', $number);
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
