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
 * RSA + AES-256-GCM 混合信封加解密与密钥对生成类（支持 PEM 文本或文件路径）
 *
 * 静态配置项（通过 setKeys() 设置，reset() 清空，调用时传参优先，不跨类回退）：
 * - publicKey  : 全局 RSA 公钥（PEM 文本或可读文件路径），默认 ''
 * - privateKey : 全局 RSA 私钥（PEM 文本或可读文件路径），默认 ''
 * - passphrase : 全局 RSA 私钥密码，默认 ''
 *
 * 信封格式：encrypt() 生成随机 32 字节 AES-256-GCM 密钥并用 RSA 私钥加密，与 12 字节 IV、16 字节 Tag、原始密文一同 Base64URL 封装；decrypt() 用对应公钥解开 AES 密钥后还原数组。
 */
class Rsa
{
    /** @var string 全局 RSA 公钥 PEM */
    private static $publicKey = '';

    /** @var string 全局 RSA 私钥 PEM */
    private static $privateKey = '';

    /** @var string 私钥密码 */
    private static $passphrase = '';

    /**
     * 设置全局 RSA 公私钥（PEM 文本或文件路径；同时传空串清空配置）
     *
     * @param string $publicKey 公钥 PEM 文本或文件路径
     * @param string $privateKey 私钥 PEM 文本或文件路径
     * @param string $passphrase 私钥密码，默认 ''
     * @return void
     */
    public static function setKeys(string $publicKey, string $privateKey, string $passphrase = ''): void
    {
        self::$publicKey = $publicKey === '' ? '' : self::readPem($publicKey);
        self::$privateKey = $privateKey === '' ? '' : self::readPem($privateKey);
        self::$passphrase = $passphrase;
    }

    /**
     * 清空全局 RSA 密钥配置
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$publicKey = '';
        self::$privateKey = '';
        self::$passphrase = '';
    }

    /**
     * 生成一对 RSA 公私钥 PEM 字符串
     *
     * @param int $bits 密钥位宽，默认 2048
     * @param string $passphrase 可选私钥密码，默认 ''
     * @return array{publicKey: string, privateKey: string}
     */
    public static function generateKeyPair(int $bits = 2048, string $passphrase = ''): array
    {
        $opts = ['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $res = @openssl_pkey_new($opts);
        if ($res === false) {
            throw new RuntimeException('生成 RSA 密钥对失败：' . (openssl_error_string() ?: '请检查 OPENSSL_CONF / openssl.cnf 配置'));
        }

        $privateKey = '';
        if (!@openssl_pkey_export($res, $privateKey, $passphrase ?: null, $opts)) {
            throw new RuntimeException('导出 RSA 私钥失败：' . (openssl_error_string() ?: ''));
        }

        return ['publicKey' => openssl_pkey_get_details($res)['key'], 'privateKey' => $privateKey];
    }

    /**
     * 使用 RSA 私钥混合信封加密数据
     *
     * @param mixed $data 待加密数据（通常为数组）
     * @param string $privateKey 可选私钥 PEM 文本或文件路径（为空时使用全局私钥）
     * @param string $passphrase 可选私钥密码（为空时使用全局密码）
     * @return string URL-safe Base64 信封密文
     */
    public static function encrypt($data, string $privateKey = '', string $passphrase = ''): string
    {
        $isGlobal = $privateKey === '';
        $pem = $isGlobal ? self::$privateKey : self::readPem($privateKey);
        $pass = $passphrase ?: ($isGlobal ? self::$passphrase : '');
        $res = $pem === '' ? false : openssl_pkey_get_private($pem, $pass ?: null);
        if ($res === false) {
            throw new InvalidArgumentException('RSA 私钥未初始化、格式无效或密码错误。');
        }

        $aesKey = random_bytes(32);
        if (!openssl_private_encrypt($aesKey, $encKey, $res, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('RSA 加密失败。');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ct = Crypto::encrypt($data, $aesKey, $iv, $tag, 'aes-256-gcm');
        if ($ct === false) {
            throw new RuntimeException('AES 加密失败。');
        }
        return url_safe_encode(pack('n', strlen($encKey)) . $encKey . $iv . $tag . $ct);
    }

    /**
     * 使用 RSA 公钥混合信封解密密文（失败返回空数组）
     *
     * @param string $encrypted encrypt() 生成的信封密文
     * @param string $publicKey 可选公钥 PEM 文本或文件路径（为空时使用全局公钥）
     * @return array<string, mixed> 解密后的数组；失败返回空数组
     */
    public static function decrypt(string $encrypted, string $publicKey = ''): array
    {
        $pem = $publicKey !== '' ? self::readPem($publicKey) : self::$publicKey;
        $res = $pem === '' ? false : openssl_pkey_get_public($pem);
        if ($res === false) {
            throw new InvalidArgumentException('RSA 公钥未初始化或格式无效。');
        }

        $bin = url_safe_decode($encrypted);
        if ($bin === false || strlen($bin) < 32) {
            return [];
        }

        $keyLen = unpack('n', substr($bin, 0, 2))[1];
        if ($keyLen < 1 || strlen($bin) < 2 + $keyLen + 29) {
            return [];
        }

        $aesKey = '';
        if (!@openssl_public_decrypt(substr($bin, 2, $keyLen), $aesKey, $res, OPENSSL_PKCS1_PADDING) || strlen($aesKey) !== 32) {
            return [];
        }

        $off = 2 + $keyLen;
        $plain = Crypto::decrypt(substr($bin, $off + 28), $aesKey, substr($bin, $off, 12), substr($bin, $off + 12, 16), 'aes-256-gcm');
        return is_array($plain) ? $plain : [];
    }

    /**
     * 读取 PEM 文本或从文件路径加载证书内容
     *
     * @param string $key PEM 文本或可读文件路径
     * @return string PEM 文本
     */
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
