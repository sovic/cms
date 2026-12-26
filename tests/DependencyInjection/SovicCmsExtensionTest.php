<?php

namespace Sovic\Cms\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\DependencyInjection\SovicCmsExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;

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
            ],
            array_keys($framework['rate_limiter']),
        );
        foreach ($framework['rate_limiter'] as $limiter) {
            self::assertSame('sliding_window', $limiter['policy']);
            self::assertGreaterThan(0, $limiter['limit']);
        }
    }
}
