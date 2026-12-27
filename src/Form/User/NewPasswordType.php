<?php

namespace Sovic\Cms\Form\User;

use Sovic\Cms\Form\FormTheme;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class NewPasswordType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_token_id' => 'new_password',
            'translation_domain' => 'user-bundle',
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setMethod('POST');

        $builder->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'required' => true,
            'invalid_message' => UserConstraints::PasswordMismatchMessage,
            'constraints' => UserConstraints::newPassword(),
            'first_options' => [
                'label' => 'user.new_password.form.password',
                'row_attr' => [
                    'class' => 'mb-3',
                ],
                'attr' => [
                    'placeholder' => 'user.new_password.form.password',
                    'autocomplete' => 'new-password',
                    'minlength' => UserConstraints::PasswordMinLength,
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ],
            'second_options' => [
                'label' => 'user.new_password.form.password_check',
                'attr' => [
                    'placeholder' => 'user.new_password.form.password_check',
                    'autocomplete' => 'new-password',
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ],
        ]);

        $builder->add('save', SubmitType::class, [
            'label' => 'user.new_password.form.submit',
            'attr' => [
                'class' => FormTheme::UserBtnSubmitClass,
            ],
        ]);
    }
}
