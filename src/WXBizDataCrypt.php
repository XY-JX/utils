<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  微信小程序用户加密数据解密类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use RuntimeException;

/**
 * 微信小程序用户加密数据解密类。
 */
class WXBizDataCrypt
{
    /**
     * 解密微信小程序加密数据并校验 AppID 水印，成功返回用户数组，失败抛出异常
     *
     * @param string $appid 小程序 AppID
     * @param string $sessionKey wx.login 返回的 session_key（Base64 字符串）
     * @param string $encryptedData 微信前端返回的加密数据（Base64 字符串）
     * @param string $iv 微信前端返回的初始向量（Base64 字符串）
     * @return array<string, mixed>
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
        $plain = $aesCipher ? openssl_decrypt($aesCipher, 'AES-128-CBC', $aesKey, OPENSSL_RAW_DATA, $aesIV) : false;
        $decoded = $plain !== false ? json_decode($plain, true) : null;
        if (!is_array($decoded) || ($decoded['watermark']['appid'] ?? '') !== $appid) {
            throw new RuntimeException('微信小程序数据解密失败或 AppID 水印校验不通过。', -41003);
        }

        return $decoded;
    }
}
