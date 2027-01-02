<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  微信小程序用户加密数据解密类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use RuntimeException;

/**
 * 微信小程序用户加密数据解密类（无静态配置、无共享状态，直接调用 Crypto::decrypt）
 *
 * decrypt() 参数：
 * - $appid         : 微信小程序 AppID（校验解密数据中的 watermark.appid）
 * - $sessionKey    : 微信登录会话密钥（Base64 编码的 16 字节 AES-128 密钥，无效抛错误码 -41001）
 * - $encryptedData : 加密用户数据（Base64 编码的 AES-128-CBC 密文，解密或水印校验失败抛错误码 -41003）
 * - $iv            : 初始向量（Base64 编码的 16 字节 AES-128 IV，无效抛错误码 -41002）
 */
class WXBizDataCrypt
{
    /**
     * 解密微信小程序加密数据并校验 AppID 水印（失败抛出带标准错误码的 RuntimeException）
     *
     * @param string $appid 微信小程序 AppID
     * @param string $sessionKey Base64 编码的 16 字节会话密钥
     * @param string $encryptedData Base64 编码的加密用户数据
     * @param string $iv Base64 编码的 16 字节初始向量
     * @return array<string, mixed> 解密后的用户数组
     */
    public static function decrypt(string $appid, string $sessionKey, string $encryptedData, string $iv): array
    {
        $aesKey = base64_decode($sessionKey, true);
        if ($aesKey === false || strlen($aesKey) !== 16) {
            throw new RuntimeException('微信小程序 sessionKey 无效。', -41001);
        }

        $aesIV = base64_decode($iv, true);
        if ($aesIV === false || strlen($aesIV) !== 16) {
            throw new RuntimeException('微信小程序 iv 无效。', -41002);
        }

        $aesCipher = base64_decode($encryptedData, true);
        $decoded = $aesCipher ? Crypto::decrypt($aesCipher, $aesKey, $aesIV, '', 'AES-128-CBC') : false;
        if (!is_array($decoded) || ($decoded['watermark']['appid'] ?? '') !== $appid) {
            throw new RuntimeException('微信小程序数据解密失败或 AppID 水印校验不通过。', -41003);
        }

        return $decoded;
    }
}
