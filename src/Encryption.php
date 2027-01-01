<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  对称加解密类（继承自 Crypto）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

/**
 * 对称加解密类，基于 Crypto 基类，持有独立密钥与算法配置。
 */
class Encryption extends Crypto
{
    /** @var string 独立对称加密密钥（为空时回退全局默认密钥） */
    protected static $key = '';

    /** @var array<string, string> 独立对称加密算法版本映射 */
    protected static $ciphers = [
        'v1.' => 'aes-256-gcm',
    ];

    /** @var string 当前输出密文使用的版本前缀 */
    protected static $prefix = 'v1.';

    /** @var array<string, string> 独立 AEAD 算法版本映射 */
    protected static $aeads = [
        's1.' => 'xchacha20-poly1305-ietf',
    ];

    /** @var string 当前 AEAD 令牌使用的版本前缀 */
    protected static $aeadPrefix = 's1.';
}
