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
     * Rate limiters of the public user pages, see docs/user.md. Prepended, so an app overrides a limiter by declaring
     * the same name in its config/packages/rate_limiter.yaml.
     */
    public const array UserRateLimiters = [
        // sign in (LoginFormAuthenticator), per client IP + lowercased e-mail, reset after a successful sign in
        'user_sign_in' => [
            'policy' => 'sliding_window',
            'limit' => 5,
            'interval' => '15 minutes',
        ],
        // sign in (LoginFormAuthenticator), per client IP, all e-mails together
        'user_sign_in_ip' => [
            'policy' => 'sliding_window',
            'limit' => 50,
            'interval' => '1 hour',
        ],
        // sign up (creates a user, sends an e-mail), per client IP
        'user_sign_up' => [
            'policy' => 'sliding_window',
            'limit' => 10,
            'interval' => '1 hour',
        ],
        // sign up with an e-mail that has an account (sends a notice to the owner), per lowercased e-mail;
        // a rejected limit only skips the notice, the response is the same
        'user_sign_up_email' => [
            'policy' => 'sliding_window',
            'limit' => 3,
            'interval' => '1 hour',
        ],
        // forgot password (sends an e-mail), per client IP
        'user_forgot_password' => [
            'policy' => 'sliding_window',
            'limit' => 10,
            'interval' => '1 hour',
        ],
        // forgot password (sends an e-mail), per lowercased e-mail
        'user_forgot_password_email' => [
            'policy' => 'sliding_window',
            'limit' => 3,
            'interval' => '1 hour',
        ],
        // password change in the settings (checks the current password, sends an e-mail), per user id
        'user_password_change' => [
            'policy' => 'sliding_window',
            'limit' => 5,
            'interval' => '15 minutes',
        ],
    ];

    // Twig namespace of the bundle templates (templates/), @CmsBundle/...
    public const string TwigNamespace = 'CmsBundle';

    // app folder overriding bundle templates, relative to kernel.project_dir, same relative paths as templates/
    public const string TwigOverrideDir = 'templates/bundles/CmsBundle';

    /**
     * Bundle translations and templates live in the package root (translations/, templates/), outside the bundle path
     * (src/), so they are not discovered automatically.
     */
    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('framework', [
            'translator' => [
                'paths' => [
                    dirname(__DIR__, 2) . '/translations',
                ],
            ],
            'rate_limiter' => self::UserRateLimiters,
        ]);

        if ($container->hasExtension('twig')) {
            $container->prependExtensionConfig('twig', [
                'paths' => $this->getTwigPaths($container),
            ]);
        }
    }

    /**
     * @CmsBundle paths, the first file found wins: the app override folder (only when it exists, Twig fails on a
     * missing path), then the bundle templates. The folder is tracked as a container resource, so creating it
     * rebuilds the container in debug mode.
     *
     * @return array<string, string> path => namespace
     */
    private function getTwigPaths(ContainerBuilder $container): array
    {
        $paths = [];
        if ($container->hasParameter('kernel.project_dir')) {
            $overrideDir = $container->getParameter('kernel.project_dir') . '/' . self::TwigOverrideDir;
            if ($container->fileExists($overrideDir, false)) {
                $paths[$overrideDir] = self::TwigNamespace;
            }
        }
        $paths[dirname(__DIR__, 2) . '/templates'] = self::TwigNamespace;

        return $paths;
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
        $container->setParameter('user_email_verification', $config['user']['email_verification']);
        $container->setParameter('user_requires_activation', $config['user']['requires_activation']);
        $container->setParameter('user_remember_me', $config['user']['remember_me']);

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
