# Symfony web applications SDK

## Installation

```shell
composer require sovic/cms
```

Add to .env

```shell
####> project ###
PROJECT=
####< project ###
```

Add to service.yaml

```shell
    app.project:
        class: Sovic\Cms\Project\Project
        factory: [ '@Sovic\Cms\Project\ProjectFactory', loadByRequest ]
        arguments: [ '@=service("request_stack").getCurrentRequest()' ]

    app.settings:
        class: Sovic\Cms\Project\Settings
        arguments:
            $cache: '@cache.app'
            $em: '@doctrine.orm.entity_manager'
            $ttl: 3600
            $project: '@app.project'

    _instanceof:
        Sovic\Cms\Controller\ProjectControllerInterface:
            tags: [ 'controller.service_arguments' ]
            calls:
                -   setLocale: [ '@=service("request_stack").getCurrentRequest().getLocale()' ]
                -   setProject: [ '@app.project' ]
                -   setProjectTwig: [ '@twig' ]
                -   assignProjectData: [ ]
                -   setSettings: [ '@app.settings' ]

    Sovic\Cms\Post\PostFactory:
        calls:
            - [ setProject, [ '@app.project' ] ]

    Sovic\Cms\Page\PageFactory:
        calls:
            - [ setProject, [ '@app.project' ] ]

    # Settings autowired by bundle services (EmailManager, EmailTheme)
    Sovic\Common\Project\Settings: '@app.settings'

    # list of the app's system emails, see Sovic\Cms\Email\EmailSettingsInterface
    Sovic\Cms\Email\EmailSettingsInterface: '@App\Email\EmailSettings'
```

The bundle registers the admin controllers, admin form types, `EmailManager` (`EmailManagerInterface`) and
`EmailTheme` (`EmailThemeInterface`), do not define them again. To use your own implementation, override the alias,
e.g. an email theme with options:

```shell
    app.email_theme:
        class: Sovic\Cms\Email\EmailTheme
        arguments:
            $options:
                cta_button_align: 'center'
    Sovic\Cms\Email\EmailThemeInterface: '@app.email_theme'
```

Add to routes.yaml

```shell
cms_controllers:
    resource: '../../vendor/sovic/cms/src/Controller'
    type: attribute
```

Add to twig.yaml

```shell
paths:
    '%kernel.project_dir%/vendor/sovic/cms/templates': Cms
```

Publish admin assets

```shell
bin/console assets:install
```

## AI page assistant

The page edit form can show an AI assistant (Anthropic Claude) that prepares page HTML from chat instructions,
using the website's own HTML components and styleguide, see [docs/ai-page-assistant.md](docs/ai-page-assistant.md).
