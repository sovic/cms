<?php

namespace Sovic\Cms\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Validator\Constraints\Length;
use Sovic\Cms\User\UserEmail;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Sovic\Cms\Form\FormTheme;

class UserType extends AbstractType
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
            'email',
            EmailType::class,
            [
                'label' => 'user.edit.form.email',
                'required' => true,
                'constraints' => UserConstraints::email(),
                'attr' => [
                    'placeholder' => 'user.edit.form.email',
                    'maxlength' => UserEmail::MaxLength,
                ],
            ]
        );

        $builder->add(
            'is_enabled',
            CheckboxType::class,
            [
                'label' => 'user.edit.form.is_enabled',
                'required' => false,
            ]
        );

        $builder->add(
            'username',
            TextType::class,
            [
                'label' => 'user.edit.form.username',
                'required' => false,
                'constraints' => [
                    new Length(max: UserConstraints::UsernameMaxLength),
                ],
                'attr' => [
                    'placeholder' => 'user.edit.form.username',
                    'maxlength' => UserConstraints::UsernameMaxLength,
                ],
            ]
        );

        $builder->add(
            'display_name',
            TextType::class,
            [
                'label' => 'user.edit.form.display_name',
                'required' => false,
                'constraints' => [
                    new Length(max: UserConstraints::DisplayNameMaxLength),
                ],
                'attr' => [
                    'placeholder' => 'user.edit.form.display_name',
                    'maxlength' => UserConstraints::DisplayNameMaxLength,
                ],
            ]
        );

        $builder->add(
            'is_emailing_enabled',
            CheckboxType::class,
            [
                'label' => 'user.edit.form.is_emailing_enabled',
                'required' => false,
            ]
        );

        $builder->add(
            'save',
            SubmitType::class,
            [
                'label' => 'user.edit.form.submit',
                'attr' => [
                    'class' => FormTheme::UserBtnSubmitClass,
                ],
            ]
        );
    }
}
