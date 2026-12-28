<?php

namespace Fedale\GridviewBundle\UiSettings;

use Fedale\SettingBundle\Scoped\SettingType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The form of one scope of the UI settings: an optional field per setting, a
 * select where it has choices, else an input of its type. An empty field means
 * "inherit", and its placeholder names the value inherited.
 */
final class UiSettingsFormBuilder
{
    private const DOMAIN = 'GridviewBundle';

    public function __construct(
        private readonly FormFactoryInterface $formFactory,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, UiSettingInterface> $settings
     * @param array<string, mixed>              $values    the scope's own values
     * @param array<string, mixed>              $inherited what each empty field falls back to
     */
    public function build(string $name, string $action, array $settings, array $values, array $inherited, ?GridDescriptor $grid = null): FormInterface
    {
        $builder = $this->formFactory->createNamedBuilder($name, FormType::class, $values, [
            'action' => $action,
            'translation_domain' => false,
        ]);

        foreach ($settings as $key => $setting) {
            $options = [
                'label' => $this->trans($setting->label()),
                'help' => $this->help($setting, $grid),
                'required' => false,
            ];
            $placeholder = $this->placeholder($setting, $grid, $inherited[$key] ?? null);

            $choices = [];
            foreach ($setting->choicesFor($grid) as $labelKey => $value) {
                $choices[$this->trans($labelKey)] = $value;
            }
            if ($choices !== []) {
                $builder->add($key, ChoiceType::class, $options + [
                    'choices' => $choices,
                    'placeholder' => $placeholder,
                    'choice_translation_domain' => false,
                ]);
                continue;
            }

            $attr = ['placeholder' => $placeholder];
            if ($setting instanceof IntUiSetting) {
                $attr += ['min' => $setting->min, 'max' => $setting->max];
            }
            $builder->add($key, match ($setting->type()) {
                SettingType::Int => IntegerType::class,
                SettingType::Float => NumberType::class,
                default => TextType::class,
            }, $options + ['attr' => $attr]);
        }

        return $builder->getForm();
    }

    /** The setting's own help, then what the host says of it on this grid. */
    private function help(UiSettingInterface $setting, ?GridDescriptor $grid): ?string
    {
        $help = array_filter([
            $setting->help() !== null ? $this->trans($setting->help()) : null,
            $grid?->hints[$setting->key()] ?? null,
        ]);

        return $help === [] ? null : implode(' ', $help);
    }

    /**
     * Names the value an empty field falls back to when one applies (from the
     * global scope or the platform defaults), else the code configuration.
     */
    private function placeholder(UiSettingInterface $setting, ?GridDescriptor $grid, mixed $value): string
    {
        $choices = $setting->choicesFor($grid);
        $label = $value;
        if ($value !== null && $choices !== []) {
            $key = array_search($value, $choices, true);
            $label = $key === false ? null : $this->trans((string) $key);
        }
        if (!\is_scalar($label)) {
            return $this->trans('ui_settings.inherit_code');
        }

        return $this->translator->trans('ui_settings.inherit_value', ['%value%' => (string) $label], self::DOMAIN);
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], self::DOMAIN);
    }
}
