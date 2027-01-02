<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Encryption 对称加解密类单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Encryption;

/**
 * Encryption 类单元测试
 */
class EncryptionTest extends TestCase
{
    /** 测试独立密钥与默认空 IV/Tag 配置 */
    protected function setUp(): void
    {
        $this->resetState();
        Encryption::setKey(str_pad('global-encryption-key', 32, '!'));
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

    /** 测试全局密钥与 setIv() 下的对称加解密及自动类型还原 */
    public function testGlobalEncryptDecrypt(): void
    {
        $this->assertSame(str_pad('global-encryption-key', 32, '!'), Encryption::getKey());
        $this->assertSame('aes-256-gcm', Encryption::getCipher());
        $this->assertSame('', Encryption::getIv());
        $this->assertSame('', Encryption::getTag());

        $iv = random_bytes(12);
        Encryption::setIv($iv);

        $tagStr = '';
        $ctStr = Encryption::encrypt('对称加密测试字符串', '', '', $tagStr);
        $this->assertSame('对称加密测试字符串', Encryption::decrypt($ctStr, '', '', $tagStr));

        $payload = ['uid' => 1001, 'roles' => ['admin', 'ops'], 'nested' => ['ok' => true]];
        $tagArr = '';
        $ctArr = Encryption::encrypt($payload, '', '', $tagArr);
        $this->assertSame($payload, Encryption::decrypt($ctArr, '', '', $tagArr));
    }

    /** 测试外部 IV / Tag 传入、setIv/setTag 及与 Crypto 完全隔离 */
    public function testIvTagSupportAndConfigIsolation(): void
    {
        $keyA = 'tenant-a-secret-key-32-bytes-ok!';
        $keyB = 'tenant-b-secret-key-32-bytes-ok!';

        // 外部传入 $iv 与 $tag 加解密
        $iv = random_bytes(12);
        $tag = '';
        $rawCt = Encryption::encrypt(['tenant' => 'A', 'text' => '中文内容'], $keyA, $iv, $tag);
        $this->assertSame(16, strlen($tag));
        $this->assertSame(['tenant' => 'A', 'text' => '中文内容'], Encryption::decrypt($rawCt, $keyA, $iv, $tag));
        $this->assertFalse(Encryption::decrypt($rawCt, $keyB, $iv, $tag));
        $this->assertFalse(Encryption::decrypt($rawCt . 'A', $keyA, $iv, $tag));

        // 设置 Encryption 的 IV / Tag 不影响 Crypto
        Encryption::setIv($iv);
        Encryption::setTag($tag);
        $this->assertSame(['tenant' => 'A', 'text' => '中文内容'], Encryption::decrypt($rawCt, $keyA));
        $this->assertSame($iv, Encryption::getIv());
        $this->assertSame($tag, Encryption::getTag());
        $this->assertSame('', Crypto::getIv());
        $this->assertSame('', Crypto::getTag());

        // Encryption::reset() 清空自身配置且不影响 Crypto
        Crypto::setKey('master-crypto-key-32-bytes-long!');
        Crypto::setCipher('aes-128-cbc');
        Encryption::setCipher('aes-256-cbc');
        Encryption::reset();
        $this->assertSame('', Encryption::getKey());
        $this->assertSame('aes-256-gcm', Encryption::getCipher());
        $this->assertSame('', Encryption::getIv());
        $this->assertSame('', Encryption::getTag());
        $this->assertSame('master-crypto-key-32-bytes-long!', Crypto::getKey());
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
    }

    /** 测试解密非法密文返回 false */
    public function testInvalidInputs(): void
    {
        $iv = random_bytes(12);
        $tag = random_bytes(16);
        $this->assertFalse(Encryption::decrypt('', '', $iv, $tag));
        $this->assertFalse(Encryption::decrypt('not-valid-ciphertext!!!', '', $iv, $tag));
        $this->assertFalse(Encryption::decrypt(url_safe_encode('short'), '', $iv, $tag));
    }
}
