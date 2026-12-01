<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Util;

use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Sign inline scripts with the Magento crypt key, so that a marked script stays trusted in the block_html cache,
 * where the per-request token of CspMarker would be outdated
 */
class CspMarkerSignature
{
    public const PREFIX = 's:';
    private const CONTEXT = 'yireo_csp_utilities_marker:';
    private const SIGNATURE_PATTERN = '#^s:[a-f0-9]{64}$#';

    public function __construct(
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function sign(string $unmarkedScript): string
    {
        try {
            $hash = (string)$this->encryptor->hash(self::CONTEXT . $unmarkedScript);
        } catch (\RuntimeException) {
            return '';
        }

        if ($hash === '') {
            return '';
        }

        return self::PREFIX . $hash;
    }

    public function isValid(string $unmarkedScript, string $signature): bool
    {
        if (false === (bool)preg_match(self::SIGNATURE_PATTERN, $signature)) {
            return false;
        }

        $expected = $this->sign($unmarkedScript);

        return $expected !== '' && hash_equals($expected, $signature);
    }
}
