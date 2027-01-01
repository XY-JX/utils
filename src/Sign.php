<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Ed25519 数字签名与验签类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use RuntimeException;

/**
 * Ed25519 现代数字签名与验签类（基于 PHP 原生 ext-sodium，密钥短、速度快、零第三方依赖）。
 */
class Sign
{
    /** @var string 全局 Ed25519 公钥（Base64URL） */
    private static $publicKey = '';

    /** @var string 全局 Ed25519 私钥（Base64URL） */
    private static $secretKey = '';

    /** 设置全局 Ed25519 公私钥（Base64URL 编码） */
    public static function setKeys(string $publicKey, string $secretKey): void
    {
        if ($publicKey !== '' && (($bin = url_safe_decode($publicKey)) === false || strlen($bin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES)) {
            throw new InvalidArgumentException('Ed25519 公钥格式无效。');
        }
        if ($secretKey !== '' && (($bin = url_safe_decode($secretKey)) === false || strlen($bin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES)) {
            throw new InvalidArgumentException('Ed25519 私钥格式无效。');
        }
        self::$publicKey = $publicKey;
        self::$secretKey = $secretKey;
    }

    /** 清空全局 Ed25519 密钥配置（适用于常驻内存框架清理） */
    public static function reset(): void
    {
        self::$publicKey = '';
        self::$secretKey = '';
    }

    /**
     * 生成一对 Ed25519 签名密钥（Base64URL 编码）
     *
     * @return array{publicKey: string, secretKey: string}
     */
    public static function generateKeyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'publicKey' => url_safe_encode(sodium_crypto_sign_publickey($pair)),
            'secretKey' => url_safe_encode(sodium_crypto_sign_secretkey($pair)),
        ];
    }

    /**
     * 使用 Ed25519 私钥对数据签名，返回 Base64URL 签名串
     *
     * @param string $data 待签名数据
     * @param string $secretKey 可选 Base64URL 编码的 64 字节私钥（为空则使用全局私钥）
     * @return string
     */
    public static function sign(string $data, string $secretKey = ''): string
    {
        $key = $secretKey !== '' ? $secretKey : self::$secretKey;
        if ($key === '') {
            throw new RuntimeException('未配置 Ed25519 私钥，请调用 setKeys() 或在签名时传入 $secretKey。');
        }

        $bin = url_safe_decode($key);
        if ($bin === false || strlen($bin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Ed25519 私钥格式无效。');
        }

        return url_safe_encode(sodium_crypto_sign_detached($data, $bin));
    }

    /**
     * 使用 Ed25519 公钥验证签名是否有效
     *
     * @param string $data 原始数据
     * @param string $signature Base64URL 编码的签名串
     * @param string $publicKey 可选 Base64URL 编码的 32 字节公钥（为空则使用全局公钥）
     * @return bool
     */
    public static function verify(string $data, string $signature, string $publicKey = ''): bool
    {
        $key = $publicKey !== '' ? $publicKey : self::$publicKey;
        if ($key === '') {
            return false;
        }

        $sigBin = url_safe_decode($signature);
        $pubBin = url_safe_decode($key);
        if ($sigBin === false || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES || $pubBin === false || strlen($pubBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sigBin, $data, $pubBin);
    }
}
