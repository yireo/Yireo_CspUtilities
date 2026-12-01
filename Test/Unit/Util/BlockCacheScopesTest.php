<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Util;

use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\BlockCacheScopes;

class BlockCacheScopesTest extends TestCase
{
    public function testHasNoHashesWithoutScope(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->add(['a']);

        $this->assertSame([], $scopes->getCurrentHashes());
    }

    public function testAddsHashesToAllOpenScopes(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->open(1);
        $scopes->add(['a']);
        $scopes->open(2);
        $scopes->add(['b', 'b']);

        $this->assertSame(['b'], $scopes->getCurrentHashes());

        $scopes->close(2);
        $this->assertSame(['a', 'b'], $scopes->getCurrentHashes());

        $scopes->close(1);
        $this->assertSame([], $scopes->getCurrentHashes());
    }

    public function testDoesNotLeakHashesIntoSiblingScopes(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->open(1);
        $scopes->open(2);
        $scopes->add(['a']);
        $scopes->close(2);
        $scopes->open(3);

        $this->assertSame([], $scopes->getCurrentHashes());
    }

    public function testCloseAlsoClosesNestedScopesThatWereLeftOpen(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->open(1);
        $scopes->open(2);
        $scopes->open(3);
        $scopes->close(1);

        $scopes->add(['a']);
        $this->assertSame([], $scopes->getCurrentHashes());
    }

    public function testCloseOfUnknownScopeKeepsOpenScopes(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->open(1);
        $scopes->close(2);
        $scopes->add(['a']);

        $this->assertSame(['a'], $scopes->getCurrentHashes());
    }

    public function testReopeningScopeStartsEmptyOnTop(): void
    {
        $scopes = new BlockCacheScopes();
        $scopes->open(1);
        $scopes->add(['a']);
        $scopes->open(2);
        $scopes->open(1);

        $this->assertSame([], $scopes->getCurrentHashes());
        $scopes->close(1);
        $scopes->add(['b']);
        $this->assertSame(['b'], $scopes->getCurrentHashes());
    }
}
