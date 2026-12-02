<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Plugin;

use Magento\Csp\Model\BlockCache;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;

/**
 * Store the hashes rendered inside a block with its own block_html cache entry and restore them on a cache hit.
 * The header is added to every entry, so that HTML of a block can never pass as a header of this module.
 */
class BlockCachePlugin
{
    public const HEADER_START = '<!--yireo-csp-hashes:';
    public const HEADER_END = '-->';

    public function __construct(
        private readonly BlockCacheScopes $blockCacheScopes,
        private readonly CspHashGenerator $cspHashGenerator
    ) {
    }

    /**
     * @param BlockCache $subject
     * @param mixed $data
     * @param string $identifier
     * @param array $tags
     * @param int|null $lifeTime
     * @return array
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeSave(BlockCache $subject, $data, $identifier, $tags = [], $lifeTime = null): array
    {
        $header = self::HEADER_START . implode(' ', $this->blockCacheScopes->getCurrentHashes()) . self::HEADER_END;

        return [$header . (string)$data, $identifier, $tags, $lifeTime];
    }

    /**
     * @param BlockCache $subject
     * @param mixed $result
     * @return mixed
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterLoad(BlockCache $subject, $result)
    {
        if (!is_string($result) || !str_starts_with($result, self::HEADER_START)) {
            return $result;
        }

        $end = strpos($result, self::HEADER_END, strlen(self::HEADER_START));
        if ($end === false) {
            return $result;
        }

        $hashes = substr($result, strlen(self::HEADER_START), $end - strlen(self::HEADER_START));
        if ($hashes !== '') {
            $this->cspHashGenerator->addHashes(explode(' ', $hashes));
        }

        return substr($result, $end + strlen(self::HEADER_END));
    }
}
