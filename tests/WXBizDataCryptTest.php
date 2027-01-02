<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  WXBizDataCrypt 微信小程序解密单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\WXBizDataCrypt;

/**
 * WXBizDataCrypt 类单元测试
 */
class WXBizDataCryptTest extends TestCase
{
    /** @var string 测试 AppID */
    private $appid = 'wx1234567890abcdef';

    /** @var string 16 字节随机 AES 密钥（Base64） */
    private $sessionKey;

    /** @var string 16 字节随机 IV（Base64） */
    private $iv;

    /** @var string 模拟微信前端加密密文（Base64） */
    private $encryptedData;

    /** 构造标准 AES-128-CBC 加密测试数据 */
    protected function setUp(): void
    {
        $rawKey = random_bytes(16);
        $rawIv = random_bytes(16);
        $this->sessionKey = base64_encode($rawKey);
        $this->iv = base64_encode($rawIv);

        $payload = json_encode([
            'openId'    => 'oABC123456789',
            'nickName'  => '小明',
            'language'  => 'zh_CN',
            'watermark' => ['appid' => $this->appid, 'timestamp' => 1700000000],
        ], JSON_UNESCAPED_UNICODE);
        $cipher = openssl_encrypt($payload, 'AES-128-CBC', $rawKey, OPENSSL_RAW_DATA, $rawIv);
        $this->encryptedData = base64_encode((string)$cipher);
    }

    /** 测试一行静态解密返回用户数组（且不受 Crypto 静态 cipher/IV/Tag 干扰、不修改全局状态） */
    public function testDecryptSuccess(): void
    {
        Crypto::setCipher('aes-256-cbc');
        Crypto::setIv(random_bytes(12));
        Crypto::setTag(random_bytes(16));
        try {
            $data = WXBizDataCrypt::decrypt($this->appid, $this->sessionKey, $this->encryptedData, $this->iv);
            $this->assertSame('小明', $data['nickName']);
            $this->assertSame($this->appid, $data['watermark']['appid']);
            $this->assertSame('aes-256-cbc', Crypto::getCipher());
        } finally {
            Crypto::reset();
        }
    }

    /** 测试各类错误抛出对应错误码的 RuntimeException */
    public function testErrorCodesThrownAsException(): void
    {
        try {
            WXBizDataCrypt::decrypt($this->appid, base64_encode('short'), $this->encryptedData, $this->iv);
            $this->fail('无效 sessionKey 应抛出 -41001');
        } catch (RuntimeException $e) {
            $this->assertSame(-41001, $e->getCode());
        }

        try {
            WXBizDataCrypt::decrypt($this->appid, $this->sessionKey, $this->encryptedData, base64_encode('short'));
            $this->fail('无效 iv 应抛出 -41002');
        } catch (RuntimeException $e) {
            $this->assertSame(-41002, $e->getCode());
        }

        try {
            WXBizDataCrypt::decrypt($this->appid, $this->sessionKey, '!!!bad!!!', $this->iv);
            $this->fail('损坏密文应抛出 -41003');
        } catch (RuntimeException $e) {
            $this->assertSame(-41003, $e->getCode());
        }

        $this->expectException(RuntimeException::class);
        try {
            WXBizDataCrypt::decrypt('wxwrongappid000000', $this->sessionKey, $this->encryptedData, $this->iv);
        } catch (RuntimeException $e) {
            $this->assertSame(-41003, $e->getCode());
            throw $e;
        }
    }
}
