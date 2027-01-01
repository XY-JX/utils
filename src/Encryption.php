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
    /**
     * 独立对称加密密钥（为空时回退全局默认密钥）
     *
     * @var string
     */
    protected static $key = '';

    /**
     * 独立对称加密算法版本映射
     *
     * @var array<string, string>
     */
    protected static $ciphers = [
        'v1.' => 'aes-256-gcm',
    ];

    /**
     * 当前输出密文使用的版本前缀
     *
     * @var string
     */
    protected static $prefix = 'v1.';
}
