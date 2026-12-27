<?php

namespace Sovic\Cms\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Sovic\Cms\Form\FormTheme;

class UserPasswordType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'user-bundle',
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setMethod('POST');

        $builder->add(
            'new_password',
            PasswordType::class,
            [
                'label' => 'user.password.form.new_password',
                'required' => false,
                // optional, an empty value is skipped by Length
                'constraints' => [
                    new Length(min: UserConstraints::PasswordMinLength, max: UserConstraints::PasswordMaxLength),
                ],
                'attr' => [
                    'placeholder' => 'user.password.form.new_password',
                    'autocomplete' => 'new-password',
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ]
        );

        $builder->add(
            'send_email',
            CheckboxType::class,
            [
                'label' => 'user.password.form.send_email',
                'required' => false,
            ]
        );

        $builder->add(
            'save',
            SubmitType::class,
            [
                'label' => 'user.password.form.submit',
                'attr' => [
                    'class' => FormTheme::UserBtnSubmitClass,
                ],
            ]
        );
    }
}
