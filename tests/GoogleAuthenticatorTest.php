<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  GoogleAuthenticator 谷歌二步验证 TOTP（RFC 6238 官方向量）单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use xy_jx\Utils\GoogleAuthenticator;
use xy_jx\Utils\QRcode;

/**
 * GoogleAuthenticator 类单元测试
 */
class GoogleAuthenticatorTest extends TestCase
{
    /** 将原始 ASCII 密钥编码为 Base32 */
    private static function base32Encode(string $raw): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $out = '';
        $len = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $buffer = ($buffer << 8) | ord($raw[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= $alphabet[($buffer >> $bits) & 0x1F];
            }
        }
        if ($bits > 0) {
            $out .= $alphabet[($buffer << (5 - $bits)) & 0x1F];
        }

        return $out;
    }

    /** 验证 RFC 6238 附录 B 全部 18 组官方标准测试向量（SHA1 / SHA256 / SHA512，8 位） */
    public function testRfc6238OfficialVectors(): void
    {
        $seedSha1 = self::base32Encode('12345678901234567890');
        $seedSha256 = self::base32Encode('12345678901234567890123456789012');
        $seedSha512 = self::base32Encode('1234567890123456789012345678901234567890123456789012345678901234');

        $vectors = [
            [59,          $seedSha1,   'SHA1',   '94287082'],
            [59,          $seedSha256, 'SHA256', '46119246'],
            [59,          $seedSha512, 'SHA512', '90693936'],
            [1111111109,  $seedSha1,   'SHA1',   '07081804'],
            [1111111109,  $seedSha256, 'SHA256', '68084774'],
            [1111111109,  $seedSha512, 'SHA512', '25091201'],
            [1111111111,  $seedSha1,   'SHA1',   '14050471'],
            [1111111111,  $seedSha256, 'SHA256', '67062674'],
            [1111111111,  $seedSha512, 'SHA512', '99943326'],
            [1234567890,  $seedSha1,   'SHA1',   '89005924'],
            [1234567890,  $seedSha256, 'SHA256', '91819424'],
            [1234567890,  $seedSha512, 'SHA512', '93441116'],
            [2000000000,  $seedSha1,   'SHA1',   '69279037'],
            [2000000000,  $seedSha256, 'SHA256', '90698825'],
            [2000000000,  $seedSha512, 'SHA512', '38618901'],
            [20000000000, $seedSha1,   'SHA1',   '65353130'],
            [20000000000, $seedSha256, 'SHA256', '77737706'],
            [20000000000, $seedSha512, 'SHA512', '47863826'],
        ];

        foreach ($vectors as [$ts, $secret, $algo, $expected]) {
            $slice = intdiv($ts, 30);
            $this->assertSame($expected, GoogleAuthenticator::getCode($secret, $slice, 30, $algo, 8));
            $this->assertTrue(GoogleAuthenticator::verifyCode($secret, $expected, 0, $slice, 30, $algo, 8));
        }
    }

    /** 测试随机密钥生成、时间漂移窗口、otpauth URI 与本地二维码生成 */
    public function testSecretDriftUriAndLocalQrCode(): void
    {
        $secret = GoogleAuthenticator::createSecret(32);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);

        $slice = 1000;
        $codePrev = GoogleAuthenticator::getCode($secret, $slice - 1);
        $codeCur = GoogleAuthenticator::getCode($secret, $slice);
        $codeNext = GoogleAuthenticator::getCode($secret, $slice + 1);
        $codeFar = GoogleAuthenticator::getCode($secret, $slice + 5);

        $this->assertTrue(GoogleAuthenticator::verifyCode($secret, $codeCur, 1, $slice));
        $this->assertTrue(GoogleAuthenticator::verifyCode($secret, $codePrev, 1, $slice));
        $this->assertTrue(GoogleAuthenticator::verifyCode($secret, $codeNext, 1, $slice));
        $this->assertFalse(GoogleAuthenticator::verifyCode($secret, $codeFar, 1, $slice));
        $this->assertFalse(GoogleAuthenticator::verifyCode('INVALID!BASE32', $codeCur, 1, $slice));
        $this->assertFalse(GoogleAuthenticator::verifyCode($secret, '', 1, $slice));

        $rem = GoogleAuthenticator::getRemainingSeconds(30);
        $this->assertGreaterThanOrEqual(1, $rem);
        $this->assertLessThanOrEqual(30, $rem);

        $uri = GoogleAuthenticator::getOtpAuthUri('alice@example.com', $secret, 'MyApp', 30, 6);
        $this->assertStringStartsWith('otpauth://totp/MyApp:alice%40example.com?', $uri);
        $this->assertStringContainsString('secret=' . $secret, $uri);
        $this->assertStringContainsString('issuer=MyApp', $uri);

        // 无 title 时的 URI 与本地二维码输出
        $uriNoIssuer = GoogleAuthenticator::getOtpAuthUri('alice@example.com', $secret);
        $this->assertStringStartsWith('otpauth://totp/alice%40example.com?', $uriNoIssuer);
        $this->assertStringNotContainsString('issuer=', $uriNoIssuer);

        $qr = QRcode::dataUri($uri);
        $this->assertStringStartsWith('data:image/png;base64,', $qr);
    }

    /** 测试非法长度、非法密钥、非法算法与非法位数拦截 */
    public function testInvalidArgumentsThrow(): void
    {
        try {
            GoogleAuthenticator::createSecret(8);
            $this->fail('过短密钥长度应抛出异常');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            GoogleAuthenticator::getCode('INVALID!BASE32');
            $this->fail('非法 Base32 密钥应抛出异常');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            GoogleAuthenticator::getCode('JBSWY3DPEHPK3PXP', 1, 30, 'MD5');
            $this->fail('不支持算法应抛出异常');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        GoogleAuthenticator::getCode('JBSWY3DPEHPK3PXP', 1, 30, 'SHA1', 11);
    }
}
