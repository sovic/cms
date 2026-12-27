<?php

namespace Sovic\Cms\Controller\Trait;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use LogicException;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Sovic\Common\Controller\Trait\RateLimitTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Sovic\Cms\Entity\User;
use Sovic\Cms\Form\User\ForgotPasswordType;
use Sovic\Cms\Form\User\NewPasswordType;
use Sovic\Cms\Form\User\SignInType;
use Sovic\Cms\Form\User\SignUpType;
use Sovic\Cms\User\UserFactoryInterface;
use Sovic\Cms\User\UserUrlGenerator;

/**
 * Sign up and forgot password are rate limited by the limiters the bundle declares (SovicCmsExtension::UserRateLimiters),
 * sign in by LoginFormAuthenticator, see docs/user.md.
 */
trait UserControllerTrait
{
    use RateLimitTrait;

    /**
     * @throws TransportExceptionInterface
     */
    #[Route('/user/sign-up', name: 'user:sign-up')]
    public function signup(
        EntityManagerInterface      $em,
        Environment                 $twig,
        MailerInterface             $mailer,
        RateLimiterFactoryInterface $userSignUpLimiter,
        RateLimiterFactoryInterface $userSignUpEmailLimiter,
        Request                     $request,
        UserFactoryInterface        $userFactory,
        UserPasswordHasherInterface $passwordHasher,
        TranslatorInterface         $t,
        UserUrlGenerator            $userUrlGenerator,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('user:dashboard');
        }

        $template = 'user/sign-up.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/sign-up.html.twig';
        }

        $form = $this->createForm(SignUpType::class);
        $form->handleRequest($request);
        $this->assign('sign_up_form', $form->createView());

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render($template);
        }

        // only submitted forms count, before the user is created and the e-mail sent
        $limit = $this->consumeRateLimit($userSignUpLimiter, (string) $request->getClientIp());
        if (!$limit->isAccepted()) {
            $this->addFlash('error', $t->trans('user.sign_up.rate_limit_exceeded', [], 'user-bundle'));

            return $this->render($template);
        }

        $data = $form->getData();
        $email = $data['email'];
        $validator = new EmailValidator();
        if (!$validator->isValid($email, new RFCValidation())) {
            $this->addFlash('error', $t->trans('user.sign_up.invalid_email', [], 'user-bundle'));

            return $this->render($template);
        }

        $existingUser = $userFactory->loadByEmail($email);
        if ($existingUser) {
            // the same response as a new sign-up, the e-mail is not revealed; the owner gets a notice instead
            // (limited per e-mail, a rejected limit only skips the notice), deleted accounts get nothing
            $limit = $this->consumeRateLimit($userSignUpEmailLimiter, mb_strtolower(trim($email)));
            if ($limit->isAccepted() && $existingUser->entity->getDeletedAt() === null) {
                $this->sendAccountExistsEmail($existingUser->entity->getEmail(), $mailer, $twig, $t, $userUrlGenerator);
            }
            // about the same time as a new sign-up, which hashes the password
            $passwordHasher->hashPassword(new User(), (string) $data['password']);
            $this->addFlash('success', $t->trans($this->getSignUpSuccessMessage(), [], 'user-bundle'));

            return $this->redirectToRoute('user:sign-up');
        }

        $user = new User();
        $user->setEmail($email);
        $user->setCreatedAt(new DateTimeImmutable());
        $user->setPassword($passwordHasher->hashPassword($user, $data['password']));
        $em->persist($user);
        $em->flush();

        $user = $userFactory->loadByEmail($email);
        $emailVerificationEnabled = $this->isEmailVerificationEnabled();
        $verificationCode = null;
        $verificationUrl = null;
        if ($emailVerificationEnabled) {
            // the plain code goes only into the e-mail, the database stores its hash
            $verificationCode = $user->createEmailVerificationCode();
            $verificationUrl = $userUrlGenerator->generate('user:verify-email', ['code' => $verificationCode]);
        } else {
            $user->setEmailVerified();
        }

        $template = 'emails/sign-up.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/emails/sign-up.html.twig';
        }
        $email = $user->getRegistrationEmail($template, null, $verificationCode, $verificationUrl);
        $mailer->send($email);

        if (!$emailVerificationEnabled) {
            $user->setEmailVerified();
            if (!$this->isActivationRequired()) {
                $user->setEnabled(true);
            }
        }
        $this->addFlash('success', $t->trans($this->getSignUpSuccessMessage(), [], 'user-bundle'));

        return $this->redirectToRoute('user:sign-up');
    }

    /**
     * Translation key of the sign-up success flash, shown also when the e-mail already has an account.
     */
    private function getSignUpSuccessMessage(): string
    {
        if ($this->isEmailVerificationEnabled()) {
            return 'user.sign_up.success_email_verification';
        }

        return $this->isActivationRequired() ? 'user.sign_up.success_requires_activation' : 'user.sign_up.success';
    }

    /**
     * sovic_cms.user.email_verification: sign up sends a verification link.
     */
    private function isEmailVerificationEnabled(): bool
    {
        return (bool) $this->getParameter('user_email_verification');
    }

    /**
     * sovic_cms.user.requires_activation: a new account waits until an administrator enables it.
     */
    private function isActivationRequired(): bool
    {
        return (bool) $this->getParameter('user_requires_activation');
    }

    /**
     * Tells the owner of an existing account that someone tried to sign up with their e-mail.
     *
     * @throws TransportExceptionInterface
     */
    private function sendAccountExistsEmail(
        string              $email,
        MailerInterface     $mailer,
        Environment         $twig,
        TranslatorInterface $t,
        UserUrlGenerator    $userUrlGenerator,
    ): void {
        $template = 'emails/sign-up-account-exists.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/emails/sign-up-account-exists.html.twig';
        }

        $subject = $t->trans('user.sign_up.account_exists_email.subject', [], 'user-bundle');
        $message = new TemplatedEmail();
        $message->addTo($email);
        $message->subject($subject);
        $message->htmlTemplate($template);
        $message->context([
            'forgot_password_url' => $userUrlGenerator->generate('user:forgot-password'),
            'recipients' => [$email],
            'sign_in_url' => $userUrlGenerator->generate('user:sign-in'),
            'subject' => $subject,
        ]);
        $mailer->send($message);
    }

    #[Route('/user/verify-email/{code}', name: 'user:verify-email', requirements: ['code' => '[A-Za-z0-9]{32}'])]
    public function verifyEmail(
        string               $code,
        Environment          $twig,
        TranslatorInterface  $t,
        UserFactoryInterface $userFactory
    ): Response {
        $template = 'user/verify-email.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/verify-email.html.twig';
        }

        $user = $userFactory->loadByEmailVerificationCode($code);
        if (null === $user) {
            $this->addFlash('error', $t->trans('user.verify_email.invalid_code', [], 'user-bundle'));

            return $this->withNoReferrer($this->render($template));
        }

        $user->setEmailVerified();

        if ($this->isActivationRequired()) {
            $msg = 'user.verify_email.success_requires_activation';
        } else {
            $user->setEnabled(true);
            $msg = 'user.verify_email.success';
        }
        $this->addFlash('success', $t->trans($msg, [], 'user-bundle'));

        return $this->withNoReferrer($this->render($template));
    }

    #[Route('/user/sign-in', name: 'user:sign-in')]
    public function signIn(
        AuthenticationUtils $authenticationUtils,
        Environment         $twig,
        TranslatorInterface $t
    ): Response {
        $template = 'user/sign-in.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/sign-in.html.twig';
        }

        if (null !== $this->getUser()) {
            return $this->redirectToRoute('user:dashboard');
        }

        // get the login error if there is one
        $formError = null;
        $error = $authenticationUtils->getLastAuthenticationError();
        if ($error) {
            $messageData = $error->getMessageData();
            // too many attempts: %count% selects the plural form of the message ("za %minutes% minuty")
            if (isset($messageData['%minutes%'])) {
                $messageData['%count%'] = $messageData['%minutes%'];
            }
            $formError = $t->trans($error->getMessageKey(), $messageData, 'security');
        }

        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();
        $signInForm = $this->createForm(SignInType::class);
        if ($lastUsername) {
            $signInForm->setData(['email' => $lastUsername]);
        }

        $this->assign('form_error', $formError);
        $this->assign('last_username', $lastUsername);
        $this->assign('sign_in_form', $signInForm->createView());

        return $this->render($template);
    }

    #[Route('/user/dashboard', name: 'user:dashboard')]
    public function dashboard(
        Environment $twig
    ): Response {
        // TODO authorization via route check
        if (null === $this->getUser()) {
            return $this->redirectToRoute('user:sign-in');
        }

        $template = 'user/dashboard.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/dashboard.html.twig';
        }

        $this->assign('user', $this->getUser());

        return $this->render($template);
    }

    /**
     * @throws TransportExceptionInterface
     */
    #[Route('/user/forgot-password', name: 'user:forgot-password')]
    public function forgotPassword(
        Environment                 $twig,
        MailerInterface             $mailer,
        RateLimiterFactoryInterface $userForgotPasswordLimiter,
        RateLimiterFactoryInterface $userForgotPasswordEmailLimiter,
        Request                     $request,
        TranslatorInterface         $t,
        UserFactoryInterface        $userFactory,
        UserUrlGenerator            $userUrlGenerator,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('user:dashboard');
        }

        $template = 'user/forgot-password.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/forgot-password.html.twig';
        }

        $form = $this->createForm(ForgotPasswordType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            // only submitted forms count, per IP and per e-mail (also unknown ones), before the e-mail is sent
            $limit = $this->consumeRateLimit($userForgotPasswordLimiter, (string) $request->getClientIp());
            if ($limit->isAccepted()) {
                $email = mb_strtolower(trim((string) $data['email']));
                $limit = $this->consumeRateLimit($userForgotPasswordEmailLimiter, $email);
            }
            if (!$limit->isAccepted()) {
                $this->addFlash('error', $t->trans('user.forgot_password.rate_limit_exceeded', [], 'user-bundle'));
                $this->assign('forgot_password_form', $form->createView());

                return $this->render($template);
            }

            // the same message whether the e-mail has an account or not, the e-mail is not revealed
            $user = $userFactory->loadByEmail($data['email']);
            if ($user && $user->entity->getDeletedAt() === null) {
                // a new code replaces the previous one, the plain code goes only into the e-mail
                $code = $user->createForgotPasswordCode();
                $url = $userUrlGenerator->generate('user:new-password', ['code' => $code]);

                $template = 'emails/forgot-password.html.twig';
                if (!$twig->getLoader()->exists($template)) {
                    $template = '@CmsBundle/user/emails/forgot-password.html.twig';
                }
                $email = $user->getForgotPasswordEmail($code, $url, $template);
                $mailer->send($email);
            }
            $this->addFlash('success', $t->trans('user.forgot_password.success', [], 'user-bundle'));

            return $this->redirectToRoute('user:forgot-password');
        }
        $this->assign('forgot_password_form', $form->createView());

        return $this->render($template);
    }

    #[Route('/user/new-password/{code}', name: 'user:new-password', requirements: ['code' => '[A-Za-z0-9]{32}'])]
    public function newPassword(
        string                      $code,
        Environment                 $twig,
        Request                     $request,
        TranslatorInterface         $t,
        UserFactoryInterface        $userFactory,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('user:dashboard');
        }

        $template = 'user/new-password.html.twig';
        if (!$twig->getLoader()->exists($template)) {
            $template = '@CmsBundle/user/new-password.html.twig';
        }

        $user = $userFactory->loadByForgotPasswordCode($code);

        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);
        if ($user && $form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $user->entity->setPassword($passwordHasher->hashPassword($user->entity, $data['password']));
            // single use, the code is cleared together with the new password
            $user->clearForgotPasswordCode();
            $user->setEmailVerified();

            $this->addFlash('success', $t->trans('user.new_password.success', [], 'user-bundle'));

            return $this->redirectToRoute('user:sign-in');
        }

        $this->assign('new_password_form', $form->createView());
        if (null === $user) {
            $this->assign('form_error', $t->trans('user.forgot_password.invalid_code', [], 'user-bundle'));
        }

        return $this->withNoReferrer($this->render($template));
    }

    /**
     * Pages with a code in the URL (verify e-mail, new password): the browser must not send the URL as Referer to
     * other sites (assets, analytics, links on the page).
     */
    private function withNoReferrer(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    #[Route('/user/logout', name: 'user:logout')]
    public function logout(): void
    {
        // controller can be blank: it will never be executed!
        throw new LogicException('Don\'t forget to activate logout in security.yaml');
    }
}
