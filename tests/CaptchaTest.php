<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Captcha 无 GD 纯 PHP 验证码单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Captcha;
use xy_jx\Utils\Crypto;

/**
 * Captcha 类单元测试
 */
class CaptchaTest extends TestCase
{
    /** 初始化独立密钥 */
    protected function setUp(): void
    {
        Crypto::reset();
        Captcha::reset();
        Captcha::setKey('captcha-unit-test-key-32-bytes!!');
    }

    /** 清理静态密钥 */
    protected function tearDown(): void
    {
        Captcha::reset();
        Crypto::reset();
    }

    /** 校验 PNG Data URI 结构与尺寸 */
    private function assertValidPngDataUri(string $dataUri, int $expectedMinW, int $expectedMinH): array
    {
        $this->assertStringStartsWith('data:image/png;base64,', $dataUri);
        $bin = base64_decode(substr($dataUri, 22), true);
        $this->assertIsString($bin);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($bin, 0, 8));
        $this->assertSame('IHDR', substr($bin, 12, 4));
        $dims = unpack('Nw/Nh', substr($bin, 16, 8));
        $this->assertGreaterThanOrEqual($expectedMinW, $dims['w']);
        $this->assertGreaterThanOrEqual($expectedMinH, $dims['h']);
        $this->assertStringContainsString('IEND', substr($bin, -16));

        return $dims;
    }

    /** 测试默认字母数字验证码生成、Data URI 与校验 */
    public function testDefaultCreateAndCheck(): void
    {
        $res = Captcha::create();

        $this->assertSame(4, strlen($res['code']));
        $this->assertNotEmpty($res['key']);
        $this->assertValidPngDataUri($res['img'], 96, 36);

        $this->assertTrue(Captcha::check(strtoupper($res['code']), $res['key']));
        $this->assertTrue(Captcha::check('  ' . $res['code'] . '  ', $res['key']));
        $this->assertFalse(Captcha::check('wrong', $res['key']));
        $this->assertFalse(Captcha::check($res['code'], $res['key'] . 'A'));
        $this->assertFalse(Captcha::check('', $res['key']));
        $this->assertFalse(Captcha::check($res['code'], ''));
    }

    /** 测试算术模式、自定义长度、固定 code、永不过期与纯 Base64 输出选项 */
    public function testMathLengthFixedCodeAndRawBase64(): void
    {
        $mathCfg = ['math' => true];
        $m = Captcha::create($mathCfg);
        $this->assertMatchesRegularExpression('/^\d+$/', $m['code']);
        $this->assertTrue(Captcha::check($m['code'], $m['key'], $mathCfg));

        $lenCfg = ['length' => 6, 'expire' => 0];
        $lenRes = Captcha::create($lenCfg);
        $this->assertSame(6, strlen($lenRes['code']));
        $this->assertTrue(Captcha::check($lenRes['code'], $lenRes['key']));

        // 测试/联用固定验证码 code 选项
        $fixedRes = Captcha::create(['code' => 'Xy7K']);
        $this->assertSame('xy7k', $fixedRes['code']);
        $this->assertTrue(Captcha::check('XY7K', $fixedRes['key']));

        // dataUri => false 输出纯 Base64 PNG
        $rawCfg = ['dataUri' => false];
        $raw = Captcha::create($rawCfg);
        $this->assertStringStartsNotWith('data:image/png;base64,', $raw['img']);
        $bin = base64_decode($raw['img'], true);
        $this->assertIsString($bin);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($bin, 0, 8));
        $this->assertTrue(Captcha::check($raw['code'], $raw['key'], $rawCfg));
    }

    /** 测试独立密钥隔离（不回退 Crypto、不读 APP_KEY）、局部 secretKey 与防跨类伪造 */
    public function testIndependentKeyDomainSeparationAndErrors(): void
    {
        // 独立 Captcha::setKey 与 Crypto 完全隔离
        Crypto::setKey('crypto-only-secret-key-32bytes!!');
        Captcha::setKey(str_pad('captcha-only-key', 32, '!'));
        $this->assertSame('crypto-only-secret-key-32bytes!!', Crypto::getKey());

        $resOwn = Captcha::create(['code' => '2468']);
        $this->assertTrue(Captcha::check('2468', $resOwn['key']));
        $this->assertFalse(Captcha::check('2468', $resOwn['key'], ['secretKey' => str_pad('other-captcha-key', 32, '!')]));

        // Captcha::reset() 后不会隐式回退 Crypto::setKey()，也不隐式读 APP_KEY
        Captcha::reset();
        $_ENV['APP_KEY'] = str_repeat('E', 32);
        try {
            Captcha::create();
            $this->fail('Captcha 未配置密钥时不应回退 Crypto 或 APP_KEY，应抛出 SodiumException');
        } catch (\SodiumException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        try {
            Captcha::check('2468', $resOwn['key']);
            $this->fail('Captcha::check 未配置密钥时也不应回退 Crypto 或 APP_KEY，应抛出 SodiumException');
        } catch (\SodiumException $e) {
            $this->assertNotEmpty($e->getMessage());
        } finally {
            unset($_ENV['APP_KEY']);
        }

        // 局部 secretKey 独立生效
        $cfg1 = ['secretKey' => str_pad('custom-captcha-key', 32, '!'), 'expire' => 60];
        $cfg2 = ['secretKey' => str_pad('other-captcha-key', 32, '!')];
        $res = Captcha::create($cfg1);
        $this->assertTrue(Captcha::check($res['code'], $res['key'], $cfg1));
        $this->assertFalse(Captcha::check($res['code'], $res['key'], $cfg2));
        $this->assertFalse(Captcha::check('1234', password_hash('1234', PASSWORD_BCRYPT, ['cost' => 4]), $cfg1));

        // 普通 Crypto::seal 签发的纯字符串或非 captcha 类型不可冒充验证码令牌
        Crypto::setKey($cfg1['secretKey']);
        $this->assertFalse(Captcha::check('2468', Crypto::seal('2468'), $cfg1));
        $this->assertFalse(Captcha::check('2468', Crypto::seal(['t' => 'other', 'c' => '2468', 'e' => time() + 60]), $cfg1));

        // 过期验证码拒绝；缺失 e 键不触发 PHP 8 Undefined array key 警告
        $expiredKey = Crypto::seal(['t' => 'captcha', 'c' => '2468', 'e' => time() - 5], $cfg1['secretKey']);
        $this->assertFalse(Captcha::check('2468', $expiredKey, $cfg1));

        $noExpireKey = Crypto::seal(['t' => 'captcha', 'c' => '2468'], $cfg1['secretKey']);
        $this->assertTrue(Captcha::check('2468', $noExpireKey, $cfg1));
    }

    /** 测试 onVerified 防重放回调与非法回调异常 */
    public function testOnVerifiedReplayProtectionAndValidation(): void
    {
        $used = [];
        $seenCode = '';
        $replayKey = str_pad('replay-test-key', 32, '!');
        $cfg = [
            'secretKey'  => $replayKey,
            'onVerified' => function (string $key, string $code) use (&$used, &$seenCode): bool {
                $seenCode = $code;
                if (isset($used[$key])) {
                    return false;
                }
                $used[$key] = true;
                return true;
            },
        ];

        $res = Captcha::create(['secretKey' => $replayKey, 'code' => 'Xy7K']);
        $this->assertTrue(Captcha::check(strtoupper($res['code']), $res['key'], $cfg));
        $this->assertSame('xy7k', $seenCode);
        $this->assertFalse(Captcha::check($res['code'], $res['key'], $cfg));

        $this->expectException(InvalidArgumentException::class);
        Captcha::check('1234', 'anykey', ['secretKey' => $replayKey, 'onVerified' => 'not_a_callable_function_xyz']);
    }
}
