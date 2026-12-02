<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Integration\Plugin;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\PageCache\Model\Cache\Type as FullPageCache;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Collector\HashCollector;
use Yireo\CspUtilities\Plugin\PageCacheKernelPlugin;
use Yireo\CspUtilities\Util\CspHashGenerator;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertInterceptorPluginIsRegistered;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 */
class PageCacheKernelPluginTest extends TestCase
{
    use AssertInterceptorPluginIsRegistered;

    private ?string $cachedData = null;

    public function testPluginIsRegistered()
    {
        $this->assertInterceptorPluginIsRegistered(
            Kernel::class,
            PageCacheKernelPlugin::class,
            'Yireo_CspUtilities::restoreCachedCspHashes'
        );
    }

    public function testStoresHashesWithCachedPageOnly()
    {
        $script = "console.log('page-cache-store');";
        ObjectManager::getInstance()->get(CspHashGenerator::class)->generate($script);

        $response = $this->getCacheableResponse();
        $this->getKernel()->process($response);

        $this->assertNotNull($this->cachedData, 'Page was not saved in the Full Page Cache');
        $headers = (new Json())->unserialize($this->cachedData)['headers'];
        $this->assertStringContainsString($this->hash($script), $headers[PageCacheKernelPlugin::HASHES_HEADER] ?? '');
        $this->assertFalse($response->getHeader(PageCacheKernelPlugin::HASHES_HEADER));
    }

    public function testRestoresHashesOfCachedPage()
    {
        $hash = $this->hash("console.log('page-cache-restore');");
        $this->cachedData = (new Json())->serialize([
            'content' => '<html></html>',
            'status_code' => 200,
            'headers' => [PageCacheKernelPlugin::HASHES_HEADER => $hash . " 'unsafe-inline'"],
            'context' => ['data' => [], 'default' => []],
        ]);

        $this->assertNotContains($hash, $this->getScriptSrcHashes());

        $response = $this->getKernel()->load();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertFalse($response->getHeader(PageCacheKernelPlugin::HASHES_HEADER));
        $this->assertContains($hash, $this->getScriptSrcHashes());
        $this->assertNotContains("'unsafe-inline'", $this->getScriptSrcHashes());
    }

    private function getKernel(): Kernel
    {
        $fullPageCache = $this->createMock(FullPageCache::class);
        $fullPageCache->method('save')->willReturnCallback(function (string $data) {
            $this->cachedData = $data;
            return true;
        });
        $fullPageCache->method('load')->willReturnCallback(fn () => $this->cachedData ?? false);

        return ObjectManager::getInstance()->create(Kernel::class, ['fullPageCache' => $fullPageCache]);
    }

    private function getCacheableResponse(): HttpResponse
    {
        $response = ObjectManager::getInstance()->create(HttpResponse::class);
        $response->setPublicHeaders(60);
        $response->setContent('<html></html>');

        return $response;
    }

    /**
     * @return string[]
     */
    private function getScriptSrcHashes(): array
    {
        $hashes = [];
        $objectManager = ObjectManager::getInstance();
        $collected = $objectManager->get(HashCollector::class)->collect(
            $objectManager->get(DynamicCollector::class)->collect()
        );
        foreach ($collected as $policy) {
            if ($policy instanceof FetchPolicy && $policy->getId() === 'script-src') {
                $hashes = array_merge($hashes, array_keys($policy->getHashes()));
            }
        }

        return $hashes;
    }

    private function hash(string $script): string
    {
        return base64_encode(hash('sha256', $script, true));
    }
}
