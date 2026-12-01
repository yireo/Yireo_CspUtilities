<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Collector;

use Magento\Csp\Model\Policy\FetchPolicy;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Collector\HashCollector;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;

class HashCollectorTest extends TestCase
{
    public function testReturnsDefaultPoliciesWithoutHashes(): void
    {
        $defaultPolicy = new FetchPolicy('style-src', false, ['example.com']);
        $collector = new HashCollector(new CspHashGenerator(new BlockCacheScopes()));

        $this->assertSame([$defaultPolicy], $collector->collect([$defaultPolicy]));
    }

    public function testAddsScriptSrcPolicyWithHashes(): void
    {
        $defaultPolicy = new FetchPolicy('style-src', false, ['example.com']);
        $generator = new CspHashGenerator(new BlockCacheScopes());
        $generator->generate('a;');
        $generator->generate('b;');

        $policies = (new HashCollector($generator))->collect([$defaultPolicy]);

        $this->assertCount(2, $policies);
        $this->assertSame($defaultPolicy, $policies[0]);
        $this->assertEquals(
            new FetchPolicy('script-src', false, [], [], false, false, false, [], [
                $this->hash('a;') => 'sha256',
                $this->hash('b;') => 'sha256',
            ]),
            $policies[1]
        );
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }
}
