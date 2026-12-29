# Users

User accounts, roles, API tokens, public user pages (sign up / in, e-mail verification, forgot password, settings) and
user console commands. Formerly the separate `sovic/user-bundle` package, now part of `sovic/cms`.

What protects the user pages and what every app must configure: see Security (overview and app checklist).

## Classes

| Area         | Classes                                                                                                                                                                                                                                         |
|--------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Entities     | `Sovic\Cms\Entity\User` (entity, table `user`, `UserRepository`), `UserRole` (mapped superclass), `UserRoleRelation` (mapped superclass), `UserApiToken` (entity), `UserAiSetting` (entity, AI assistant settings), `Entity\Trait\CreatorTrait` |
| Model        | `Sovic\Cms\User\User`, `UserModelInterface`, `UserEntityInterface`, `UserFactory`, `UserFactoryInterface`, `UserResultSet`, `UserSearchRequest(Factory)`, `Exception\InvalidUserException`                                                      |
| Roles        | `Sovic\Cms\User\UserRoleManager` (`$user->getUserRoleManager()`), `UserRoleName` (role names), `UserRoleDbManager`, `UserRoleEntityInterface`, `UserRoleId`, see Roles                                                                          |
| Repositories | `Sovic\Cms\Repository\UserRepository` (password upgrader, user provider), `UserRoleRepository`, `UserAiSettingRepository`                                                                                                                       |
| Controllers  | `Sovic\Cms\Controller\Trait\UserControllerTrait`, `UserSettingsControllerTrait`, `Sovic\Cms\Controller\UserController`                                                                                                                          |
| Forms        | `Sovic\Cms\Form\User\*Type`, submit button class `Sovic\Cms\Form\FormTheme::UserBtnSubmitClass`                                                                                                                                                 |
| Security     | `Sovic\Cms\Security\LoginFormAuthenticator` (route `LoginFormAuthenticator::LoginRoute` = `user:sign-in`)                                                                                                                                       |
| Commands     | `user:create`, `user:set-password`, `user:assign-role`, `user:remove-role` (`Sovic\Cms\Command\User*Command`), see Commands                                                                                                                     |

Apps use `Sovic\Cms\Entity\User` directly, there is no app user entity: a subclass of a concrete entity would need
Doctrine inheritance mapping. An own `App\User\User` model and `App\User\UserFactory` are optional, see App
configuration.

## Configuration

```yaml
# config/packages/sovic_cms.yaml
sovic_cms:
  user:
    email_verification: true    # default, sign up sends a verification link
    requires_activation: false  # default, true = a new account waits until an administrator enables it
    remember_me: checked        # default, sign in checkbox: hidden | unchecked | checked
```

| Option                | Default   | Effect                                                                                                                                                 |
|-----------------------|-----------|--------------------------------------------------------------------------------------------------------------------------------------------------------|
| `email_verification`  | `true`    | Sign up sends a link (`user:verify-email`), the account is enabled after the e-mail is confirmed. `false`: the e-mail counts as verified at once.      |
| `requires_activation` | `false`   | The account stays disabled (`is_enabled = 0`) after sign up / verification, an administrator enables it.                                               |
| `remember_me`         | `checked` | The *Remember me* checkbox of the sign in form (`Sovic\Cms\User\RememberMe`): `checked` shown and on, `unchecked` shown and off, `hidden` no checkbox. |

`UserControllerTrait` reads them as the parameters `user_email_verification` / `user_requires_activation` /
`user_remember_me`.

### Remember me

The checkbox only shows the choice, the firewall's `remember_me` does the remembering. Match the two:

| `remember_me`           | Firewall (`config/packages/security.yaml`)                                                                            | Use for                      |
|-------------------------|-----------------------------------------------------------------------------------------------------------------------|------------------------------|
| `checked` / `unchecked` | `remember_me: { secret: '%kernel.secret%', lifetime: 2592000, remember_me_parameter: 'sign_in[remember]' }`           | public sites / admin apps    |
| `hidden`                | `remember_me: { secret: '%kernel.secret%', lifetime: 2592000, always_remember_me: true }`, or no `remember_me` at all | everyone remembered / nobody |

- Without `remember_me_parameter: 'sign_in[remember]'` the checkbox does nothing (Symfony looks for `_remember_me`).
- Public sites: `checked` or `hidden` with `always_remember_me`, about 30 days. Admin-only apps: `unchecked` with a
  short `lifetime` (e.g. 1 day), or no remember-me.
- A remember-me cookie stops working when the password changes, and for a disabled or deleted account (see Account
  access).

## Roles

Roles are Symfony role names (`ROLE_ADMIN`, `ROLE_EDITOR`, ...) stored in the JSON column `user.roles`, the only role
system of the package: `Entity\User::getRoles()` is what the firewall, `access_control` and `isGranted()` read.

```php
$roles = $user->getUserRoleManager();   // Sovic\Cms\User\UserRoleManager
$roles->hasRole(UserRoleName::Admin);       // ROLE_USER is always true
$roles->addRole('ROLE_EDITOR');         // saves the user
$roles->removeRole('ROLE_EDITOR');      // saves the user, open sessions of the user end
$roles->getRoles();                     // all roles, ROLE_USER included
```

- Names must match `UserRoleName::NamePattern` (`ROLE_` + `A-Z`, `0-9`, `_`), anything else throws
  `InvalidArgumentException`. `ROLE_USER` is given to every user and never stored.
- `Entity\User::setRoles()` stores the list normalized (`UserRoleName::normalize()`: names only, no `ROLE_USER`, no
  duplicates, sorted). Forms editing `roles` directly (ods-admin-v2) keep working.
- Removing a role ends the open sessions of the user (Symfony compares the roles when it refreshes the user), adding
  one applies on their next request.
- Role tables (kept for a future, richer role system, not used by security yet): `Entity\UserRole` (role list) and
  `Entity\UserRoleRelation` (user ↔ role) are mapped superclasses, an app that wants them maps concrete entities;
  `UserRoleRepository`, `UserRoleEntityInterface` and `UserRoleId` stay too. `Sovic\Cms\User\UserRoleDbManager` keeps
  the
  former `UserRoleManager` code on these tables (`hasRole()` / `addRole()` / `removeRole()` with `UserRole` entities).
  Nothing reads them:
  `UserRoleManager` and `getRoles()` work on the JSON column only. Before using the tables, `getRoles()` (or a
  `UserRoleManager` subclass) must read them, otherwise a role stored there grants nothing.
- `UserRoleManager` used to write `UserRoleRelation` rows that `getRoles()` never read, so `user:assign-role` granted
  nothing; it now writes the `roles` column.

## Commands

| Command                                      | What it does                                                                                                                 |
|----------------------------------------------|------------------------------------------------------------------------------------------------------------------------------|
| `user:create <email> [--ask-password]`       | enabled user, verified e-mail; a random password (24 characters, printed once) or a hidden prompt                            |
| `user:set-password <id/e-mail> [--generate]` | hidden prompt (twice, 8-4096 characters) or a random password printed once; ends other sessions and the forgot password link |
| `user:assign-role [<id/e-mail>] [<role>]`    | adds a role, asks for missing values (choice `ROLE_ADMIN`)                                                                   |
| `user:remove-role [<id/e-mail>] [<role>]`    | removes a role, asks for missing values (choice of the user's roles)                                                         |

- Passwords are never command arguments (shell history, process list). `user:set-password <id> <password>` is no
  longer accepted: run it interactively, or with `--generate` in scripts (`--no-interaction` without `--generate`
  fails).
- Generated passwords come from `random_bytes()`. Prefer sending a set password link (see Passwords and e-mails) over
  passing a password on.

## Templates

Default templates are in `templates/user/` (`@CmsBundle/user/...`): pages, `emails/`, `forms/form-narrow.html.twig`,
`macros/`, `base.html.twig`. The controller traits always render `@CmsBundle/user/...`.

To override a template, put a file with the same relative path into the app's `templates/bundles/CmsBundle/`:

| Template                    | App override                                                       |
|-----------------------------|--------------------------------------------------------------------|
| sign in page                | `templates/bundles/CmsBundle/user/sign-in.html.twig`               |
| settings page               | `templates/bundles/CmsBundle/user/settings.html.twig`              |
| sign up e-mail              | `templates/bundles/CmsBundle/user/emails/sign-up.html.twig`        |
| form theme (all user forms) | `templates/bundles/CmsBundle/user/forms/form-narrow.html.twig`     |
| any other cms template      | `templates/bundles/CmsBundle/<path in vendor/sovic/cms/templates>` |

- Every user page applies the form theme `@CmsBundle/user/forms/form-narrow.html.twig` (the settings page used the
  app's `forms/form-narrow.html.twig` before), so one override restyles all user forms.
- The bundle registers the `CmsBundle` Twig namespace itself (`SovicCmsExtension::prepend()`): first the override
  folder (`SovicCmsExtension::TwigOverrideDir`, only when it exists), then the cms `templates/`. The first file found
  wins. The app no longer needs `'%kernel.project_dir%/vendor/sovic/cms/templates': CmsBundle` in `twig.yaml`, a
  leftover entry does no harm.
- Overriding works for every cms template, the admin ones too.
- An override cannot extend the template it replaces (`{% extends '@CmsBundle/user/sign-in.html.twig' %}` in the
  sign in override loads itself). Extend an app layout or another CMS template.
- The folder is registered when the container is built. In debug mode creating it rebuilds the container on the next
  request, in prod run `cache:clear` after deploying a new override folder.

## Translations

Domain `user-bundle` (`translations/user-bundle+intl-icu.{cs,en}.xlf`), the name is kept so app templates keep
working. Form validation messages: `validators+intl-icu.{cs,en}.xlf`, see Forms and input. The cms translations path is
registered by the bundle, no app config is needed.

## Forms and input

Field rules are shared in `Sovic\Cms\Form\User\UserConstraints`, so every form checks an e-mail or a password the
same way:

| Field                   | Rule                                                                            | Forms                                  |
|-------------------------|---------------------------------------------------------------------------------|----------------------------------------|
| E-mail                  | required, RFC valid (strict, `egulias/email-validator`), at most 180 characters | sign up, forgot password, admin edit   |
| New password            | 8 to 4096 characters, both entries equal                                        | sign up, new password, settings, admin |
| Current password        | required, at most 4096 characters (no minimum, old passwords may be shorter)    | settings                               |
| Terms                   | must be checked                                                                 | sign up                                |
| Username / display name | at most 180 / 255 characters (column lengths)                                   | settings, admin edit                   |

- Messages are Symfony's own (`validators` domain, translated by `symfony/validator`), the two custom ones
  (`user.validation.password_mismatch`, `user.validation.terms_required`) are in
  `translations/validators+intl-icu.{cs,en}.xlf`. They show at the field.
- E-mails are trimmed and lowercased (`Sovic\Cms\User\UserEmail::normalize()`) when stored (`Entity\User::setEmail()`),
  looked up (`UserFactory::loadByEmail()`, sign in) and used as a rate limit key.
- Sign in is not a handled form, `LoginFormAuthenticator` reads `sign_in[...]` itself: every value that is missing or
  not a string is an empty string, an empty or too long e-mail and a too long password fail like a wrong password (after
  the rate limit, so they count). A crafted request never ends with a TypeError.
- Duplicate sign up: two sign-ups with the same e-mail at the same moment both pass the "account exists" check; the
  unique `email` column rejects the second one, which gets the usual success message
  (`UniqueConstraintViolationException` is caught, no 500).
- Username (settings): a username already used by another account is rejected at the field
  (`user.settings.username_taken`). The check uses the column collation, case-insensitive by default. The column has
  no unique index, two accounts saving the same new username at the same moment are not caught; add one in the app
  migration if that matters (existing duplicates must be resolved first).
- CSRF: every public form has its own token id (`sign_in`, `sign_up`, `forgot_password`, `new_password`), the token
  field is added by the form (`_token`; the sign-in form keeps `_csrf_token`, read by the authenticator,
  `SignInType::CsrfFieldName` / `CsrfTokenId`).

### Honeypot

Sign in, sign up and forgot password have a field `website` (`Sovic\Cms\Form\User\HoneypotType`) that people never
see: hidden with Bootstrap `d-none` (so also from screen readers), out of the tab order, `autocomplete="off"`. Simple
bots fill in every field.

| Form            | Honeypot filled                                                               |
|-----------------|-------------------------------------------------------------------------------|
| Sign in         | fails like a wrong password, after the rate limit (it counts), logged as info |
| Sign up         | the usual success message, no account is created, no e-mail is sent           |
| Forgot password | the usual success message, no e-mail is sent                                  |

- The bot gets the usual answer, so it learns nothing.
- It is rendered by `{{ form(...) }}` / `form_rest()`. An app template that renders the fields one by one and ends
  with `form_end(form, {render_rest: false})` must add `{{ form_row(form.website) }}`, otherwise the honeypot is
  simply missing (no error, no protection).
- It does not stop bots that run a browser or are written for the site: the rate limits stay the main protection,
  a captcha after failed attempts would be the next step.

## Rate limiting

Sign in, sign up and forgot password are rate limited out of the box (`symfony/rate-limiter`, a dependency of the
package). The bundle declares the limiters (`SovicCmsExtension::UserRateLimiters`, prepended to
`framework.rate_limiter`), all with the `sliding_window` policy:

| Limiter                      | Used by                                 | Counted per                                 | Default        |
|------------------------------|-----------------------------------------|---------------------------------------------|----------------|
| `user_sign_in`               | `LoginFormAuthenticator`                | client IP + e-mail                          | 5 / 15 minutes |
| `user_sign_in_ip`            | `LoginFormAuthenticator`                | client IP                                   | 50 / 1 hour    |
| `user_sign_up`               | `UserControllerTrait::signup()`         | client IP                                   | 10 / 1 hour    |
| `user_sign_up_email`         | `UserControllerTrait::signup()`         | e-mail with an account (notice e-mail only) | 3 / 1 hour     |
| `user_forgot_password`       | `UserControllerTrait::forgotPassword()` | client IP                                   | 10 / 1 hour    |
| `user_forgot_password_email` | `UserControllerTrait::forgotPassword()` | e-mail (also unknown ones)                  | 3 / 1 hour     |
| `user_password_change`       | `UserSettingsControllerTrait::index()`  | user id (password change only)              | 5 / 15 minutes |

- Sign in: both limits are checked before the password, every attempt counts. A rejected attempt fails with
  `TooManyLoginAttemptsAuthenticationException`, shown on the sign-in page as *Příliš mnoho neúspěšných pokusů o
  přihlášení, zkuste to prosím znovu za N minut* (`security` domain). A successful sign in resets `user_sign_in` of
  that IP + e-mail, `user_sign_in_ip` is not reset.
- Sign up / forgot password: only submitted valid forms count, the page itself does not. A rejected request shows the
  error flash `user.sign_up.rate_limit_exceeded` / `user.forgot_password.rate_limit_exceeded` (`user-bundle` domain).
- Password change (settings): every submitted valid form counts, before the current password is checked (a signed-in
  session cannot guess the current password). A rejected attempt shows `user.settings.rate_limit_exceeded` at the form.
- E-mails are lowercased and trimmed, keys are hashed (`sha1`) before they become cache keys.

## Passwords and e-mails

No e-mail contains a password, e-mails carry links:

| E-mail           | Method (`Sovic\Cms\User\User`) | Template (`@CmsBundle/user/emails/`) | Sent by                                     |
|------------------|--------------------------------|--------------------------------------|---------------------------------------------|
| sign up          | `getRegistrationEmail()`       | `sign-up.html.twig`                  | sign up (verification link, if on)          |
| forgot password  | `getForgotPasswordEmail()`     | `forgot-password.html.twig`          | forgot password                             |
| set password     | `getSetPasswordEmail()`        | `set-password.html.twig`             | the app (account created / reset by admin)  |
| password changed | `getPasswordChangedEmail()`    | `password-changed.html.twig`         | settings password change, new password page |

- `getRegistrationEmail()` no longer takes a password (the `$password` argument and the `user.sign_up.email.password`
  key are removed). `getNewPasswordEmail($password)` and `emails/new-password.html.twig` are removed.
- An account created or a password reset by an administrator: create a code and send the set password link, the
  user chooses the password. The link is a forgot password link, valid `UserCode::ForgotPasswordLifetime` (1 hour);
  after that the user asks for a new one on the forgot password page:

```php
$code = $user->createForgotPasswordCode();
$url = $userUrlGenerator->generate('user:new-password', ['code' => $code]);
$mailer->send($user->getSetPasswordEmail($code, $url));
```

- The *password changed* notice goes to the owner after every change, with a link to the forgot password page for a
  change they did not make. A failed notice does not undo the change (`TransportExceptionInterface` is caught).
- E-mail templates escape every value (Twig autoescape), no translated text with parameters is rendered with `|raw`.

## Settings

- The settings page needs a full sign in: a user signed in only by a remember-me cookie is sent to the sign-in page
  (`user.settings.full_sign_in_required`) and back to the settings afterward (target path of the firewall). The sign-in
  page is therefore open to remembered users, a fully signed-in user is still redirected to the dashboard.
- Password change: the current password, the rate limit (`user_password_change`), then the new password. Other
  sessions and remember-me cookies of the user end (Symfony compares the password hash), the current session stays.
  A pending forgot password link is cleared and the owner gets the *password changed* notice.

## Logout

The logout links use `logout_path()`, the logout URL of the current firewall, with a CSRF token when the firewall
asks for one. Turn it on in every app, so another site cannot sign users out with a link or an image:

```yaml
# config/packages/security.yaml
security:
  firewalls:
    main:
      logout:
        path: user:logout
        enable_csrf: true
```

- `logout_path()` needs a firewall with `logout` on the page, it throws on a page outside a firewall (the user pages
  and the admin are inside one). A template that renders the link elsewhere passes the firewall name:
  `logout_path('main')`.
- An app template with its own logout link uses `logout_path()` too, `path('user:logout')` has no token and is
  rejected once `enable_csrf` is on.

Nothing is needed in the app. To change a limit, declare the limiter with the same name in the app, the app config
wins over the prepended one:

```yaml
# config/packages/rate_limiter.yaml
framework:
  rate_limiter:
    user_sign_in:
      policy: sliding_window
      limit: 10
      interval: '15 minutes'
```

- The counters are stored in the `cache.rate_limiter` pool (`cache.app`, filesystem by default). An app running on
  several servers needs a shared pool (Redis) for the limits to hold across them.
- Behind a reverse proxy, configure `framework.trusted_proxies`, otherwise every visitor has the proxy's IP and shares
  one limit.
- An app controller that overrides `signup()` / `forgotPassword()` adds the limit itself: inject
  `RateLimiterFactoryInterface $userSignUpLimiter` and use `Sovic\Common\Controller\Trait\RateLimitTrait` (already
  included by `UserControllerTrait`). An app with its own authenticator instead of `LoginFormAuthenticator` uses
  `login_throttling` on its firewall.

## User enumeration

The public pages do not reveal whether an e-mail has an account:

| Page            | Unknown e-mail                            | E-mail with an account                                                                                          |
|-----------------|-------------------------------------------|-----------------------------------------------------------------------------------------------------------------|
| Sign in         | *Neplatný e-mail nebo heslo.*             | wrong password: the same message                                                                                |
| Sign up         | account created, success flash            | the same flash, the owner gets `user/emails/sign-up-account-exists.html.twig` (sign in + forgot password links) |
| Forgot password | `user.forgot_password.success`, no e-mail | the same flash, the reset e-mail                                                                                |

- Sign in: `LoginFormAuthenticator` fails an unknown or deleted e-mail with `BadCredentialsException` (`Invalid
  credentials.`, translated in `translations/security.*.yaml`) and hashes the password anyway, so the response takes
  about as long as a wrong password. A disabled account is rejected only after a correct password, by
  `Security\UserStatusListener` (`user.sign_in.email_not_verified` / `user.sign_in.account_not_active`),
  see Account access.
- Sign up: the success flash is the same for both cases (`getSignUpSuccessMessage()`). The notice e-mail is limited by
  `user_sign_up_email`, a rejected limit only skips it. Deleted accounts get no e-mail. Only with e-mail verification
  (`sovic_cms.user.email_verification`, the default) is sign up indistinguishable: without it a new account can sign in
  right
  away, an existing one cannot with the new password.
- Forgot password: the same flash for every e-mail, deleted accounts get no e-mail.
- Templates: the app overrides the notice e-mail with
  `templates/bundles/CmsBundle/user/emails/sign-up-account-exists.html.twig`. Sign in
  and new password pages show `form_error` (`{% if form_error|default(null) %}`), an app template must render it too.
- Timing: sending an e-mail takes time (SMTP), so a page that sends one answers more slowly than one that does not
  (forgot password with an unknown e-mail). Send e-mails asynchronously (Messenger,
  `Symfony\Component\Mailer\Messenger\SendEmailMessage`
  routed to an async transport) to remove the difference.
- An app controller that overrides `signup()` / `forgotPassword()` must keep the same behavior.
- The `user.sign_up.email_exists`, `user.sign_up.invalid_email` and `user.forgot_password.invalid_email` keys are no
  longer used by the bundle (invalid e-mails are reported by the form at the field), they stay for app templates.

## Account access

An account may be signed in only while it is enabled and not deleted (`Sovic\Cms\User\User::canSignIn()`, the
model). This holds for every way in, not only the sign-in form:

| Way in                                            | Checked by                                                         | Result for a disabled / deleted account          |
|---------------------------------------------------|--------------------------------------------------------------------|--------------------------------------------------|
| Sign in form (`LoginFormAuthenticator`)           | `UserStatusListener`, after the password check                     | error message (deleted: *Invalid credentials.*)  |
| Remember-me cookie, API token, app authenticators | `UserStatusListener` (`CheckPassportEvent` of every authenticator) | not signed in, the remember-me cookie is cleared |
| Open session                                      | `UserRepository::refreshUser()`, on every request                  | signed out on the next request                   |

- `UserRepository` implements `UserProviderInterface`; the Doctrine entity provider (`entity: class:
  Sovic\Cms\Entity\User`) hands `refreshUser()` to it, nothing has to be configured. A deleted or disabled user is
  "not found" and Symfony removes the token. An app with its own user provider must do the same check.
- Disabling or deleting an account therefore takes effect at once, also for users who are signed in.
- The listener and the repository get the Doctrine entity, they wrap it with `Sovic\Cms\User\User::fromEntity()` (no
  service container there). They always use the cms rule: an app model (`setModelClass()`) that overrides
  `canSignIn()` does not change these checks.
- A password change also signs out the other sessions and remember-me cookies (Symfony compares the password hash).

### Master password

`MASTER_PASSWORD` (environment variable) signs in to any account with one shared password, for development only:

- It works only in the `dev` kernel environment (`LoginFormAuthenticator::MasterPasswordEnvironment`), in `prod` and
  `test` it is ignored even when set.
- Compared in constant time (`hash_equals()`), every use is logged as a warning (`Sign in with MASTER_PASSWORD`).
- The rate limits and the account checks apply as for a normal password (a disabled account stays rejected).

### API tokens

`Sovic\Cms\User\User::getApiToken()` returns the newest token of the user (it used to look the token up by the user
id as the token id, which returned another user's token). It may be expired, check `getExpirationDate()`.

## Codes and e-mail links

E-mail verification and forgot password links carry a single-purpose code (`Sovic\Cms\User\UserCode`):

- 32 random hex characters (`random_bytes(16)`), the route requirement is `[A-Za-z0-9]{32}`.
- The database stores only the SHA-256 hash (`email_verification_code`, `forgot_password_code`, 64 characters), the
  plain code exists only in the e-mail. `UserFactory::loadByEmailVerificationCode()` / `loadByForgotPasswordCode()`
  take the plain code from the URL and look up its hash. Deleted accounts are not found.
- Lifetime: a forgot password code `UserCode::ForgotPasswordLifetime` (1 hour) after
  `forgot_password_code_created_at`, a verification code `UserCode::EmailVerificationLifetime` (7 days) after the
  account was created. The e-mails get `expiration_date` in their context.
- A forgot password code is single use and is cleared (`User::clearForgotPasswordCode()`) after the password was
  reset, after a password change in settings and after a successful sign in. A new request replaces the previous code.
- The verify e-mail and new password pages send `Referrer-Policy: no-referrer`, so the URL with the code does not leak
  to other sites as `Referer`.

Model API (`Sovic\Cms\User\User`, `UserModelInterface`):

| Method                                                                            | Returns / does                                          |
|-----------------------------------------------------------------------------------|---------------------------------------------------------|
| `createEmailVerificationCode()`                                                   | the plain code, stores the hash                         |
| `createForgotPasswordCode()`                                                      | the plain code, stores the hash + creation time         |
| `clearForgotPasswordCode()`                                                       | invalidates a pending forgot password link              |
| `getRegistrationEmail($template, $password, $verificationCode, $verificationUrl)` | sign up e-mail, without a code when verification is off |
| `getForgotPasswordEmail($code, $url, $template)`                                  | forgot password e-mail                                  |

### Links in e-mails

The links are absolute URLs built by `Sovic\Cms\User\UserUrlGenerator` from the `sovic_cms.base_public_url` origin,
not from the request: `url()` in an e-mail template uses the `Host` header, and a request with a forged `Host` would
send the victim's reset link (with the code) to another domain. The e-mail context has the ready URLs:

| E-mail                                         | Variables                                                |
|------------------------------------------------|----------------------------------------------------------|
| `user/emails/sign-up.html.twig`                | `email_verification_url` (and `email_verification_code`) |
| `user/emails/forgot-password.html.twig`        | `forgot_password_url` (and `forgot_password_code`)       |
| `user/emails/sign-up-account-exists.html.twig` | `sign_in_url`, `forgot_password_url`                     |

- Set `sovic_cms.base_public_url` (e.g. `https://www.example.com`). Without it the generator falls back to the request
  host; then restrict `framework.trusted_hosts` to the app's domains.
- App e-mail templates must use these variables instead of `url('user:verify-email', ...)` /
  `url('user:new-password', ...)`.
- `absolute_url(asset(...))` (the logo in `user/emails/layout.html.twig`) still uses the request host, `trusted_hosts`
  covers it.

## Security

What protects the user pages and where it is described. Everything in the first table works without app config,
the checklist below lists what each app must set. Review this section when the user pages, the authenticator or the
firewall config change.

| Threat                                   | Protection                                                                                         | See                       |
|------------------------------------------|----------------------------------------------------------------------------------------------------|---------------------------|
| Password guessing                        | rate limits per IP + e-mail and per IP, checked before the password; hashed dummy password for unknown e-mails | Rate limiting, User enumeration |
| Account enumeration                      | the same answer (message, about the same time) for known and unknown e-mails on sign in, sign up, forgot password | User enumeration          |
| Bots on public forms                     | honeypot field, rate limits                                                                        | Honeypot                  |
| Stolen / guessed links                   | random codes stored hashed, expiry (1 hour reset, 7 days verification), single use, `Referrer-Policy: no-referrer` | Codes and e-mail links    |
| Phishing links via a forged Host         | e-mail links from `base_public_url`, not from the request                                          | Links in e-mails          |
| Disabled / deleted account still in      | rejected by every authenticator, open sessions signed out on the next request                       | Account access            |
| Stolen remember-me cookie                | the settings need a full sign in; password change, disabling and role removal end the cookie        | Settings, Remember me     |
| Password change by someone else          | current password, rate limit, notice e-mail to the owner                                           | Settings                  |
| Passwords in e-mails / shell history     | no password in any e-mail (links instead), commands ask with a hidden prompt                        | Passwords and e-mails, Commands |
| CSRF                                     | own token id per form; logout with a token (needs `enable_csrf`)                                   | Forms and input, Logout   |
| Crafted input                            | type and length checks on every field, sign in never throws a TypeError                            | Forms and input           |
| Shared master password                   | `MASTER_PASSWORD` only in `dev`, logged                                                             | Master password           |

### App checklist

| #  | Setting                                                                                       | Why                                                                                     |
|----|-----------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------|
| 1  | `sovic_cms.base_public_url: 'https://www.example.com'`                                          | e-mail links never use the request Host                                                 |
| 2  | `framework.trusted_hosts: ['^www\.example\.com$']` (prod)                                       | requests with a forged Host are rejected (the logo URL in e-mails and every `url()` use it) |
| 3  | `framework.trusted_proxies` only behind a real proxy / load balancer (its IPs, never `0.0.0.0/0`) | the rate limits are per client IP; a trusted `X-Forwarded-For` from anyone lets a bot pick its IP. nginx → PHP-FPM on the same server needs nothing |
| 4  | firewall `logout: { path: user:logout, enable_csrf: true }`, app templates use `logout_path()`  | other sites cannot sign users out                                                       |
| 5  | `sovic_cms.user.remember_me` matching the firewall `remember_me` (`remember_me_parameter: 'sign_in[remember]'` or `always_remember_me: true`) | the checkbox does what it says                                                          |
| 6  | security provider `entity: { class: Sovic\Cms\Entity\User, property: email }`                   | `UserRepository::refreshUser()` signs out disabled / deleted users                      |
| 7  | e-mails sent asynchronously: Messenger `routing: { Symfony\Component\Mailer\Messenger\SendEmailMessage: async }` | a page that sends an e-mail answers as fast as one that does not (no enumeration by timing), a slow SMTP does not block the request |
| 8  | `framework.session.cookie_secure: auto`, `cookie_samesite: lax` (Symfony defaults)               | session cookie only over HTTPS, not sent by cross-site requests                         |
| 9  | `MASTER_PASSWORD` not set outside `dev` (it is ignored there anyway)                            | no shared password lying around in `.env.local` of a server                             |
| 10 | override templates rendering the user forms with `{{ form(...) }}` or `form_rest()`             | the honeypot and the CSRF fields are rendered                                           |
| 11 | `entry_point: Sovic\Cms\Security\LoginFormAuthenticator` (`custom_authenticators` of the firewall), no `form_login` with the same `check_path` | only the cms authenticator handles the sign in POST. Today `form_login` next to it is harmless (custom authenticators run first, priority 0 vs -30, and always answer), but it would skip the rate limits, the honeypot and the account checks if the cms one ever declined the request |

State of the apps (2026-12-27, from their `config/packages/*.yaml`):

| App              | 1 `base_public_url` | 2 `trusted_hosts` | 3 `trusted_proxies` | 4 logout CSRF | 5 remember me                            | 7 async mail |
|------------------|---------------------|-------------------|---------------------|---------------|------------------------------------------|--------------|
| kct              | missing             | missing           | not set             | missing       | ok (`sign_in[remember]`)                 | missing      |
| ods-admin-v2     | ok                  | missing           | not set             | missing       | checkbox without `remember_me_parameter` | missing      |
| sovic            | ok                  | missing           | not set             | missing       | ok (`hidden` + `always_remember_me`)     | missing      |
| ods-web          | missing             | missing           | not set             | -             | -                                        | missing      |
| edisk-sledujteto | ok                  | missing           | `127.0.0.1`         | missing       | commented out (no remember-me)           | missing      |

- kct and ods-admin-v2 have `form_login` (`check_path: user_sign_in`) as the `entry_point` next to their custom
  authenticator (checklist 11).
- kct and ods-admin-v2 still use their own authenticators (kct `App\Security\LoginFormAuthenticator`, ods-admin-v2
  `AdminAuthenticator` with the old constructor), they get the cms sign in protections only after moving to
  `Sovic\Cms\Security\LoginFormAuthenticator`, see Migration.
- kct: the admin user detail stores the new password unhashed (`src/Controller/Admin/UserController.php`), see
  Migration step 17.

## App configuration

`config/services.yaml`: the user classes are loaded with the `Sovic\Cms\` resource. Without an own factory,
`Sovic\Cms\User\UserFactory` is autowired for `UserFactoryInterface` (the only implementation), this is enough:

```yaml
Sovic\Cms\:
  resource: '../vendor/sovic/cms/src/'
  exclude:
    - '../vendor/sovic/cms/src/Entity/'
    - '../vendor/sovic/cms/src/Resources/'
```

An app with its own `App\User\UserFactory` / `App\User\User` adds the alias and the `_instanceof` block. The
`_instanceof` block must be in the same file as the resource:

```yaml
Sovic\Cms\:
  resource: '../vendor/sovic/cms/src/'
  exclude:
    - '../vendor/sovic/cms/src/Entity/'
    - '../vendor/sovic/cms/src/Resources/'

Sovic\Cms\User\UserFactoryInterface:
  alias: App\User\UserFactory
  public: true

_instanceof:
  Sovic\Cms\User\UserFactoryInterface:
    tags: [ 'user.user_factory' ]
    calls:
      - [ setModelClass, [ 'App\User\User' ] ]
```

`User`, `UserApiToken` and `UserAiSetting` are concrete entities in `src/Entity/`, so they are mapped with the other
cms entities. The security provider uses the cms entity:

```yaml
providers:
  app_user_provider:
    entity:
      class: Sovic\Cms\Entity\User
      property: email
```

## Migration from sovic/user-bundle

1. `composer remove sovic/user-bundle`, remove its repository from `composer.json`, `composer update sovic/cms`.
2. `config/bundles.php`: remove `UserBundle\UserBundle::class`.
3. `config/services.yaml`: remove the `UserBundle\:` resource. If the app does not load `Sovic\Cms\` yet, load it (see
   above) or at least `src/User/`, `src/Command/` and `src/Security/`. Rename `UserBundle\...` in aliases and
   `_instanceof`.
4. `config/packages/doctrine.yaml`: remove the `vendor/sovic/user-bundle/src/Entity` mapping (the cms mapping covers
   them), remove `resolve_target_entities` entries for the user entity (relations target `Sovic\Cms\Entity\User`
   directly). `User` and `UserApiToken` are now mapped in every app that maps the cms entities: review the schema
   diff.
   Remove the app's `App\Entity\User` (it extended the mapped superclass) and use `Sovic\Cms\Entity\User`
   instead: references in `src/`, `setEntityClass` in `services.yaml`, `targetEntity` of app relations. The cms entity
   uses the table `user`; an app entity with another table name needs a rename in the migration.
5. `config/packages/twig.yaml`: remove the `UserBundle` path, `@UserBundle/...` → `@CmsBundle/user/...` (see table).
6. `config/packages/translation.yaml`: remove the `vendor/sovic/user-bundle/translations` path. Do not add the cms
   `translations/` path instead, the bundle registers it.
7. `config/packages/security.yaml`: `UserBundle\Security\LoginFormAuthenticator` →
   `Sovic\Cms\Security\LoginFormAuthenticator`, the provider `entity.class` `UserBundle\Entity\User` /
   `App\Entity\User` → `Sovic\Cms\Entity\User`, and the route names in `login_path`, `check_path`,
   `default_target_path` and `logout.path` (see step 9).
8. Rename the namespaces in `src/` and `templates/`:

| Old                                                   | New                                                                                                                                                                                             |
|-------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `UserBundle\Entity\*`                                 | `Sovic\Cms\Entity\*`                                                                                                                                                                            |
| `UserBundle\Entity\Trait\CreatorTrait`                | `Sovic\Cms\Entity\Trait\CreatorTrait`                                                                                                                                                           |
| `UserBundle\User\*`                                   | `Sovic\Cms\User\*`                                                                                                                                                                              |
| `UserBundle\User\UserRepository`                      | `Sovic\Cms\Repository\UserRepository`                                                                                                                                                           |
| `UserBundle\UserRole\*`                               | `Sovic\Cms\User\*`                                                                                                                                                                              |
| `UserBundle\Controller\Trait\UserControllerTrait`     | `Sovic\Cms\Controller\Trait\UserControllerTrait`                                                                                                                                                |
| `UserBundle\Controller\Trait\SettingsControllerTrait` | `Sovic\Cms\Controller\Trait\UserSettingsControllerTrait`                                                                                                                                        |
| `UserBundle\Controller\UserController`                | `Sovic\Cms\Controller\UserController`                                                                                                                                                           |
| `UserBundle\Controller\BaseController`                | removed, use `AbstractController` + `Sovic\Common\Controller\Trait\BaseControllerTrait`; controllers extending `Sovic\Cms\Controller\ProjectBaseController` keep it (it already uses the trait) |
| `UserBundle\Form\Type\{Name}`                         | `Sovic\Cms\Form\User\{Name}Type` (e.g. `SignIn` → `SignInType`)                                                                                                                                 |
| `UserBundle\Form\FormSettings::SUBMIT_CLASS`          | `Sovic\Cms\Form\FormTheme::UserBtnSubmitClass`                                                                                                                                                  |
| `UserBundle\Security\LoginFormAuthenticator`          | `Sovic\Cms\Security\LoginFormAuthenticator`                                                                                                                                                     |
| `LoginFormAuthenticator::LOGIN_ROUTE`                 | `LoginFormAuthenticator::LoginRoute`                                                                                                                                                            |
| `UserBundle\Command\{AssignRole,Create,SetPassword}`  | `Sovic\Cms\Command\User{AssignRole,Create,SetPassword}Command`                                                                                                                                  |
| `@UserBundle/user/...`                                | `@CmsBundle/user/...`                                                                                                                                                                           |
| `@UserBundle/base.html.twig`                          | `@CmsBundle/user/base.html.twig`                                                                                                                                                                |
| `@UserBundle/{emails,forms,macros}/...`               | `@CmsBundle/user/{emails,forms,macros}/...`                                                                                                                                                     |

9. Rename the user routes (`path()`, `redirectToRoute()`, `security.yaml` `login_path` / `logout.path`, ...), the
   URLs stay the same:

| Old route              | New route              |
|------------------------|------------------------|
| `user_sign_up`         | `user:sign-up`         |
| `user_verify_email`    | `user:verify-email`    |
| `user_sign_in`         | `user:sign-in`         |
| `user_dashboard`       | `user:dashboard`       |
| `user_forgot_password` | `user:forgot-password` |
| `user_new_password`    | `user:new-password`    |
| `user_logout`          | `user:logout`          |
| `user_settings`        | `user:settings`        |

10. Routes: an app that imports `vendor/sovic/cms/src/Controller` as attribute routes now also gets
    `Sovic\Cms\Controller\UserController`, with all `/user/*` routes including the public `/user/sign-up`. An app
    route with the same name overrides the cms one, the rest stays. When the app has its own user controller, exclude
    the cms one:

```yaml
cms_controllers:
  resource: '../../vendor/sovic/cms/src/Controller'
  type: attribute
  exclude: '../../vendor/sovic/cms/src/Controller/UserController.php'
```

Check with `php bin/console debug:router | grep /user` that only the intended routes are left.

11. Codes (see Codes and e-mail links): in the migration widen `email_verification_code` and `forgot_password_code` to
    `VARCHAR(64)` and add `forgot_password_code_created_at DATETIME DEFAULT NULL` (`DATETIME_IMMUTABLE`). Codes
    stored before are plain, they no longer match: pending verification and reset links stop working, the users
    request new ones (or set the columns to `NULL` in the migration). Replace calls of the removed
    `setEmailVerificationCode($salt)` / `setForgotPasswordCode($salt)` (model) with `createEmailVerificationCode()` /
    `createForgotPasswordCode()` and pass the returned code and its URL to `getRegistrationEmail()` /
    `getForgotPasswordEmail()`; the entity no longer holds a usable code.

12. The `UserControllerTrait` properties `$emailVerificationEnabled` / `$requiresActivation` are removed, set
    `sovic_cms.user.email_verification` / `sovic_cms.user.requires_activation` instead (see Configuration). An app
    controller that still assigns the property (e.g. `$this->requiresActivation = true;` in its constructor) gets no
    error, only a dynamic property deprecation, and the setting is ignored: remove the assignment.

13. Template overrides moved: the traits no longer look for `templates/user/*.html.twig` /
    `templates/emails/*.html.twig`
    in the app, those files are silently ignored (the cms default is rendered). Move them (see Templates):
    `templates/user/x.html.twig` → `templates/bundles/CmsBundle/user/x.html.twig`,
    `templates/emails/x.html.twig` → `templates/bundles/CmsBundle/user/emails/x.html.twig`. Only the user pages and
    e-mails rendered by the traits move, other app templates in `templates/user/` stay. Known overrides:

| App          | Files                                                                                                                       |
|--------------|-----------------------------------------------------------------------------------------------------------------------------|
| kct          | `user/{sign-up,verify-email,sign-in,dashboard,forgot-password,new-password,settings}.html.twig`, `emails/sign-up.html.twig` |
| ods-admin-v2 | `user/{sign-in,forgot-password}.html.twig`                                                                                  |
| sovic        | `user/{sign-in,forgot-password,new-password}.html.twig`                                                                     |

14. `LoginFormAuthenticator` has two new constructor arguments (`LoggerInterface $logger`, `string $environment`,
    autowired). An app authenticator extending it and calling `parent::__construct()` passes them on (ods-admin-v2
    `AdminAuthenticator` still calls the old five-argument constructor and also needs the rate limiter and hasher
    factory arguments). `SignInAccountStatusListener` is renamed to `UserStatusListener` and now also checks
    remember-me and other authenticators. `MASTER_PASSWORD` works only in `dev`.

15. Forms (see Forms and input): e-mails are stored and looked up trimmed and lowercased. On a case-insensitive
    collation (MariaDB `utf8mb4_*_ci`, the default) existing accounts with upper case letters still sign in; to store
    one spelling run `UPDATE user SET email = LOWER(TRIM(email))` in the migration (check for duplicates first:
    `SELECT LOWER(TRIM(email)), COUNT(*) FROM user GROUP BY 1 HAVING COUNT(*) > 1`). The sign-up, forgot password and
    new password forms have their own CSRF token ids, the unused `_csrf_token` hidden fields are gone; an app template
    that renders `form._csrf_token` of these forms by hand renders `form._token` instead (the sign-in form keeps
    `_csrf_token`). Passwords need at least 8 characters for new passwords.

16. Remember me (see Configuration): set `sovic_cms.user.remember_me` and match the firewall. kct and sovic already
    have `remember_me_parameter: sign_in[remember]`; ods-admin-v2 shows the checkbox without it, so the checkbox does
    nothing there — add the parameter, or set `remember_me: hidden`. The checkbox used to be always shown and checked
    (the default `checked` keeps that).

17. Passwords, settings and logout (see Passwords and e-mails, Settings, Logout):
    - `getRegistrationEmail($template, $password, $code, $url)` is now `getRegistrationEmail($template, $code, $url)`;
      `getNewPasswordEmail()` and `emails/new-password.html.twig` are removed, use `getSetPasswordEmail()`.
    - `UserSettingsControllerTrait::index()` and `UserControllerTrait::newPassword()` take more autowired arguments
      (mailer, `UserUrlGenerator`, `Security`, the `user_password_change` limiter). An app that overrides them keeps
      the full sign in check, the rate limit and the notice.
    - Set `logout.enable_csrf: true` on the firewall and replace `path('user:logout')` / `path('user_logout')` in app
      templates with `logout_path()`.
    - kct: the admin user detail stores `$data['new_password']` with `$entity->setPassword()` unhashed
      (`src/Controller/Admin/UserController.php`), hash it with `UserPasswordHasherInterface::hashPassword()`.

18. Roles and commands (see Roles, Commands): `UserRoleManager` now works on the JSON `roles` column (the role tables
    `Entity\UserRole` / `Entity\UserRoleRelation` stay, unused). A role granted with the old `user:assign-role` was
    never effective (a `user_role_relation` row): grant it again. `user:set-password` takes no password argument
    anymore. `UserFactoryInterface` declares `createNew()`, `UserModelInterface` declares `flush()`.

Form block prefixes (`sign_in`, `user_settings`, ...), URLs, command names and translation keys are unchanged.

`UserSettingsControllerTrait::index()` now takes `UserFactoryInterface` (was the concrete `UserFactory`), so the app
factory from the alias is used.
