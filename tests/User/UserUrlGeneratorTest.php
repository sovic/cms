<?php

namespace Sovic\Cms\Tests\User;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\User\UserUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class UserUrlGeneratorTest extends TestCase
{
    private function generator(string $basePublicUrl): UserUrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('user:new-password', new Route('/user/new-password/{code}'));

        // the request context as built from a request with a forged Host header
        $context = new RequestContext('', 'GET', 'attacker.example', 'https');

        return new UserUrlGenerator(new UrlGenerator($routes, $context), $basePublicUrl);
    }

    public function testHostComesFromBasePublicUrl(): void
    {
        $url = $this->generator('https://www.example.com/some/path')->generate('user:new-password', ['code' => 'abc']);

        $this->assertSame('https://www.example.com/user/new-password/abc', $url);
    }

    public function testPortIsKept(): void
    {
        $url = $this->generator('http://localhost:8080')->generate('user:new-password', ['code' => 'abc']);

        $this->assertSame('http://localhost:8080/user/new-password/abc', $url);
    }

    public function testFallsBackToRequestHostWithoutBasePublicUrl(): void
    {
        $url = $this->generator('')->generate('user:new-password', ['code' => 'abc']);

        $this->assertSame('https://attacker.example/user/new-password/abc', $url);
    }

    public function testFallsBackToRequestHostForRelativeBasePublicUrl(): void
    {
        $url = $this->generator('/cms')->generate('user:new-password', ['code' => 'abc']);

        $this->assertSame('https://attacker.example/user/new-password/abc', $url);
    }
}
