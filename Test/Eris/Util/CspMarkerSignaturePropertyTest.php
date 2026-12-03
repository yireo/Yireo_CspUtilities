<?php declare(strict_types=1);

namespace Yireo\CspUtilities\Test\Eris\Util;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Util\CspMarkerSignature;

final class CspMarkerSignaturePropertyTest extends TestCase
{
    use TestTrait;

    public function testVerificationBindsEveryByteIncludingWhitespace(): void
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(
            static fn (string $data): string => hash_hmac('sha256', $data, 'fixture-key')
        );
        $signer = new CspMarkerSignature($encryptor);
        $this->forAll(Generators::string(), Generators::nat())->then(
            function (string $text, int $position) use ($signer): void {
                $content = bin2hex($text);
                $offset = $position % (strlen($content) + 1);
                $signature = $signer->sign($content);
                self::assertTrue($signer->isValid($content, $signature));
                self::assertFalse($signer->isValid(substr_replace($content, ' ', $offset, 0), $signature));
            }
        );
    }
}
