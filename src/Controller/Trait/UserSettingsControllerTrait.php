<?php

namespace Sovic\Cms\Controller\Trait;

use Sovic\Cms\Form\User\UserSettingsNewPasswordType;
use Sovic\Cms\Form\User\UserSettingsType;
use Sovic\Cms\User\UserFactoryInterface;
use Sovic\Cms\User\UserModelInterface;
use Sovic\Cms\User\UserUrlGenerator;
use Sovic\Common\Controller\Trait\RateLimitTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

trait UserSettingsControllerTrait
{
    use RateLimitTrait;

    #[Route(
        '/user/settings',
        name: 'user:settings',
    )]
    public function index(
        MailerInterface             $mailer,
        Request                     $request,
        Security                    $security,
        TranslatorInterface         $t,
        UserFactoryInterface        $userFactory,
        UserPasswordHasherInterface $passwordHasher,
        UserUrlGenerator            $userUrlGenerator,
        // limiter declared by the bundle (SovicCmsExtension::UserRateLimiters), see docs/user.md
        RateLimiterFactoryInterface $userPasswordChangeLimiter,
    ): Response {
        if (null === $this->getUser()) {
            return $this->redirectToRoute('user:sign-in');
        }
        // signed in by a remember-me cookie only: sign in again (with the password), then back to the settings
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY')) {
            $firewallName = $security->getFirewallConfig($request)?->getName();
            if ($firewallName !== null && $request->hasSession()) {
                $request->getSession()->set('_security.' . $firewallName . '.target_path', $request->getUri());
            }
            $this->addFlash('warning', $t->trans('user.settings.full_sign_in_required', [], 'user-bundle'));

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

            // every attempt counts (guessing the current password of a signed in session), before the password check
            $limit = $this->consumeRateLimit($userPasswordChangeLimiter, (string) $user->entity->getId());
            if (!$limit->isAccepted()) {
                $newPasswordFormError = $t->trans('user.settings.rate_limit_exceeded', [], 'user-bundle');
            } elseif (!$passwordHasher->isPasswordValid($user->entity, $data['password'])) {
                $newPasswordFormError = $t->trans('user.settings.invalid_password', [], 'user-bundle');
            } elseif (empty($data['new_password'])) {
                $newPasswordFormError = $t->trans('user.settings.invalid_new_password', [], 'user-bundle');
            }
            if (null === $newPasswordFormError) {
                // other sessions and remember-me cookies end (Symfony compares the password hash), this one stays
                $newPassword = $passwordHasher->hashPassword($user->entity, $data['new_password']);
                $user->entity->setPassword($newPassword);
                // a pending forgot password link must not reset the new password
                $user->clearForgotPasswordCode();
                $this->sendPasswordChangedEmail($user, $mailer, $userUrlGenerator);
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

    /**
     * Notice to the owner after a password change. The password is already changed, a failed e-mail does not undo it
     * (send e-mails asynchronously, see docs/user.md).
     */
    private function sendPasswordChangedEmail(
        UserModelInterface $user,
        MailerInterface    $mailer,
        UserUrlGenerator   $userUrlGenerator,
    ): void {
        $email = $user->getPasswordChangedEmail(
            $userUrlGenerator->generate('user:forgot-password'),
            '@CmsBundle/user/emails/password-changed.html.twig',
        );
        try {
            $mailer->send($email);
        } catch (TransportExceptionInterface) {
            // the change stays, the user is not told about an e-mail they did not ask for
        }
    }
}
