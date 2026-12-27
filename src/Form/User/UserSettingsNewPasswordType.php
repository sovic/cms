<?php

namespace Sovic\Cms\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Sovic\Cms\Form\FormTheme;

class UserSettingsNewPasswordType extends AbstractType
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
            'password',
            PasswordType::class,
            [
                'label' => 'user.settings.new_password.form.old_password',
                'required' => true,
                'constraints' => UserConstraints::currentPassword(),
                'attr' => [
                    'placeholder' => 'user.settings.new_password.form.old_password',
                    'autocomplete' => 'current-password',
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ]
        );

        $builder->add(
            'new_password',
            RepeatedType::class,
            [
                'type' => PasswordType::class,
                'required' => true,
                'invalid_message' => UserConstraints::PasswordMismatchMessage,
                'constraints' => UserConstraints::newPassword(),
                'first_options' => [
                    'label' => 'user.settings.new_password.form.new_password',
                    'attr' => [
                        'placeholder' => 'user.settings.new_password.form.new_password',
                        'autocomplete' => 'new-password',
                        'minlength' => UserConstraints::PasswordMinLength,
                        'maxlength' => UserConstraints::PasswordMaxLength,
                    ],
                    'required' => true,
                ],
                'second_options' => [
                    'label' => 'user.settings.new_password.form.new_password_check',
                    'attr' => [
                        'placeholder' => 'user.settings.new_password.form.new_password_check',
                        'autocomplete' => 'new-password',
                        'maxlength' => UserConstraints::PasswordMaxLength,
                    ],
                    'required' => true,
                ],
            ]
        );

        $builder->add(
            'save',
            SubmitType::class,
            [
                'label' => 'user.settings.new_password.form.submit',
                'attr' => [
                    'class' => FormTheme::UserBtnSubmitClass,
                ],
            ]
        );
    }
}
