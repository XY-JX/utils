<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  加解密基类（统一密钥管理、可配置版本前缀对称加密与 Sodium AEAD）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use RuntimeException;

/**
 * 加解密基类
 *
 * 封装统一密钥管理、可配置版本前缀的 OpenSSL 对称加解密（支持平滑升级算法）及 Sodium AEAD 认证加解密。
 * Encryption、Jwt 继承自本类。
 */
class Crypto
{
    public const MIN_KEY_LEN = 16;

    /** @var array<string, string> 版本前缀 => 对称加密算法映射 */
    protected static $ciphers = [
        'v1.' => 'aes-256-gcm',
    ];

    /** @var string 当前输出密文使用的版本前缀 */
    protected static $prefix = 'v1.';

    /** @var array<string, string> AEAD 版本前缀 => 算法映射 */
    protected static $aeads = [
        's1.' => 'xchacha20-poly1305-ietf',
    ];

    /** @var string 当前 AEAD 令牌使用的版本前缀 */
    protected static $aeadPrefix = 's1.';

    /** @var string 当前类独立密钥（为空时自动回退全局默认密钥或 APP_KEY） */
    protected static $key = '';

    /** 设置当前类的密钥（调用 Crypto::setKey() 设全局默认密钥，子类调用仅影响当前类） */
    public static function setKey(string $key): void
    {
        if ($key !== '' && strlen($key) < self::MIN_KEY_LEN) {
            throw new InvalidArgumentException('密钥长度不能少于 ' . self::MIN_KEY_LEN . ' 字节。');
        }
        static::$key = $key;
    }

    /** 获取当前生效密钥：局部覆盖 -> 当前类密钥 -> 全局默认密钥 -> 环境变量 APP_KEY -> Laravel config('app.key') */
    public static function getKey(string $override = ''): string
    {
        $key = $override !== '' ? $override : (static::$key ?: (self::$key ?: self::envKey()));
        if (strlen($key) < self::MIN_KEY_LEN) {
            throw $override !== ''
                ? new InvalidArgumentException('密钥长度不能少于 ' . self::MIN_KEY_LEN . ' 字节。')
                : new RuntimeException(static::class . ' 未配置有效密钥，请调用 setKey()、设置环境变量 APP_KEY，或在调用时传入 $key 参数。');
        }
        return $key;
    }

    /** 检查当前类是否已配置有效密钥（长度不少于 16 字节） */
    public static function isConfigured(): bool
    {
        try {
            return strlen(static::getKey()) >= self::MIN_KEY_LEN;
        } catch (RuntimeException $e) {
            return false;
        }
    }

    /** 重置当前类的密钥与加解密算法配置为默认值（适用于常驻内存框架清理） */
    public static function reset(): void
    {
        static::$key = '';
        static::$ciphers = ['v1.' => 'aes-256-gcm'];
        static::$prefix = 'v1.';
        static::$aeads = ['s1.' => 'xchacha20-poly1305-ietf'];
        static::$aeadPrefix = 's1.';
    }

    /** 生成高强度随机密钥（默认 32 字节 / 64 位十六进制） */
    public static function generateKey(int $bytes = 32): string
    {
        return bin2hex(random_bytes(max(self::MIN_KEY_LEN, $bytes)));
    }

    /**
     * 设置对称加密算法与版本前缀（升级时设置新前缀如 'v2.'，旧前缀仍可自动解密）
     *
     * @param string $cipher OpenSSL 算法名（如 aes-256-gcm、aes-128-gcm、aes-256-cbc）
     * @param string $prefix 新密文版本前缀（不传则沿用当前前缀；传 '' 可取消版本前缀）
     * @return void
     */
    public static function setCipher(string $cipher, string $prefix = ''): void
    {
        $cipher = strtolower($cipher);
        if (!in_array($cipher, openssl_get_cipher_methods(), true)) {
            throw new InvalidArgumentException("不支持的加密算法：{$cipher}");
        }
        if (func_num_args() >= 2) {
            static::$prefix = $prefix;
        }
        static::$ciphers[static::$prefix] = $cipher;
    }

    /** 获取指定版本前缀（或当前前缀）对应的加密算法名 */
    public static function getCipher(?string $prefix = null): string
    {
        return static::$ciphers[$prefix ?? static::$prefix] ?? 'aes-256-gcm';
    }

    /**
     * 设置 Sodium AEAD 算法与版本前缀（升级时设置新前缀如 's2.'，旧前缀及无前缀存量令牌仍可自动解密）
     *
     * @param string $algo AEAD 算法名（xchacha20-poly1305-ietf、chacha20-poly1305-ietf、aes-256-gcm）
     * @param string $prefix 新令牌版本前缀（不传则沿用当前前缀；传 '' 可取消版本前缀）
     * @return void
     */
    public static function setAead(string $algo, string $prefix = ''): void
    {
        $algo = strtolower($algo);
        if (!in_array($algo, ['xchacha20-poly1305-ietf', 'chacha20-poly1305-ietf', 'aes-256-gcm'], true)) {
            throw new InvalidArgumentException("不支持的 AEAD 算法：{$algo}");
        }
        if ($algo === 'aes-256-gcm' && !sodium_crypto_aead_aes256gcm_is_available()) {
            throw new InvalidArgumentException('当前环境不支持 aes-256-gcm 硬件加速，请使用 xchacha20-poly1305-ietf 或 chacha20-poly1305-ietf。');
        }
        if (func_num_args() >= 2) {
            static::$aeadPrefix = $prefix;
        }
        static::$aeads[static::$aeadPrefix] = $algo;
    }

    /** 获取指定版本前缀（或当前前缀）对应的 AEAD 算法名 */
    public static function getAead(?string $prefix = null): string
    {
        return static::$aeads[$prefix ?? static::$aeadPrefix] ?? 'xchacha20-poly1305-ietf';
    }

    /**
     * 对称加密字符串或数组（带版本前缀，默认 v1.）
     *
     * @param mixed $data 待加密字符串或数组
     * @param string $key 可选局部覆盖密钥
     * @return string
     */
    public static function encrypt($data, string $key = ''): string
    {
        $plain = encode_data($data);
        $prefix = static::$prefix;
        $cipher = static::getCipher($prefix);
        $isGcm = substr($cipher, -4) === '-gcm';
        $iv = random_bytes($isGcm ? 12 : (int)openssl_cipher_iv_length($cipher));
        $keyBin = hash('sha256', self::getKey($key), true);

        if ($isGcm) {
            $tag = '';
            $ct = openssl_encrypt($plain, $cipher, $keyBin, OPENSSL_RAW_DATA, $iv, $tag);
        } else {
            $ct = openssl_encrypt($plain, $cipher, $keyBin, OPENSSL_RAW_DATA, $iv);
            $tag = $ct === false ? '' : hash_hmac('sha256', $iv . $ct, $keyBin, true);
        }
        if ($ct === false) {
            throw new RuntimeException('加密失败：' . (openssl_error_string() ?: $cipher));
        }

        return $prefix . url_safe_encode($iv . $tag . $ct);
    }

    /**
     * 对称解密密文（自动识别版本前缀选择对应算法，自动还原数组或字符串，失败返回 false）
     *
     * @param string $payload 加密密文
     * @param string $key 可选局部覆盖密钥
     * @return mixed
     */
    public static function decrypt(string $payload, string $key = '')
    {
        $cipher = static::getCipher();
        $raw = $payload;
        $ciphers = static::$ciphers;
        if (count($ciphers) > 1) {
            uksort($ciphers, static function (string $a, string $b): int {
                return strlen($b) <=> strlen($a);
            });
        }
        foreach ($ciphers as $prefix => $algo) {
            if ($prefix !== '' && strncmp($payload, $prefix, strlen($prefix)) === 0) {
                $cipher = $algo;
                $raw = substr($payload, strlen($prefix));
                break;
            }
        }

        $bin = url_safe_decode($raw);
        if ($bin === false) {
            return false;
        }
        $keyBin = hash('sha256', self::getKey($key), true);

        if (substr($cipher, -4) === '-gcm') {
            $plain = strlen($bin) < 29 ? false : openssl_decrypt(substr($bin, 28), $cipher, $keyBin, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
        } else {
            $ivLen = (int)openssl_cipher_iv_length($cipher);
            if (strlen($bin) < $ivLen + 33) {
                return false;
            }
            $iv = substr($bin, 0, $ivLen);
            $tag = substr($bin, $ivLen, 32);
            $ct = substr($bin, $ivLen + 32);
            if (!hash_equals(hash_hmac('sha256', $iv . $ct, $keyBin, true), $tag)) {
                return false;
            }
            $plain = openssl_decrypt($ct, $cipher, $keyBin, OPENSSL_RAW_DATA, $iv);
        }

        return $plain === false ? false : decode_data($plain);
    }

    /**
     * Sodium AEAD 认证加密字符串或数组，返回带版本前缀的 URL-safe 令牌（默认 s1.）
     *
     * @param mixed $data 待加密字符串或数组
     * @param string $key 可选局部覆盖密钥
     * @return string
     */
    public static function seal($data, string $key = ''): string
    {
        $plain = encode_data($data);
        $prefix = static::$aeadPrefix;
        $algo = static::getAead($prefix);
        $nonceLen = self::aeadNonceLen($algo);
        $nonce = random_bytes($nonceLen);
        $keyBin = hash('sha256', self::getKey($key), true);
        $ct = self::aeadEncrypt($plain, $algo, $nonce, $keyBin);

        return $prefix . url_safe_encode($nonce . $ct);
    }

    /**
     * Sodium AEAD 认证解密令牌（自动识别版本前缀，并兼容无前缀存量令牌；失败返回 false）
     *
     * @param string $token URL-safe 令牌
     * @param string $key 可选局部覆盖密钥
     * @return mixed
     */
    public static function open(string $token, string $key = '')
    {
        $algo = static::getAead();
        $raw = $token;
        $aeads = static::$aeads;
        if (count($aeads) > 1) {
            uksort($aeads, static function (string $a, string $b): int {
                return strlen($b) <=> strlen($a);
            });
        }
        $prefixMatched = false;
        foreach ($aeads as $prefix => $a) {
            if ($prefix !== '' && strncmp($token, $prefix, strlen($prefix)) === 0) {
                $algo = $a;
                $raw = substr($token, strlen($prefix));
                $prefixMatched = true;
                break;
            }
        }
        if (!$prefixMatched) {
            $algo = static::$aeadPrefix === '' ? static::getAead() : (static::$aeads['s1.'] ?? 'xchacha20-poly1305-ietf');
        }

        $bin = url_safe_decode($raw);
        if ($bin === false) {
            return false;
        }

        $nonceLen = self::aeadNonceLen($algo);
        try {
            $keyBin = hash('sha256', self::getKey($key), true);
            $plain = self::aeadDecrypt(substr($bin, $nonceLen), $algo, substr($bin, 0, $nonceLen), $keyBin);
        } catch (\Throwable $e) {
            return false;
        }

        return $plain === false ? false : decode_data($plain);
    }

    /** 从环境变量或 Laravel 配置读取默认密钥 */
    private static function envKey(): string
    {
        $env = trim((string)(($_ENV['APP_KEY'] ?? '') ?: (($_SERVER['APP_KEY'] ?? '') ?: getenv('APP_KEY'))));
        if ($env === '' && class_exists('Illuminate\\Foundation\\Application', false) && function_exists('config')) {
            $cfg = config('app.key');
            $env = is_string($cfg) ? trim($cfg) : '';
        }
        return $env;
    }

    /** 返回指定 Sodium AEAD 算法的 Nonce 字节长度 */
    private static function aeadNonceLen(string $algo): int
    {
        if ($algo === 'chacha20-poly1305-ietf') {
            return SODIUM_CRYPTO_AEAD_CHACHA20POLY1305_IETF_NPUBBYTES;
        }
        if ($algo === 'aes-256-gcm') {
            return SODIUM_CRYPTO_AEAD_AES256GCM_NPUBBYTES;
        }
        return SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    }

    /** 执行 Sodium AEAD 加密 */
    private static function aeadEncrypt(string $plain, string $algo, string $nonce, string $keyBin): string
    {
        if ($algo === 'chacha20-poly1305-ietf') {
            return sodium_crypto_aead_chacha20poly1305_ietf_encrypt($plain, static::class, $nonce, $keyBin);
        }
        if ($algo === 'aes-256-gcm') {
            return sodium_crypto_aead_aes256gcm_encrypt($plain, static::class, $nonce, $keyBin);
        }
        return sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, static::class, $nonce, $keyBin);
    }

    /**
     * 执行 Sodium AEAD 解密
     *
     * @return string|false
     */
    private static function aeadDecrypt(string $ct, string $algo, string $nonce, string $keyBin)
    {
        if ($algo === 'chacha20-poly1305-ietf') {
            return sodium_crypto_aead_chacha20poly1305_ietf_decrypt($ct, static::class, $nonce, $keyBin);
        }
        if ($algo === 'aes-256-gcm') {
            return sodium_crypto_aead_aes256gcm_decrypt($ct, static::class, $nonce, $keyBin);
        }
        return sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ct, static::class, $nonce, $keyBin);
    }
}
