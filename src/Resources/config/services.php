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

    $services->set(\Sovic\Cms\Email\EmailHtmlSanitizer::class);

    // email template attachments (gallery), the provider is tagged by autoconfigure (GalleryModelProviderInterface)
    $services->set(\Sovic\Cms\Email\EmailTemplateFactory::class);
    $services->set(\Sovic\Cms\Email\EmailGalleryModelProvider::class);

    // gallery
    $services->set(\Sovic\Cms\Gallery\GalleryFactory::class);

    // loads gallery models by name and id for the admin gallery / upload API, collects all tagged providers
    $services->set(\Sovic\Cms\Gallery\GalleryModelResolver::class);
};
