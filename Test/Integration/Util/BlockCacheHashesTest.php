<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Util;

use Magento\Csp\Model\BlockCache;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;
use Yireo\CspUtilities\ViewModel\CspMarker;

/**
 * Magento\Csp\Model\BlockCache stores all collected policies with every cached block and restores them on load,
 * so hashes of a page allowing inline scripts must never be collected (GitHub issue #3)
 *
 * @magentoAppArea frontend
 */
class BlockCacheHashesTest extends TestCase
{
    private const SCRIPT = "console.log('block-cache-hashes');";

    private ?string $cachedData = null;

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     */
    public function testStoresNoHashesWithCachedBlocksOnPageAllowingInlineScripts()
    {
        $dynamicCollector = $this->renderScript();
        $this->assertSame([], $this->getHashes($dynamicCollector));

        $this->getBlockCache($dynamicCollector)->save('<p>block</p>', 'csp_utilities_block');
        $this->assertNotContains($this->hash(), $this->getCachedHashes());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testRestoresHashesOfCachedBlocksOnPageDisallowingInlineScripts()
    {
        $dynamicCollector = $this->renderScript();
        $this->assertContains($this->hash(), $this->getHashes($dynamicCollector));

        $this->getBlockCache($dynamicCollector)->save('<p>block</p>', 'csp_utilities_block');
        $this->assertContains($this->hash(), $this->getCachedHashes());

        $restoringCollector = ObjectManager::getInstance()->create(DynamicCollector::class);
        $this->assertSame('<p>block</p>', $this->getBlockCache($restoringCollector)->load('csp_utilities_block'));
        $this->assertContains($this->hash(), $this->getHashes($restoringCollector));
    }

    private function renderScript(): DynamicCollector
    {
        $objectManager = ObjectManager::getInstance();
        $dynamicCollector = $objectManager->create(DynamicCollector::class);
        $cspHashGenerator = $objectManager->create(CspHashGenerator::class, ['dynamicCollector' => $dynamicCollector]);
        $replaceInlineScripts = $objectManager->create(
            ReplaceInlineScripts::class,
            ['cspHashGenerator' => $cspHashGenerator]
        );

        $marker = $objectManager->get(CspMarker::class)->getAttribute();
        $html = $replaceInlineScripts->replaceMarked('<script ' . $marker . '>' . self::SCRIPT . '</script>');
        $this->assertSame('<script>' . self::SCRIPT . '</script>', $html);

        return $dynamicCollector;
    }

    private function getBlockCache(DynamicCollector $dynamicCollector): BlockCache
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('save')->willReturnCallback(function ($data) {
            $this->cachedData = (string)$data;
            return true;
        });
        $cache->method('load')->willReturnCallback(fn () => $this->cachedData ?? false);

        return ObjectManager::getInstance()->create(
            BlockCache::class,
            ['cache' => $cache, 'dynamicCollector' => $dynamicCollector]
        );
    }

    /**
     * @return string[]
     */
    private function getCachedHashes(): array
    {
        $this->assertNotNull($this->cachedData, 'Block was not saved');

        $hashes = [];
        try {
            $data = ObjectManager::getInstance()->get(SerializerInterface::class)->unserialize($this->cachedData);
        } catch (\InvalidArgumentException $exception) {
            return $hashes;
        }

        foreach (is_array($data) ? ($data['policies'] ?? []) : [] as $policy) {
            if ($policy['id'] === 'script-src') {
                $hashes = array_merge($hashes, array_keys($policy['hashes']));
            }
        }

        return $hashes;
    }

    /**
     * @return string[]
     */
    private function getHashes(DynamicCollector $dynamicCollector): array
    {
        $hashes = [];
        foreach ($dynamicCollector->collect() as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $hashes = array_merge($hashes, array_keys($policy->getHashes()));
            }
        }

        return $hashes;
    }

    private function hash(): string
    {
        return base64_encode(hash('sha256', self::SCRIPT, true));
    }
}
