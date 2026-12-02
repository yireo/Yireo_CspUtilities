<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Plugin;

use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\View\Element\AbstractBlock;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\BlockCacheScopePlugin;
use Yireo\CspUtilities\Util\BlockCacheScopes;

class BlockCacheScopePluginTest extends TestCase
{
    public function testOpensAndClosesScopeWhenBlockCacheIsEnabled(): void
    {
        $scopes = new BlockCacheScopes();
        $plugin = new BlockCacheScopePlugin($scopes, $this->getCacheState(true));
        $block = $this->createMock(AbstractBlock::class);

        $plugin->beforeToHtml($block);
        $scopes->add(['a']);
        $this->assertSame(['a'], $scopes->getCurrentHashes());

        $this->assertSame('<p>html</p>', $plugin->afterToHtml($block, '<p>html</p>'));
        $this->assertSame([], $scopes->getCurrentHashes());
    }

    public function testOpensNoScopeWhenBlockCacheIsDisabled(): void
    {
        $scopes = new BlockCacheScopes();
        $plugin = new BlockCacheScopePlugin($scopes, $this->getCacheState(false));
        $block = $this->createMock(AbstractBlock::class);

        $plugin->beforeToHtml($block);
        $scopes->add(['a']);
        $this->assertSame([], $scopes->getCurrentHashes());
        $this->assertSame('', $plugin->afterToHtml($block, ''));
    }

    private function getCacheState(bool $enabled): CacheState
    {
        $cacheState = $this->createMock(CacheState::class);
        $cacheState->method('isEnabled')->with('block_html')->willReturn($enabled);

        return $cacheState;
    }
}
