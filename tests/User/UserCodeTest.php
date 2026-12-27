<?php

namespace Sovic\Cms\Tests\User;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\User\UserCode;

final class UserCodeTest extends TestCase
{
    public function testGeneratedCodeMatchesRouteRequirement(): void
    {
        // route requirement of user:verify-email and user:new-password
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', UserCode::generate());
    }

    public function testGeneratedCodesDiffer(): void
    {
        $codes = [];
        for ($i = 0; $i < 100; $i++) {
            $codes[] = UserCode::generate();
        }

        $this->assertCount(100, array_unique($codes));
    }

    public function testHashFitsColumnAndIsStable(): void
    {
        $code = UserCode::generate();
        $hash = UserCode::hash($code);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        $this->assertSame($hash, UserCode::hash($code));
        $this->assertNotSame($code, $hash);
    }
}
