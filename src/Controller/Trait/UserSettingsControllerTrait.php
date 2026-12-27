<?php

namespace Sovic\Cms\Controller\Trait;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Sovic\Cms\Form\User\UserSettingsType;
use Sovic\Cms\Form\User\UserSettingsNewPasswordType;
use Sovic\Cms\User\UserFactoryInterface;

trait UserSettingsControllerTrait
{
    #[Route('/user/settings', name: 'user:settings')]
    public function index(
        Environment                 $twig,
        Request                     $request,
        TranslatorInterface         $t,
        UserFactoryInterface        $userFactory,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        if (null === $this->getUser()) {
            return $this->redirectToRoute('user:sign-in');
        }
        $user = $userFactory->loadByAuthUser($this->getUser());

        $userSettingsForm = $this->createForm(UserSettingsType::class);
        if (empty($userSettingsForm->getData())) {
            $userSettingsForm->setData($user->entity->formData());
        }
        $userSettingsFormError = null;
        $userSettingsForm->handleRequest($request);
        if ($userSettingsForm->isSubmitted() && $userSettingsForm->isValid()) {
            $data = $userSettingsForm->getData();
            $user->entity->setDisplayName($data['display_name']);
            $user->entity->setIsEmailingEnabled((bool) $data['is_emailing_enabled']);
            $username = $data['username'];
            if (!empty($username) && $username !== $user->entity->getUsername()) {
                $user->entity->setUsername($username);
            }
            $user->flush();
            $this->addFlash('success', $t->trans('user.settings.success', [], 'user-bundle'));

            return $this->redirectToRoute('user:settings');
        }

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

        $template = 'user/settings.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/settings.html.twig';
        }

        $this->assign('user', $user->entity);
        $this->assign('user_settings_form_error', $userSettingsFormError);
        $this->assign('user_settings_form', $userSettingsForm->createView());
        $this->assign('new_password_form_error', $newPasswordFormError);
        $this->assign('new_password_form', $newPasswordForm->createView());

        return $this->render($template);
    }
}
