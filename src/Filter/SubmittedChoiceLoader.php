<?php

namespace Fedale\GridviewBundle\Filter;

use Symfony\Component\Form\ChoiceList\ArrayChoiceList;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;

/**
 * The choices of a filter whose options the browser loads (`ajax_url`): the server
 * knows none of them, so its list is made of the values submitted. They only
 * narrow the rows of the grid; the applier binds them as query parameters.
 */
final class SubmittedChoiceLoader implements ChoiceLoaderInterface
{
    /** @var list<string> */
    private array $values = [];

    public function loadChoiceList(?callable $value = null): ChoiceListInterface
    {
        return new ArrayChoiceList($this->values, $value);
    }

    public function loadChoicesForValues(array $values, ?callable $value = null): array
    {
        $values = array_filter(array_map('strval', $values), static fn(string $v) => $v !== '');
        $this->values = array_values(array_unique([...$this->values, ...$values]));

        return $values;
    }

    public function loadValuesForChoices(array $choices, ?callable $value = null): array
    {
        // A default set by the grid counts as chosen too.
        return $this->loadChoicesForValues(array_filter($choices, 'is_scalar'), $value);
    }
}
