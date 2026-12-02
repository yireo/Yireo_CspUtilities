<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Util;

use Yireo\CspUtilities\ViewModel\CspMarker;

class ReplaceInlineScripts
{
    private const NONCE_PATTERN = '#^[A-Za-z0-9+/]+={0,2}$#';
    private const CLOSING_TAG_PATTERN = '#</script\s*>$#i';
    private const ATTRIBUTE_PATTERN =
        '#\s*([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?#';

    public function __construct(
        private readonly ScriptFinder $scriptFinder,
        private readonly CspNonceGenerator $cspNonceGenerator,
        private readonly CspHashGenerator $cspHashGenerator,
        private readonly InlineScriptMode $inlineScriptMode,
        private readonly CspMarker $cspMarker,
        private readonly CspMarkerSignature $cspMarkerSignature
    ) {
    }

    /**
     * Replace all inline scripts in the HTML, including scripts that were injected into it
     *
     * @deprecated Use replaceMarked() instead, so that only scripts with the marker of the current request are trusted
     * @param string $html
     * @return string
     */
    public function replace(string $html): string
    {
        if ($html === '') {
            return '';
        }

        return $this->replaceSelectedScripts($html, $this->scriptFinder->findByOffset($html), true);
    }

    /**
     * Only replace the scripts that carry the marker of the current request, see CspMarker::getAttribute()
     *
     * @param string $html
     * @return string
     */
    public function replaceMarked(string $html): string
    {
        if ($html === '' || false === stripos($html, CspMarker::ATTRIBUTE)) {
            return $html;
        }

        $scripts = array_filter(
            $this->scriptFinder->findByOffset($html),
            fn (string $script): bool => $this->isMarked($script)
        );

        return $this->replaceSelectedScripts($html, $scripts, true);
    }

    /**
     * Replace the scripts that carry the marker of the current request or a valid signature of the block_html cache,
     * see signMarked(), and strip all remaining markers from the HTML
     *
     * @param string $html
     * @return string
     */
    public function replaceMarkedOrSigned(string $html): string
    {
        if ($html === '' || false === stripos($html, CspMarker::ATTRIBUTE)) {
            return $html;
        }

        $scripts = array_filter(
            $this->scriptFinder->findByOffset($html),
            fn (string $script): bool => $this->isMarked($script) || $this->isSigned($script)
        );

        return $this->stripMarkers($this->replaceSelectedScripts($html, $scripts, true));
    }

    /**
     * Replace the marker of the current request by a signature, before the HTML is saved in the block_html cache
     *
     * @param string $html
     * @return string
     */
    public function signMarked(string $html): string
    {
        if ($html === '' || false === stripos($html, CspMarker::ATTRIBUTE)) {
            return $html;
        }

        foreach (array_reverse($this->scriptFinder->findByOffset($html), true) as $offset => $script) {
            if (false === $this->isMarked($script)) {
                continue;
            }

            $openingTag = $this->scriptFinder->getOpeningTag($script);
            if ($openingTag === '') {
                continue;
            }

            $replacement = $this->removeMarker($openingTag);
            $signature = $this->cspMarkerSignature->sign($replacement . substr($script, strlen($openingTag)));
            if ($signature !== '') {
                $replacement = substr($replacement, 0, 7) . ' ' . CspMarker::ATTRIBUTE . '="' . $signature . '"'
                    . substr($replacement, 7);
            }
            $html = substr_replace($html, $replacement, $offset, strlen($openingTag));
        }

        return $this->stripMarkers($html, fn (string $value): bool => $value === $this->cspMarker->getToken());
    }

    /**
     * Replace the given scripts, which the caller is responsible for to only include trusted scripts
     *
     * @param string $html
     * @param string[] $scripts
     * @return string
     */
    public function replaceScripts(string $html, array $scripts): string
    {
        return $this->replaceSelectedScripts($html, $scripts, false);
    }

    public function stripSignedMarkers(string $html): string
    {
        return $this->stripMarkers(
            $html,
            static fn (string $value): bool => str_starts_with($value, CspMarkerSignature::PREFIX)
        );
    }

    private function replaceSelectedScripts(string $html, array $scripts, bool $useOffsets): string
    {
        if ($scripts === []) {
            return $html;
        }

        $useNonces = $this->inlineScriptMode->useNonces();
        $useHashes = $this->inlineScriptMode->useHashes();
        $delta = 0;
        foreach ($scripts as $offset => $script) {
            if (!$useOffsets && (empty($script) || !str_contains($html, $script))) {
                continue;
            }

            $openingTag = $this->scriptFinder->getOpeningTag($script);
            if ($openingTag === '') {
                continue;
            }

            $newOpeningTag = $this->removeMarker($openingTag);
            $useHash = $useHashes;
            if ($useNonces) {
                $nonce = $this->getValidNonce();
                if ($nonce !== '') {
                    $newOpeningTag = '<script nonce="' . $nonce . '"' . substr($newOpeningTag, 7);
                } else {
                    $useHash = false === $this->inlineScriptMode->allowsInlineScripts();
                }
            }

            if ($useHash) {
                $this->addCspHash($script, $openingTag);
            }

            if ($newOpeningTag !== $openingTag) {
                if ($useOffsets) {
                    $html = substr_replace($html, $newOpeningTag, $offset + $delta, strlen($openingTag));
                    $delta += strlen($newOpeningTag) - strlen($openingTag);
                } else {
                    $html = str_replace($script, $newOpeningTag . substr($script, strlen($openingTag)), $html);
                }
            }
        }

        return $html;
    }

    private function isMarked(string $script): bool
    {
        $marker = $this->scriptFinder->getAttributes($script)[CspMarker::ATTRIBUTE] ?? '';

        return $marker !== '' && hash_equals($this->cspMarker->getToken(), $marker);
    }

    private function isSigned(string $script): bool
    {
        $signature = $this->scriptFinder->getAttributes($script)[CspMarker::ATTRIBUTE] ?? '';
        if (false === str_starts_with($signature, CspMarkerSignature::PREFIX)) {
            return false;
        }

        $openingTag = $this->scriptFinder->getOpeningTag($script);
        if ($openingTag === '') {
            return false;
        }

        $unmarkedScript = $this->removeMarker($openingTag) . substr($script, strlen($openingTag));

        return $this->cspMarkerSignature->isValid($unmarkedScript, $signature);
    }

    private function stripMarkers(string $html, ?callable $shouldRemove = null): string
    {
        if (false === stripos($html, CspMarker::ATTRIBUTE)) {
            return $html;
        }

        foreach (array_reverse($this->scriptFinder->findByOffset($html, false), true) as $offset => $script) {
            $openingTag = $this->scriptFinder->getOpeningTag($script);
            $newOpeningTag = $this->removeMarker($openingTag, $shouldRemove);
            if ($openingTag !== '' && $newOpeningTag !== $openingTag) {
                $html = substr_replace($html, $newOpeningTag, $offset, strlen($openingTag));
            }
        }

        return $html;
    }

    private function removeMarker(string $openingTag, ?callable $shouldRemove = null): string
    {
        if (false === stripos($openingTag, CspMarker::ATTRIBUTE)) {
            return $openingTag;
        }

        $attributes = (string)preg_replace_callback(
            self::ATTRIBUTE_PATTERN,
            static fn (array $match): string => strtolower($match[1]) === CspMarker::ATTRIBUTE
                && ($shouldRemove === null || $shouldRemove($match[2] ?? $match[3] ?? $match[4] ?? ''))
                ? '' : $match[0],
            substr($openingTag, 7, -1),
            -1,
            $count,
            PREG_UNMATCHED_AS_NULL
        );

        return substr($openingTag, 0, 7) . $attributes . '>';
    }

    private function getValidNonce(): string
    {
        $nonce = $this->cspNonceGenerator->getNonce();
        if (false === (bool)preg_match(self::NONCE_PATTERN, $nonce)) {
            return '';
        }

        return $nonce;
    }

    private function addCspHash(string $script, string $openingTag): void
    {
        $body = (string)preg_replace(self::CLOSING_TAG_PATTERN, '', substr($script, strlen($openingTag)));
        $this->cspHashGenerator->generate($body);
    }
}
