# Users

User accounts, roles, API tokens, public user pages (sign up / in, e-mail verification, forgot password, settings) and
user console commands. Formerly the separate `sovic/user-bundle` package, now part of `sovic/cms`.

## Classes

| Area           | Classes                                                                                                         |
|----------------|-----------------------------------------------------------------------------------------------------------------|
| Entities       | `Sovic\Cms\Entity\User` (mapped superclass), `UserRole` (mapped superclass), `UserRoleRelation` (mapped superclass), `UserApiToken` (entity), `Entity\Trait\CreatorTrait` |
| Model          | `Sovic\Cms\User\User`, `UserModelInterface`, `UserEntityInterface`, `UserFactory`, `UserFactoryInterface`, `UserResultSet`, `UserSearchRequest(Factory)`, `Exception\InvalidUserException` |
| Roles          | `Sovic\Cms\User\UserRoleManager`, `UserRoleEntityInterface`, `UserRoleId`                                       |
| Repositories   | `Sovic\Cms\Repository\UserRepository` (password upgrader), `UserRoleRepository`                                 |
| Controllers    | `Sovic\Cms\Controller\Trait\UserControllerTrait`, `UserSettingsControllerTrait`, `Sovic\Cms\Controller\UserController` |
| Forms          | `Sovic\Cms\Form\User\*Type`, submit button class `Sovic\Cms\Form\FormTheme::UserBtnSubmitClass`                 |
| Security       | `Sovic\Cms\Security\LoginFormAuthenticator` (route `LoginFormAuthenticator::LoginRoute` = `user:sign-in`)                        |
| Commands       | `user:create`, `user:set-password`, `user:assign-role` (`Sovic\Cms\Command\User*Command`)                      |

The app has its own `App\Entity\User` (extends `Sovic\Cms\Entity\User`), `App\User\User` model and
`App\User\UserFactory`.

## Templates

Default templates are in `templates/user/` (`@CmsBundle/user/...`): pages, `emails/`, `forms/form-narrow.html.twig`,
`macros/`, `base.html.twig`. The controller traits look for an app template first, with the same paths as before:
`user/sign-in.html.twig`, `user/settings.html.twig`, `emails/sign-up.html.twig`, ... and fall back to
`@CmsBundle/user/...`.

## Translations

Domain `user-bundle` (`translations/user-bundle+intl-icu.{cs,en,sk}.xlf`), the name is kept so app templates keep
working. The cms translations path is registered by the bundle, no app config is needed.

## App configuration

`config/services.yaml`: the user classes are loaded with the `Sovic\Cms\` resource. The `_instanceof` block must be in
the same file as that resource:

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
            - [ setEntityClass, [ 'App\Entity\User' ] ]
            - [ setModelClass, [ 'App\User\User' ] ]
```

`UserApiToken` is a concrete entity in `src/Entity/`, so it is mapped with the other cms entities.

## Migration from sovic/user-bundle

1. `composer remove sovic/user-bundle`, remove its repository from `composer.json`, `composer update sovic/cms`.
2. `config/bundles.php`: remove `UserBundle\UserBundle::class`.
3. `config/services.yaml`: remove the `UserBundle\:` resource. If the app does not load `Sovic\Cms\` yet, load it (see
   above) or at least `src/User/`, `src/Command/` and `src/Security/`. Rename `UserBundle\...` in aliases and
   `_instanceof`.
4. `config/packages/doctrine.yaml`: remove the `vendor/sovic/user-bundle/src/Entity` mapping (the cms mapping covers
   them), rename `resolve_target_entities` keys (`UserBundle\Entity\User` → `Sovic\Cms\Entity\User`).
   `UserApiToken` is now mapped in every app that maps the cms entities: review the schema diff.
5. `config/packages/twig.yaml`: remove the `UserBundle` path, `@UserBundle/...` → `@CmsBundle/user/...` (see table).
6. `config/packages/translation.yaml`: remove the `vendor/sovic/user-bundle/translations` path.
7. `config/packages/security.yaml`: `UserBundle\Security\LoginFormAuthenticator` →
   `Sovic\Cms\Security\LoginFormAuthenticator`.
8. Rename the namespaces in `src/` and `templates/`:

| Old                                              | New                                                      |
|--------------------------------------------------|----------------------------------------------------------|
| `UserBundle\Entity\*`                            | `Sovic\Cms\Entity\*`                                     |
| `UserBundle\Entity\Trait\CreatorTrait`           | `Sovic\Cms\Entity\Trait\CreatorTrait`                    |
| `UserBundle\User\*`                              | `Sovic\Cms\User\*`                                       |
| `UserBundle\User\UserRepository`                 | `Sovic\Cms\Repository\UserRepository`                    |
| `UserBundle\UserRole\UserRoleRepository`         | `Sovic\Cms\Repository\UserRoleRepository`                |
| `UserBundle\UserRole\*`                          | `Sovic\Cms\User\*`                                       |
| `UserBundle\Controller\Trait\UserControllerTrait`| `Sovic\Cms\Controller\Trait\UserControllerTrait`         |
| `UserBundle\Controller\Trait\SettingsControllerTrait` | `Sovic\Cms\Controller\Trait\UserSettingsControllerTrait` |
| `UserBundle\Controller\UserController`           | `Sovic\Cms\Controller\UserController`                    |
| `UserBundle\Controller\BaseController`           | removed, use `AbstractController` + `Sovic\Common\Controller\Trait\BaseControllerTrait` |
| `UserBundle\Form\Type\{Name}`                    | `Sovic\Cms\Form\User\{Name}Type` (e.g. `SignIn` → `SignInType`) |
| `UserBundle\Form\FormSettings::SUBMIT_CLASS`     | `Sovic\Cms\Form\FormTheme::UserBtnSubmitClass`           |
| `UserBundle\Security\LoginFormAuthenticator`     | `Sovic\Cms\Security\LoginFormAuthenticator`              |
| `LoginFormAuthenticator::LOGIN_ROUTE`            | `LoginFormAuthenticator::LoginRoute`                     |
| `UserBundle\Command\{AssignRole,Create,SetPassword}` | `Sovic\Cms\Command\User{AssignRole,Create,SetPassword}Command` |
| `@UserBundle/user/...`                           | `@CmsBundle/user/...`                                    |
| `@UserBundle/base.html.twig`                     | `@CmsBundle/user/base.html.twig`                         |
| `@UserBundle/{emails,forms,macros}/...`          | `@CmsBundle/user/{emails,forms,macros}/...`              |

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

Form block prefixes (`sign_in`, `user_settings`, ...), URLs, command names, translation keys and database columns are
unchanged.

`UserSettingsControllerTrait::index()` now takes `UserFactoryInterface` (was the concrete `UserFactory`), so the app
factory from the alias is used.
