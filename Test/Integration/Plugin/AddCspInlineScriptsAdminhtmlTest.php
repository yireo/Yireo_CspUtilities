<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Plugin;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Test\Integration\Stub\InlineScriptBlock;

/**
 * @magentoAppArea adminhtml
 */
class AddCspInlineScriptsAdminhtmlTest extends TestCase
{
    public function testPluginIsNotActiveInAdminhtml()
    {
        $block = ObjectManager::getInstance()->get(LayoutInterface::class)
            ->createBlock(InlineScriptBlock::class, 'csp_utilities_adminhtml', ['data' => ['csp_utilities' => true]]);
        $this->assertInstanceOf(InlineScriptBlock::class, $block);
        $html = $block->toHtml();

        $this->assertFalse($block->hasData('csp_marker'));
        $this->assertStringNotContainsString('nonce=', $html);
        $this->assertStringContainsString('<script>' . InlineScriptBlock::MARKED_SCRIPT . '</script>', $html);
    }
}
