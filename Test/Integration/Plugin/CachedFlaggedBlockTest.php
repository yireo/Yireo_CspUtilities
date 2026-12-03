<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Plugin;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Model\BlockCache;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts;
use Yireo\CspUtilities\Plugin\BlockCachePlugin;
use Yireo\CspUtilities\Plugin\BlockCacheScopePlugin;
use Yireo\CspUtilities\Plugin\BlockCacheSignMarkers;
use Yireo\CspUtilities\Test\Integration\Stub\InlineScriptBlock;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;
use Yireo\CspUtilities\ViewModel\CspMarker;

/**
 * @magentoAppArea frontend
 */
class CachedFlaggedBlockTest extends TestCase
{
    private string $cacheKey;

    protected function setUp(): void
    {
        $this->cacheKey = 'csp_utilities_' . bin2hex(random_bytes(8));
        $this->startNewRequest();
    }

    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(BlockCache::class)->remove(InlineScriptBlock::CUSTOM_CACHE_KEY_PREFIX . $this->cacheKey);
        $this->startNewRequest();
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testAddsFreshNonceToCachedFlaggedBlock(): void
    {
        $firstNonce = $this->markedNonce($this->render(false));
        $cachedHtml = $this->getCachedHtml();
        $this->assertStringNotContainsString('nonce=', $cachedHtml);
        $this->assertStringContainsString(CspMarker::ATTRIBUTE . '="s:', $cachedHtml);
        $this->startNewRequest();
        $html = $this->render(true);
        $secondNonce = $this->markedNonce($html);

        $this->assertNotSame($firstNonce, $secondNonce);
        $this->assertSame(1, substr_count($html, 'nonce='));
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);
        $this->assertStringContainsString('<script>' . InlineScriptBlock::UNMARKED_SCRIPT . '</script>', $html);

        $nonces = [];
        foreach (ObjectManager::getInstance()->get(DynamicCollector::class)->collect() as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $nonces = array_merge($nonces, $policy->getNonceValues());
            }
        }

        $this->assertContains(base64_decode($secondNonce), $nonces);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testAddsHashOfCachedFlaggedBlock(): void
    {
        $objectManager = ObjectManager::getInstance();
        $unrelated = "'outside-block';";
        $objectManager->get(CspHashGenerator::class)->generate($unrelated);
        $this->render(false);
        $this->startNewRequest();
        $html = $this->render(true);

        $this->assertSame(
            '<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script><script>' . InlineScriptBlock::UNMARKED_SCRIPT
            . '</script><script type="text/x-magento-init">' . InlineScriptBlock::MAGENTO_INIT . '</script>',
            $html
        );
        $hashes = $objectManager->get(CspHashGenerator::class)->getHashes();
        $this->assertContains($this->hash(InlineScriptBlock::MARKED_SCRIPT), $hashes);
        $this->assertNotContains($this->hash(InlineScriptBlock::UNMARKED_SCRIPT), $hashes);
        $this->assertNotContains($this->hash(InlineScriptBlock::MAGENTO_INIT), $hashes);
        $this->assertNotContains($this->hash($unrelated), $hashes);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testUnflaggedCacheHitReturnsPlainFixtureHtml(): void
    {
        $this->markedNonce($this->render(false));
        $this->startNewRequest();

        $plainHtml = '<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script><script>' . InlineScriptBlock::UNMARKED_SCRIPT
            . '</script><script type="text/x-magento-init">' . InlineScriptBlock::MAGENTO_INIT . '</script>';
        $this->assertSame($plainHtml, $this->render(cacheHit: true, flagged: false));

        $this->startNewRequest();
        $consumer = ObjectManager::getInstance()->get(LayoutInterface::class)->createBlock(
            Text::class,
            $this->cacheKey . '_text',
            ['data' => ['cache_lifetime' => 3600, 'cache_key' => $this->cacheKey, 'text' => '<p>Cache miss</p>']]
        );
        $this->assertInstanceOf(Text::class, $consumer);
        $this->assertSame($plainHtml, $consumer->toHtml());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache block_html enabled
     * @magentoCache full_page disabled
     */
    public function testSkipsTamperedScriptOfCachedFlaggedBlock(): void
    {
        $this->render(false);
        $blockCache = ObjectManager::getInstance()->get(BlockCache::class);
        $tampered = str_replace(InlineScriptBlock::MARKED_SCRIPT, "alert('xss');", $this->getCachedHtml());
        $blockCache->save($tampered, InlineScriptBlock::CUSTOM_CACHE_KEY_PREFIX . $this->cacheKey, [], 3600);

        $this->startNewRequest();
        $html = $this->render(true);
        $this->assertStringContainsString("<script>alert('xss');</script>", $html);
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);
        $this->assertNotContains(
            $this->hash("alert('xss');"),
            ObjectManager::getInstance()->get(CspHashGenerator::class)->getHashes()
        );
    }

    private function getCachedHtml(): string
    {
        $blockCache = ObjectManager::getInstance()->get(BlockCache::class);
        $cachedHtml = (string)$blockCache->load(InlineScriptBlock::CUSTOM_CACHE_KEY_PREFIX . $this->cacheKey);
        $this->assertNotSame('', $cachedHtml, 'Block was not saved in the block_html cache');
        return $cachedHtml;
    }

    private function render(bool $cacheHit, bool $flagged = true): string
    {
        $block = ObjectManager::getInstance()->get(LayoutInterface::class)->createBlock(
            InlineScriptBlock::class,
            $this->cacheKey . ($cacheHit ? '_warm' : '_cold'),
            ['data' => ['csp_utilities' => $flagged, 'cache_lifetime' => 3600, 'cache_key' => $this->cacheKey]]
        );
        $this->assertInstanceOf(InlineScriptBlock::class, $block);
        $html = $block->toHtml();
        $this->assertSame(!$cacheHit, $block->hasData('fixture_rendered'));

        return $html;
    }

    private function startNewRequest(): void
    {
        $objectManager = ObjectManager::getInstance();
        if (!method_exists($objectManager, 'removeSharedInstance')) {
            $this->fail('The integration object manager must support resetting shared instances.');
        }

        foreach ([
            AddCspInlineScripts::class, BlockCachePlugin::class, BlockCacheScopePlugin::class, BlockCacheSignMarkers::class,
            ReplaceInlineScripts::class, CspMarker::class, CspHashGenerator::class, BlockCacheScopes::class,
            CspNonceProvider::class, DynamicCollector::class,
        ] as $className) {
            $objectManager->removeSharedInstance($className);
        }
        $pluginList = $objectManager->get(PluginListInterface::class);
        if (!method_exists($pluginList, 'reset')) {
            $this->fail('The integration plugin list must support resetting plugins.');
        }
        $pluginList->reset();
    }

    private function markedNonce(string $html): string
    {
        $pattern = '#<script nonce="([^"]+)">' . preg_quote(InlineScriptBlock::MARKED_SCRIPT, '#') . '#';
        $this->assertSame(1, preg_match($pattern, $html, $match), $html);

        return $match[1];
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }
}
