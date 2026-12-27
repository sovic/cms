<?php

namespace Sovic\Cms\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\DependencyInjection\Configuration;
use Sovic\Cms\Gallery\Optimizer\ImageOptimizerConfig;
use Sovic\Cms\Gallery\Thumb\ThumbConfig;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }

    public function testGalleryDefaults(): void
    {
        $gallery = $this->process([])['gallery'];

        self::assertSame('/gallery', $gallery['base_url']);
        self::assertSame(25, $gallery['upload_max_files']);
    }

    public function testGalleryOptimizerDefaultsMatchConfig(): void
    {
        $options = $this->process([])['gallery']['optimizer'];

        self::assertSame(90, $options['jpeg_quality']);
        self::assertTrue($options['keep_exif']);
        // bundle defaults and ImageOptimizerConfig defaults must not drift apart
        self::assertEquals(new ImageOptimizerConfig(), ImageOptimizerConfig::fromArray($options));
    }

    public function testGalleryOptimizerZeroMeansNoLimit(): void
    {
        $options = $this->process(['gallery' => ['optimizer' => ['max_filesize' => 0, 'max_pixels' => 0]]])['gallery']['optimizer'];
        $config = ImageOptimizerConfig::fromArray($options);

        self::assertNull($config->maxFilesize);
        self::assertNull($config->maxPixels);
    }

    public function testGalleryOptimizerQualityOutOfRange(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['gallery' => ['optimizer' => ['jpeg_quality' => 101]]]);
    }

    public function testGalleryThumbDefaultsMatchConfig(): void
    {
        $options = $this->process([])['gallery']['thumb'];

        self::assertTrue($options['enabled']);
        self::assertSame(1200, $options['max_width']);
        self::assertSame(88, $options['jpeg_quality']);
        // bundle defaults and ThumbConfig defaults must not drift apart
        self::assertEquals(new ThumbConfig(), ThumbConfig::fromArray($options));
    }

    public function testGalleryThumbZeroPixelsMeansNoLimit(): void
    {
        $options = $this->process(['gallery' => ['thumb' => ['max_pixels' => 0]]])['gallery']['thumb'];

        self::assertNull(ThumbConfig::fromArray($options)->maxPixels);
    }

    public function testGalleryBaseUrlOverride(): void
    {
        $gallery = $this->process(['gallery' => ['base_url' => 'https://cdn.example.com/gallery']])['gallery'];

        self::assertSame('https://cdn.example.com/gallery', $gallery['base_url']);
    }

    public function testUserDefaults(): void
    {
        $user = $this->process([])['user'];

        self::assertTrue($user['email_verification']);
        self::assertFalse($user['requires_activation']);
        self::assertSame('checked', $user['remember_me']);
    }

    public function testRememberMeAcceptsOnlyKnownModes(): void
    {
        self::assertSame('hidden', $this->process(['user' => ['remember_me' => 'hidden']])['user']['remember_me']);

        $this->expectException(InvalidConfigurationException::class);
        $this->process(['user' => ['remember_me' => 'always']]);
    }

    public function testUserOverride(): void
    {
        $user = $this->process(['user' => ['email_verification' => false, 'requires_activation' => true]])['user'];

        self::assertFalse($user['email_verification']);
        self::assertTrue($user['requires_activation']);
    }

    public function testAiDefaults(): void
    {
        $ai = $this->process([])['ai'];

        self::assertNull($ai['components_dir']);
        self::assertSame('claude-opus-5-5', $ai['model']);
        self::assertSame('medium', $ai['effort']);
        self::assertSame(16000, $ai['max_tokens']);
        self::assertSame(20, $ai['history_limit']);
        self::assertSame([], $ai['preview_css']);
        self::assertSame('', $ai['preview_body_class']);
        self::assertSame('', $ai['preview_wrapper_class']);
    }

    public function testPreviewCssAcceptsSingleString(): void
    {
        $ai = $this->process(['ai' => ['preview_css' => '/build/app.css']])['ai'];

        self::assertSame(['/build/app.css'], $ai['preview_css']);
    }

    public function testPreviewCssAcceptsList(): void
    {
        $ai = $this->process(['ai' => ['preview_css' => ['/build/app.css', 'https://cdn.example.com/fonts.css']]])['ai'];

        self::assertSame(['/build/app.css', 'https://cdn.example.com/fonts.css'], $ai['preview_css']);
    }

    public function testInvalidEffortIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['ai' => ['effort' => 'turbo']]);
    }
}
