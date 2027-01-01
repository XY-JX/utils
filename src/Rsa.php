<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  RSA 混合信封加解密与密钥对生成类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use RuntimeException;

/**
 * RSA + AES-256-GCM 混合信封加解密类。
 */
class Rsa
{
    /** @var string 全局 RSA 公钥 PEM */
    private static $publicKey = '';

    /** @var string 全局 RSA 私钥 PEM */
    private static $privateKey = '';

    /** @var string 私钥密码 */
    private static $passphrase = '';

    /** 设置全局 RSA 公私钥（支持 PEM 文本或文件路径；同时传空串清空配置） */
    public static function setKeys(string $publicKey, string $privateKey, string $passphrase = ''): void
    {
        if ($publicKey === '' && $privateKey === '') {
            self::reset();
            return;
        }
        self::$publicKey = self::readPem($publicKey);
        self::$privateKey = self::readPem($privateKey);
        self::$passphrase = $passphrase;
    }

    /** 清空全局 RSA 密钥配置（适用于常驻内存框架清理） */
    public static function reset(): void
    {
        self::$publicKey = '';
        self::$privateKey = '';
        self::$passphrase = '';
    }

    /**
     * 生成一对 RSA 公私钥 PEM 字符串
     *
     * @param int $bits 密钥位宽（默认 2048，最小 1024）
     * @param string $passphrase 可选私钥密码
     * @return array{publicKey: string, privateKey: string}
     */
    public static function generateKeyPair(int $bits = 2048, string $passphrase = ''): array
    {
        $opts = ['private_key_bits' => max(1024, $bits), 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // Windows 绿色版 PHP 常未设置 OPENSSL_CONF，自动回退到 PHP 自带的 openssl.cnf
        $cnf = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
        if (is_file($cnf)) {
            $opts['config'] = $cnf;
        }

        $res = @openssl_pkey_new($opts);
        if ($res === false) {
            throw new RuntimeException('生成 RSA 密钥对失败：' . (openssl_error_string() ?: '请检查 openssl.cnf 配置'));
        }

        $privateKey = '';
        if (!@openssl_pkey_export($res, $privateKey, $passphrase !== '' ? $passphrase : null, $opts)) {
            throw new RuntimeException('导出 RSA 私钥失败：' . (openssl_error_string() ?: ''));
        }

        return ['publicKey' => openssl_pkey_get_details($res)['key'], 'privateKey' => $privateKey];
    }

    /**
     * 使用 RSA 私钥混合信封加密数组数据
     *
     * @param array<string, mixed> $data 待加密关联数组
     * @param string $privateKey 可选局部私钥（PEM 文本或文件路径）
     * @param string $passphrase 可选私钥密码
     * @return string
     */
    public static function encrypt($data, string $privateKey = '', string $passphrase = ''): string
    {
        $isGlobal = $privateKey === '';
        $pem = $isGlobal ? self::$privateKey : self::readPem($privateKey);
        if ($pem === '') {
            throw new RuntimeException('未初始化 RSA 私钥。');
        }

        $pass = $passphrase !== '' ? $passphrase : ($isGlobal ? self::$passphrase : '');
        $res = openssl_pkey_get_private($pem, $pass !== '' ? $pass : null);
        if ($res === false) {
            throw new InvalidArgumentException('RSA 私钥格式无效或密码错误。');
        }

        $aesKey = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt((string)json_encode($data, JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, $iv, $tag);
        $encKey = '';
        if ($ct === false || !openssl_private_encrypt($aesKey, $encKey, $res, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('RSA 加密失败。');
        }

        return url_safe_encode(pack('n', strlen($encKey)) . $encKey . $iv . $tag . $ct);
    }

    /**
     * 使用 RSA 公钥混合信封解密密文（失败返回空数组）
     *
     * @param string $encrypted URL-safe Base64 密文
     * @param string $publicKey 可选局部公钥（PEM 文本或文件路径）
     * @return array<string, mixed>
     */
    public static function decrypt(string $encrypted, string $publicKey = ''): array
    {
        $pem = $publicKey !== '' ? self::readPem($publicKey) : self::$publicKey;
        if ($pem === '') {
            throw new RuntimeException('未初始化 RSA 公钥。');
        }

        $res = openssl_pkey_get_public($pem);
        if ($res === false) {
            throw new InvalidArgumentException('RSA 公钥格式无效。');
        }

        $bin = url_safe_decode($encrypted);
        if ($bin === false || strlen($bin) < 32) {
            return [];
        }

        $keyLen = unpack('n', substr($bin, 0, 2))[1];
        $aesKey = '';
        if (strlen($bin) < 2 + $keyLen + 29 || !@openssl_public_decrypt(substr($bin, 2, $keyLen), $aesKey, $res, OPENSSL_PKCS1_PADDING) || strlen($aesKey) !== 32) {
            return [];
        }

        $plain = openssl_decrypt(substr($bin, 2 + $keyLen + 28), 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, substr($bin, 2 + $keyLen, 12), substr($bin, 2 + $keyLen + 12, 16));
        $decoded = $plain !== false ? json_decode($plain, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    /** 读取 PEM 文本或文件内容 */
    private static function readPem(string $key): string
    {
        if (strncmp($key, '-----BEGIN ', 11) === 0) {
            return $key;
        }
        $content = $key !== '' && is_file($key) ? file_get_contents($key) : false;
        if ($content === false) {
            throw new InvalidArgumentException("证书文件不可读：{$key}");
        }
        return $content;
    }
}
