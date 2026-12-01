<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Util;

use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;

class CspHashGeneratorTest extends TestCase
{
    public function testGenerateAddsScriptHash(): void
    {
        $script = "console.log('csp-hash-test');";
        $this->assertHashIsAdded($script, $script);
    }

    /**
     * @dataProvider getLineEndingSamples
     */
    public function testGenerateNormalizesLineEndingsLikeBrowsers(string $script): void
    {
        $this->assertHashIsAdded($script, "a;\nb;\n");
    }

    public static function getLineEndingSamples(): array
    {
        return [
            'CRLF' => ["a;\r\nb;\r\n"],
            'CR' => ["a;\rb;\r"],
            'LF' => ["a;\nb;\n"],
            'mixed' => ["a;\r\nb;\r"],
        ];
    }

    public function testRemembersGeneratedHashesOnce(): void
    {
        $generator = new CspHashGenerator(new BlockCacheScopes());
        $generator->generate('a;');
        $generator->generate('b;');
        $generator->generate('a;');

        $this->assertSame([$this->hash('a;'), $this->hash('b;')], $generator->getHashes());
    }

    public function testAddsOnlyValidHashes(): void
    {
        $valid = $this->hash('a;');
        $blockCacheScopes = new BlockCacheScopes();
        $blockCacheScopes->open(1);

        $generator = new CspHashGenerator($blockCacheScopes);
        $generator->addHashes([$valid, '', "'unsafe-inline'", 'abc', $valid . "' 'unsafe-inline"]);
        $this->assertSame([$valid], $generator->getHashes());
        $this->assertSame([$valid], $blockCacheScopes->getCurrentHashes());
    }

    public function testAddsNothingWithoutValidHashes(): void
    {
        $blockCacheScopes = $this->createMock(BlockCacheScopes::class);
        $blockCacheScopes->expects($this->never())->method('add');

        $generator = new CspHashGenerator($blockCacheScopes);
        $generator->addHashes(['', 'foo']);
        $this->assertSame([], $generator->getHashes());
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }

    private function assertHashIsAdded(string $script, string $expectedHashedScript): void
    {
        $hash = $this->hash($expectedHashedScript);
        $blockCacheScopes = new BlockCacheScopes();
        $blockCacheScopes->open(1);

        $generator = new CspHashGenerator($blockCacheScopes);
        $generator->generate($script);
        $this->assertSame([$hash], $generator->getHashes());
        $this->assertSame([$hash], $blockCacheScopes->getCurrentHashes());
    }
}
