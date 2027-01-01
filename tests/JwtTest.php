<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Jwt 加密令牌签发与校验单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Jwt;

/**
 * Jwt 类单元测试
 */
class JwtTest extends TestCase
{
    /** 初始化独立 JWT 密钥 */
    protected function setUp(): void
    {
        $this->resetKeys();
        Jwt::setKey('global-jwt-secret-key-1234567890');
    }

    /** 清理静态密钥 */
    protected function tearDown(): void
    {
        $this->resetKeys();
    }

    /** 重置密钥状态 */
    private function resetKeys(): void
    {
        Crypto::reset();
        Jwt::reset();
    }

    /** 测试独立 Jwt::setKey、签发、校验、引用输出用户信息与原始载荷，且无 set/get 魔法方法 */
    public function testGlobalTokenLifecycle(): void
    {
        $this->assertFalse(method_exists(Jwt::class, 'set'));
        $this->assertFalse(method_exists(Jwt::class, 'get'));
        $this->assertTrue(Jwt::isConfigured());
        $this->assertSame('global-jwt-secret-key-1234567890', Jwt::getKey());

        // Jwt::setKey / setCipher / reset 与 Crypto 相互独立
        Crypto::setKey('other-global-crypto-key-16b');
        Crypto::setCipher('aes-256-cbc', 'v2.');
        Jwt::setCipher('aes-128-gcm', 'j1.');
        $this->assertSame('global-jwt-secret-key-1234567890', Jwt::getKey());
        $this->assertSame('other-global-crypto-key-16b', Crypto::getKey());
        $this->assertSame('aes-256-cbc', Crypto::getCipher());
        $this->assertSame('aes-128-gcm', Jwt::getCipher());
        Jwt::reset();
        $this->assertSame('aes-256-cbc', Crypto::getCipher());
        $this->assertSame('v2.', substr(Crypto::encrypt('ok'), 0, 3));
        Jwt::setKey('global-jwt-secret-key-1234567890');

        $user = ['id' => 88, 'name' => 'Alice'];
        $auth = ['role' => 'admin', 'perms' => ['read', 'write']];
        $res = Jwt::getToken($user, $auth, 120);

        $this->assertSame('Bearer', $res['type']);
        $this->assertSame(39, strlen($res['uuid']));
        $this->assertGreaterThan(time(), $res['exp']);

        $token = $res['token'];
        $this->assertTrue(Jwt::verify($token));

        // 新式无 by-ref 入口 Jwt::parse()
        $parsed = Jwt::parse($token);
        $this->assertSame($user, $parsed['user']);
        $this->assertSame($res['uuid'], $parsed['uuid']);
        $this->assertSame($auth, $parsed['auth']);
        $this->assertSame($res['iat'], $parsed['iat']);
        $this->assertSame($res['exp'], $parsed['exp']);

        // 原 getUser() 引用输出保持兼容
        $uuid = null;
        $outAuth = null;
        $iat = null;
        $gotUser = Jwt::getUser($token, $uuid, $outAuth, $iat);
        $this->assertSame($user, $gotUser);
        $this->assertSame($res['uuid'], $uuid);
        $this->assertSame($auth, $outAuth);
        $this->assertSame($res['iat'], $iat);

        $raw = Jwt::getTokenData($token);
        $this->assertSame('xy-jx', $raw['iss']);
        $this->assertSame($user, $raw['user']);
    }

    /** 测试过期令牌与篡改令牌拦截 */
    public function testExpiredAndTamperedTokens(): void
    {
        $expired = Jwt::getToken(['id' => 1], [], -10)['token'];
        $this->assertFalse(Jwt::verify($expired));
        $this->assertSame([], Jwt::getUser($expired));
        $this->assertSame(['id' => 1], Jwt::getTokenData($expired)['user']);

        $valid = Jwt::getToken(['id' => 2])['token'];
        $tampered = substr($valid, 0, -2) . 'ZZ';
        $this->assertFalse(Jwt::verify($tampered));
        $this->assertSame([], Jwt::getTokenData($tampered));
        $this->assertFalse(Jwt::verify(''));
        $this->assertSame([], Jwt::getTokenData('   '));
    }

    /** 测试密钥回退至 Crypto::setKey 与直接传入密钥字符串或配置数组 */
    public function testFallbackAndInlineConfigIsolation(): void
    {
        // 清空 Jwt 自身密钥，验证自动回退到全局 Crypto::setKey
        Jwt::setKey('');
        Crypto::setKey('fallback-global-crypto-key-16b');
        $fbRes = Jwt::getToken(['uid' => 100]);
        $this->assertTrue(Jwt::verify($fbRes['token']));
        $this->assertSame(['uid' => 100], Jwt::getUser($fbRes['token']));

        // 直接传字符串密钥（多租户隔离）
        $keyOnly = 'simple-inline-jwt-key-1234567890';
        $resSimple = Jwt::getToken(['uid' => 9], [], 60, $keyOnly);
        $this->assertTrue(Jwt::verify($resSimple['token'], $keyOnly));
        $this->assertFalse(Jwt::verify($resSimple['token']));
        $this->assertSame(['uid' => 9], Jwt::getUser($resSimple['token'], $u, $a, $i, $keyOnly));
        $this->assertSame($resSimple['uuid'], $u);

        // 传配置数组（自定义 iss / aud / type / expires）
        $cfg1 = ['key' => 'tenant-1-jwt-secret-1234567890', 'iss' => 't1', 'aud' => 'app1', 'type' => 'Custom', 'expires' => 7200];
        $cfg2 = ['key' => 'tenant-2-jwt-secret-1234567890', 'iss' => 't2', 'aud' => 'app2'];
        $cfgWrongIss = ['key' => 'tenant-1-jwt-secret-1234567890', 'iss' => 'other', 'aud' => 'app1'];

        $res1 = Jwt::getToken(['tenant' => 1], ['scope' => 'all'], 0, $cfg1);
        $res2 = Jwt::getToken(['tenant' => 2], [], 0, $cfg2);

        $this->assertSame('Custom', $res1['type']);
        $this->assertTrue(Jwt::verify($res1['token'], $cfg1));
        $this->assertFalse(Jwt::verify($res1['token'], $cfgWrongIss));
        $this->assertFalse(Jwt::verify($res1['token'], $cfg2));
        $this->assertTrue(Jwt::verify($res2['token'], $cfg2));
        $this->assertSame(7200, $res1['exp'] - $res1['iat']);
    }

    /** 测试非法短密钥抛出 InvalidArgumentException、未配置密钥抛出 RuntimeException */
    public function testInvalidAndMissingKeyThrows(): void
    {
        $validToken = Jwt::getToken(['id' => 1], [], 60)['token'];

        try {
            Jwt::setKey('short');
            $this->fail('过短密钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Jwt::getToken(['id' => 1], [], 60, 'short');
            $this->fail('调用时传入过短密钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Jwt::verify($validToken, 'short');
            $this->fail('verify 传入过短密钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->resetKeys();
        $this->assertFalse(Jwt::verify(''));
        $this->assertSame([], Jwt::parse(''));

        try {
            Jwt::verify($validToken);
            $this->fail('未配置密钥调用 verify 应抛出 RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(Jwt::class, $e->getMessage());
        }

        try {
            Jwt::parse($validToken);
            $this->fail('未配置密钥调用 parse 应抛出 RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(Jwt::class, $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        Jwt::getToken(['id' => 1]);
    }
}
