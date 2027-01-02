<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Jwt 加密令牌签发与校验单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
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
        unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);
        putenv('APP_KEY');
        $this->resetKeys();
        Jwt::setKey('global-jwt-secret-key-32-bytes!!');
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
        $this->assertSame('global-jwt-secret-key-32-bytes!!', Jwt::getKey());

        // Jwt::setKey / reset 与 Crypto 的密钥及 IV/Tag 配置完全独立
        $cryptoIv = random_bytes(12);
        $cryptoTag = random_bytes(16);
        Crypto::setKey('other-global-crypto-key-32bytes!');
        Crypto::setIv($cryptoIv);
        Crypto::setTag($cryptoTag);
        $this->assertSame('global-jwt-secret-key-32-bytes!!', Jwt::getKey());
        $this->assertSame('other-global-crypto-key-32bytes!', Crypto::getKey());
        Jwt::reset();
        $this->assertSame('other-global-crypto-key-32bytes!', Crypto::getKey());
        $this->assertSame($cryptoIv, Crypto::getIv());
        $this->assertSame($cryptoTag, Crypto::getTag());
        $this->assertSame('', Jwt::getKey());
        Jwt::setKey('global-jwt-secret-key-32-bytes!!');

        $user = ['id' => 88, 'name' => 'Alice'];
        $auth = ['role' => 'admin', 'perms' => ['read', 'write']];
        $res = Jwt::getToken($user, $auth, 120);

        $this->assertSame('Bearer', $res['type']);
        $this->assertSame(39, strlen($res['uuid']));
        $this->assertGreaterThan(time(), $res['exp']);

        $token = $res['token'];
        $this->assertTrue(Jwt::verify($token));

        // 校验并解析令牌载荷 Jwt::parse()
        $parsed = Jwt::parse($token);
        $this->assertSame($user, $parsed['user']);
        $this->assertSame($res['uuid'], $parsed['uuid']);
        $this->assertSame($auth, $parsed['auth']);
        $this->assertSame($res['iat'], $parsed['iat']);
        $this->assertSame($res['exp'], $parsed['exp']);

        $raw = Jwt::getTokenData($token);
        $this->assertSame('xy-jx', $raw['iss']);
        $this->assertSame($user, $raw['user']);

        // 兼容调用方已自行去除 Bearer 的纯 token（含首尾空白/引号）及未去除 Bearer 的各类格式
        $this->assertTrue(Jwt::verify('  ' . $token . '  '));
        $this->assertSame($user, Jwt::parse('"' . $token . '"')['user']);
        $this->assertTrue(Jwt::verify('Bearer ' . $token));
        $this->assertTrue(Jwt::verify("  bearer\t" . $token . "  "));
        $this->assertTrue(Jwt::verify('Bearer: ' . $token));
        $this->assertTrue(Jwt::verify('"Bearer ' . $token . '"'));
        $this->assertTrue(Jwt::verify(', Bearer ' . $token));
        $this->assertTrue(Jwt::verify('Bearer ' . $token . ', Bearer ' . $token));
        $this->assertSame($user, Jwt::parse('BEARER ' . $token)['user']);
        $this->assertSame('xy-jx', Jwt::getTokenData('Bearer ' . $token)['iss']);
        $this->assertFalse(Jwt::verify('Bearer' . $token));
        $this->assertFalse(Jwt::verify('Bearer '));
        $this->assertSame([], Jwt::parse('Bearer '));
    }

    /** 测试过期令牌与篡改令牌拦截 */
    public function testExpiredAndTamperedTokens(): void
    {
        $expired = Jwt::getToken(['id' => 1], [], -10)['token'];
        $this->assertFalse(Jwt::verify($expired));
        $this->assertSame([], Jwt::parse($expired));
        $this->assertSame(['id' => 1], Jwt::getTokenData($expired)['user']);

        $valid = Jwt::getToken(['id' => 2])['token'];
        $tampered = substr($valid, 0, -2) . 'ZZ';
        $this->assertFalse(Jwt::verify($tampered));
        $this->assertSame([], Jwt::getTokenData($tampered));
        $this->assertFalse(Jwt::verify(''));
        $this->assertSame([], Jwt::getTokenData('   '));
    }

    /** 测试直接传入 32 字节密钥字符串或配置数组（多租户隔离，无跨类密钥回退） */
    public function testInlineConfigIsolation(): void
    {
        // 即使设置了 Crypto::setKey，Jwt 未单独配置时也不隐式跨类回退
        Crypto::setKey('crypto-only-global-key-32bytes!!');
        Jwt::setKey('');
        $jwtKey = random_bytes(32);
        $resSimple = Jwt::getToken(['uid' => 9], [], 60, $jwtKey);
        $this->assertTrue(Jwt::verify($resSimple['token'], $jwtKey));
        Jwt::setKey(random_bytes(32));
        $this->assertFalse(Jwt::verify($resSimple['token']));
        $parsedSimple = Jwt::parse($resSimple['token'], $jwtKey);
        $this->assertSame(['uid' => 9], $parsedSimple['user']);
        $this->assertSame($resSimple['uuid'], $parsedSimple['uuid']);

        // 传配置数组（自定义 iss / aud / type / expires）
        $cfg1 = ['key' => 'tenant-1-jwt-secret-key-32bytes!', 'iss' => 't1', 'aud' => 'app1', 'type' => 'Custom', 'expires' => 7200];
        $cfg2 = ['key' => 'tenant-2-jwt-secret-key-32bytes!', 'iss' => 't2', 'aud' => 'app2'];
        $cfgWrongIss = ['key' => 'tenant-1-jwt-secret-key-32bytes!', 'iss' => 'other', 'aud' => 'app1'];

        $res1 = Jwt::getToken(['tenant' => 1], ['scope' => 'all'], 0, $cfg1);
        $res2 = Jwt::getToken(['tenant' => 2], [], 0, $cfg2);

        $this->assertSame('Custom', $res1['type']);
        $this->assertTrue(Jwt::verify($res1['token'], $cfg1));
        $this->assertFalse(Jwt::verify($res1['token'], $cfgWrongIss));
        $this->assertFalse(Jwt::verify($res1['token'], $cfg2));
        $this->assertTrue(Jwt::verify($res2['token'], $cfg2));
        $this->assertSame(7200, $res1['exp'] - $res1['iat']);
    }

    /** 测试未配置密钥时不隐式读 APP_KEY，非法空令牌返回 false/[] */
    public function testMissingKeyAndEmptyToken(): void
    {
        $this->resetKeys();
        $_ENV['APP_KEY'] = str_repeat('E', 32);
        $this->assertFalse(Jwt::verify(''));
        $this->assertSame([], Jwt::parse(''));
        unset($_ENV['APP_KEY']);

        $this->expectException(\SodiumException::class);
        Jwt::getToken(['id' => 1]);
    }
}
