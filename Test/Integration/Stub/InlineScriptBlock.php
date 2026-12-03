<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Stub;

use Magento\Framework\View\Element\Template;
use Yireo\CspUtilities\ViewModel\CspMarker;

class InlineScriptBlock extends Template
{
    public const MARKED_SCRIPT = "'integration-marked';";
    public const UNMARKED_SCRIPT = "'integration-unmarked';";
    public const MAGENTO_INIT = '{"*":{"integration-magento-init":{}}}';

    protected function _toHtml()
    {
        $this->setData('fixture_rendered', true);
        $cspMarker = $this->getData('csp_marker');
        $markerAttribute = $cspMarker instanceof CspMarker ? ' ' . $cspMarker->getAttribute() : '';

        return '<script' . $markerAttribute . '>' . self::MARKED_SCRIPT . '</script>'
            . '<script>' . self::UNMARKED_SCRIPT . '</script>'
            . '<script type="text/x-magento-init">' . self::MAGENTO_INIT . '</script>';
    }
}
