<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Crypto 基类（密钥隔离、版本前缀对称升级与 Sodium AEAD）单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Encryption;
use xy_jx\Utils\Jwt;

/**
 * Crypto 类单元测试
 */
class CryptoTest extends TestCase
{
    /** @var array<string, array{0: mixed, 1: mixed, 2: string|false}> 备份环境变量 */
    private $envBackup = [];

    /** 清理环境变量与静态密钥，确保用例独立 */
    protected function setUp(): void
    {
        foreach (['APP_KEY', 'ENCRYPTION_KEY', 'JWT_SECRET_KEY'] as $k) {
            $this->envBackup[$k] = [$_ENV[$k] ?? null, $_SERVER[$k] ?? null, getenv($k)];
            unset($_ENV[$k], $_SERVER[$k]);
            putenv($k);
        }
        $this->resetCryptoState();
    }

    /** 恢复环境变量与静态状态 */
    protected function tearDown(): void
    {
        $this->resetCryptoState();
        foreach ($this->envBackup as $k => [$envVal, $srvVal, $putVal]) {
            if ($envVal !== null) {
                $_ENV[$k] = $envVal;
            } else {
                unset($_ENV[$k]);
            }
            if ($srvVal !== null) {
                $_SERVER[$k] = $srvVal;
            } else {
                unset($_SERVER[$k]);
            }
            putenv($putVal === false ? $k : $k . '=' . $putVal);
        }
    }

    /** 重置 Crypto、Captcha 及子类静态属性 */
    private function resetCryptoState(): void
    {
        Crypto::reset();
        Encryption::reset();
        Jwt::reset();
        \xy_jx\Utils\Captcha::reset();
    }

    /** 测试密钥生成、设置、清空、读取与子类密钥隔离 */
    public function testKeyLifecycleAndSubclassIsolation(): void
    {
        $key = Crypto::generateKey();
        $this->assertSame(64, strlen($key));
        $this->assertTrue(ctype_xdigit($key));
        // 过短字节参数自动抬升至 MIN_KEY_LEN (16 字节 / 32 hex 字符)
        $this->assertSame(32, strlen(Crypto::generateKey(8)));
        $this->assertSame(48, strlen(Crypto::generateKey(24)));

        Crypto::setKey($key);
        $this->assertSame($key, Crypto::getKey());
        $this->assertSame($key, Encryption::getKey());
        $this->assertSame($key, Jwt::getKey());

        // 子类独立设置密钥不影响其他子类与基类
        $encKey = Crypto::generateKey(24);
        $jwtKey = Crypto::generateKey(20);
        Encryption::setKey($encKey);
        Jwt::setKey($jwtKey);

        $this->assertSame($encKey, Encryption::getKey());
        $this->assertSame($jwtKey, Jwt::getKey());
        $this->assertSame($key, Crypto::getKey());

        // 清空子类密钥自动回退至全局 Crypto 密钥
        Encryption::setKey('');
        $this->assertSame($key, Encryption::getKey());

        // 局部覆盖密钥优先级最高
        $override = 'inline-override-secret-16b';
        $this->assertSame($override, Encryption::getKey($override));
        $this->assertSame($override, Crypto::getKey($override));
    }

    /** 测试未配置密钥抛出含类名的 RuntimeException、过短密钥抛出 InvalidArgumentException 及 isConfigured() */
    public function testMissingAndShortKeyExceptions(): void
    {
        $this->assertFalse(Crypto::isConfigured());
        $this->assertFalse(Encryption::isConfigured());
        $this->assertFalse(Jwt::isConfigured());

        try {
            Crypto::getKey();
            $this->fail('未配置密钥应抛出 RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(Crypto::class, $e->getMessage());
        }

        try {
            Jwt::getKey();
            $this->fail('Jwt 未配置密钥应抛出 RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(Jwt::class, $e->getMessage());
        }

        try {
            Crypto::setKey('too-short');
            $this->fail('过短密钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        Crypto::setKey('valid-key-16-bytes!');
        $this->assertTrue(Crypto::isConfigured());
        $this->assertTrue(Encryption::isConfigured());
        $this->assertTrue(Jwt::isConfigured());

        Crypto::setKey('');
        $this->expectException(InvalidArgumentException::class);
        Crypto::getKey('still-short');
    }

    /** 测试环境变量 APP_KEY 回退（$_ENV、空 $_ENV 回退 $_SERVER、空 $_SERVER 回退 putenv） */
    public function testEnvironmentKeyFallback(): void
    {
        $_ENV['APP_KEY'] = 'env-array-app-key-16-bytes!!';
        $this->assertSame('env-array-app-key-16-bytes!!', Crypto::getKey());

        $_ENV['APP_KEY'] = '';
        $_SERVER['APP_KEY'] = 'env-server-app-key-16-bytes!';
        $this->assertSame('env-server-app-key-16-bytes!', Crypto::getKey());
        $this->assertSame('env-server-app-key-16-bytes!', Encryption::getKey());
        $this->assertSame('env-server-app-key-16-bytes!', Jwt::getKey());

        unset($_SERVER['APP_KEY']);
        putenv('APP_KEY=env-getenv-app-key-16-bytes!');
        $this->assertSame('env-getenv-app-key-16-bytes!', Crypto::getKey());
    }

    /** 测试 reset() 仅重置当前类的密钥与算法配置，不影响其他类 */
    public function testResetIsolatesPerClassState(): void
    {
        $globalKey = 'global-master-key-1234567890';
        $encKey = 'enc-specific-key-1234567890!';
        Crypto::setKey($globalKey);
        Encryption::setKey($encKey);
        Encryption::setCipher('aes-256-cbc', 'v2.');

        Encryption::reset();
        $this->assertSame($globalKey, Encryption::getKey());
        $this->assertSame('v1.', substr(Encryption::encrypt('ok'), 0, 3));
        $this->assertSame('aes-256-gcm', Encryption::getCipher());

        Crypto::reset();
        $this->expectException(RuntimeException::class);
        Crypto::getKey();
    }

    /** 测试对称加解密默认 v1. 前缀及 GCM/CBC 多版本平滑升级 */
    public function testSymmetricEncryptDecryptAndVersionUpgrade(): void
    {
        Crypto::setKey('master-secret-key-32-bytes-long!!');

        $v1Str = Crypto::encrypt('你好，世界');
        $this->assertStringStartsWith('v1.', $v1Str);
        $this->assertSame('你好，世界', Crypto::decrypt($v1Str));

        $arr = ['id' => 7, 'name' => '张三', 'ok' => true];
        $v1Arr = Crypto::encrypt($arr);
        $this->assertStringStartsWith('v1.', $v1Arr);
        $this->assertSame($arr, Crypto::decrypt($v1Arr));

        // 升级至 v2. (aes-256-cbc + HMAC-SHA256)，旧 v1. 密文仍可正常解密
        Crypto::setCipher('aes-256-cbc', 'v2.');
        $this->assertSame('aes-256-cbc', Crypto::getCipher());
        $this->assertSame('aes-256-gcm', Crypto::getCipher('v1.'));
        $this->assertSame('aes-256-cbc', Crypto::getCipher('v2.'));

        $v2Arr = Crypto::encrypt($arr);
        $this->assertStringStartsWith('v2.', $v2Arr);
        $this->assertSame($arr, Crypto::decrypt($v2Arr));
        $this->assertSame($arr, Crypto::decrypt($v1Arr));

        // 升级至 v3. (aes-128-gcm)，旧 v1. / v2. 仍可全部解密
        Crypto::setCipher('aes-128-gcm', 'v3.');
        $v3Arr = Crypto::encrypt($arr);
        $this->assertStringStartsWith('v3.', $v3Arr);
        $this->assertSame($arr, Crypto::decrypt($v3Arr));
        $this->assertSame($arr, Crypto::decrypt($v2Arr));
        $this->assertSame($arr, Crypto::decrypt($v1Arr));

        // 不传第二参数沿用当前前缀 v3.；传空串去除前缀
        Crypto::setCipher('aes-128-gcm');
        $this->assertSame('aes-128-gcm', Crypto::getCipher('v3.'));
        $this->assertSame($arr, Crypto::decrypt(Crypto::encrypt($arr)));

        // 短前缀与长前缀共存时按前缀长度降序优先匹配长前缀
        Crypto::setCipher('aes-256-gcm', 'v');
        $shortPref = Crypto::encrypt('short-prefix');
        $this->assertStringStartsWith('v', $shortPref);
        $this->assertSame('short-prefix', Crypto::decrypt($shortPref));
        $this->assertSame($arr, Crypto::decrypt($v2Arr));
        $this->assertSame($arr, Crypto::decrypt($v1Arr));

        // 传空串去除前缀（独立状态避免与单字符短前缀冲突）
        Crypto::reset();
        Crypto::setKey('master-secret-key-32-bytes-long!!');
        Crypto::setCipher('aes-256-gcm', '');
        $noPrefix = Crypto::encrypt('plain-prefix-removed');
        $this->assertStringStartsNotWith('v1.', $noPrefix);
        $this->assertSame('plain-prefix-removed', Crypto::decrypt($noPrefix));

        // 篡改密文与错误密钥返回 false
        $this->assertFalse(Crypto::decrypt($v1Arr . 'A'));
        $this->assertFalse(Crypto::decrypt($v2Arr . 'A'));
        $this->assertFalse(Crypto::decrypt('v2.' . url_safe_encode('short')));
        $this->assertFalse(Crypto::decrypt($v1Arr, 'wrong-secret-key-1234567890'));
        $this->assertFalse(Crypto::decrypt(''));
        $this->assertFalse(Crypto::decrypt('v1.!!!invalid!!!'));
    }

    /** 测试非法算法抛出 InvalidArgumentException */
    public function testInvalidCipherThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Crypto::setCipher('not-a-real-cipher');
    }

    /** 测试 Sodium AEAD seal / open 默认 s1. 前缀、平滑升级与无前缀存量令牌兼容 */
    public function testSealAndOpenSodiumAead(): void
    {
        Crypto::setKey('master-secret-key-32-bytes-long!!');
        $this->assertSame('xchacha20-poly1305-ietf', Crypto::getAead());
        $this->assertSame('xchacha20-poly1305-ietf', Crypto::getAead('s1.'));

        $strToken = Crypto::seal('你好，Sodium AEAD');
        $this->assertStringStartsWith('s1.', $strToken);
        $this->assertSame('你好，Sodium AEAD', Crypto::open($strToken));

        // 兼容 1.0.0 无前缀存量令牌
        $legacyToken = substr($strToken, 3);
        $this->assertSame('你好，Sodium AEAD', Crypto::open($legacyToken));

        $arr = ['id' => 7, 'role' => 'admin', 'tags' => ['a', 'b']];
        // 构造 1.0.0 无前缀存量令牌
        Crypto::setAead('xchacha20-poly1305-ietf', '');
        $legacyArrToken = Crypto::seal($arr);
        $this->assertStringStartsNotWith('s1.', $legacyArrToken);
        $this->assertSame($arr, Crypto::open($legacyArrToken));

        // 升级回 s1. 并平滑切换至 s2. (chacha20-poly1305-ietf)，旧 s1. 与无前缀存量令牌均可解密
        Crypto::setAead('xchacha20-poly1305-ietf', 's1.');
        $arrToken = Crypto::seal($arr);
        $this->assertStringStartsWith('s1.', $arrToken);

        Crypto::setAead('chacha20-poly1305-ietf', 's2.');
        $this->assertSame('chacha20-poly1305-ietf', Crypto::getAead());
        $this->assertSame('chacha20-poly1305-ietf', Crypto::getAead('s2.'));
        $s2Token = Crypto::seal($arr);
        $this->assertStringStartsWith('s2.', $s2Token);
        $this->assertSame($arr, Crypto::open($s2Token));
        $this->assertSame($arr, Crypto::open($arrToken));
        $this->assertSame($arr, Crypto::open($legacyArrToken));

        // 非法 AEAD 算法拦截
        try {
            Crypto::setAead('invalid-aead');
            $this->fail('非法 AEAD 算法应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 跨类 AAD 隔离：Jwt 无法直接打开 Crypto::seal 的令牌
        $this->assertFalse(Jwt::open($arrToken));

        // 局部覆盖密钥
        $customKey = 'inline-sodium-aead-key-16b';
        $scoped = Crypto::seal('scoped', $customKey);
        $this->assertSame('scoped', Crypto::open($scoped, $customKey));
        $this->assertFalse(Crypto::open($scoped));

        // 篡改与非法令牌拦截
        $tampered = substr($strToken, 0, -1) . ($strToken[-1] === 'A' ? 'B' : 'A');
        $this->assertFalse(Crypto::open($tampered));
        $this->assertFalse(Crypto::open(''));
        $this->assertFalse(Crypto::open('!!!bad!!!'));
        $this->assertFalse(Crypto::open(url_safe_encode('tiny')));
    }
}
