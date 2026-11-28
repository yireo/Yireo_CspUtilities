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

    private function assertHashIsAdded(string $script, string $expectedHashedScript): void
    {
        $hash = base64_encode(hash('sha256', $expectedHashedScript, true));
        $fetchPolicy = new FetchPolicy('script-src', false, [], [], false, false, false, [], [$hash => 'sha256']);

        $dynamicCollector = $this->createMock(DynamicCollector::class);
        $dynamicCollector->expects($this->once())->method('add')->with($fetchPolicy);

        (new CspHashGenerator($dynamicCollector))->generate($script);
    }
}
