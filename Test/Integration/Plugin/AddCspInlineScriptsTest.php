<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Plugin;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Collector\HashCollector;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts;
use Yireo\CspUtilities\Test\Integration\Stub\InlineScriptBlock;
use Yireo\CspUtilities\ViewModel\CspMarker;

/**
 * @magentoAppArea frontend
 */
class AddCspInlineScriptsTest extends TestCase
{
    protected function tearDown(): void
    {
        $objectManager = ObjectManager::getInstance();
        if (method_exists($objectManager, 'removeSharedInstance')) {
            $objectManager->removeSharedInstance(AddCspInlineScripts::class);
        }

        $this->resetPluginInstances();
    }

    private function resetPluginInstances(): void
    {
        $pluginList = ObjectManager::getInstance()->get(PluginListInterface::class);
        if (method_exists($pluginList, 'reset')) {
            $pluginList->reset();
        }
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page disabled
     */
    public function testAddsNonceToMarkedScriptOfFlaggedBlock()
    {
        $block = $this->createBlock('csp_utilities_flagged', ['csp_utilities' => true]);
        $html = $block->toHtml();

        $this->assertSame(ObjectManager::getInstance()->get(CspMarker::class), $block->getData('csp_marker'));
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);
        $this->assertSame(1, preg_match('#<script nonce="([^"]+)">' . preg_quote(InlineScriptBlock::MARKED_SCRIPT) . '#', $html, $match));
        $this->assertSame(1, substr_count($html, 'nonce='));
        $this->assertStringContainsString('<script>' . InlineScriptBlock::UNMARKED_SCRIPT . '</script>', $html);
        $this->assertStringContainsString('<script type="text/x-magento-init">', $html);
        $this->assertContains(base64_decode($match[1]), $this->getScriptSrcNonces());
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testAddsHashOfMarkedScriptOfFlaggedBlock()
    {
        $html = $this->createBlock('csp_utilities_flagged_hash', ['csp_utilities' => true])->toHtml();

        $this->assertStringNotContainsString('nonce=', $html);
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);

        $hashes = $this->getScriptSrcHashes();
        $this->assertContains($this->hash(InlineScriptBlock::MARKED_SCRIPT), $hashes);
        $this->assertNotContains($this->hash(InlineScriptBlock::UNMARKED_SCRIPT), $hashes);
        $this->assertNotContains($this->hash(InlineScriptBlock::MAGENTO_INIT), $hashes);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page disabled
     */
    public function testSkipsUnflaggedBlock()
    {
        $block = $this->createBlock('csp_utilities_unflagged');
        $html = $block->toHtml();

        $this->assertFalse($block->hasData('csp_marker'));
        $this->assertStringNotContainsString('nonce=', $html);
        $this->assertStringContainsString('<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script>', $html);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page disabled
     */
    public function testAddsNoncesToAllInlineScriptsOfAllowlistedBlock()
    {
        $objectManager = ObjectManager::getInstance();
        if (false === method_exists($objectManager, 'addSharedInstance')) {
            $this->markTestSkipped('The object manager of the TestFramework is required');
        }

        $plugin = $objectManager->create(AddCspInlineScripts::class, ['allowedBlocks' => ['csp_utilities_allowlisted']]);
        $objectManager->addSharedInstance($plugin, AddCspInlineScripts::class);
        $this->resetPluginInstances();

        $html = $this->createBlock('csp_utilities_allowlisted')->toHtml();

        $this->assertSame(2, substr_count($html, '<script nonce="'));
        $this->assertStringContainsString('<script type="text/x-magento-init">', $html);
        $this->assertStringNotContainsString(CspMarker::ATTRIBUTE, $html);
    }

    private function createBlock(string $name, array $data = []): InlineScriptBlock
    {
        $block = ObjectManager::getInstance()->get(LayoutInterface::class)
            ->createBlock(InlineScriptBlock::class, $name, ['data' => $data]);
        $this->assertInstanceOf(InlineScriptBlock::class, $block);

        return $block;
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }

    /**
     * @return string[]
     */
    private function getScriptSrcHashes(): array
    {
        $hashes = [];
        foreach ($this->getScriptSrcPolicies() as $policy) {
            $hashes = array_merge($hashes, array_keys($policy->getHashes()));
        }

        return $hashes;
    }

    /**
     * @return string[]
     */
    private function getScriptSrcNonces(): array
    {
        $nonces = [];
        foreach ($this->getScriptSrcPolicies() as $policy) {
            $nonces = array_merge($nonces, $policy->getNonceValues());
        }

        return $nonces;
    }

    /**
     * @return FetchPolicy[]
     */
    private function getScriptSrcPolicies(): array
    {
        $policies = [];
        $objectManager = ObjectManager::getInstance();
        $collected = $objectManager->get(HashCollector::class)->collect(
            $objectManager->get(DynamicCollector::class)->collect()
        );
        foreach ($collected as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $policies[] = $policy;
            }
        }

        return $policies;
    }
}
