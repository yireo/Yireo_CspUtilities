<?php declare(strict_types=1);

namespace Yireo\CspUtilitiesTestFixture\Util;

use Magento\Framework\App\RequestInterface;

/**
 * Cache key of a block_html cached block per value of the csp_utilities_cache parameter. The block itself is a core
 * class, because setup:di:compile skips classes in Test/ folders, so a fixture block would get no plugins in production
 */
class CachedBlock
{
    public const PARAM = 'csp_utilities_cache';

    public function __construct(
        private readonly RequestInterface $request
    ) {
    }

    public function getCacheKey(): string
    {
        return 'yireo_csp_utilities_cached_' . $this->getCacheId();
    }

    public function getCacheId(): string
    {
        return (string)preg_replace('#[^a-z0-9]#i', '', (string)$this->request->getParam(self::PARAM));
    }
}
