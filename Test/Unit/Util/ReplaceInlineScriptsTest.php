<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Util;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\AddCspInlineScripts;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\CspUtilities\Util\CspMarkerSignature;
use Yireo\CspUtilities\Util\CspNonceGenerator;
use Yireo\CspUtilities\Util\InlineScriptMode;
use Yireo\CspUtilities\Util\ReplaceInlineScripts;
use Yireo\CspUtilities\Util\ScriptFinder;
use Yireo\CspUtilities\ViewModel\CspMarker;

class ReplaceInlineScriptsTest extends TestCase
{
    private CspNonceGenerator&MockObject $cspNonceGenerator;
    private CspHashGenerator&MockObject $cspHashGenerator;
    private InlineScriptMode&MockObject $inlineScriptMode;
    private CspMarker $cspMarker;
    private CspMarkerSignature $cspMarkerSignature;

    protected function setUp(): void
    {
        $this->cspNonceGenerator = $this->createMock(CspNonceGenerator::class);
        $this->cspHashGenerator = $this->createMock(CspHashGenerator::class);
        $this->inlineScriptMode = $this->createMock(InlineScriptMode::class);
        $this->cspMarker = new CspMarker();
        $this->cspMarkerSignature = $this->getCspMarkerSignature('secret');
    }

    public function testEmptyHtmlSkipsAllCollaborators(): void
    {
        $scriptFinder = $this->createMock(ScriptFinder::class);
        $scriptFinder->expects($this->never())->method('find');
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $replaceInlineScripts = new ReplaceInlineScripts(
            $scriptFinder,
            $this->cspNonceGenerator,
            $this->cspHashGenerator,
            $this->inlineScriptMode,
            $this->cspMarker,
            $this->cspMarkerSignature
        );

        $this->assertSame('', $replaceInlineScripts->replace(''));
        $this->assertSame('', $replaceInlineScripts->replaceMarked(''));
    }

    public function testAddsNoncesInNonceMode(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div><script ' . $this->marker() . '>var a = 1;</script><p>text</p>'
            . '<script ' . $this->marker() . ' type="text/javascript">var b = 2;</script></div>';
        $expected = '<div><script nonce="abc123">var a = 1;</script><p>text</p>'
            . '<script nonce="abc123" type="text/javascript">var b = 2;</script></div>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testSkipsScriptsWithoutMarker(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div><script>var a = 1;</script><script type="text/javascript">var b = 2;</script></div>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    /**
     * @dataProvider getForgedMarkers
     */
    public function testSkipsScriptsWithForgedMarker(string $openingTag): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div>' . $openingTag . 'alert(1);</script></div>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public static function getForgedMarkers(): array
    {
        return [
            ['<script data-csp-utilities>'],
            ['<script data-csp-utilities="">'],
            ['<script data-csp-utilities="1">'],
            ['<script data-csp-utilities="0123456789abcdef0123456789abcdef">'],
            ['<script data-x=\'data-csp-utilities="foo"\'>'],
        ];
    }

    public function testSkipsMarkerOnNonScriptElement(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div><script-data ' . $this->marker() . '>alert(1);</script></div>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testOnlyReplacesMarkedScripts(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<script ' . $this->marker() . '>var a = 1;</script><script>var b = 2;</script>';
        $expected = '<script nonce="abc123">var a = 1;</script><script>var b = 2;</script>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testAddsNonceOnlyToOpeningTagNotToScriptStringsInBody(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $body = 'document.write(\'<script src="/a.js"><\\/script>\');var t = `<script>`;';
        $html = '<script ' . $this->marker() . '>' . $body . '</script>';

        $this->assertSame(
            '<script nonce="abc123">' . $body . '</script>',
            $this->getReplaceInlineScripts()->replaceMarked($html)
        );
    }

    public function testAddsNonceToUpperCaseScriptTag(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<div><SCRIPT ' . strtoupper(CspMarker::ATTRIBUTE) . '="' . $this->cspMarker->getToken() . '">'
            . 'var a = 1;</SCRIPT></div>';
        $expected = '<div><script nonce="abc123">var a = 1;</SCRIPT></div>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testKeepsOtherAttributesWhenRemovingMarker(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<script type="text/javascript" ' . $this->marker() . ' data-x="a > b" defer>'
            . 'var s = \'<script type="text/javascript">\';</script>';
        $expected = '<script nonce="abc123" type="text/javascript" data-x="a > b" defer>'
            . 'var s = \'<script type="text/javascript">\';</script>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testHashesUntouchedBodyWhenAddingNonce(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $body = 'document.write(\'<script src="/a.js"><\\/script>\');';
        $this->cspHashGenerator->expects($this->once())->method('generate')->with($body);

        $result = $this->getReplaceInlineScripts()->replaceMarked('<script ' . $this->marker() . '>' . $body . '</script>');
        $this->assertSame('<script nonce="abc123">' . $body . '</script>', $result);
    }

    public function testKeepsExistingNonceWithoutDuplicating(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<script nonce="other" ' . $this->marker() . '>var a = 1;</script>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    /**
     * @dataProvider getInvalidNonces
     */
    public function testFallsBackToHashWithInvalidNonce(string $nonce): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn($nonce);
        $this->cspHashGenerator->expects($this->once())->method('generate')->with('var a = 1;');

        $html = '<div><script ' . $this->marker() . '>var a = 1;</script></div>';
        $this->assertSame('<div><script>var a = 1;</script></div>', $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testGeneratesSingleHashWithInvalidNonceAndHashes(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->method('getNonce')->willReturn('');
        $this->cspHashGenerator->expects($this->once())->method('generate')->with('var a = 1;');

        $html = '<script ' . $this->marker() . '>var a = 1;</script>';
        $this->assertSame('<script>var a = 1;</script>', $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testSkipsHashWithInvalidNonceWhenInlineScriptsAreAllowed(): void
    {
        $this->setMode(true, false);
        $this->inlineScriptMode->method('allowsInlineScripts')->willReturn(true);
        $this->cspNonceGenerator->method('getNonce')->willReturn('');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<script ' . $this->marker() . '>var a = 1;</script>';
        $this->assertSame('<script>var a = 1;</script>', $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testDeterminesModeOncePerCall(): void
    {
        $this->inlineScriptMode->expects($this->once())->method('useNonces')->willReturn(false);
        $this->inlineScriptMode->expects($this->once())->method('useHashes')->willReturn(true);
        $this->cspHashGenerator->expects($this->exactly(3))->method('generate');

        $html = '<script ' . $this->marker() . '>var a = 1;</script>'
            . '<script ' . $this->marker() . '>var b = 2;</script>'
            . '<script ' . $this->marker() . '>var c = 3;</script>';
        $this->getReplaceInlineScripts()->replaceMarked($html);
    }

    public function testSkipsHtmlWithMarkerOutsideScripts(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div ' . $this->marker() . '><script>var a = 1;</script></div>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testKeepsMarkedScriptWithExistingNonce(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<script nonce="existing" ' . $this->marker() . '>var a = 1;</script>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public static function getInvalidNonces(): array
    {
        return [
            [''],
            ['abc"><script>alert(1)</script>'],
            ['abc def'],
            ['abc==='],
        ];
    }

    public function testAddsNonceToEachOfIdenticalScripts(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $script = '<script ' . $this->marker() . '>var a = 1;</script>';
        $expected = '<script nonce="abc123">var a = 1;</script><script nonce="abc123">var a = 1;</script>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($script . $script));
    }

    /**
     * @dataProvider getHashSamples
     */
    public function testGeneratesHashOfScriptBodyInHashMode(
        string $openingTag,
        string $expectedOpeningTag,
        string $closingTag,
        string $body
    ): void {
        $this->setMode(false, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->once())->method('generate')->with($body);

        $html = '<div>' . sprintf($openingTag, $this->marker()) . $body . $closingTag . '</div>';
        $expected = '<div>' . $expectedOpeningTag . $body . $closingTag . '</div>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public static function getHashSamples(): array
    {
        return [
            ['<script %s>', '<script>', '</script>', 'var a = 1;'],
            ['<script type="text/javascript" %s defer>', '<script type="text/javascript" defer>', '</script>', 'var b = 2;'],
            ['<script %s>', '<script>', '</SCRIPT>', 'var c = 3;'],
            ['<script %s>', '<script>', '</script >', "\n  var d = 4;\n"],
        ];
    }

    public function testOnlyRemovesMarkerWithUnknownMode(): void
    {
        $this->setMode(false, false);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<div><script ' . $this->marker() . '>var a = 1;</script></div>';
        $this->assertSame('<div><script>var a = 1;</script></div>', $this->getReplaceInlineScripts()->replaceMarked($html));
    }

    public function testDeprecatedReplaceAddsNoncesToAllInlineScripts(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<div><script>var a = 1;</script><script ' . $this->marker() . ' type="text/javascript">var b = 2;</script>'
            . '<script type="text/x-magento-init">{}</script><script-data>var c = 3;</script></div>';
        $expected = '<div><script nonce="abc123">var a = 1;</script><script nonce="abc123" type="text/javascript">var b = 2;</script>'
            . '<script type="text/x-magento-init">{}</script><script-data>var c = 3;</script></div>';

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replace($html));
    }

    public function testDeprecatedReplaceAddsHashesOfAllInlineScripts(): void
    {
        $this->setMode(false, true);
        $this->cspHashGenerator->expects($this->exactly(2))->method('generate');

        $html = '<div><script>var a = 1;</script><script>var b = 2;</script></div>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replace($html));
    }

    public function testReplaceScriptsOnlyReplacesGivenScripts(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<script>var a = 1;</script><script>var b = 2;</script>';
        $expected = '<script nonce="abc123">var a = 1;</script><script>var b = 2;</script>';

        $result = $this->getReplaceInlineScripts()->replaceScripts($html, ['<script>var a = 1;</script>']);
        $this->assertSame($expected, $result);
    }

    public function testReplaceScriptsHashesCallerSelectedJsonWithoutDefaultTypeFiltering(): void
    {
        $this->setMode(false, true);
        $this->cspHashGenerator->expects($this->once())->method('generate')->with('{"label":"selected"}');
        $selected = '<script type="application/json">{"label":"selected"}</script>';
        $html = '<script type="application/json">{}</script>' . $selected;

        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceScripts($html, [$selected]));
    }

    public function testReplaceScriptsIgnoresScriptsNotPresentInHtml(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<script>var a = 1;</script>';
        $result = $this->getReplaceInlineScripts()->replaceScripts($html, ['<script>var b = 2;</script>']);
        $this->assertSame($html, $result);
    }

    public function testReplaceScriptsIgnoresNonScriptElements(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $html = '<script-data>alert(1);</script>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceScripts($html, [$html]));
    }

    public function testReplaceScriptsWithEmptyListKeepsHtml(): void
    {
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->inlineScriptMode->expects($this->never())->method('useNonces');
        $this->inlineScriptMode->expects($this->never())->method('useHashes');

        $html = '<script>var a = 1;</script>';
        $this->assertSame($html, $this->getReplaceInlineScripts()->replaceScripts($html, []));
    }

    public function testSignMarkedReplacesCurrentTokenBySignature(): void
    {
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $signature = $this->cspMarkerSignature->sign('<script type="module">/* alpha */</script>');
        $html = '<div><script ' . $this->marker() . ' type="module">/* alpha */</script></div>';

        $this->assertSame(
            '<div><script data-csp-utilities="' . $signature . '" type="module">/* alpha */</script></div>',
            $this->getReplaceInlineScripts()->signMarked($html)
        );
    }

    public function testSignMarkedPreservesOtherMarkersAndStripsCurrentTokenFromExternalScript(): void
    {
        $unchanged = '<script>/* alpha */</script>'
            . '<script ' . (new CspMarker())->getAttribute() . '>/* beta */</script>'
            . '<script data-csp-utilities="s:' . str_repeat('a', 64) . '">/* gamma */</script>';
        $html = $unchanged . '<script ' . $this->marker() . ' src="/fixture.js">/* external */</script>';

        $this->assertSame(
            $unchanged . '<script src="/fixture.js">/* external */</script>',
            $this->getReplaceInlineScripts()->signMarked($html)
        );
    }

    public function testSigningFailureLeavesCachedScriptUnmarkedAndUnauthorized(): void
    {
        $this->cspMarkerSignature = $this->getCspMarkerSignature('');
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');
        $html = '<script ' . $this->marker() . '>/* alpha */</script>';
        $expected = '<script>/* alpha */</script>';
        $processor = $this->getReplaceInlineScripts();
        $cached = $processor->signMarked($html);
        $this->assertSame($expected, $cached);
        $this->assertSame($expected, $processor->replaceMarkedOrSigned($cached));
    }

    public function testReplaceMarkedOrSignedTrustsSignedScriptOfEarlierRequest(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $signed = $this->getReplaceInlineScripts()->signMarked('<script ' . $this->marker() . ' defer>/* alpha */</script>');
        $this->cspMarker = new CspMarker();

        $this->assertSame(
            '<script nonce="abc123" defer>/* alpha */</script>',
            $this->getReplaceInlineScripts()->replaceMarkedOrSigned($signed)
        );
    }

    public function testReplaceMarkedOrSignedHashesSignedScriptInHashMode(): void
    {
        $this->setMode(false, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->once())->method('generate')->with('/* alpha */');

        $signed = $this->getReplaceInlineScripts()->signMarked('<script ' . $this->marker() . '>/* alpha */</script>');
        $this->cspMarker = new CspMarker();

        $this->assertSame('<script>/* alpha */</script>', $this->getReplaceInlineScripts()->replaceMarkedOrSigned($signed));
    }

    public function testReplaceMarkedOrSignedTrustsCurrentToken(): void
    {
        $this->setMode(true, false);
        $this->cspNonceGenerator->method('getNonce')->willReturn('abc123');

        $html = '<script ' . $this->marker() . '>/* alpha */</script>';
        $this->assertSame('<script nonce="abc123">/* alpha */</script>', $this->getReplaceInlineScripts()->replaceMarkedOrSigned($html));
    }

    /**
     * @dataProvider getUntrustedSignedScripts
     */
    public function testReplaceMarkedOrSignedStripsUntrustedMarkers(string $signedScript, string $expected, string $key): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');

        $signature = $this->getCspMarkerSignature($key)->sign('<script>/* alpha */</script>');
        $html = sprintf($signedScript, $signature);

        $this->assertSame($expected, $this->getReplaceInlineScripts()->replaceMarkedOrSigned($html));
    }

    /**
     * @return array<string, string[]>
     */
    public static function getUntrustedSignedScripts(): array
    {
        return [
            'tampered body' => ['<script data-csp-utilities="%s">/* beta */</script>', '<script>/* beta */</script>', 'secret'],
            'moved attributes' => ['<script data-csp-utilities="%s" defer>/* alpha */</script>', '<script defer>/* alpha */</script>', 'secret'],
            'other key' => ['<script data-csp-utilities="%s">/* alpha */</script>', '<script>/* alpha */</script>', 'other'],
            'stale token' => ['<script data-csp-utilities="0123456789abcdef0123456789abcdef">/* alpha */</script>', '<script>/* alpha */</script>', 'secret'],
            'malformed' => ['<script data-csp-utilities="s:%s">/* alpha */</script>', '<script>/* alpha */</script>', 'secret'],
        ];
    }

    public function testFlaggedOutputCleansExcludedScriptsWithoutAuthorization(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');
        $processor = $this->getReplaceInlineScripts();
        foreach ([
            '<script type="text/x-magento-init">{}</script>',
            '<script src="/fixture.js">/* fixture */</script>',
            '<script nonce="existing">/* alpha */</script>',
            '<script></script>',
        ] as $expected) {
            foreach ([$this->marker(), 'data-csp-utilities="' . $this->cspMarkerSignature->sign($expected) . '"'] as $marker) {
                $html = substr_replace($expected, ' ' . $marker, strlen('<script'), 0);
                $this->assertSame($expected, $processor->replaceMarkedOrSigned($html));
            }
        }
    }

    public function testCleanupPreservesQuotedLabelsAndContentAtMultipleOffsets(): void
    {
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');
        $start = '<script type="application/json" title="count > 0; data-csp-utilities label"';
        $end = '>{"label":"data-csp-utilities"}</script>';
        $marked = $start . ' ' . $this->marker() . $end;
        $plain = $start . $end;
        $between = '<p>résumé</p>';
        $this->assertSame(
            $plain . $between . $plain,
            $this->getReplaceInlineScripts()->replaceMarkedOrSigned($marked . $between . $marked)
        );
    }

    public function testUnflaggedBlockRemovesOnlyCachedSignatureAndKeepsParentRequestMarker(): void
    {
        $this->setMode(true, true);
        $this->cspNonceGenerator->expects($this->never())->method('getNonce');
        $this->cspHashGenerator->expects($this->never())->method('generate');
        $processor = $this->getReplaceInlineScripts();
        $cached = $processor->signMarked('<script ' . $this->marker() . '>/* cached */</script>');
        $this->assertStringContainsString('data-csp-utilities="s:', $cached);
        $pending = '<script ' . $this->marker() . ' defer>/* parent */</script>';
        $plugin = new AddCspInlineScripts($processor, $this->cspMarker);
        $this->assertSame(
            '<script>/* cached */</script>' . $pending,
            $plugin->afterToHtml($this->createStub(Template::class), $cached . $pending)
        );
    }

    private function getCspMarkerSignature(string $key): CspMarkerSignature
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(function (string $data) use ($key): string {
            if ($key === '') {
                throw new \RuntimeException('No key available');
            }

            return hash_hmac('sha256', $data, $key);
        });

        return new CspMarkerSignature($encryptor);
    }

    private function marker(): string
    {
        return $this->cspMarker->getAttribute();
    }

    private function setMode(bool $useNonces, bool $useHashes): void
    {
        $this->inlineScriptMode->method('useNonces')->willReturn($useNonces);
        $this->inlineScriptMode->method('useHashes')->willReturn($useHashes);
    }

    private function getReplaceInlineScripts(): ReplaceInlineScripts
    {
        return new ReplaceInlineScripts(
            new ScriptFinder(),
            $this->cspNonceGenerator,
            $this->cspHashGenerator,
            $this->inlineScriptMode,
            $this->cspMarker,
            $this->cspMarkerSignature
        );
    }
}
