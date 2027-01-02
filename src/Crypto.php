<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  加解密基类（密钥/算法/IV/Tag 管理、OpenSSL 对称加解密与 Sodium AEAD）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

/**
 * 加解密基类
 *
 * 静态配置项（各类独立，互不跨类回退、不隐式读取环境变量，调用时传参优先）：
 * - key    : 默认密钥，默认 ''（建议精确 32 字节原始密钥或匹配所选算法长度，不经隐式哈希变换，可直接与第三方互通）
 * - cipher : 默认对称加密算法，默认 'aes-256-gcm'（可通过 setCipher() 设置或调用时传入）
 * - iv     : 默认初始向量，默认 ''（长度需匹配所选算法，如 AES-GCM 为 12 字节、AES-CBC 为 16 字节，不自动生成；可传入或 setIv() 设置）
 * - tag    : 默认认证标签，默认 ''（仅 AEAD 算法如 GCM/CCM 使用，GCM 为 16 字节；加密时传第 4 引用参数 &$tag 接收生成的标签，解密时传入或通过 setTag() 设置）
 *
 * 加密方式：
 * - encrypt() / decrypt() : OpenSSL 对称加解密，OPENSSL_RAW_DATA 原始二进制密文，不自动生成密钥/IV/Tag，失败返回 false
 * - seal() / open()       : Sodium AEAD（XChaCha20-Poly1305-IETF），URL-safe Base64 输出，仅需 32 字节密钥，不使用 cipher/iv/tag，AAD 为当前类名
 */
class Crypto
{
    private const DEFAULT_CIPHER = 'aes-256-gcm';

    /** @var string 默认密钥（原始密钥字节） */
    protected static $key = '';

    /** @var string 默认对称加密算法 */
    protected static $cipher = self::DEFAULT_CIPHER;

    /** @var string 默认初始向量 */
    protected static $iv = '';

    /** @var string 默认认证标签 */
    protected static $tag = '';

    /**
     * 设置默认密钥（原始密钥字节）
     *
     * @param string $key 原始密钥字节
     * @return void
     */
    public static function setKey(string $key): void
    {
        static::$key = $key;
    }

    /**
     * 获取当前类的默认密钥
     *
     * @return string 默认密钥
     */
    public static function getKey(): string
    {
        return static::$key;
    }

    /**
     * 设置默认对称加密算法（默认 'aes-256-gcm'）
     *
     * @param string $cipher OpenSSL 加密算法名
     * @return void
     */
    public static function setCipher(string $cipher = self::DEFAULT_CIPHER): void
    {
        static::$cipher = strtolower($cipher) ?: self::DEFAULT_CIPHER;
    }

    /**
     * 获取当前类的默认对称加密算法
     *
     * @return string 默认加密算法名
     */
    public static function getCipher(): string
    {
        return static::$cipher;
    }

    /**
     * 设置默认初始向量
     *
     * @param string $iv 初始向量字节
     * @return void
     */
    public static function setIv(string $iv = ''): void
    {
        static::$iv = $iv;
    }

    /**
     * 获取当前类的默认初始向量
     *
     * @return string 默认初始向量
     */
    public static function getIv(): string
    {
        return static::$iv;
    }

    /**
     * 设置默认认证标签
     *
     * @param string $tag 认证标签字节
     * @return void
     */
    public static function setTag(string $tag = ''): void
    {
        static::$tag = $tag;
    }

    /**
     * 获取当前类的默认认证标签
     *
     * @return string 默认认证标签
     */
    public static function getTag(): string
    {
        return static::$tag;
    }

    /**
     * 重置当前类的密钥、算法、IV 与 Tag 为默认值
     *
     * @return void
     */
    public static function reset(): void
    {
        static::$key = '';
        static::$cipher = self::DEFAULT_CIPHER;
        static::$iv = '';
        static::$tag = '';
    }

    /**
     * 对称加密字符串或数组（原始二进制密文，不自动生成密钥或 IV）
     *
     * @param mixed $data 待加密字符串或数组（数组/字符串经 encode_data 编码）
     * @param string $key 可选密钥（为空时回退 static::$key）
     * @param string $iv 可选初始向量（为空时回退 static::$iv）
     * @param string &$tag 认证标签引用输出参数（AEAD 算法写入认证标签）
     * @param string $cipher 可选加密算法（为空时回退 static::$cipher，默认 'aes-256-gcm'）
     * @return string|false 原始二进制密文；失败返回 false
     */
    public static function encrypt($data, string $key = '', string $iv = '', string &$tag = '', string $cipher = '')
    {
        $cipher = strtolower($cipher) ?: static::$cipher;
        $isAead = substr($cipher, -4) === '-gcm' || substr($cipher, -4) === '-ccm';
        return $isAead
            ? openssl_encrypt(encode_data($data), $cipher, $key ?: static::$key, OPENSSL_RAW_DATA, $iv ?: static::$iv, $tag)
            : openssl_encrypt(encode_data($data), $cipher, $key ?: static::$key, OPENSSL_RAW_DATA, $iv ?: static::$iv);
    }

    /**
     * 对称解密原始密文（失败返回 false）
     *
     * @param string $ciphertext 原始二进制密文（支持本库密文与第三方原始密文）
     * @param string $key 可选密钥（为空时回退 static::$key）
     * @param string $iv 可选初始向量（为空时回退 static::$iv）
     * @param string $tag 可选认证标签（仅 AEAD 算法使用，为空时回退 static::$tag）
     * @param string $cipher 可选加密算法（为空时回退 static::$cipher，默认 'aes-256-gcm'）
     * @return mixed 还原后的字符串或数组；失败返回 false
     */
    public static function decrypt(string $ciphertext, string $key = '', string $iv = '', string $tag = '', string $cipher = '')
    {
        $cipher = strtolower($cipher) ?: static::$cipher;
        $isAead = substr($cipher, -4) === '-gcm' || substr($cipher, -4) === '-ccm';
        $data = $isAead
            ? openssl_decrypt($ciphertext, $cipher, $key ?: static::$key, OPENSSL_RAW_DATA, $iv ?: static::$iv, $tag ?: static::$tag)
            : openssl_decrypt($ciphertext, $cipher, $key ?: static::$key, OPENSSL_RAW_DATA, $iv ?: static::$iv);
        if ($data === false) {
            return false;
        }
        $decoded = decode_data($data);
        return $decoded !== false ? $decoded : (is_array($json = json_decode($data, true)) ? $json : $data);
    }

    /**
     * Sodium AEAD 认证加密字符串或数组（XChaCha20-Poly1305-IETF，URL-safe Base64 输出）
     *
     * @param mixed $data 待加密的字符串或数组
     * @param string $key 可选 32 字节密钥（为空时回退 static::$key）
     * @return string URL-safe Base64 令牌
     */
    public static function seal($data, string $key = ''): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ct = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            encode_data($data),
            static::class,
            $nonce,
            $key ?: static::$key,
        );
        return url_safe_encode($nonce . $ct);
    }

    /**
     * Sodium AEAD 认证解密令牌（失败返回 false）
     *
     * @param string $token URL-safe Base64 令牌
     * @param string $key 可选 32 字节密钥（为空时回退 static::$key）
     * @return mixed 还原后的字符串或数组；失败返回 false
     */
    public static function open(string $token, string $key = '')
    {
        $bin = url_safe_decode($token);
        $nonceLen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($bin === false || strlen($bin) <= $nonceLen) {
            return false;
        }
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($bin, $nonceLen),
            static::class,
            substr($bin, 0, $nonceLen),
            $key ?: static::$key,
        );
        return $plain === false ? false : decode_data($plain);
    }
}
