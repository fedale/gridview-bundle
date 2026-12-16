<?php

namespace Fedale\GridviewBundle\Column\Type;

use Fedale\GridviewBundle\Contract\ColumnInterface;

/**
 * A postal address, composed from street1, street2, city, state, postalCode and
 * country (see {@see CompositeValueTrait} for where the parts come from).
 *
 * Address layouts differ by country, so the lines are a template rather than a
 * fixed order. Options:
 *
 *  - `lines`: one `{part}` template per line. The default suits most of Europe
 *    ("{postalCode} {city}"); a US grid would use "{city}, {state} {postalCode}".
 *    A line left empty once its parts are filled in is dropped.
 *  - `multiline`: one line per row of the cell (`<br>`) instead of a single line.
 *  - `separator`: what joins the lines on a single line (default ", ").
 *  - `countryName`: show a two-letter country code as its localized name, when
 *    the optional symfony/intl is installed (default true; the bare code otherwise).
 *  - `locale`: the locale of the country name (default: the current one).
 *
 * Display only, like every composite type: no inferred filter or control.
 */
class AddressType extends AbstractColumnType
{
    use CompositeValueTrait;

    public function getName(): string
    {
        return 'address';
    }

    public function getCompositeParts(): array
    {
        return ['street1', 'street2', 'city', 'state', 'postalCode', 'country'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultOptions(): array
    {
        return [
            'lines'       => ['{street1}', '{street2}', '{postalCode} {city}', '{state}', '{country}'],
            'multiline'   => false,
            'separator'   => ', ',
            'countryName' => true,
        ];
    }

    /**
     * The address lines, each already trimmed and none empty.
     *
     * @param array<string, mixed> $options
     *
     * @return list<string>|string
     */
    public function format(mixed $value, array $options, ColumnInterface $column): mixed
    {
        if (!\is_array($value)) {
            return $value ?? '';
        }

        $parts = [];
        foreach ($this->getCompositeParts() as $part) {
            $parts['{' . $part . '}'] = $this->partText($value, $part);
        }
        if (($options['countryName'] ?? true) && $parts['{country}'] !== '') {
            $parts['{country}'] = $this->countryName($parts['{country}'], $options);
        }

        $lines = [];
        foreach ((array) ($options['lines'] ?? []) as $template) {
            $line = strtr((string) $template, $parts);
            // A missing part leaves stray spaces or a dangling comma ("Rome, ").
            $line = trim((string) preg_replace('/\s+/', ' ', $line), " \t,");
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function render(mixed $value, array $options, ColumnInterface $column): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if ($options['multiline'] ?? false) {
            return $this->markup(implode('<br>', array_map(fn(string $line) => $this->esc($line), $value)));
        }

        return implode((string) ($options['separator'] ?? ', '), $value);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function countryName(string $country, array $options): string
    {
        if (!preg_match('/^[A-Za-z]{2}$/', $country) || !$this->intlAvailable()) {
            return $country;
        }

        try {
            return \Symfony\Component\Intl\Countries::getName(strtoupper($country), (string) ($options['locale'] ?? \Locale::getDefault()));
        } catch (\Symfony\Component\Intl\Exception\MissingResourceException) {
            // Not a known code: show it as it was written.
            return $country;
        }
    }

    /** Overridable so tests can force the no-symfony/intl fallback branch deterministically. */
    protected function intlAvailable(): bool
    {
        return class_exists(\Symfony\Component\Intl\Countries::class);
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
