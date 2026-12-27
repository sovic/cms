<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Sovic\\Cms\\Ai\\', '../../Ai/')
        ->exclude([
            '../../Ai/Dto/',
            '../../Ai/Exception/',
        ]);

    // admin controllers, public (project) controllers are registered by the app, they need the project setup
    $services->load('Sovic\\Cms\\Controller\\Admin\\', '../../Controller/Admin/')
        ->exclude([
            '../../Controller/Admin/Trait/',
            '../../Controller/Admin/Api/Trait/',
        ])
        ->tag('controller.service_arguments');

    // admin form types (constructor dependencies, tagged form.type by autoconfigure)
    $services->load('Sovic\\Cms\\Form\\', '../../Form/')
        ->exclude([
            '../../Form/Admin/Trait/',
            '../../Form/FormTheme.php',
        ]);

    // disabled / deleted accounts are rejected by every authenticator, after the password check (the authenticator itself is loaded by the app)
    $services->set(\Sovic\Cms\Security\UserStatusListener::class);

    // absolute links in user e-mails from base_public_url (not the Host header), injected into UserControllerTrait
    $services->set(\Sovic\Cms\User\UserUrlGenerator::class);

    // email, the app may override the aliases (own manager / theme with options);
    // Sovic\Cms\Email\EmailSettingsInterface (email list) is always provided by the app
    $services->set(\Sovic\Cms\Email\EmailManager::class);
    $services->alias(\Sovic\Cms\Email\EmailManagerInterface::class, \Sovic\Cms\Email\EmailManager::class);
    $services->set(\Sovic\Cms\Email\EmailTheme::class);
    $services->alias(\Sovic\Cms\Email\EmailThemeInterface::class, \Sovic\Cms\Email\EmailTheme::class);

    $services->set(\Sovic\Cms\Email\EmailHtmlSanitizer::class);

    // email template attachments (gallery), the provider is tagged by autoconfigure (GalleryModelProviderInterface)
    $services->set(\Sovic\Cms\Email\EmailTemplateFactory::class);
    $services->set(\Sovic\Cms\Email\EmailGalleryModelProvider::class);

    // gallery
    $services->set(\Sovic\Cms\Gallery\GalleryFactory::class);

    // image optimizer, options from sovic_cms.gallery.optimizer (#[Autowire] parameter gallery_optimizer)
    $services->set(\Sovic\Cms\Gallery\Optimizer\ImageOptimizer::class);
    $services->set(\Sovic\Cms\Gallery\Optimizer\GalleryOptimizer::class);

    // thumbnails, options from sovic_cms.gallery.thumb (#[Autowire] parameter gallery_thumb)
    $services->set(\Sovic\Cms\Gallery\Thumb\ThumbGenerator::class);
    $services->set(\Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator::class);

    // loads gallery models by name and id for the admin gallery / upload API, collects all tagged providers
    $services->set(\Sovic\Cms\Gallery\GalleryModelResolver::class);
};
