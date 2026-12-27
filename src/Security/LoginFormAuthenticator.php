<?php

namespace Sovic\Cms\Security;

use Doctrine\ORM\EntityRepository;
use Sovic\Cms\Entity\User;
use Sovic\Cms\Form\User\HoneypotType;
use Sovic\Cms\Form\User\SignInType;
use Sovic\Cms\Form\User\UserConstraints;
use Sovic\Cms\User\UserEmail;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use JetBrains\PhpStorm\ArrayShape;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Sovic\Cms\Repository\UserRepository;

class LoginFormAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const string LoginRoute = 'user:sign-in';

    // name of SignInType, the request field holding sign_in[email], sign_in[password], sign_in[_csrf_token]
    public const string FormName = 'sign_in';

    // MASTER_PASSWORD (any account with one shared password) works only in this kernel environment
    public const string MasterPasswordEnvironment = 'dev';

    /** @var UserRepository $repo */
    private EntityRepository $userRepository;

    public function __construct(
        private readonly CsrfTokenManagerInterface      $csrfTokenManager,
        private readonly EntityManagerInterface         $entityManager,
        private readonly PasswordHasherFactoryInterface $passwordHasherFactory,
        private readonly UrlGeneratorInterface          $urlGenerator,
        private readonly UserPasswordHasherInterface    $passwordHasher,
        // limiters declared by the bundle (SovicCmsExtension::UserRateLimiters), see docs/user.md
        private readonly RateLimiterFactoryInterface    $userSignInLimiter,
        private readonly RateLimiterFactoryInterface    $userSignInIpLimiter,
        private readonly LoggerInterface                $logger,
        #[Autowire('%kernel.environment%')]
        private readonly string                         $environment,
    ) {
        /** @var UserRepository $repo */
        $repo = $entityManager->getRepository(User::class);
        $this->userRepository = $repo;
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LoginRoute);
    }

    /**
     * The submitted sign_in[...] values, always strings: a missing value or another type (array, ...) is an empty
     * string, so a crafted request fails as a wrong password, never with a TypeError. The e-mail is normalized.
     */
    #[ArrayShape(['email' => 'string', 'password' => 'string', 'csrf_token' => 'string'])]
    public function getCredentials(Request $request): array
    {
        $form = $this->getSubmittedForm($request);
        $string = static fn(mixed $value): string => is_string($value) ? $value : '';

        $credentials = [
            'email' => UserEmail::normalize($string($form['email'] ?? null)),
            'password' => $string($form['password'] ?? null),
            'csrf_token' => $string($form[SignInType::CsrfFieldName] ?? null),
        ];
        // shown again in the form, cut to the column length so the session does not grow with the input
        $request->getSession()->set(
            SecurityRequestAttributes::LAST_USERNAME,
            mb_substr($credentials['email'], 0, UserEmail::MaxLength)
        );

        return $credentials;
    }

    public function checkCredentials(array $credentials, PasswordAuthenticatedUserInterface $user): bool
    {
        return $this->passwordHasher->isPasswordValid($user, $credentials['password']);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function getPassword(array $credentials): string
    {
        return $credentials['password'];
    }

    public function authenticate(Request $request): Passport
    {
        $credentials = $this->getCredentials($request);
        $token = new CsrfToken(SignInType::CsrfTokenId, $credentials['csrf_token']);
        if (!$this->csrfTokenManager->isTokenValid($token)) {
            throw new InvalidCsrfTokenException('Invalid CSRF token');
        }

        $this->checkRateLimit($request, $credentials['email']);

        // a bot filled in the honeypot (HoneypotType): the same message and time as a wrong password, counted above
        if (HoneypotType::isFilledValue($this->getSubmittedForm($request)[HoneypotType::FieldName] ?? null)) {
            $this->logger->info('Sign in honeypot filled', ['ip' => $request->getClientIp()]);
            $this->hashDummyPassword($credentials['password']);

            throw new BadCredentialsException();
        }

        // after the rate limit, so these attempts count too; the same message as a wrong password
        if ($credentials['email'] === ''
            || mb_strlen($credentials['email']) > UserEmail::MaxLength
            || strlen($credentials['password']) > UserConstraints::PasswordMaxLength
        ) {
            throw new BadCredentialsException();
        }

        $passwordCredentials = new PasswordCredentials($credentials['password']);
        if ($this->isMasterPassword($credentials['password'])) {
            $this->logger->warning('Sign in with MASTER_PASSWORD', ['email' => $credentials['email']]);
            /** @noinspection PhpInternalEntityUsedInspection */
            $passwordCredentials->markResolved();
        }

        return new Passport(
            new UserBadge($credentials['email'], function ($userIdentifier) use ($credentials) {
                $user = $this->userRepository->findOneBy(['email' => $userIdentifier]);
                if (!$user || $user->getDeletedAt() !== null) {
                    // same message and about the same time as a wrong password, the e-mail is not revealed
                    $this->hashDummyPassword($credentials['password']);

                    throw new BadCredentialsException();
                }

                // a disabled account is rejected after the password check, see UserStatusListener
                return $user;
            }),
            $passwordCredentials,
            [
                new RememberMeBadge(),
            ],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // failed attempts of this e-mail no longer count, the per IP limit stays
        $this->userSignInLimiter->create($this->signInLimitKey($request, $token->getUserIdentifier()))->reset();

        $user = $this->userRepository->findOneBy(['email' => $token->getUserIdentifier()]);
        if ($user !== null) {
            if ($this->passwordHasher->needsRehash($user)) {
                $password = $this->getPassword($this->getCredentials($request));
                $this->userRepository->upgradePassword($user, $this->passwordHasher->hashPassword($user, $password));
            }

            // the user knows the password, a pending forgot password link is no longer needed
            $user->setForgotPasswordCode(null);
            $user->setForgotPasswordCodeCreatedAt(null);
            $user->setLastLoginDate(new DateTimeImmutable());
            $user->setLogins($user->getLogins() + 1);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }

        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($targetPath);
        }

        return new RedirectResponse($this->urlGenerator->generate('user:dashboard'));
    }

    /**
     * Consumes one token of both sign in limiters (per IP + e-mail, per IP), before the password is checked.
     *
     * @throws TooManyLoginAttemptsAuthenticationException
     */
    private function checkRateLimit(Request $request, string $email): void
    {
        $limits = [
            $this->userSignInIpLimiter->create(sha1((string) $request->getClientIp()))->consume(),
            $this->userSignInLimiter->create($this->signInLimitKey($request, $email))->consume(),
        ];
        foreach ($limits as $limit) {
            if (!$limit->isAccepted()) {
                $minutes = (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60);

                throw new TooManyLoginAttemptsAuthenticationException(max($minutes, 1));
            }
        }
    }

    /**
     * Limiter key, hashed, so the raw IP and e-mail are safe as a cache key.
     */
    private function signInLimitKey(Request $request, string $email): string
    {
        return sha1($request->getClientIp() . '-' . UserEmail::normalize($email));
    }

    /**
     * The raw sign_in[...] array of the request, an empty array when it is missing or not an array.
     *
     * @return array<string, mixed>
     */
    private function getSubmittedForm(Request $request): array
    {
        $form = $request->request->all()[self::FormName] ?? [];

        return is_array($form) ? $form : [];
    }

    /**
     * Shared password for any account, for development only: off in every other environment, compared in constant
     * time, every use is logged (warning).
     */
    private function isMasterPassword(string $password): bool
    {
        if ($this->environment !== self::MasterPasswordEnvironment) {
            return false;
        }
        $masterPassword = $_ENV['MASTER_PASSWORD'] ?? null;
        if (!is_string($masterPassword) || $masterPassword === '') {
            return false;
        }

        return hash_equals($masterPassword, $password);
    }

    /**
     * Hashes the password when no user was found, so the response takes about as long as a password check.
     */
    private function hashDummyPassword(string $password): void
    {
        if ($password !== '') {
            $this->passwordHasherFactory->getPasswordHasher(User::class)->hash($password);
        }
    }
}
