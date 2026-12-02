<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Plugin;

use Magento\Csp\Model\BlockCache;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

/**
 * AbstractBlock::toHtml() saves the block_html cache before the afterToHtml plugin runs, so the per-request marker
 * would end up in the cache: Replace it by a signature that stays valid for later requests
 */
class BlockCacheSignMarkers
{
    public function __construct(
        private readonly ReplaceInlineScripts $replaceInlineScripts
    ) {
    }

    /**
     * @param BlockCache $subject
     * @param mixed $data
     * @param mixed $identifier
     * @param mixed $tags
     * @param mixed $lifeTime
     * @return array<int, mixed>|null
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeSave(BlockCache $subject, $data, $identifier, $tags = [], $lifeTime = null): ?array
    {
        if (false === is_string($data) || $data === '') {
            return null;
        }

        $signedData = $this->replaceInlineScripts->signMarked($data);
        if ($signedData === $data) {
            return null;
        }

        return [$signedData, $identifier, $tags, $lifeTime];
    }
}
