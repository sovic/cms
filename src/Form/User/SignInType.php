<?php

namespace Sovic\Cms\Form\User;

use Sovic\Cms\Form\FormTheme;
use Sovic\Cms\User\RememberMe;
use Sovic\Cms\User\UserEmail;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Rendered by the sign-in page, submitted to LoginFormAuthenticator, which reads sign_in[email], sign_in[password]
 * and checks the CSRF token sign_in[_csrf_token] itself (the form is never handled).
 */
class SignInType extends AbstractType
{
    public const string CsrfFieldName = '_csrf_token';
    public const string CsrfTokenId = 'sign_in';
    public const string RememberFieldName = 'remember';

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_field_name' => self::CsrfFieldName,
            'csrf_token_id' => self::CsrfTokenId,
            'translation_domain' => 'user-bundle',
            // sovic_cms.user.remember_me, passed by UserControllerTrait::signIn()
            'remember_me' => RememberMe::Checked,
        ]);
        $resolver->setAllowedTypes('remember_me', RememberMe::class);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setMethod('POST');

        $builder->add('email', EmailType::class, [
            'label' => false,
            'attr' => [
                'placeholder' => 'user.sign_in.form.email',
                'autocomplete' => 'email',
                'maxlength' => UserEmail::MaxLength,
            ],
        ]);

        $builder->add('password', PasswordType::class, [
            'label' => false,
            'attr' => [
                'placeholder' => 'user.sign_in.form.password',
                'autocomplete' => 'current-password',
                'maxlength' => UserConstraints::PasswordMaxLength,
            ],
        ]);

        // the firewall reads it with remember_me_parameter: sign_in[remember], see docs/user.md
        if ($options['remember_me'] !== RememberMe::Hidden) {
            $builder->add(self::RememberFieldName, CheckboxType::class, [
                'label' => 'user.sign_in.form.remember',
                'required' => false,
                // the initial state, the last e-mail set as form data does not override it
                'data' => $options['remember_me'] === RememberMe::Checked,
                'row_attr' => [
                    'class' => 'mb-3',
                ],
            ]);
        }

        $builder->add(HoneypotType::FieldName, HoneypotType::class);

        $builder->add('save', SubmitType::class, [
            'label' => 'user.sign_in.form.submit',
            'attr' => [
                'class' => FormTheme::UserBtnSubmitClass,
            ],
        ]);
    }
}
