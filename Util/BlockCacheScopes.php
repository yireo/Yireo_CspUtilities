<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Util;

/**
 * Track the hashes rendered inside every block that is currently rendering, so that a block_html cache entry
 * only stores the hashes of its own content
 */
class BlockCacheScopes
{
    /**
     * @var array<int, array<string, true>>
     */
    private array $scopes = [];

    public function open(int $id): void
    {
        unset($this->scopes[$id]);
        $this->scopes[$id] = [];
    }

    /**
     * Close the scope and any nested scope that was not closed, for instance because rendering failed
     *
     * @param int $id
     */
    public function close(int $id): void
    {
        if (!array_key_exists($id, $this->scopes)) {
            return;
        }

        while ($this->scopes !== []) {
            if (array_key_last($this->scopes) === $id) {
                array_pop($this->scopes);
                return;
            }

            array_pop($this->scopes);
        }
    }

    /**
     * @param string[] $hashes
     */
    public function add(array $hashes): void
    {
        foreach (array_keys($this->scopes) as $id) {
            foreach ($hashes as $hash) {
                $this->scopes[$id][$hash] = true;
            }
        }
    }

    /**
     * @return string[]
     */
    public function getCurrentHashes(): array
    {
        if ($this->scopes === []) {
            return [];
        }

        return array_keys((array)end($this->scopes));
    }
}
