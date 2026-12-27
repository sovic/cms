<?php

namespace Sovic\Cms\Tests\Security;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sovic\Cms\Repository\UserRepository;
use Sovic\Cms\Security\LoginFormAuthenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class LoginFormAuthenticatorTest extends TestCase
{
    private const string MasterPassword = 'master-secret';

    protected function setUp(): void
    {
        $_ENV['MASTER_PASSWORD'] = self::MasterPassword;
    }

    protected function tearDown(): void
    {
        unset($_ENV['MASTER_PASSWORD']);
    }

    private function authenticator(string $environment, ?LoggerInterface $logger = null): LoginFormAuthenticator
    {
        $repository = $this->createStub(UserRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/user/dashboard');
        $limiter = static fn(string $id) => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'sliding_window', 'limit' => 100, 'interval' => '1 hour'],
            new InMemoryStorage(),
        );

        return new LoginFormAuthenticator(
            $csrf,
            $em,
            $this->createStub(PasswordHasherFactoryInterface::class),
            $urlGenerator,
            $this->createStub(UserPasswordHasherInterface::class),
            $limiter('user_sign_in'),
            $limiter('user_sign_in_ip'),
            $logger ?? $this->createStub(LoggerInterface::class),
            $environment,
        );
    }

    private function request(string $password): Request
    {
        return $this->requestWith(['email' => 'user@example.com', 'password' => $password, '_csrf_token' => 'token']);
    }

    private function requestWith(mixed $signIn): Request
    {
        $request = Request::create('/user/sign-in', 'POST', ['sign_in' => $signIn]);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function isPasswordResolved(LoginFormAuthenticator $authenticator, string $password): bool
    {
        $passport = $authenticator->authenticate($this->request($password));

        return $passport->getBadge(PasswordCredentials::class)->isResolved();
    }

    public function testMasterPasswordWorksInDev(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertTrue($this->isPasswordResolved($this->authenticator('dev', $logger), self::MasterPassword));
    }

    public function testMasterPasswordIsOffInProd(): void
    {
        self::assertFalse($this->isPasswordResolved($this->authenticator('prod'), self::MasterPassword));
    }

    public function testMasterPasswordIsOffInTest(): void
    {
        self::assertFalse($this->isPasswordResolved($this->authenticator('test'), self::MasterPassword));
    }

    public function testOtherPasswordIsNotMaster(): void
    {
        /** @noinspection SpellCheckingInspection */
        self::assertFalse($this->isPasswordResolved($this->authenticator('dev'), 'master-secreT'));
    }

    public function testEmptyMasterPasswordIsOff(): void
    {
        $_ENV['MASTER_PASSWORD'] = '';

        self::assertFalse($this->isPasswordResolved($this->authenticator('dev'), ''));
    }

    public function testSuccessWithoutUserRecordStillRedirects(): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser('user@example.com', null), 'main');

        $response = $this->authenticator('prod')->onAuthenticationSuccess($this->request('x'), $token, 'main');

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testCredentialsAreNormalizedStrings(): void
    {
        $credentials = $this->authenticator('prod')->getCredentials($this->requestWith([
            'email' => ' User@Example.com ',
            'password' => ['x'],
        ]));

        self::assertSame(['email' => 'user@example.com', 'password' => '', 'csrf_token' => ''], $credentials);
    }

    public function testNonArrayFormGivesEmptyCredentials(): void
    {
        $credentials = $this->authenticator('prod')->getCredentials($this->requestWith('garbage'));

        self::assertSame(['email' => '', 'password' => '', 'csrf_token' => ''], $credentials);
    }

    public function testArrayEmailFailsAsBadCredentials(): void
    {
        $this->expectException(BadCredentialsException::class);

        $this->authenticator('prod')->authenticate($this->requestWith([
            'email' => ['user@example.com'],
            'password' => 'secret',
            '_csrf_token' => 'token',
        ]));
    }

    public function testTooLongPasswordFailsAsBadCredentials(): void
    {
        $this->expectException(BadCredentialsException::class);

        $this->authenticator('prod')->authenticate($this->request(str_repeat('a', 4097)));
    }

    public function testTooLongEmailFailsAsBadCredentials(): void
    {
        $this->expectException(BadCredentialsException::class);

        $this->authenticator('prod')->authenticate($this->requestWith([
            'email' => str_repeat('a', 200) . '@example.com',
            'password' => 'secret',
            '_csrf_token' => 'token',
        ]));
    }

    public function testLastUsernameIsCutToTheColumnLength(): void
    {
        $request = $this->requestWith(['email' => str_repeat('a', 5000)]);
        $this->authenticator('prod')->getCredentials($request);

        self::assertSame(180, mb_strlen($request->getSession()->get(SecurityRequestAttributes::LAST_USERNAME)));
    }

    public function testFilledHoneypotFailsAsBadCredentials(): void
    {
        $this->expectException(BadCredentialsException::class);

        $this->authenticator('prod')->authenticate($this->requestWith([
            'email' => 'user@example.com',
            'password' => 'secret',
            '_csrf_token' => 'token',
            'website' => 'https://spam.example',
        ]));
    }

    public function testEmptyHoneypotPasses(): void
    {
        $passport = $this->authenticator('prod')->authenticate($this->requestWith([
            'email' => 'user@example.com',
            'password' => 'secret',
            '_csrf_token' => 'token',
            'website' => '',
        ]));

        self::assertSame('user@example.com', $passport->getBadge(UserBadge::class)->getUserIdentifier());
    }
}
