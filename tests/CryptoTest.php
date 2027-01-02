<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Crypto 基类（密钥/IV/Tag 配置、AES-256-GCM 与第三方互通、Sodium AEAD）单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Captcha;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Encryption;
use xy_jx\Utils\Jwt;

/**
 * Crypto 类单元测试
 */
class CryptoTest extends TestCase
{
    /** 清理静态状态与环境变量 */
    protected function setUp(): void
    {
        unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);
        putenv('APP_KEY');
        $this->resetCryptoState();
    }

    /** 恢复静态状态与环境变量 */
    protected function tearDown(): void
    {
        $this->resetCryptoState();
    }

    /** 重置全部加解密类静态属性 */
    private function resetCryptoState(): void
    {
        Crypto::reset();
        Encryption::reset();
        Jwt::reset();
        Captcha::reset();
    }

    /** 测试密钥/IV/Tag 配置与各类完全隔离 */
    public function testKeyIvTagAndSubclassIsolation(): void
    {
        $key = random_bytes(32);
        $this->assertSame(32, strlen($key));
        $this->assertSame('aes-256-gcm', Crypto::getCipher());
        $this->assertSame('', Crypto::getIv());
        $this->assertSame('', Crypto::getTag());

        // 设置 Crypto 密钥/算法/IV/Tag 不隐式影响 Encryption / Jwt，也不读环境变量
        $_ENV['APP_KEY'] = str_repeat('E', 32);
        $iv = random_bytes(12);
        $tag = random_bytes(16);
        Crypto::setKey($key);
        Crypto::setCipher('aes-128-cbc');
        Crypto::setIv($iv);
        Crypto::setTag($tag);
        $this->assertSame($key, Crypto::getKey());
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
        $this->assertSame($iv, Crypto::getIv());
        $this->assertSame($tag, Crypto::getTag());
        $this->assertSame('', Encryption::getKey());
        $this->assertSame('aes-256-gcm', Encryption::getCipher());
        $this->assertSame('', Encryption::getIv());
        $this->assertSame('', Encryption::getTag());
        $this->assertSame('', Jwt::getKey());
        putenv('APP_KEY');

        // 各类独立设置密钥/算法与 IV/Tag，互不干扰
        $encKey = bin2hex(random_bytes(16));
        $jwtKey = random_bytes(32);
        $encIv = random_bytes(12);
        Encryption::setKey($encKey);
        Encryption::setCipher('aes-256-cbc');
        Encryption::setIv($encIv);
        Jwt::setKey($jwtKey);

        $this->assertSame($encKey, Encryption::getKey());
        $this->assertSame('aes-256-cbc', Encryption::getCipher());
        $this->assertSame($encIv, Encryption::getIv());
        $this->assertSame($jwtKey, Jwt::getKey());
        $this->assertSame($key, Crypto::getKey());
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
        $this->assertSame($iv, Crypto::getIv());
        $this->assertSame($tag, Crypto::getTag());

        Jwt::reset();
        $this->assertSame('', Jwt::getKey());
        $this->assertSame($key, Crypto::getKey());
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
        $this->assertSame($iv, Crypto::getIv());
        $this->assertSame($tag, Crypto::getTag());
        $this->assertSame($encKey, Encryption::getKey());
        $this->assertSame('aes-256-cbc', Encryption::getCipher());
        $this->assertSame($encIv, Encryption::getIv());
        Jwt::setKey($jwtKey);
        $this->assertSame('jwt-own-aead', Jwt::open(Jwt::seal('jwt-own-aead'), $jwtKey));

        Crypto::reset();
        $this->assertSame('', Crypto::getKey());
        $this->assertSame('aes-256-gcm', Crypto::getCipher());
        $this->assertSame('', Crypto::getIv());
        $this->assertSame('', Crypto::getTag());
    }

    /** 测试对称加解密、指定 IV/Tag 以及与第三方原始密文直接互通 */
    public function testSymmetricEncryptDecryptWithIvTagAndThirdPartyInterop(): void
    {
        $rawBinKey = random_bytes(32);
        Crypto::setKey($rawBinKey);

        // 1. 通过 setIv() 设置默认 IV，显式接收 $tag 后加解密
        $defaultIv = random_bytes(12);
        Crypto::setIv($defaultIv);

        $strTag = '';
        $str = Crypto::encrypt('你好，世界', '', '', $strTag);
        $this->assertSame(16, strlen($strTag));
        $this->assertSame('你好，世界', Crypto::decrypt($str, '', '', $strTag));

        $arr = ['id' => 7, 'name' => '张三', 'ok' => true];
        $arrTag = '';
        $ctArr = Crypto::encrypt($arr, '', '', $arrTag);
        $this->assertSame($arr, Crypto::decrypt($ctArr, '', '', $arrTag));

        // 未设置 $iv 时不自动生成，OpenSSL 报错并返回 false
        Crypto::setIv('');
        $prevHandler = set_error_handler(static function (): bool {
            return true;
        });
        try {
            $this->assertFalse(Crypto::encrypt('without-iv', $rawBinKey, '', $arrTag));
        } finally {
            restore_error_handler();
        }

        // 2. 显式传入 $iv 与 &$tag（输出原始二进制密文 + 16 字节 $tag，与原生 OpenSSL 100% 互通）
        $fixedIv = random_bytes(12);
        $fixedTag = '';
        $ctWithIv = Crypto::encrypt('fixed-iv-msg', $rawBinKey, $fixedIv, $fixedTag);
        $this->assertSame('fixed-iv-msg', Crypto::decrypt($ctWithIv, $rawBinKey, $fixedIv, $fixedTag));
        $this->assertFalse(Crypto::decrypt($ctWithIv, $rawBinKey, random_bytes(12), $fixedTag));

        $outIv = random_bytes(12);
        $outTag = '';
        $rawCt = Crypto::encrypt($arr, $rawBinKey, $outIv, $outTag);
        $this->assertSame(16, strlen($outTag));
        $this->assertSame($arr, Crypto::decrypt($rawCt, $rawBinKey, $outIv, $outTag));
        $nativePlain = (string)openssl_decrypt((string)$rawCt, 'aes-256-gcm', $rawBinKey, OPENSSL_RAW_DATA, $outIv, $outTag);
        $this->assertSame($arr, decode_data($nativePlain));

        // 3. 解密第三方标准 AES-256-GCM 原始二进制密文（传参及 setIv / setTag）
        $iv = random_bytes(12);
        $tag = '';
        $tpJson = ['order' => 'TP1001', 'amount' => 99];
        $tpCtJson = (string)openssl_encrypt(encode_data($tpJson), 'aes-256-gcm', $rawBinKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        $this->assertSame($tpJson, Crypto::decrypt($tpCtJson, $rawBinKey, $iv, $tag));

        $tpIv2 = random_bytes(12);
        $tpTag2 = '';
        $tpCtText = (string)openssl_encrypt(encode_data('plain-from-third-party'), 'aes-256-gcm', $rawBinKey, OPENSSL_RAW_DATA, $tpIv2, $tpTag2, '', 16);
        $this->assertSame('plain-from-third-party', Crypto::decrypt($tpCtText, $rawBinKey, $tpIv2, $tpTag2));

        Crypto::setIv($iv);
        Crypto::setTag($tag);
        $this->assertSame($tpJson, Crypto::decrypt($tpCtJson));

        // 篡改密文、错误 $iv / $tag 与非法输入均返回 false
        $this->assertFalse(Crypto::decrypt($tpCtJson . 'A'));
        $this->assertFalse(Crypto::decrypt($tpCtJson, $rawBinKey, $iv, random_bytes(16)));
        Crypto::reset();
        $prevHandler = set_error_handler(static function (): bool {
            return true;
        });
        try {
            $this->assertFalse(Crypto::decrypt($tpCtJson, $rawBinKey, '', $tag));
            $this->assertFalse(Crypto::decrypt($tpCtJson, $rawBinKey, $iv, ''));
            $this->assertFalse(Crypto::decrypt(''));
            $this->assertFalse(Crypto::decrypt('!!!invalid!!!'));
            $this->assertFalse(Crypto::decrypt(url_safe_encode('short')));
        } finally {
            restore_error_handler();
        }

        // 6. 通过 setCipher() 或调用参数指定非 AEAD 算法（aes-128-cbc），大小写不敏感且不修改全局算法
        $cbcKey = random_bytes(16);
        $cbcIv = random_bytes(16);
        Crypto::setKey($cbcKey);
        Crypto::setIv($cbcIv);
        Crypto::setCipher('AES-128-CBC');
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
        $cbcCt = Crypto::encrypt(['mode' => 'cbc']);
        $this->assertSame(['mode' => 'cbc'], Crypto::decrypt($cbcCt));

        $unusedTag = '';
        $cbcCt2 = Crypto::encrypt('inline-cbc', $cbcKey, $cbcIv, $unusedTag, 'AES-128-CBC');
        $this->assertSame('inline-cbc', Crypto::decrypt($cbcCt2, $cbcKey, $cbcIv, '', 'aes-128-cbc'));
        Crypto::setCipher('');
        $this->assertSame('aes-256-gcm', Crypto::getCipher());

        // 全局为空时，单次调用传入的 $cipher 不污染静态配置
        $tagAfter = '';
        $gcmCt = Crypto::encrypt('inline-gcm', $rawBinKey, $iv, $tagAfter, 'aes-256-gcm');
        $this->assertSame('aes-256-gcm', Crypto::getCipher());
        Crypto::setCipher('aes-128-cbc');
        $this->assertSame('inline-gcm', Crypto::decrypt($gcmCt, $rawBinKey, $iv, $tagAfter, 'aes-256-gcm'));
        $this->assertSame('aes-128-cbc', Crypto::getCipher());
    }

    /** 测试 Sodium AEAD seal / open、与第三方原始密钥互通、跨类 AAD 隔离及异常 */
    public function testSealAndOpenSodiumAead(): void
    {
        $rawBinKey = random_bytes(32);
        Crypto::setKey($rawBinKey);

        $strToken = Crypto::seal('你好，Sodium AEAD');
        $this->assertSame('你好，Sodium AEAD', Crypto::open($strToken));

        // 验证与标准 Sodium XChaCha20-Poly1305-IETF（直接传原始 32 字节密钥）互通
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $tpSeal = url_safe_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt('S:tp-sodium', Crypto::class, $nonce, $rawBinKey));
        $this->assertSame('tp-sodium', Crypto::open($tpSeal));

        $arr = ['id' => 7, 'role' => 'admin', 'tags' => ['a', 'b']];
        $arrToken = Crypto::seal($arr);
        $this->assertSame($arr, Crypto::open($arrToken));

        // 跨类 AAD 隔离：即使使用同一密钥，Jwt 也无法打开或验签 Crypto::seal 的令牌
        Jwt::setKey($rawBinKey);
        $this->assertSame([], Jwt::getTokenData($arrToken));
        $this->assertFalse(Jwt::verify($arrToken));

        // 局部覆盖密钥
        $customKey = random_bytes(32);
        $scoped = Crypto::seal('scoped', $customKey);
        $this->assertSame('scoped', Crypto::open($scoped, $customKey));
        $this->assertFalse(Crypto::open($scoped));

        // 篡改与非法令牌拦截
        $tampered = substr($strToken, 0, -1) . ($strToken[-1] === 'A' ? 'B' : 'A');
        $this->assertFalse(Crypto::open($tampered));
        $this->assertFalse(Crypto::open(''));
        $this->assertFalse(Crypto::open('!!!bad!!!'));
        $this->assertFalse(Crypto::open(url_safe_encode('tiny')));

        // 未配置密钥时不吞 SodiumException，交给开发者处理
        Crypto::reset();
        $this->expectException(\SodiumException::class);
        Crypto::open($strToken);
    }
}
