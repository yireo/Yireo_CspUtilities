<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Util;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\InlineScriptMode;

/**
 * @magentoAppArea frontend
 */
class InlineScriptModeTest extends TestCase
{
    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page disabled
     */
    public function testUsesNoncesWithoutFullPageCache()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(true)), true, false);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page enabled
     */
    public function testUsesHashesOnCacheablePage()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(true)), false, true);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page enabled
     */
    public function testUsesNoncesOnUncacheablePage()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(false)), true, false);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @magentoCache full_page enabled
     */
    public function testUsesHashesOnCacheablePageWithVarnish()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(true)), false, true);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     * @magentoCache full_page disabled
     */
    public function testUsesHashesInHashMode()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(false)), false, true);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     * @magentoCache full_page enabled
     */
    public function testUsesNoHashesOnCacheablePageAllowingInlineScripts()
    {
        $inlineScriptMode = $this->getInlineScriptMode($this->createLayout(true));
        $this->assertTrue($inlineScriptMode->allowsInlineScripts());
        $this->assertMode($inlineScriptMode, false, false);
    }

    /**
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     * @magentoCache full_page disabled
     */
    public function testUsesNoHashesInHashModeAllowingInlineScripts()
    {
        $this->assertMode($this->getInlineScriptMode($this->createLayout(false)), false, false);
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode hash
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     * @magentoCache full_page disabled
     */
    public function testUsesHashesOnCheckoutDisallowingInlineScripts()
    {
        $request = ObjectManager::getInstance()->get(RequestInterface::class);
        $this->assertInstanceOf(HttpRequest::class, $request);
        $request->setRouteName('checkout')->setControllerName('index')->setActionName('index');

        $inlineScriptMode = $this->getInlineScriptMode($this->createLayout(false));
        $this->assertFalse($inlineScriptMode->allowsInlineScripts());
        $this->assertMode($inlineScriptMode, false, true);
    }

    private function assertMode(InlineScriptMode $inlineScriptMode, bool $expectNonces, bool $expectHashes): void
    {
        $this->assertSame($expectNonces, $inlineScriptMode->useNonces(), 'Nonces');
        $this->assertSame($expectHashes, $inlineScriptMode->useHashes(), 'Hashes');
    }

    private function getInlineScriptMode(LayoutInterface $layout): InlineScriptMode
    {
        return ObjectManager::getInstance()->create(InlineScriptMode::class, ['layout' => $layout]);
    }

    private function createLayout(bool $cacheable): LayoutInterface
    {
        $layout = ObjectManager::getInstance()->get(LayoutFactory::class)->create();
        if (false === $layout instanceof Layout) {
            $this->fail('Layout is not an instance of ' . Layout::class);
        }

        $layout->setXml(simplexml_load_string(
            '<layout><container name="csp_utilities_container">'
            . '<block class="Magento\Framework\View\Element\Text" name="csp_utilities_block"'
            . ($cacheable ? '' : ' cacheable="false"') . '/>'
            . '</container></layout>',
            Element::class
        ));
        $layout->generateElements();

        return $layout;
    }
}
