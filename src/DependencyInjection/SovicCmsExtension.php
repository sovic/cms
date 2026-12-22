<?php

namespace Sovic\Cms\DependencyInjection;

use Exception;
use Sovic\Cms\Gallery\GalleryModelProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

class SovicCmsExtension extends Extension implements PrependExtensionInterface
{
    public function getAlias(): string
    {
        return 'sovic_cms';
    }

    /**
     * Bundle translations live in the package root (translations/), outside the bundle path (src/),
     * so they are not discovered automatically.
     */
    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('framework', [
            'translator' => [
                'paths' => [
                    dirname(__DIR__, 2) . '/translations',
                ],
            ],
        ]);
    }

    /**
     * @throws Exception
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('base_gallery_url', $config['gallery']['base_url']);
        $container->setParameter('base_public_url', $config['base_public_url']);
        $container->setParameter('tinymce_content_css', $config['tinymce_content_css']);
        $container->setParameter('gallery_upload_max_files', $config['gallery']['upload_max_files']);
        $container->setParameter('gallery_optimizer', $config['gallery']['optimizer']);
        $container->setParameter('gallery_thumb', $config['gallery']['thumb']);
        $container->setParameter('page_enable_tags', $config['page']['enable_tags']);
        $container->setParameter('post_enable_tags', $config['post']['enable_tags']);

        $ai = $config['ai'];
        $container->setParameter('ai_components_dir', $ai['components_dir']);
        $container->setParameter('ai_styleguide_file', $ai['styleguide_file']);
        $container->setParameter('ai_model', $ai['model']);
        $container->setParameter('ai_effort', $ai['effort']);
        $container->setParameter('ai_preview_css', $ai['preview_css']);
        $container->setParameter('ai_preview_body_class', $ai['preview_body_class']);
        $container->setParameter('ai_preview_wrapper_class', $ai['preview_wrapper_class']);
        $container->setParameter('ai_max_tokens', $ai['max_tokens']);
        $container->setParameter('ai_history_limit', $ai['history_limit']);

        // #[AutoconfigureTag] on the interface applies only when the interface is found by a resource scan,
        // register it explicitly, so providers are tagged also when defined one by one (bundle or app)
        $container
            ->registerForAutoconfiguration(GalleryModelProviderInterface::class)
            ->addTag(GalleryModelProviderInterface::Tag);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.php');
    }
}
