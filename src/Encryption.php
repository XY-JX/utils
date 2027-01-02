<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  对称加解密类（继承自 Crypto）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

/**
 * 对称加解密类（继承自 Crypto，OPENSSL_RAW_DATA 原始二进制密文）
 *
 * 静态配置项（与 Crypto、Jwt 完全隔离，reset() 仅清空自身，不跨类回退、不读环境变量，调用时传参优先）：
 * - key    : 独立默认密钥，默认 ''（原始密钥字节，建议精确 32 字节或匹配所选算法长度，可直接与第三方互通）
 * - cipher : 独立默认对称加密算法，默认 'aes-256-gcm'（可通过 setCipher() 设置或调用时传入）
 * - iv     : 独立默认初始向量，默认 ''（长度匹配所选算法，不自动生成；调用时传入或通过 setIv() 设置）
 * - tag    : 独立默认认证标签，默认 ''（AEAD 算法使用；加密时传 &$tag 接收生成的标签，解密时传入或通过 setTag() 设置）
 */
class Encryption extends Crypto
{
    /** @var string 独立默认密钥 */
    protected static $key = '';

    /** @var string 独立默认对称加密算法 */
    protected static $cipher = 'aes-256-gcm';

    /** @var string 独立默认初始向量 */
    protected static $iv = '';

    /** @var string 独立默认认证标签 */
    protected static $tag = '';
}
