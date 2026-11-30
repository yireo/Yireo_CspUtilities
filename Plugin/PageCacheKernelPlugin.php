<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Plugin;

use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Yireo\CspUtilities\Util\CspHashGenerator;

/**
 * Store the CSP hashes of a page in the built-in Full Page Cache and restore them when the cached page is served,
 * because Magento_Csp only renders the policies that were collected during the current request
 */
class PageCacheKernelPlugin
{
    public const HASHES_HEADER = 'X-Yireo-Csp-Hashes';

    public function __construct(
        private readonly CspHashGenerator $cspHashGenerator
    ) {
    }

    /**
     * @param Kernel $subject
     * @param HttpResponse $response
     * @return null
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeProcess(Kernel $subject, HttpResponse $response)
    {
        $response->clearHeader(self::HASHES_HEADER);

        $hashes = $this->cspHashGenerator->getHashes();
        if (!empty($hashes)) {
            $response->setHeader(self::HASHES_HEADER, implode(' ', $hashes), true);
        }

        return null;
    }

    /**
     * @param Kernel $subject
     * @param mixed $result
     * @param HttpResponse $response
     * @return mixed
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterProcess(Kernel $subject, $result, HttpResponse $response)
    {
        $response->clearHeader(self::HASHES_HEADER);

        return $result;
    }

    /**
     * @param Kernel $subject
     * @param HttpResponse|false $result
     * @return HttpResponse|false
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterLoad(Kernel $subject, $result)
    {
        if (!$result instanceof HttpResponse) {
            return $result;
        }

        $header = $result->getHeader(self::HASHES_HEADER);
        if (!$header) {
            return $result;
        }

        $result->clearHeader(self::HASHES_HEADER);
        $value = (string)$header->getFieldValue();
        $this->cspHashGenerator->addHashes(preg_split('#\s+#', trim($value, " \f\n\r\t\v\x00")) ?: []);

        return $result;
    }
}
