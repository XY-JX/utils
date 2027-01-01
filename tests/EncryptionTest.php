<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Encryption 对称加解密类单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Encryption;

/**
 * Encryption 类单元测试
 */
class EncryptionTest extends TestCase
{
    /** 初始化密钥与独立算法状态 */
    protected function setUp(): void
    {
        $this->resetState();
        Encryption::setKey('global-encryption-key-32-bytes-ok!');
    }

    /** 清理静态状态 */
    protected function tearDown(): void
    {
        $this->resetState();
    }

    /** 重置 Crypto 与 Encryption 静态属性 */
    private function resetState(): void
    {
        Crypto::reset();
        Encryption::reset();
    }

    /** 测试全局密钥下的对称加解密、版本前缀与自动类型还原 */
    public function testGlobalEncryptDecrypt(): void
    {
        $this->assertSame('global-encryption-key-32-bytes-ok!', Encryption::getKey());
        $this->assertSame('aes-256-gcm', Encryption::getCipher());

        $ctStr = Encryption::encrypt('对称加密测试字符串');
        $this->assertStringStartsWith('v1.', $ctStr);
        $this->assertSame('对称加密测试字符串', Encryption::decrypt($ctStr));

        $payload = ['uid' => 1001, 'roles' => ['admin', 'ops'], 'nested' => ['ok' => true]];
        $ctArr = Encryption::encrypt($payload);
        $this->assertSame($payload, Encryption::decrypt($ctArr));
    }

    /** 测试局部密钥覆盖与多版本算法平滑升级（多租户隔离） */
    public function testInlineKeyAndCipherUpgrade(): void
    {
        $keyA = 'tenant-a-secret-key-1234567890';
        $keyB = 'tenant-b-secret-key-1234567890';

        $ctA = Encryption::encrypt(['tenant' => 'A', 'text' => '中文内容'], $keyA);
        $this->assertStringStartsWith('v1.', $ctA);
        $this->assertSame(['tenant' => 'A', 'text' => '中文内容'], Encryption::decrypt($ctA, $keyA));
        $this->assertFalse(Encryption::decrypt($ctA, $keyB));
        $this->assertFalse(Encryption::decrypt($ctA . 'A', $keyA));

        // 升级 Encryption 算法为 v2. (CBC) 与 v3. (GCM)，既解密旧密文又不影响 Crypto 基类算法
        Encryption::setCipher('aes-256-cbc', 'v2.');
        $ctV2 = Encryption::encrypt(['tenant' => 'A', 'ver' => 2], $keyA);
        $this->assertStringStartsWith('v2.', $ctV2);
        $this->assertSame(['tenant' => 'A', 'ver' => 2], Encryption::decrypt($ctV2, $keyA));
        $this->assertSame(['tenant' => 'A', 'text' => '中文内容'], Encryption::decrypt($ctA, $keyA));
        $this->assertSame('aes-256-gcm', Crypto::getCipher());

        Encryption::setCipher('aes-128-gcm', 'v3.');
        $ctV3 = Encryption::encrypt(['tenant' => 'A', 'ver' => 3], $keyA);
        $this->assertStringStartsWith('v3.', $ctV3);
        $this->assertSame(['tenant' => 'A', 'ver' => 3], Encryption::decrypt($ctV3, $keyA));
        $this->assertSame(['tenant' => 'A', 'ver' => 2], Encryption::decrypt($ctV2, $keyA));
        $this->assertSame(['tenant' => 'A', 'text' => '中文内容'], Encryption::decrypt($ctA, $keyA));
    }

    /** 测试解密非法密文返回 false，非法密钥/算法抛出异常 */
    public function testInvalidInputsAndErrors(): void
    {
        $this->assertFalse(Encryption::decrypt(''));
        $this->assertFalse(Encryption::decrypt('not-valid-ciphertext!!!'));
        $this->assertFalse(Encryption::decrypt('v1.' . url_safe_encode('short')));

        try {
            Encryption::encrypt('abc', 'short');
            $this->fail('过短密钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        Encryption::setCipher('invalid-cipher-name');
    }
}
