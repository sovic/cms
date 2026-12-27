<?php

namespace Sovic\Cms\Form\User;

use Sovic\Cms\Form\FormTheme;
use Sovic\Cms\User\UserEmail;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SignUpType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_token_id' => 'sign_up',
            'translation_domain' => 'user-bundle',
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setMethod('POST');

        $builder->add('email', EmailType::class, [
            'label' => false,
            'constraints' => UserConstraints::email(),
            'attr' => [
                'placeholder' => 'user.sign_up.form.email',
                'autocomplete' => 'email',
                'maxlength' => UserEmail::MaxLength,
            ],
        ]);

        $builder->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'required' => true,
            'invalid_message' => UserConstraints::PasswordMismatchMessage,
            'constraints' => UserConstraints::newPassword(),
            'first_options' => [
                'label' => false,
                'attr' => [
                    'placeholder' => 'user.sign_up.form.password',
                    'autocomplete' => 'new-password',
                    'minlength' => UserConstraints::PasswordMinLength,
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ],
            'second_options' => [
                'label' => false,
                'attr' => [
                    'placeholder' => 'user.sign_up.form.password_check',
                    'autocomplete' => 'new-password',
                    'maxlength' => UserConstraints::PasswordMaxLength,
                ],
            ],
        ]);

        $builder->add('terms', CheckboxType::class, [
            'label' => 'user.sign_up.form.terms',
            'label_translation_parameters' => [
                // '%terms_url%' => $this->router->generate('page_terms'),
            ],
            'label_html' => true,
            'required' => true,
            'constraints' => UserConstraints::terms(),
        ]);

        // filled in only by bots, the controller then answers as usual and does nothing
        $builder->add(HoneypotType::FieldName, HoneypotType::class);

        $builder->add('save', SubmitType::class, [
            'label' => 'user.sign_up.form.submit',
            'attr' => [
                'class' => FormTheme::UserBtnSubmitClass,
            ],
        ]);
    }
}
