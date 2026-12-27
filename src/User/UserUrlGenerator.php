<?php

namespace Sovic\Cms\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Absolute URLs for the links in user e-mails (verification, forgot password, sign in).
 *
 * The host comes from base_public_url, not from the request: url() in an e-mail template uses the Host header, and a
 * forged Host would send the reset link (with its code) to another domain. Without base_public_url it falls back to
 * the request host, the app must then restrict framework.trusted_hosts, see docs/user.md.
 */
final readonly class UserUrlGenerator
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%base_public_url%')]
        private string                $basePublicUrl,
    ) {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $route, array $parameters = []): string
    {
        $origin = $this->getOrigin();
        if ($origin === null) {
            return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        /** @noinspection PhpRedundantOptionalArgumentInspection */
        return $origin . $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    private function getOrigin(): ?string
    {
        $parts = parse_url($this->basePublicUrl);
        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
