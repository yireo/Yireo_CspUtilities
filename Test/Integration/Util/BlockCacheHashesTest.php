<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Util;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Collector\HashCollector;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts;
use Yireo\CspUtilities\Plugin\BlockCachePlugin;
use Yireo\CspUtilities\Plugin\BlockCacheScopePlugin;
use Yireo\CspUtilities\Test\Integration\Stub\InlineScriptBlock;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;

/**
 * Magento\Csp\Model\BlockCache stores all policies of DynamicCollector with every cached block and restores them on
 * load, so the hashes of this module must be stored per block instead (GitHub issues #3 and #4)
 *
 * @magentoAppArea frontend
 * @magentoCache block_html enabled
 */
class BlockCacheHashesTest extends TestCase
{
    private const PLAIN_SCRIPT = '<script>console.log(\'plain\');</script>';

    /**
     * @var string[]
     */
    private array $cacheKeys = [];

    private string $testId = '';

    protected function setUp(): void
    {
        if (!method_exists(ObjectManager::getInstance(), 'removeSharedInstance')) {
            $this->markTestSkipped('Shared instances can not be reset');
        }

        $this->testId = bin2hex(random_bytes(6));
        $this->startRequest();
    }

    protected function tearDown(): void
    {
        foreach ($this->cacheKeys as $cacheKey) {
            $this->getRawCache()->remove($cacheKey);
        }

        $this->startRequest();
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testRestoresHashOfChildWhenParentIsLoadedFromCache()
    {
        $parent = $this->createCachedBlock('parent');
        $this->addFlaggedChild($parent);
        $html = $parent->toHtml();
        $this->assertStringContainsString('<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script>', $html);
        $this->assertContains($this->hash(), $this->getHashes());

        $rawData = (string)$this->getRawCache()->load($parent->getCacheKey());
        $this->assertSame(1, substr_count($rawData, $this->hash()), 'Hash must be stored once, in the header only');
        $this->assertNotContains($this->hash(), $this->getCorePolicyHashes($rawData));

        $this->startRequest();
        $this->assertSame($html, $this->createCachedBlock('parent')->toHtml(), 'Block was not loaded from cache');
        $this->assertContains($this->hash(), $this->getHashes());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testDoesNotStoreHashesOfOtherBlocks()
    {
        $this->createFlaggedBlock()->toHtml();
        $this->assertContains($this->hash(), $this->getHashes());

        $block = $this->createCachedBlock('other');
        $block->setText(self::PLAIN_SCRIPT);
        $html = $block->toHtml();
        $this->assertStringNotContainsString($this->hash(), (string)$this->getRawCache()->load($block->getCacheKey()));

        $this->startRequest();
        $this->assertSame($html, $this->createCachedBlock('other')->toHtml(), 'Block was not loaded from cache');
        $this->assertNotContains($this->hash(), $this->getHashes());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testCarriesHashOfCachedChildIntoCachedParent()
    {
        $outer = $this->createCachedBlock('outer');
        $inner = $this->createCachedBlock('inner');
        $this->getLayout()->setChild($outer->getNameInLayout(), $inner->getNameInLayout(), 'inner');
        $this->addFlaggedChild($inner);
        $html = $outer->toHtml();

        $this->getRawCache()->remove($outer->getCacheKey());
        $this->startRequest();
        $outer = $this->createCachedBlock('outer');
        $inner = $this->createCachedBlock('inner');
        $this->getLayout()->setChild($outer->getNameInLayout(), $inner->getNameInLayout(), 'inner');
        $this->assertSame($html, $outer->toHtml(), 'Inner block was not loaded from cache');
        $this->assertContains($this->hash(), $this->getHashes());

        $this->startRequest();
        $this->assertSame($html, $this->createCachedBlock('outer')->toHtml(), 'Outer block was not loaded from cache');
        $this->assertContains($this->hash(), $this->getHashes());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     */
    public function testStoresNoHashesWithCachedBlocksOnPageAllowingInlineScripts()
    {
        $parent = $this->createCachedBlock('inline');
        $this->addFlaggedChild($parent);
        $parent->toHtml();

        $this->assertNotContains($this->hash(), $this->getHashes());
        $this->assertStringNotContainsString($this->hash(), (string)$this->getRawCache()->load($parent->getCacheKey()));
    }

    /**
     * Simulate a new request by resetting all objects that hold hashes of this module
     */
    private function startRequest(): void
    {
        $objectManager = ObjectManager::getInstance();
        if (!method_exists($objectManager, 'removeSharedInstance')) {
            return;
        }

        $classes = [
            AddCspInlineScripts::class,
            ReplaceInlineScripts::class,
            CspHashGenerator::class,
            BlockCacheScopes::class,
            HashCollector::class,
            BlockCachePlugin::class,
            BlockCacheScopePlugin::class,
        ];
        foreach ($classes as $class) {
            $objectManager->removeSharedInstance($class);
        }

        $pluginList = $objectManager->get(PluginListInterface::class);
        if (method_exists($pluginList, 'reset')) {
            $pluginList->reset();
        }
    }

    private function createCachedBlock(string $name): ListText
    {
        $cacheKey = 'yireo_csp_utilities_' . $name . '_' . $this->testId;
        $block = $this->getLayout()->createBlock(
            ListText::class,
            $cacheKey . '_' . uniqid(),
            ['data' => ['cache_key' => $cacheKey, 'cache_lifetime' => 3600]]
        );
        assert($block instanceof ListText);
        $this->cacheKeys[] = $block->getCacheKey();

        return $block;
    }

    private function createFlaggedBlock(): AbstractBlock
    {
        $block = $this->getLayout()->createBlock(
            InlineScriptBlock::class,
            'yireo_csp_utilities_flagged_' . uniqid(),
            ['data' => ['csp_utilities' => true]]
        );
        assert($block instanceof AbstractBlock);

        return $block;
    }

    private function addFlaggedChild(AbstractBlock $parent): void
    {
        $child = $this->createFlaggedBlock();
        $this->getLayout()->setChild($parent->getNameInLayout(), $child->getNameInLayout(), 'flagged');
    }

    /**
     * @return string[]
     */
    private function getHashes(): array
    {
        $objectManager = ObjectManager::getInstance();
        $collected = $objectManager->get(HashCollector::class)->collect(
            $objectManager->get(DynamicCollector::class)->collect()
        );

        $hashes = [];
        foreach ($collected as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $hashes = array_merge($hashes, array_keys($policy->getHashes()));
            }
        }

        return $hashes;
    }

    /**
     * @return string[]
     */
    private function getCorePolicyHashes(string $rawData): array
    {
        $data = @unserialize($rawData, ['allowed_classes' => false]);
        if (!is_array($data) || !isset($data['policies'])) {
            return [];
        }

        $hashes = [];
        foreach ($data['policies'] as $policy) {
            $hashes = array_merge($hashes, array_keys($policy['hashes'] ?? []));
        }

        return $hashes;
    }

    private function getRawCache(): CacheInterface
    {
        $cache = ObjectManager::getInstance()->get('configured_block_cache');
        $this->assertInstanceOf(CacheInterface::class, $cache);

        return $cache;
    }

    private function getLayout(): LayoutInterface
    {
        return ObjectManager::getInstance()->get(LayoutInterface::class);
    }

    private function hash(): string
    {
        return base64_encode(hash('sha256', InlineScriptBlock::MARKED_SCRIPT, true));
    }
}
