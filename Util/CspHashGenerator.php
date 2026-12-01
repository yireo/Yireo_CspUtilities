<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Util;

class CspHashGenerator
{
    private const HASH_PATTERN = '#^[A-Za-z0-9+/]{43}=$#';

    /**
     * @var array<string, true>
     */
    private array $hashes = [];

    public function __construct(
        private readonly BlockCacheScopes $blockCacheScopes
    ) {
    }

    public function generate(string $script): void
    {
        $script = str_replace(["\r\n", "\r"], "\n", $script);
        $this->addHashes([base64_encode(hash('sha256', $script, true))]);
    }

    /**
     * Add previously generated SHA-256 hashes, for instance of a page restored from the Full Page Cache
     *
     * @param string[] $hashes
     */
    public function addHashes(array $hashes): void
    {
        $validHashes = [];
        foreach ($hashes as $hash) {
            if (false === (bool)preg_match(self::HASH_PATTERN, (string)$hash)) {
                continue;
            }

            $validHashes[] = (string)$hash;
            $this->hashes[$hash] = true;
        }

        if (empty($validHashes)) {
            return;
        }

        $this->blockCacheScopes->add($validHashes);
    }

    /**
     * @return string[]
     */
    public function getHashes(): array
    {
        return array_keys($this->hashes);
    }
}
