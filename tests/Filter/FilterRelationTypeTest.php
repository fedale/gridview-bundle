<?php

namespace Fedale\GridviewBundle\Tests\Filter;

use Fedale\GridviewBundle\Filter\FilterRelationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;

/**
 * The options of an AJAX relation filter are only known to the browser: what the
 * reader chose must still come back selected, or the filter is applied without
 * showing and the next one submitted drops it.
 */
class FilterRelationTypeTest extends TestCase
{
    private function field(array $options, mixed $submitted = null): \Symfony\Component\Form\FormInterface
    {
        $form = Forms::createFormFactory()
            ->createBuilder()
            ->add('author', FilterRelationType::class, $options)
            ->getForm();
        if ($submitted !== null) {
            $form->submit(['author' => $submitted]);
        }

        return $form->get('author');
    }

    public function testChosenRecordsOfAnAjaxFilterComeBackSelected(): void
    {
        $field = $this->field(['ajax_url' => '/authors', 'multiple' => true], ['a1', 'b2']);
        $view = $field->createView();

        $this->assertTrue($field->isValid());
        $this->assertSame(['a1', 'b2'], $field->getData());
        $this->assertSame(['a1', 'b2'], array_values(array_map(static fn($c) => $c->value, $view->vars['choices'])));
        $this->assertSame(['a1', 'b2'], array_values($view->vars['value']));
        $this->assertSame('/authors', $view->vars['attr']['data-gridview-relation-filter-ajax-url-value']);
    }

    public function testTheChosenRecordOfASingleAjaxFilterComesBackSelected(): void
    {
        $field = $this->field(['ajax_url' => '/authors'], 'a1');
        $view = $field->createView();

        $this->assertTrue($field->isValid());
        $this->assertSame('a1', $view->vars['value']);
        $this->assertSame(['a1'], array_values(array_map(static fn($c) => $c->value, $view->vars['choices'])));
        $this->assertSame('', $view->vars['placeholder']);
    }

    public function testAnAjaxFilterNobodyUsedHasNoOption(): void
    {
        foreach ([null, []] as $submitted) {
            $this->assertSame([], $this->field(['ajax_url' => '/authors', 'multiple' => true], $submitted)->createView()->vars['choices']);
        }
    }

    public function testDeclaredChoicesStillRefuseAnUnknownValue(): void
    {
        $field = $this->field(['choices' => ['Ada' => 'a1'], 'multiple' => true], ['a1', 'zz']);

        $this->assertSame(['a1'], array_values($field->getData()));
        $this->assertFalse($field->isValid());
        $this->assertSame('["a1"]', $field->createView()->vars['attr']['data-gridview-relation-filter-selected-value']);
    }
}
