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
    /** 初始化默认全局密钥 */
    protected function setUp(): void
    {
        Crypto::setKey('captcha-unit-test-key-1234567890');
    }

    /** 清理全局密钥 */
    protected function tearDown(): void
    {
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

    /** 测试算术模式、自定义长度、永不过期与纯 Base64 输出选项 */
    public function testMathLengthAndRawBase64(): void
    {
        $mathCfg = ['math' => true];
        $m = Captcha::create($mathCfg);
        $this->assertMatchesRegularExpression('/^\d+$/', $m['code']);
        $this->assertTrue(Captcha::check($m['code'], $m['key'], $mathCfg));

        $lenCfg = ['length' => 6, 'expire' => 0];
        $lenRes = Captcha::create($lenCfg);
        $this->assertSame(6, strlen($lenRes['code']));
        $this->assertTrue(Captcha::check($lenRes['code'], $lenRes['key']));

        // dataUri => false 输出纯 Base64 PNG
        $rawCfg = ['dataUri' => false];
        $raw = Captcha::create($rawCfg);
        $this->assertStringStartsNotWith('data:image/png;base64,', $raw['img']);
        $bin = base64_decode($raw['img'], true);
        $this->assertIsString($bin);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($bin, 0, 8));
        $this->assertTrue(Captcha::check($raw['code'], $raw['key'], $rawCfg));
    }

    /** 测试独立 secretKey 隔离、防跨类伪造与过期拒绝 */
    public function testSecretKeyIsolationDomainSeparationAndExpiry(): void
    {
        $cfg1 = ['secretKey' => 'custom-captcha-secret-key-1234', 'expire' => 60];
        $cfg2 = ['secretKey' => 'other-captcha-secret-key-5678'];

        $res = Captcha::create($cfg1);
        $this->assertTrue(Captcha::check($res['code'], $res['key'], $cfg1));
        $this->assertFalse(Captcha::check($res['code'], $res['key'], $cfg2));
        $this->assertFalse(Captcha::check($res['code'], $res['key']));

        // 普通 Crypto::seal 签发的纯字符串或非 captcha 类型不可冒充验证码令牌
        $this->assertFalse(Captcha::check('2468', Crypto::seal('2468')));
        $this->assertFalse(Captcha::check('2468', Crypto::seal(['t' => 'other', 'c' => '2468', 'e' => time() + 60])));

        // 过期验证码拒绝
        $expiredCfg = ['secretKey' => 'custom-captcha-secret-key-1234'];
        $expiredKey = Crypto::seal(['t' => 'captcha', 'c' => '2468', 'e' => time() - 5], $expiredCfg['secretKey']);
        $this->assertFalse(Captcha::check('2468', $expiredKey, $expiredCfg));
    }

    /** 测试 onVerified 防重放回调与非法回调异常 */
    public function testOnVerifiedReplayProtectionAndValidation(): void
    {
        $used = [];
        $seenCode = '';
        $cfg = [
            'secretKey'  => 'replay-test-key-1234567890',
            'onVerified' => function (string $key, string $code) use (&$used, &$seenCode): bool {
                $seenCode = $code;
                if (isset($used[$key])) {
                    return false;
                }
                $used[$key] = true;
                return true;
            },
        ];

        $res = Captcha::create(['secretKey' => 'replay-test-key-1234567890']);
        $this->assertTrue(Captcha::check(strtoupper($res['code']), $res['key'], $cfg));
        $this->assertSame($res['code'], $seenCode);
        $this->assertFalse(Captcha::check($res['code'], $res['key'], $cfg));

        $this->expectException(InvalidArgumentException::class);
        Captcha::check('1234', 'anykey', ['onVerified' => 'not_a_callable_function_xyz']);
    }
}
