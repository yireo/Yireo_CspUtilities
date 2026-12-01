<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Collector;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Yireo\CspUtilities\Util\CspHashGenerator;

/**
 * Add the hashes of this module to the CSP header without using Magento\Csp\Model\Collector\DynamicCollector,
 * because Magento\Csp\Model\BlockCache stores all policies of DynamicCollector with every cached block
 */
class HashCollector implements PolicyCollectorInterface
{
    public function __construct(
        private readonly CspHashGenerator $cspHashGenerator
    ) {
    }

    public function collect(array $defaultPolicies = []): array
    {
        $hashes = $this->cspHashGenerator->getHashes();
        if (empty($hashes)) {
            return $defaultPolicies;
        }

        $defaultPolicies[] = new FetchPolicy(
            'script-src',
            false,
            [],
            [],
            false,
            false,
            false,
            [],
            array_fill_keys($hashes, 'sha256')
        );

        return $defaultPolicies;
    }
}
