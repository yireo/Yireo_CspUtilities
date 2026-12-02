<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Plugin;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Yireo\CspUtilities\Util\CspMarkerSignature;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;
use Yireo\CspUtilities\ViewModel\CspMarker;

class AddCspInlineScripts
{
    private const BLOCK_FLAG = 'csp_utilities';
    private const BLOCK_MARKER = 'csp_marker';

    /**
     * @param ReplaceInlineScripts $replaceInlineScripts
     * @param CspMarker $cspMarker
     * @param string[] $allowedBlocks
     */
    public function __construct(
        private readonly ReplaceInlineScripts $replaceInlineScripts,
        private readonly CspMarker $cspMarker,
        private readonly array $allowedBlocks = []
    ) {
    }

    public function beforeToHtml(AbstractBlock $block): void
    {
        if ($block instanceof Template && $this->isAllowed($block) && false === $block->hasData(self::BLOCK_MARKER)) {
            $block->setData(self::BLOCK_MARKER, $this->cspMarker);
        }
    }

    public function afterToHtml(AbstractBlock $block, mixed $html): mixed
    {
        if ($block instanceof Template) {
            $html = (string)$html;
            if ($html === '') {
                return $html;
            }

            if ($this->isFlagged($block)) {
                return $this->replaceInlineScripts->replaceMarkedOrSigned($html);
            }

            if ($this->isInAllowlist($block)) {
                $html = $this->replaceInlineScripts->replace($html);
            }
        }

        if (is_string($html) && str_contains($html, CspMarkerSignature::PREFIX)
            && stripos($html, CspMarker::ATTRIBUTE) !== false
        ) {
            return $this->replaceInlineScripts->stripSignedMarkers($html);
        }

        return $html;
    }

    private function isAllowed(Template $block): bool
    {
        return $this->isFlagged($block) || $this->isInAllowlist($block);
    }

    private function isFlagged(Template $block): bool
    {
        return true === (bool)$block->getData(self::BLOCK_FLAG);
    }

    private function isInAllowlist(Template $block): bool
    {
        if ($this->allowedBlocks === []) {
            return false;
        }

        return in_array((string)$block->getNameInLayout(), $this->allowedBlocks, true);
    }
}
