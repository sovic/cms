<?php

namespace Sovic\Cms\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\DependencyInjection\SovicCmsExtension;
use Symfony\Bundle\TwigBundle\DependencyInjection\Configuration as TwigConfiguration;
use Symfony\Bundle\TwigBundle\DependencyInjection\TwigExtension;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

final class SovicCmsExtensionTest extends TestCase
{
    public function testPrependsUserRateLimiters(): void
    {
        $container = new ContainerBuilder();
        (new SovicCmsExtension())->prepend($container);

        $framework = array_merge(...$container->getExtensionConfig('framework'));

        self::assertSame(
            [
                'user_sign_in',
                'user_sign_in_ip',
                'user_sign_up',
                'user_sign_up_email',
                'user_forgot_password',
                'user_forgot_password_email',
                'user_password_change',
            ],
            array_keys($framework['rate_limiter']),
        );
        foreach ($framework['rate_limiter'] as $limiter) {
            self::assertSame('sliding_window', $limiter['policy']);
            self::assertGreaterThan(0, $limiter['limit']);
        }
    }

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/sovic-cms-ext-' . bin2hex(random_bytes(4));
        mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * @return array<string, string> prepended twig paths, path => namespace
     */
    private function prependedTwigPaths(): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $this->projectDir);
        $container->registerExtension(new TwigExtension());
        (new SovicCmsExtension())->prepend($container);

        return array_merge(...$container->getExtensionConfig('twig'))['paths'];
    }

    private function bundleTemplatesDir(): string
    {
        return dirname(__DIR__, 2) . '/templates';
    }

    public function testRegistersBundleTemplatesWithoutOverrideDir(): void
    {
        self::assertSame([$this->bundleTemplatesDir() => 'CmsBundle'], $this->prependedTwigPaths());
    }

    public function testOverrideDirComesFirst(): void
    {
        $overrideDir = $this->projectDir . '/' . SovicCmsExtension::TwigOverrideDir;
        mkdir($overrideDir, 0777, true);

        self::assertSame(
            [$overrideDir => 'CmsBundle', $this->bundleTemplatesDir() => 'CmsBundle'],
            $this->prependedTwigPaths(),
        );
    }

    public function testOverrideDirStaysFirstWithAppPaths(): void
    {
        $overrideDir = $this->projectDir . '/' . SovicCmsExtension::TwigOverrideDir;
        mkdir($overrideDir, 0777, true);

        // an app twig.yaml that still registers the cms templates itself
        $appConfig = ['paths' => ['/app/vendor/sovic/cms/templates' => 'CmsBundle', '/app/public/img' => 'images']];
        $config = (new Processor())->processConfiguration(
            new TwigConfiguration(),
            [['paths' => $this->prependedTwigPaths()], $appConfig],
        );

        self::assertSame($overrideDir, array_key_first($config['paths']));
    }

    public function testNoTwigConfigWithoutTwigBundle(): void
    {
        $container = new ContainerBuilder();
        (new SovicCmsExtension())->prepend($container);

        self::assertSame([], $container->getExtensionConfig('twig'));
    }
}
