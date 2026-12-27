<?php

namespace Sovic\Cms\Form\User;

use Sovic\Cms\Form\FormTheme;
use Sovic\Cms\User\UserEmail;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ForgotPasswordType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_token_id' => 'forgot_password',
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
                'placeholder' => 'user.forgot_password.form.email',
                'autocomplete' => 'email',
                'maxlength' => UserEmail::MaxLength,
            ],
        ]);

        // filled in only by bots, the controller then answers as usual and does nothing
        $builder->add(HoneypotType::FieldName, HoneypotType::class);

        $builder->add('save', SubmitType::class, [
            'label' => 'user.forgot_password.form.submit',
            'attr' => [
                'class' => FormTheme::UserBtnSubmitClass,
            ],
        ]);
    }
}
