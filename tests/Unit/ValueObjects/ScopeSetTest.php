<?php

declare(strict_types=1);

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\ScopeSet;
use PHPUnit\Framework\TestCase;

final class ScopeSetTest extends TestCase
{
    public function testFromStringNormalizesScopes(): void
    {
        $scopes = ScopeSet::fromString(' openid  profile ');

        self::assertSame(['openid', 'profile'], $scopes->scopes);
        self::assertSame('openid profile', $scopes->toString());
    }

    public function testSubsetValidation(): void
    {
        $allowed = ScopeSet::fromString('openid profile email');

        self::assertTrue(ScopeSet::fromString('openid email')->isSubsetOf($allowed));
        self::assertFalse(ScopeSet::fromString('openid admin')->isSubsetOf($allowed));
    }

    public function testFirstAndLastUsePhp85ArrayHelpers(): void
    {
        $scopes = ScopeSet::fromString('openid profile email');

        self::assertSame('openid', $scopes->first());
        self::assertSame('email', $scopes->last());
        self::assertNull((new ScopeSet([]))->first());
        self::assertNull((new ScopeSet([]))->last());
    }
}
