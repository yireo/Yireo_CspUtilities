<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Unit\Util;

use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\CspMarkerSignature;

class CspMarkerSignatureTest extends TestCase
{
    private const SCRIPT = '<script>/* alpha */</script>';

    public function testSignsScriptWithKeyedHash(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->once())
            ->method('hash')
            ->with('yireo_csp_utilities_marker:' . self::SCRIPT)
            ->willReturn(str_repeat('a', 64));

        $this->assertSame('s:' . str_repeat('a', 64), (new CspMarkerSignature($encryptor))->sign(self::SCRIPT));
    }

    public function testValidatesOwnSignature(): void
    {
        $signature = $this->getCspMarkerSignature('secret');

        $this->assertTrue($signature->isValid(self::SCRIPT, $signature->sign(self::SCRIPT)));
        $this->assertFalse($signature->isValid('<script>/* beta */</script>', $signature->sign(self::SCRIPT)));
    }

    public function testRejectsSignatureOfOtherKey(): void
    {
        $other = $this->getCspMarkerSignature('other')->sign(self::SCRIPT);

        $this->assertFalse($this->getCspMarkerSignature('secret')->isValid(self::SCRIPT, $other));
    }

    /**
     * @dataProvider getMalformedSignatures
     */
    public function testRejectsMalformedSignatureWithoutHashing(string $signature): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('hash');

        $this->assertFalse((new CspMarkerSignature($encryptor))->isValid(self::SCRIPT, $signature));
    }

    /**
     * @return array<int, string[]>
     */
    public static function getMalformedSignatures(): array
    {
        return [
            [''],
            ['s:'],
            [str_repeat('a', 64)],
            ['s:' . str_repeat('a', 63)],
            ['s:' . str_repeat('A', 64)],
            ['0123456789abcdef0123456789abcdef'],
        ];
    }

    public function testFailsClosedWithoutCryptKey(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willThrowException(new \RuntimeException('No key available'));
        $signature = new CspMarkerSignature($encryptor);

        $this->assertSame('', $signature->sign(self::SCRIPT));
        $this->assertFalse($signature->isValid(self::SCRIPT, 's:' . str_repeat('a', 64)));
    }

    private function getCspMarkerSignature(string $key): CspMarkerSignature
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(fn (string $data): string => hash_hmac('sha256', $data, $key));

        return new CspMarkerSignature($encryptor);
    }
}
