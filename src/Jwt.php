<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  加密令牌签发与校验类（继承自 Crypto，Sodium AEAD 加密不变）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use xy_jx\Utils\bin\Core;

/**
 * 加密令牌签发与校验类（继承自 Crypto，复用基类 Sodium AEAD XChaCha20-Poly1305-IETF，不使用 iv/tag）
 *
 * 静态配置项（与 Crypto、Encryption 独立，不跨类回退、不读环境变量）：
 * - key     : 独立 JWT 密钥，默认 ''（精确 32 字节原始密钥，支持 32 字节二进制或 32 位十六进制字符串，可通过 setKey() 设置或调用时传入）
 *
 * 调用期配置数组 $config（可直接传 32 字节密钥字符串，或传关联数组按次覆盖）：
 * - key     : 加密密钥，默认 ''（为空时回退 Jwt::setKey() 设置的静态密钥）
 * - iss     : 签发者标识，默认 'xy-jx'
 * - aud     : 接收者标识，默认 'xy-jx'
 * - type    : 令牌类型，默认 'Bearer'
 * - expires : 默认有效期（秒），默认 604800（7 天）
 */
class Jwt extends Crypto
{
    /** @var string 独立 JWT 密钥（精确 32 字节原始密钥） */
    protected static $key = '';

    /**
     * 清空 JWT 密钥配置
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$key = '';
    }

    /**
     * 签发加密令牌
     *
     * @param array<string, mixed> $user 用户载荷
     * @param array<string, mixed> $auth 权限载荷，默认 []
     * @param int $expire 有效期秒数（0 使用配置中的 expires）
     * @param string|array<string, mixed>|null $config 可选 32 字节密钥字符串或配置数组
     * @return array<string, mixed> ['type', 'iat', 'exp', 'uuid', 'token']
     */
    public static function getToken(array $user, array $auth = [], int $expire = 0, $config = null): array
    {
        $cfg = self::parseConfig($config);
        $time = time();
        $exp = $time + ($expire ?: $cfg['expires']);
        $uuid = Core::globalId();
        $payload = ['iss' => $cfg['iss'], 'aud' => $cfg['aud'], 'type' => $cfg['type'], 'iat' => $time, 'exp' => $exp, 'user' => $user, 'auth' => $auth, 'uuid' => $uuid];
        return ['type' => $cfg['type'], 'iat' => $time, 'exp' => $exp, 'uuid' => $uuid, 'token' => self::seal($payload, $cfg['key'])];
    }

    /**
     * 验证令牌是否有效（校验签名、有效期、iss 与 aud，自动去除 Bearer 等认证前缀）
     *
     * @param string $token 加密令牌或 Authorization 头值
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return bool 有效返回 true，否则返回 false
     */
    public static function verify(string $token, $config = null): bool
    {
        return self::checkToken($token, self::parseConfig($config)) !== [];
    }

    /**
     * 校验并解析令牌载荷（无效返回空数组，自动去除 Bearer 等认证前缀）
     *
     * @param string $token 加密令牌或 Authorization 头值
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed> ['user', 'uuid', 'auth', 'iat', 'exp']
     */
    public static function parse(string $token, $config = null): array
    {
        $data = self::checkToken($token, self::parseConfig($config));
        return $data === [] ? [] : [
            'user' => $data['user'] ?? [],
            'uuid' => $data['uuid'] ?? null,
            'auth' => $data['auth'] ?? [],
            'iat'  => $data['iat'] ?? 0,
            'exp'  => $data['exp'] ?? 0,
        ];
    }

    /**
     * 解析令牌原始载荷（不校验过期时间，自动去除 Bearer 前缀）
     *
     * @param string $token 加密令牌或 Authorization 头值
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed> 原始载荷数组；无效返回空数组
     */
    public static function getTokenData(string $token, $config = null): array
    {
        $cfg = self::parseConfig($config);
        $token = trim(explode(',', ltrim($token, " \t\n\r\0\x0B,\"'"), 2)[0], " \t\n\r\0\x0B\"'");
        $token = trim((string)preg_replace('/^Bearer(?:[\s:]+|%20+)/i', '', $token), " \t\n\r\0\x0B\"'");
        $data = self::open($token, $cfg['key']);
        return is_array($data) ? $data : [];
    }

    /**
     * 解析局部密钥字符串或合并配置数组
     *
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    private static function parseConfig($config): array
    {
        $cfg = ['key' => '', 'iss' => 'xy-jx', 'aud' => 'xy-jx', 'type' => 'Bearer', 'expires' => 604800];
        if (is_string($config)) {
            $cfg['key'] = $config;
        } elseif (is_array($config)) {
            $cfg = array_merge($cfg, $config);
            $cfg['expires'] = (int)$cfg['expires'];
        }
        return $cfg;
    }

    /**
     * 解密并校验令牌有效期、iss 与 aud
     *
     * @param string $token 加密令牌
     * @param array<string, mixed> $cfg 解析后的配置数组
     * @return array<string, mixed> 校验通过返回原始载荷，否则返回空数组
     */
    private static function checkToken(string $token, array $cfg): array
    {
        $data = self::getTokenData($token, $cfg);
        return ($data['exp'] ?? 0) >= time() && ($data['aud'] ?? '') === $cfg['aud'] && ($data['iss'] ?? '') === $cfg['iss'] ? $data : [];
    }
}
