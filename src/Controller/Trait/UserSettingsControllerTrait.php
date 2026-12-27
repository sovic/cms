<?php

namespace Sovic\Cms\Controller\Trait;

use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Sovic\Cms\Form\User\UserSettingsType;
use Sovic\Cms\Form\User\UserSettingsNewPasswordType;
use Sovic\Cms\User\UserFactoryInterface;

trait UserSettingsControllerTrait
{
    #[Route(
        '/user/settings',
        name: 'user:settings',
    )]
    public function index(
        Request                     $request,
        TranslatorInterface         $t,
        UserFactoryInterface        $userFactory,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        if (null === $this->getUser()) {
            return $this->redirectToRoute('user:sign-in');
        }
        $user = $userFactory->loadByAuthUser($this->getUser());

        // user settings form handling
        $userSettingsForm = $this->createForm(UserSettingsType::class);
        if (empty($userSettingsForm->getData())) {
            $userSettingsForm->setData($user->entity->formData());
        }
        $userSettingsFormError = null;
        $userSettingsForm->handleRequest($request);
        if ($userSettingsForm->isSubmitted() && $userSettingsForm->isValid()) {
            $data = $userSettingsForm->getData();
            $username = $data['username'];
            $usernameChanged = !empty($username) && $username !== $user->entity->getUsername();

            // a username belongs to one account (lookup by the column collation, case-insensitive by default)
            $owner = $usernameChanged ? $userFactory->loadByUsername($username) : null;
            if ($owner !== null && $owner->entity->getId() !== $user->entity->getId()) {
                $userSettingsForm->get('username')->addError(
                    new FormError($t->trans('user.settings.username_taken', [], 'user-bundle'))
                );
            } else {
                $user->entity->setDisplayName($data['display_name']);
                $user->entity->setIsEmailingEnabled((bool) $data['is_emailing_enabled']);
                if ($usernameChanged) {
                    $user->entity->setUsername($username);
                }
                $user->flush();
                $this->addFlash('success', $t->trans('user.settings.success', [], 'user-bundle'));

                return $this->redirectToRoute('user:settings');
            }
        }

        // new password form handling
        $newPasswordForm = $this->createForm(UserSettingsNewPasswordType::class);
        $newPasswordFormError = null;
        $newPasswordForm->handleRequest($request);
        if ($newPasswordForm->isSubmitted() && $newPasswordForm->isValid()) {
            $data = $newPasswordForm->getData();
            if (!$passwordHasher->isPasswordValid($user->entity, $data['password'])) {
                $newPasswordFormError = $t->trans('user.settings.invalid_password', [], 'user-bundle');
            }
            if (empty($data['new_password'])) {
                $newPasswordFormError = $t->trans('user.settings.invalid_new_password', [], 'user-bundle');
            }
            if (null === $newPasswordFormError) {
                $newPassword = $passwordHasher->hashPassword($user->entity, $data['new_password']);
                $user->entity->setPassword($newPassword);
                // a pending forgot password link must not reset the new password
                $user->clearForgotPasswordCode();
                $this->addFlash('success', $t->trans('user.settings.success', [], 'user-bundle'));

                return $this->redirectToRoute('user:settings');
            }
        }

        $template = '@CmsBundle/user/settings.html.twig';

        $this->assign('new_password_form_error', $newPasswordFormError);
        $this->assign('new_password_form', $newPasswordForm->createView());
        $this->assign('user', $user->entity);
        $this->assign('user_settings_form_error', $userSettingsFormError);
        $this->assign('user_settings_form', $userSettingsForm->createView());

        return $this->render($template);
    }
}
