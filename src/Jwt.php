<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  加密令牌签发与校验类（继承自 Crypto，Sodium AEAD 加密不变）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use xy_jx\Utils\bin\Core;

/**
 * 加密令牌签发与校验类
 *
 * 基于 Crypto 基类与 Sodium AEAD (XChaCha20-Poly1305-IETF) 签发并校验加密不透明令牌（非 RFC 7519 明文 JWS）。
 * 持有独立密钥（未设置时回退全局默认密钥），调用时可传入密钥字符串或配置数组 ['key','iss','aud','type','expires']。
 */
class Jwt extends Crypto
{
    /** @var string 独立 JWT 密钥（为空时回退全局默认密钥） */
    protected static $key = '';

    /** @var array<string, string> 独立 AEAD 算法版本映射 */
    protected static $aeads = [
        's1.' => 'xchacha20-poly1305-ietf',
    ];

    /** @var string 当前 AEAD 令牌使用的版本前缀 */
    protected static $aeadPrefix = 's1.';

    private const DEFAULTS = ['key' => '', 'iss' => 'xy-jx', 'aud' => 'xy-jx', 'type' => 'Bearer', 'expires' => 604800];

    /**
     * 签发加密令牌，返回 ['type', 'iat', 'exp', 'uuid', 'token']
     *
     * @param array<string, mixed> $user 用户载荷
     * @param array<string, mixed> $auth 权限载荷
     * @param int $expire 有效期秒数（0 使用默认有效期 7 天）
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    public static function getToken(array $user, array $auth = [], int $expire = 0, $config = null): array
    {
        $cfg = self::parseConfig($config);
        $time = time();
        $exp = $time + ($expire !== 0 ? $expire : $cfg['expires']);
        $uuid = Core::globalId();
        $payload = ['iss' => $cfg['iss'], 'aud' => $cfg['aud'], 'type' => $cfg['type'], 'iat' => $time, 'exp' => $exp, 'user' => $user, 'auth' => $auth, 'uuid' => $uuid];
        $token = self::seal($payload, $cfg['key']);

        return ['type' => $cfg['type'], 'iat' => $time, 'exp' => $exp, 'uuid' => $uuid, 'token' => $token];
    }

    /**
     * 验证令牌是否有效（校验签名、有效期、iss 与 aud）
     *
     * @param string $token 加密令牌
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return bool
     */
    public static function verify(string $token, $config = null): bool
    {
        return !empty(self::checkToken($token, self::parseConfig($config)));
    }

    /**
     * 校验并解析令牌载荷，返回 ['user', 'uuid', 'auth', 'iat', 'exp']（无效令牌返回空数组）
     *
     * @param string $token 加密令牌
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    public static function parse(string $token, $config = null): array
    {
        $data = self::checkToken($token, self::parseConfig($config));
        if ($data === []) {
            return [];
        }

        return [
            'user' => $data['user'] ?? [],
            'uuid' => $data['uuid'] ?? null,
            'auth' => $data['auth'] ?? [],
            'iat'  => $data['iat'] ?? 0,
            'exp'  => $data['exp'] ?? 0,
        ];
    }

    /**
     * 通过有效令牌获取用户信息及可选的 uuid、auth、iat 引用输出
     *
     * @param string $token 加密令牌
     * @param mixed|null &$uuid 令牌唯一 ID
     * @param mixed|null &$auth 权限数组
     * @param mixed|null &$iat 签发时间戳
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    public static function getUser(string $token, &$uuid = null, &$auth = null, &$iat = null, $config = null): array
    {
        $parsed = self::parse($token, $config);
        $uuid = $parsed['uuid'] ?? null;
        $auth = $parsed['auth'] ?? [];
        $iat = $parsed['iat'] ?? 0;

        return $parsed['user'] ?? [];
    }

    /**
     * 解析令牌原始载荷（不校验过期时间）
     *
     * @param string $token 加密令牌
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    public static function getTokenData(string $token, $config = null): array
    {
        $cfg = self::parseConfig($config);
        $data = self::open($token, $cfg['key']);

        return is_array($data) ? $data : [];
    }

    /**
     * 合并默认配置与局部密钥或配置数组
     *
     * @param string|array<string, mixed>|null $config 可选密钥字符串或配置数组
     * @return array<string, mixed>
     */
    private static function parseConfig($config): array
    {
        $cfg = self::DEFAULTS;
        if (is_string($config)) {
            $cfg['key'] = $config;
        } elseif (is_array($config)) {
            foreach (self::DEFAULTS as $k => $v) {
                if (isset($config[$k])) {
                    $cfg[$k] = $k === 'expires' ? (int)$config[$k] : (string)$config[$k];
                }
            }
        }
        return $cfg;
    }

    /**
     * 解密并校验令牌有效期、iss 与 aud
     *
     * @param array<string, mixed> $cfg 解析后的配置数组
     * @return array<string, mixed>
     */
    private static function checkToken(string $token, array $cfg): array
    {
        $data = self::getTokenData($token, $cfg);
        return ($data['exp'] ?? 0) >= time() && ($data['aud'] ?? '') === $cfg['aud'] && ($data['iss'] ?? '') === $cfg['iss'] ? $data : [];
    }
}
