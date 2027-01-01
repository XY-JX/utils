<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Sign Ed25519 数字签名与验签单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use xy_jx\Utils\Sign;

/**
 * Sign (Ed25519) 类单元测试
 */
class SignTest extends TestCase
{
    /** 清理全局密钥状态 */
    protected function setUp(): void
    {
        Sign::setKeys('', '');
    }

    /** 清理全局密钥状态 */
    protected function tearDown(): void
    {
        Sign::setKeys('', '');
    }

    /** 测试生成密钥对与无状态签名验签 */
    public function testGenerateSignAndVerifyInline(): void
    {
        $pair = Sign::generateKeyPair();
        $this->assertArrayHasKey('publicKey', $pair);
        $this->assertArrayHasKey('secretKey', $pair);
        $this->assertNotSame($pair['publicKey'], $pair['secretKey']);

        $data = 'order=20261226&amount=99.00&msg=中文签名测试';
        $sig = Sign::sign($data, $pair['secretKey']);

        $this->assertNotEmpty($sig);
        $this->assertStringNotContainsString('=', $sig);
        $this->assertTrue(Sign::verify($data, $sig, $pair['publicKey']));

        // 篡改原文、篡改签名、错误公钥、错误长度签名与非法公钥均验签失败
        $other = Sign::generateKeyPair();
        $tamperedSig = substr($sig, 0, -1) . ($sig[-1] === 'A' ? 'B' : 'A');
        $this->assertFalse(Sign::verify($data . 'x', $sig, $pair['publicKey']));
        $this->assertFalse(Sign::verify($data, $tamperedSig, $pair['publicKey']));
        $this->assertFalse(Sign::verify($data, $sig, $other['publicKey']));
        $this->assertFalse(Sign::verify($data, 'invalid-sig', $pair['publicKey']));
        $this->assertFalse(Sign::verify($data, $sig, 'invalid-pub'));
        $this->assertFalse(Sign::verify($data, url_safe_encode(random_bytes(10)), $pair['publicKey']));
    }

    /** 测试全局配置密钥后的简洁签名验签与清空 */
    public function testGlobalSetKeys(): void
    {
        $pair = Sign::generateKeyPair();
        Sign::setKeys($pair['publicKey'], $pair['secretKey']);

        $sig = Sign::sign('payload-global');
        $this->assertTrue(Sign::verify('payload-global', $sig));
        $this->assertFalse(Sign::verify('payload-tampered', $sig));

        // 清空全局密钥后验签返回 false
        Sign::setKeys('', '');
        $this->assertFalse(Sign::verify('payload-global', $sig));
    }

    /** 测试未配置私钥与非法密钥格式异常处理 */
    public function testErrors(): void
    {
        try {
            Sign::sign('hello');
            $this->fail('未配置私钥应抛出 RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Sign::sign('hello', 'bad-secret-key');
            $this->fail('非法私钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Sign::setKeys('bad-public-key', '');
            $this->fail('非法公钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        Sign::setKeys('', 'bad-secret-key');
    }
}
