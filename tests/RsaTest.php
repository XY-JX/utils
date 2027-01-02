<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Rsa 混合信封加解密与密钥对单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Rsa;

/**
 * Rsa 类单元测试
 */
class RsaTest extends TestCase
{
    /** @var array{publicKey: string, privateKey: string}|null 缓存第一组测试密钥对 */
    private static $pairA;

    /** @var array{publicKey: string, privateKey: string}|null 缓存带密码第二组测试密钥对 */
    private static $pairB;

    /** 生成测试用 RSA 密钥对 */
    protected function setUp(): void
    {
        if (self::$pairA === null) {
            self::$pairA = Rsa::generateKeyPair(2048);
            self::$pairB = Rsa::generateKeyPair(2048, 'secret-pass-123');
        }
    }

    /** 测试默认与指定位宽生成 RSA 密钥对 */
    public function testDefaultAndSpecifiedBitsKeyPair(): void
    {
        $pair = Rsa::generateKeyPair(1024);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $pair['publicKey']);
        $this->assertStringContainsString('BEGIN PRIVATE KEY', $pair['privateKey']);

        $pair2048 = Rsa::generateKeyPair(2048);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $pair2048['publicKey']);
        $this->assertStringContainsString('BEGIN PRIVATE KEY', $pair2048['privateKey']);
    }

    /** 测试全局静态模式 RSA 混合信封加解密 */
    public function testGlobalEncryptDecrypt(): void
    {
        Rsa::setKeys(self::$pairA['publicKey'], self::$pairA['privateKey']);
        $data = ['order' => 'XY2026001', 'amount' => 99.5, 'note' => '中文测试'];
        $encrypted = Rsa::encrypt($data);

        $this->assertNotEmpty($encrypted);
        $this->assertStringNotContainsString('XY2026001', $encrypted);
        $this->assertSame($data, Rsa::decrypt($encrypted));

        $tampered = substr($encrypted, 0, -2) . 'AA';
        $this->assertSame([], Rsa::decrypt($tampered));
        $this->assertSame([], Rsa::decrypt(''));
        $this->assertSame([], Rsa::decrypt('!!!invalid!!!'));
        $this->assertSame([], Rsa::decrypt(url_safe_encode('short')));
    }

    /** 测试直接传入公私钥与私钥密码（多租户隔离，全局密码不泄露到局部密钥） */
    public function testInlineKeysAndPassphrase(): void
    {
        $ctA = Rsa::encrypt(['tenant' => 'A'], self::$pairA['privateKey']);
        $ctB = Rsa::encrypt(['tenant' => 'B'], self::$pairB['privateKey'], 'secret-pass-123');

        $this->assertSame(['tenant' => 'A'], Rsa::decrypt($ctA, self::$pairA['publicKey']));
        $this->assertSame(['tenant' => 'B'], Rsa::decrypt($ctB, self::$pairB['publicKey']));
        $this->assertSame([], Rsa::decrypt($ctA, self::$pairB['publicKey']));
        $this->assertSame([], Rsa::decrypt($ctB, self::$pairA['publicKey']));

        // 全局带密码私钥也可免传 passphrase 直接加解密，且不影响无密码的局部私钥
        Rsa::setKeys(self::$pairB['publicKey'], self::$pairB['privateKey'], 'secret-pass-123');
        $ctGlobal = Rsa::encrypt(['via' => 'global-passphrase']);
        $this->assertSame(['via' => 'global-passphrase'], Rsa::decrypt($ctGlobal));

        $ctInlineUnprotected = Rsa::encrypt(['via' => 'inline-no-pass'], self::$pairA['privateKey']);
        $this->assertSame(['via' => 'inline-no-pass'], Rsa::decrypt($ctInlineUnprotected, self::$pairA['publicKey']));

        // 即使修改了 Crypto::setCipher()，Rsa 信封仍固定使用 aes-256-gcm 且不改写全局算法
        \xy_jx\Utils\Crypto::setCipher('aes-128-cbc');
        try {
            $ctUnderCbc = Rsa::encrypt(['via' => 'aes-256-gcm'], self::$pairA['privateKey']);
            $this->assertSame('aes-128-cbc', \xy_jx\Utils\Crypto::getCipher());
            $this->assertSame(['via' => 'aes-256-gcm'], Rsa::decrypt($ctUnderCbc, self::$pairA['publicKey']));
            $this->assertSame('aes-128-cbc', \xy_jx\Utils\Crypto::getCipher());
        } finally {
            \xy_jx\Utils\Crypto::reset();
        }
    }

    /** 测试从 PEM 文件路径加载公私钥 */
    public function testLoadKeysFromFilePath(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xy_rsa_test_' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $pubFile = $dir . DIRECTORY_SEPARATOR . 'pub.pem';
        $priFile = $dir . DIRECTORY_SEPARATOR . 'pri.pem';

        try {
            file_put_contents($pubFile, self::$pairA['publicKey']);
            file_put_contents($priFile, self::$pairA['privateKey']);

            $ct = Rsa::encrypt(['from' => 'file'], $priFile);
            $this->assertSame(['from' => 'file'], Rsa::decrypt($ct, $pubFile));

            Rsa::setKeys($pubFile, $priFile);
            $ct2 = Rsa::encrypt(['via' => 'global-file']);
            $this->assertSame(['via' => 'global-file'], Rsa::decrypt($ct2));
        } finally {
            @unlink($pubFile);
            @unlink($priFile);
            @rmdir($dir);
        }
    }

    /** 测试错误密码、无效 PEM、无效路径、双空串清空与未初始化异常拦截 */
    public function testErrorHandling(): void
    {
        try {
            Rsa::encrypt(['a' => 1], self::$pairB['privateKey'], 'wrong-passphrase');
            $this->fail('私钥密码错误时应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('密码错误', $e->getMessage());
        }

        try {
            Rsa::encrypt(['a' => 1], '-----BEGIN PRIVATE KEY-----invalid');
            $this->fail('非法 PEM 私钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Rsa::decrypt('anything', '-----BEGIN PUBLIC KEY-----invalid');
            $this->fail('非法 PEM 公钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            Rsa::encrypt(['a' => 1], '/non/existent/pri.pem');
            $this->fail('不可读路径应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        Rsa::setKeys(self::$pairB['publicKey'], self::$pairB['privateKey'], 'secret-pass-123');
        Rsa::setKeys('', '');
        try {
            Rsa::encrypt(['a' => 1]);
            $this->fail('setKeys 双空串清空后调用 encrypt 应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('私钥', $e->getMessage());
        }

        Rsa::reset();
        try {
            Rsa::encrypt(['a' => 1]);
            $this->fail('未初始化私钥应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('私钥', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        Rsa::decrypt('anything');
    }
}
