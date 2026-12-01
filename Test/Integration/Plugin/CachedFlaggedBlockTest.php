<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Plugin;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Model\BlockCache;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts;
use Yireo\CspUtilities\Plugin\BlockCacheSignMarkers;
use Yireo\CspUtilities\Test\Integration\Stub\InlineScriptBlock;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;
use Yireo\CspUtilities\ViewModel\CspMarker;

/**
 * AbstractBlock::toHtml() saves the block_html cache before the afterToHtml plugin runs (GitHub issue #5)
 *
 * @magentoAppArea frontend
 */
class CachedFlaggedBlockTest extends TestCase
{
    private const SHARED_INSTANCES = [
        CspMarker::class,
        ReplaceInlineScripts::class,
        AddCspInlineScripts::class,
        BlockCacheSignMarkers::class,
        CspHashGenerator::class,
        DynamicCollector::class,
        CspNonceProvider::class,
    ];

    private string $cacheKey = '';

    protected function setUp(): void
    {
        $this->cacheKey = 'csp_utilities_' . bin2hex(random_bytes(8));
        $this->startNewRequest();
    }

    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(BlockCache::class)->remove($this->getBlockCacheId());
        $this->startNewRequest();
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testAddsFreshNonceToCachedFlaggedBlock()
    {
        $firstHtml = $this->render('csp_utilities_cached_first');
        $firstNonce = $this->getMarkedScriptNonce($firstHtml);

        $cachedHtml = $this->getCachedHtml();
        $this->assertStringNotContainsString('nonce=', $cachedHtml);
        $this->assertStringContainsString(CspMarker::ATTRIBUTE . '="s:', $cachedHtml);

        $this->startNewRequest();
        $secondHtml = $this->render('csp_utilities_cached_second');
        $secondNonce = $this->getMarkedScriptNonce($secondHtml);

        $this->assertNotSame($firstNonce, $secondNonce);
        $this->assertContains(base64_decode($secondNonce), $this->getScriptSrcNonces());
        $this->assertSame(1, substr_count($secondHtml, 'nonce='));
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $secondHtml);
        $this->assertStringContainsString('<script>' . InlineScriptBlock::UNMARKED_SCRIPT . '</script>', $secondHtml);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testAddsHashOfCachedFlaggedBlock()
    {
        $this->render('csp_utilities_cached_hash_first');

        $this->startNewRequest();
        $html = $this->render('csp_utilities_cached_hash_second');

        $this->assertSame(
            '<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script><script>' . InlineScriptBlock::UNMARKED_SCRIPT
            . '</script><script type="text/x-magento-init">' . InlineScriptBlock::MAGENTO_INIT . '</script>',
            $html
        );

        $hashes = ObjectManager::getInstance()->get(CspHashGenerator::class)->getHashes();
        $this->assertContains($this->hash(InlineScriptBlock::MARKED_SCRIPT), $hashes);
        $this->assertNotContains($this->hash(InlineScriptBlock::UNMARKED_SCRIPT), $hashes);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testSkipsTamperedScriptOfCachedFlaggedBlock()
    {
        $this->render('csp_utilities_cached_tampered_first');

        $blockCache = ObjectManager::getInstance()->get(BlockCache::class);
        $tampered = str_replace(InlineScriptBlock::MARKED_SCRIPT, "alert('xss');", $this->getCachedHtml());
        $blockCache->save($tampered, $this->getBlockCacheId(), [], 3600);

        $this->startNewRequest();
        $html = $this->render('csp_utilities_cached_tampered_second');

        $this->assertStringContainsString("<script>alert('xss');</script>", $html);
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);
        $this->assertNotContains(
            $this->hash("alert('xss');"),
            ObjectManager::getInstance()->get(CspHashGenerator::class)->getHashes()
        );
    }

    private function render(string $name): string
    {
        $block = ObjectManager::getInstance()->get(LayoutInterface::class)->createBlock(
            InlineScriptBlock::class,
            $name,
            ['data' => ['csp_utilities' => true, 'cache_lifetime' => 3600, 'cache_key' => $this->cacheKey]]
        );
        $this->assertInstanceOf(InlineScriptBlock::class, $block);
        $this->assertSame($this->getBlockCacheId(), $block->getCacheKey());

        return $block->toHtml();
    }

    private function getCachedHtml(): string
    {
        $cachedHtml = (string)ObjectManager::getInstance()->get(BlockCache::class)->load($this->getBlockCacheId());
        $this->assertNotSame('', $cachedHtml, 'Block was not saved in the block_html cache');

        return $cachedHtml;
    }

    private function getBlockCacheId(): string
    {
        return InlineScriptBlock::CUSTOM_CACHE_KEY_PREFIX . $this->cacheKey;
    }

    private function startNewRequest(): void
    {
        $objectManager = ObjectManager::getInstance();
        if (false === method_exists($objectManager, 'removeSharedInstance')) {
            $this->markTestSkipped('The object manager of the TestFramework is required');
        }

        foreach (self::SHARED_INSTANCES as $className) {
            $objectManager->removeSharedInstance($className);
        }

        $pluginList = $objectManager->get(PluginListInterface::class);
        if (method_exists($pluginList, 'reset')) {
            $pluginList->reset();
        }
    }

    private function getMarkedScriptNonce(string $html): string
    {
        $pattern = '#<script nonce="([^"]+)">' . preg_quote(InlineScriptBlock::MARKED_SCRIPT, '#') . '#';
        $this->assertSame(1, preg_match($pattern, $html, $match), $html);

        return $match[1];
    }

    /**
     * @return string[]
     */
    private function getScriptSrcNonces(): array
    {
        $nonces = [];
        foreach (ObjectManager::getInstance()->get(DynamicCollector::class)->collect() as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $nonces = array_merge($nonces, $policy->getNonceValues());
            }
        }

        return $nonces;
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }
}
