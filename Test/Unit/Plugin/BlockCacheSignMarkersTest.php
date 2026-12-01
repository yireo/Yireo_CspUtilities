<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Plugin;

use Magento\Csp\Model\BlockCache;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\BlockCacheSignMarkers;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

class BlockCacheSignMarkersTest extends TestCase
{
    public function testPassesSignedHtmlToCache(): void
    {
        $replaceInlineScripts = $this->createMock(ReplaceInlineScripts::class);
        $replaceInlineScripts->expects($this->once())->method('signMarked')->with('html')->willReturn('signed');

        $this->assertSame(
            ['signed', 'id', ['tag'], 3600],
            (new BlockCacheSignMarkers($replaceInlineScripts))
                ->beforeSave($this->createMock(BlockCache::class), 'html', 'id', ['tag'], 3600)
        );
    }

    public function testKeepsArgumentsWhenNothingIsSigned(): void
    {
        $replaceInlineScripts = $this->createMock(ReplaceInlineScripts::class);
        $replaceInlineScripts->method('signMarked')->willReturnArgument(0);

        $this->assertNull(
            (new BlockCacheSignMarkers($replaceInlineScripts))
                ->beforeSave($this->createMock(BlockCache::class), 'html', 'id')
        );
    }

    /**
     * @dataProvider getSkippedData
     */
    public function testSkipsDataThatIsNoHtml(mixed $data): void
    {
        $replaceInlineScripts = $this->createMock(ReplaceInlineScripts::class);
        $replaceInlineScripts->expects($this->never())->method('signMarked');

        $this->assertNull(
            (new BlockCacheSignMarkers($replaceInlineScripts))
                ->beforeSave($this->createMock(BlockCache::class), $data, 'id')
        );
    }

    /**
     * @return array<int, mixed[]>
     */
    public static function getSkippedData(): array
    {
        return [[''], [null], [false], [['html']]];
    }
}
