<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Plugin;

use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\View\Element\AbstractBlock;
use Yireo\CspUtilities\Util\BlockCacheScopes;

/**
 * Open a scope while a block renders, so BlockCachePlugin knows which hashes belong to its block_html cache entry
 */
class BlockCacheScopePlugin
{
    private const BLOCK_CACHE_TYPE = 'block_html';

    public function __construct(
        private readonly BlockCacheScopes $blockCacheScopes,
        private readonly CacheState $cacheState
    ) {
    }

    public function beforeToHtml(AbstractBlock $block): void
    {
        if ($this->cacheState->isEnabled(self::BLOCK_CACHE_TYPE)) {
            $this->blockCacheScopes->open(spl_object_id($block));
        }
    }

    public function afterToHtml(AbstractBlock $block, mixed $html): mixed
    {
        $this->blockCacheScopes->close(spl_object_id($block));

        return $html;
    }
}
