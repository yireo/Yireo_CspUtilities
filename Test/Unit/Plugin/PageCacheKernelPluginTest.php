<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Plugin;

use Laminas\Http\Headers;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Plugin\PageCacheKernelPlugin;
use Yireo\CspUtilities\Util\CspHashGenerator;

class PageCacheKernelPluginTest extends TestCase
{
    private const HASH_A = 'Ix9ZRivwIfRPA9PcmgqgnGuj0jT8DqCOyX/umSs7kFo=';
    private const HASH_B = 'sV+5PbJQjK8RoqpcIrgDLmEDGQ8YsVqE6TfGsQ2Tnd8=';

    public function testStoresGeneratedHashesInCachedResponse(): void
    {
        $response = $this->getResponse();
        $response->setHeader(PageCacheKernelPlugin::HASHES_HEADER, 'injected', true);

        $this->getPlugin([self::HASH_A, self::HASH_B])->beforeProcess($this->getKernel(), $response);

        $this->assertSame(
            self::HASH_A . ' ' . self::HASH_B,
            $response->getHeader(PageCacheKernelPlugin::HASHES_HEADER)->getFieldValue()
        );
    }

    public function testStoresNoHeaderWithoutHashes(): void
    {
        $response = $this->getResponse();
        $response->setHeader(PageCacheKernelPlugin::HASHES_HEADER, 'injected', true);

        $this->getPlugin([])->beforeProcess($this->getKernel(), $response);

        $this->assertFalse($response->getHeader(PageCacheKernelPlugin::HASHES_HEADER));
    }

    public function testRemovesHeaderFromSentResponse(): void
    {
        $response = $this->getResponse();
        $response->setHeader(PageCacheKernelPlugin::HASHES_HEADER, self::HASH_A, true);

        $this->assertNull($this->getPlugin([])->afterProcess($this->getKernel(), null, $response));
        $this->assertFalse($response->getHeader(PageCacheKernelPlugin::HASHES_HEADER));
    }

    public function testRestoresHashesOfCachedResponse(): void
    {
        $response = $this->getResponse();
        $response->setHeader(PageCacheKernelPlugin::HASHES_HEADER, ' ' . self::HASH_A . '  ' . self::HASH_B . ' ', true);

        $cspHashGenerator = $this->getCspHashGenerator([]);
        $cspHashGenerator->expects($this->once())->method('addHashes')->with([self::HASH_A, self::HASH_B]);

        $plugin = new PageCacheKernelPlugin($cspHashGenerator);
        $this->assertSame($response, $plugin->afterLoad($this->getKernel(), $response));
        $this->assertFalse($response->getHeader(PageCacheKernelPlugin::HASHES_HEADER));
    }

    public function testRestoresNothingWithoutHeader(): void
    {
        $cspHashGenerator = $this->getCspHashGenerator([]);
        $cspHashGenerator->expects($this->never())->method('addHashes');

        $plugin = new PageCacheKernelPlugin($cspHashGenerator);
        $response = $this->getResponse();
        $this->assertSame($response, $plugin->afterLoad($this->getKernel(), $response));
        $this->assertFalse($plugin->afterLoad($this->getKernel(), false));
    }

    private function getPlugin(array $hashes): PageCacheKernelPlugin
    {
        return new PageCacheKernelPlugin($this->getCspHashGenerator($hashes));
    }

    private function getCspHashGenerator(array $hashes): CspHashGenerator&MockObject
    {
        $cspHashGenerator = $this->createMock(CspHashGenerator::class);
        $cspHashGenerator->method('getHashes')->willReturn($hashes);

        return $cspHashGenerator;
    }

    private function getKernel(): Kernel
    {
        return $this->createMock(Kernel::class);
    }

    private function getResponse(): HttpResponse
    {
        $response = $this->getMockBuilder(HttpResponse::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $response->setHeaders(new Headers());

        return $response;
    }
}
