<?php

namespace Sovic\Cms\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Field that people never see or fill in (hidden by CSS, out of the tab order and the accessibility tree); simple
 * bots fill in every field. Added to the public user forms as HoneypotType::FieldName, see docs/user.md.
 */
class HoneypotType extends AbstractType
{
    public const string FieldName = 'website';

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => false,
            'mapped' => false,
            'required' => false,
            // d-none (display: none) also hides it from screen readers, so nobody fills it in by mistake
            'row_attr' => [
                'class' => 'd-none',
                'aria-hidden' => 'true',
            ],
            'attr' => [
                'autocomplete' => 'off',
                'tabindex' => '-1',
            ],
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    /**
     * Whether the honeypot of a submitted form was filled in (a form without the field counts as not filled).
     */
    public static function isFilled(FormInterface $form): bool
    {
        if (!$form->has(self::FieldName)) {
            return false;
        }
        $value = $form->get(self::FieldName)->getData();

        return is_string($value) && $value !== '';
    }

    /**
     * The same for a raw submitted value (sign in, which is read by the authenticator, not handled as a form).
     */
    public static function isFilledValue(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
