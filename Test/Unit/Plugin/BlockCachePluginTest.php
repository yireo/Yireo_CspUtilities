<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Plugin;

use Magento\Csp\Model\BlockCache;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\BlockCachePlugin;
use Yireo\CspUtilities\Util\BlockCacheScopes;
use Yireo\CspUtilities\Util\CspHashGenerator;

class BlockCachePluginTest extends TestCase
{
    private BlockCacheScopes $blockCacheScopes;
    private CspHashGenerator $cspHashGenerator;
    private BlockCachePlugin $plugin;
    private BlockCache $blockCache;

    protected function setUp(): void
    {
        $this->blockCacheScopes = new BlockCacheScopes();
        $this->cspHashGenerator = new CspHashGenerator($this->blockCacheScopes);
        $this->plugin = new BlockCachePlugin($this->blockCacheScopes, $this->cspHashGenerator);
        $this->blockCache = $this->createMock(BlockCache::class);
    }

    public function testSavesOnlyHashesOfCurrentScope(): void
    {
        $this->blockCacheScopes->open(1);
        $this->cspHashGenerator->generate('parent;');
        $this->blockCacheScopes->open(2);
        $this->cspHashGenerator->generate('child;');

        $result = $this->plugin->beforeSave($this->blockCache, '<p>child</p>', 'key', ['tag'], 3600);

        $this->assertSame(
            ['<!--yireo-csp-hashes:' . $this->hash('child;') . '--><p>child</p>', 'key', ['tag'], 3600],
            $result
        );
    }

    public function testSavesEmptyHeaderWithoutHashes(): void
    {
        $result = $this->plugin->beforeSave($this->blockCache, '<p>block</p>', 'key');

        $this->assertSame('<!--yireo-csp-hashes:--><p>block</p>', $result[0]);
    }

    public function testRestoresHashesAndStripsHeader(): void
    {
        $this->blockCacheScopes->open(1);
        $data = '<!--yireo-csp-hashes:' . $this->hash('a;') . ' ' . $this->hash('b;') . '--><p>block</p>';

        $this->assertSame('<p>block</p>', $this->plugin->afterLoad($this->blockCache, $data));
        $this->assertSame([$this->hash('a;'), $this->hash('b;')], $this->cspHashGenerator->getHashes());
        $this->assertSame(
            [$this->hash('a;'), $this->hash('b;')],
            $this->blockCacheScopes->getCurrentHashes(),
            'Hashes of a cached child block must also be stored with the parent block that is being rendered'
        );
    }

    public function testRoundTrip(): void
    {
        $this->blockCacheScopes->open(1);
        $this->cspHashGenerator->generate('a;');
        $saved = $this->plugin->beforeSave($this->blockCache, '<p>block</p>', 'key')[0];
        $this->blockCacheScopes->close(1);

        $cspHashGenerator = new CspHashGenerator(new BlockCacheScopes());
        $plugin = new BlockCachePlugin(new BlockCacheScopes(), $cspHashGenerator);

        $this->assertSame('<p>block</p>', $plugin->afterLoad($this->blockCache, $saved));
        $this->assertSame([$this->hash('a;')], $cspHashGenerator->getHashes());
    }

    public function testOnlyStripsTheFirstHeader(): void
    {
        $fake = '<!--yireo-csp-hashes:' . $this->hash('evil;') . '-->';
        $saved = $this->plugin->beforeSave($this->blockCache, $fake . '<p>block</p>', 'key')[0];

        $this->assertSame($fake . '<p>block</p>', $this->plugin->afterLoad($this->blockCache, $saved));
        $this->assertSame([], $this->cspHashGenerator->getHashes());
    }

    public function testDropsInvalidHashes(): void
    {
        $data = '<!--yireo-csp-hashes:' . $this->hash('a;') . " 'unsafe-inline' foo--><p>block</p>";

        $this->assertSame('<p>block</p>', $this->plugin->afterLoad($this->blockCache, $data));
        $this->assertSame([$this->hash('a;')], $this->cspHashGenerator->getHashes());
    }

    /**
     * @dataProvider getUntouchedResults
     */
    public function testLeavesOtherResultsUntouched(mixed $result): void
    {
        $this->assertSame($result, $this->plugin->afterLoad($this->blockCache, $result));
        $this->assertSame([], $this->cspHashGenerator->getHashes());
    }

    public static function getUntouchedResults(): array
    {
        return [
            'cache miss' => [false],
            'legacy entry' => ['<p>block</p>'],
            'header later in content' => ['<p>block</p><!--yireo-csp-hashes:--> '],
            'unterminated header' => ['<!--yireo-csp-hashes:abc'],
        ];
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }
}
