<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Ed25519 数字签名与验签类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use RuntimeException;

/**
 * Ed25519 数字签名与验签类（基于原生 ext-sodium）
 *
 * 静态配置项（通过 setKeys() 设置，reset() 清空，调用时传参优先）：
 * - publicKey : 全局 Ed25519 公钥（Base64URL 编码的 32 字节），默认 ''
 * - secretKey : 全局 Ed25519 私钥（Base64URL 编码的 64 字节），默认 ''
 */
class Sign
{
    /** @var string 全局 Ed25519 公钥（Base64URL） */
    private static $publicKey = '';

    /** @var string 全局 Ed25519 私钥（Base64URL） */
    private static $secretKey = '';

    /**
     * 设置全局 Ed25519 公私钥（Base64URL 编码；同时传空串清空配置）
     *
     * @param string $publicKey Base64URL 编码的公钥
     * @param string $secretKey Base64URL 编码的私钥
     * @return void
     */
    public static function setKeys(string $publicKey, string $secretKey): void
    {
        self::$publicKey = $publicKey;
        self::$secretKey = $secretKey;
    }

    /**
     * 清空全局 Ed25519 密钥配置
     *
     * @return void
     */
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
     * @return string Base64URL 编码的签名串
     */
    public static function sign(string $data, string $secretKey = ''): string
    {
        $bin = url_safe_decode($secretKey ?: self::$secretKey);
        if ($bin === false || strlen($bin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Ed25519 私钥未配置或格式无效。');
        }
        return url_safe_encode(sodium_crypto_sign_detached($data, $bin));
    }

    /**
     * 使用 Ed25519 公钥验证签名是否有效
     *
     * @param string $data 原始数据
     * @param string $signature Base64URL 编码的签名串
     * @param string $publicKey 可选 Base64URL 编码的 32 字节公钥（为空则使用全局公钥）
     * @return bool 验签通过返回 true，否则返回 false
     */
    public static function verify(string $data, string $signature, string $publicKey = ''): bool
    {
        $sigBin = url_safe_decode($signature);
        $pubBin = url_safe_decode($publicKey ?: self::$publicKey);
        if ($sigBin === false || $pubBin === false || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pubBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }
        return sodium_crypto_sign_verify_detached($sigBin, $data, $pubBin);
    }
}
