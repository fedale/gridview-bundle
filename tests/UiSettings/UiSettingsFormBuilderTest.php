<?php

namespace Fedale\GridviewBundle\Tests\UiSettings;

use Fedale\GridviewBundle\Tests\Support\CreatesUiSettingsResolver;
use Fedale\GridviewBundle\UiSettings\GridDescriptor;
use Fedale\GridviewBundle\UiSettings\UiSettingsFormBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

class UiSettingsFormBuilderTest extends TestCase
{
    use CreatesUiSettingsResolver;

    private const KEYS = ['page_select', 'page_size', 'page_sizes', 'pagination_mode'];

    public function testEachTypeHasItsInput(): void
    {
        $form = $this->form();

        self::assertInstanceOf(ChoiceType::class, self::type($form, 'page_select'));
        self::assertInstanceOf(ChoiceType::class, self::type($form, 'pagination_mode'));
        self::assertInstanceOf(IntegerType::class, self::type($form, 'page_size'));
        self::assertInstanceOf(TextType::class, self::type($form, 'page_sizes'));
        self::assertSame(['min' => 1, 'max' => 500], array_intersect_key($form->createView()['page_size']->vars['attr'], ['min' => 0, 'max' => 0]));
    }

    public function testAnEmptyFieldNamesWhatItInherits(): void
    {
        $view = $this->form([], ['page_select' => false, 'page_size' => 50])->createView();

        self::assertSame('Inherit (No)', $view['page_select']->vars['placeholder']);
        self::assertSame('Inherit (50)', $view['page_size']->vars['attr']['placeholder']);
        self::assertSame('Default (as configured)', $view['page_sizes']->vars['attr']['placeholder']);
        self::assertSame('Default (as configured)', $view['pagination_mode']->vars['placeholder']);
    }

    public function testNoIsNotTakenForEmpty(): void
    {
        $view = $this->form(['page_select' => false])->createView();
        self::assertSame('0', $view['page_select']->vars['value']);
        self::assertSame('', $this->form()->createView()['page_select']->vars['value']);

        $form = $this->form();
        $form->submit(['page_select' => '0', 'page_size' => '30', 'page_sizes' => '', 'pagination_mode' => '']);
        self::assertTrue($form->isValid());
        self::assertSame(['page_select' => false, 'page_size' => 30, 'page_sizes' => null, 'pagination_mode' => null], $form->getData());
    }

    public function testAHintOfTheHostFollowsTheHelp(): void
    {
        $grid = new GridDescriptor('pet', 'Pets', [], ['page_size' => 'The view "all" sets its own.', 'page_sizes' => 'Shared.']);
        $view = $this->form([], [], $grid)->createView();

        self::assertSame('The view "all" sets its own.', $view['page_size']->vars['help']);
        self::assertSame('Numbers separated by commas, e.g. 10, 25, 50. Shared.', $view['page_sizes']->vars['help']);
        self::assertNull($view['page_select']->vars['help']);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $inherited
     */
    private function form(array $values = [], array $inherited = [], ?GridDescriptor $grid = null): FormInterface
    {
        $translator = new Translator('en');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../translations/GridviewBundle.en.yaml', 'en', 'GridviewBundle');
        $settings = array_combine(self::KEYS, array_map(self::setting(...), self::KEYS));

        return (new UiSettingsFormBuilder(Forms::createFormFactory(), $translator))
            ->build('settings', '/settings', $settings, $values, $inherited, $grid);
    }

    private static function type(FormInterface $form, string $field): object
    {
        return $form->get($field)->getConfig()->getType()->getInnerType();
    }
}
