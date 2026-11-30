<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Util;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use PHPUnit\Framework\TestCase;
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
        $generator = new CspHashGenerator($this->createMock(DynamicCollector::class));
        $generator->generate('a;');
        $generator->generate('b;');
        $generator->generate('a;');

        $this->assertSame([$this->hash('a;'), $this->hash('b;')], $generator->getHashes());
    }

    public function testAddsOnlyValidHashes(): void
    {
        $valid = $this->hash('a;');
        $fetchPolicy = new FetchPolicy('script-src', false, [], [], false, false, false, [], [$valid => 'sha256']);

        $dynamicCollector = $this->createMock(DynamicCollector::class);
        $dynamicCollector->expects($this->once())->method('add')->with($fetchPolicy);

        $generator = new CspHashGenerator($dynamicCollector);
        $generator->addHashes([$valid, '', "'unsafe-inline'", 'abc', $valid . "' 'unsafe-inline"]);
        $this->assertSame([$valid], $generator->getHashes());
    }

    public function testAddsNothingWithoutValidHashes(): void
    {
        $dynamicCollector = $this->createMock(DynamicCollector::class);
        $dynamicCollector->expects($this->never())->method('add');

        (new CspHashGenerator($dynamicCollector))->addHashes(['', 'foo']);
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }

    private function assertHashIsAdded(string $script, string $expectedHashedScript): void
    {
        $hash = base64_encode(hash('sha256', $expectedHashedScript, true));
        $fetchPolicy = new FetchPolicy('script-src', false, [], [], false, false, false, [], [$hash => 'sha256']);

        $dynamicCollector = $this->createMock(DynamicCollector::class);
        $dynamicCollector->expects($this->once())->method('add')->with($fetchPolicy);

        (new CspHashGenerator($dynamicCollector))->generate($script);
    }
}
