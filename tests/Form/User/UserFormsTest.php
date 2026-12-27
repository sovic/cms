<?php

namespace Sovic\Cms\Tests\Form\User;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\Form\User\ForgotPasswordType;
use Sovic\Cms\Form\User\HoneypotType;
use Sovic\Cms\Form\User\NewPasswordType;
use Sovic\Cms\Form\User\SignInType;
use Sovic\Cms\Form\User\SignUpType;
use Sovic\Cms\Form\User\UserConstraints;
use Sovic\Cms\Form\User\UserSettingsNewPasswordType;
use Sovic\Cms\User\RememberMe;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Validation;

final class UserFormsTest extends TestCase
{
    private FormFactoryInterface $factory;
    /** @var string[] token ids the forms asked for */
    private array $tokenIds = [];

    protected function setUp(): void
    {
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('getToken')->willReturnCallback(function (string $id): CsrfToken {
            $this->tokenIds[] = $id;

            return new CsrfToken($id, 'token-' . $id);
        });
        $csrf->method('isTokenValid')->willReturnCallback(
            static fn(CsrfToken $token): bool => $token->getValue() === 'token-' . $token->getId()
        );

        $this->factory = Forms::createFormFactoryBuilder()
            ->addExtension(new CsrfExtension($csrf))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function submit(string $type, array $data, string $tokenId): FormInterface
    {
        $form = $this->factory->create($type);
        $form->submit($data + ['_token' => 'token-' . $tokenId]);

        return $form;
    }

    /**
     * @return string[] error messages of one field
     */
    private function errors(FormInterface $form, string $field): array
    {
        $messages = [];
        foreach ($form->get($field)->getErrors(true) as $error) {
            $messages[] = $error->getMessage();
        }

        return $messages;
    }

    /**
     * @return array<string, mixed>
     */
    private function signUp(string $email = 'user@example.com', string $first = 'long-enough', ?string $second = null): array
    {
        return [
            'email' => $email,
            'password' => ['first' => $first, 'second' => $second ?? $first],
            'terms' => '1',
        ];
    }

    public function testSignInRendersOneCsrfFieldForTheAuthenticator(): void
    {
        $view = $this->factory->create(SignInType::class)->createView();

        // LoginFormAuthenticator reads sign_in[_csrf_token] and checks it with the token id sign_in
        self::assertSame('sign_in', $view->vars['name']);
        self::assertArrayHasKey(SignInType::CsrfFieldName, $view->children);
        self::assertSame('sign_in[_csrf_token]', $view->children[SignInType::CsrfFieldName]->vars['full_name']);
        self::assertSame('token-sign_in', $view->children[SignInType::CsrfFieldName]->vars['value']);
        self::assertArrayNotHasKey('_token', $view->children);
    }

    public function testFormsUseTheirOwnCsrfTokenId(): void
    {
        foreach ([SignUpType::class, ForgotPasswordType::class, NewPasswordType::class] as $type) {
            $this->factory->create($type)->createView();
        }

        self::assertSame(['sign_up', 'forgot_password', 'new_password'], $this->tokenIds);
    }

    public function testSignUpWithValidDataIsValid(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp(), 'sign_up');

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    public function testSignUpRejectsTheSignInCsrfToken(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp(), 'sign_in');

        self::assertFalse($form->isValid());
    }

    public function testSignUpRejectsInvalidEmail(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp('not-an-email'), 'sign_up');

        self::assertNotEmpty($this->errors($form, 'email'));
    }

    public function testSignUpRejectsTooLongEmail(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp(str_repeat('a', 180) . '@example.com'), 'sign_up');

        self::assertNotEmpty($this->errors($form, 'email'));
    }

    public function testSignUpRejectsShortPassword(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp(first: 'short'), 'sign_up');

        self::assertNotEmpty($this->errors($form, 'password'));
    }

    public function testSignUpRejectsTooLongPassword(): void
    {
        $password = str_repeat('a', UserConstraints::PasswordMaxLength + 1);
        $form = $this->submit(SignUpType::class, $this->signUp(first: $password), 'sign_up');

        self::assertNotEmpty($this->errors($form, 'password'));
    }

    public function testSignUpRejectsPasswordMismatch(): void
    {
        $form = $this->submit(SignUpType::class, $this->signUp(second: 'different'), 'sign_up');

        self::assertContains(UserConstraints::PasswordMismatchMessage, $this->errors($form, 'password'));
    }

    public function testSignUpRequiresTerms(): void
    {
        $data = $this->signUp();
        unset($data['terms']);
        $form = $this->submit(SignUpType::class, $data, 'sign_up');

        self::assertContains(UserConstraints::TermsRequiredMessage, $this->errors($form, 'terms'));
    }

    public function testSignUpRejectsArrayEmail(): void
    {
        $data = $this->signUp();
        $data['email'] = ['user@example.com'];
        $form = $this->submit(SignUpType::class, $data, 'sign_up');

        self::assertFalse($form->isValid());
    }

    public function testForgotPasswordRejectsInvalidEmail(): void
    {
        $form = $this->submit(ForgotPasswordType::class, ['email' => 'not-an-email'], 'forgot_password');

        self::assertNotEmpty($this->errors($form, 'email'));
    }

    public function testNewPasswordRejectsShortPassword(): void
    {
        $form = $this->submit(NewPasswordType::class, [
            'password' => ['first' => 'short', 'second' => 'short'],
        ], 'new_password');

        self::assertNotEmpty($this->errors($form, 'password'));
    }

    public function testSettingsAcceptsShortCurrentPassword(): void
    {
        // an old password may be shorter than today's minimum, it is only checked against the hash
        $form = $this->factory->create(UserSettingsNewPasswordType::class, null, ['csrf_protection' => false]);
        $form->submit([
            'password' => 'old',
            'new_password' => ['first' => 'long-enough', 'second' => 'long-enough'],
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    public function testRememberMeCheckedByDefault(): void
    {
        $form = $this->factory->create(SignInType::class);
        // the controller sets the last e-mail as form data, the checkbox keeps its initial state
        $form->setData(['email' => 'user@example.com']);

        self::assertTrue($form->get(SignInType::RememberFieldName)->getData());
    }

    public function testRememberMeUnchecked(): void
    {
        $form = $this->factory->create(SignInType::class, null, ['remember_me' => RememberMe::Unchecked]);

        self::assertFalse($form->get(SignInType::RememberFieldName)->getData());
    }

    public function testRememberMeHidden(): void
    {
        $form = $this->factory->create(SignInType::class, null, ['remember_me' => RememberMe::Hidden]);

        self::assertFalse($form->has(SignInType::RememberFieldName));
    }

    public function testPublicFormsHaveAHiddenHoneypot(): void
    {
        foreach ([SignInType::class, SignUpType::class, ForgotPasswordType::class] as $type) {
            $view = $this->factory->create($type)->createView();

            self::assertArrayHasKey(HoneypotType::FieldName, $view->children, $type);
            $honeypot = $view->children[HoneypotType::FieldName];
            self::assertSame('d-none', $honeypot->vars['row_attr']['class'], $type);
            self::assertSame('-1', $honeypot->vars['attr']['tabindex'], $type);
        }
    }

    public function testHoneypotIsNotFilledByPeople(): void
    {
        $form = $this->submit(ForgotPasswordType::class, ['email' => 'user@example.com'], 'forgot_password');

        self::assertTrue($form->isValid());
        self::assertFalse(HoneypotType::isFilled($form));
    }

    public function testHoneypotFilledByBotKeepsTheFormValid(): void
    {
        // valid, so the controller answers as usual and the bot learns nothing
        $form = $this->submit(ForgotPasswordType::class, [
            'email' => 'user@example.com',
            HoneypotType::FieldName => 'https://spam.example',
        ], 'forgot_password');

        self::assertTrue($form->isValid());
        self::assertTrue(HoneypotType::isFilled($form));
    }
}
