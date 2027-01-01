<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  谷歌二步验证 TOTP 工具类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;

/**
 * 谷歌二步验证 TOTP 工具类（RFC 6238 / RFC 4226，无共享静态状态）
 */
class GoogleAuthenticator
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 生成 Base32 编码的随机密钥 */
    public static function createSecret(int $length = 32): string
    {
        if ($length < 16 || $length > 128) {
            throw new InvalidArgumentException('密钥长度必须在 16 到 128 个字符之间。');
        }

        $max = strlen(self::BASE32) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::BASE32[random_int(0, $max)];
        }
        return $out;
    }

    /** 计算指定时间片的 TOTP 验证码 */
    public static function getCode(string $secret, ?int $timeSlice = null, int $period = 30, string $algo = 'SHA1', int $digits = 6): string
    {
        $bin = self::base32Decode($secret);
        if ($bin === false) {
            throw new InvalidArgumentException('无效的 Base32 密钥。');
        }

        return self::hotp($bin, $timeSlice ?? intdiv(time(), max(1, $period)), strtolower($algo), $digits);
    }

    /** 验证 TOTP 验证码（支持时间漂移窗口与恒定时间比对） */
    public static function verifyCode(string $secret, string $code, int $discrepancy = 1, ?int $currentTimeSlice = null, int $period = 30, string $algo = 'SHA1', int $digits = 6): bool
    {
        $code = trim($code);
        $bin = $code === '' ? false : self::base32Decode($secret);
        if ($bin === false || $bin === '') {
            return false;
        }

        $algo = strtolower($algo);
        $slice = $currentTimeSlice ?? intdiv(time(), max(1, $period));
        $matched = 0;
        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            $matched |= hash_equals(self::hotp($bin, $slice + $i, $algo, $digits), $code) ? 1 : 0;
        }

        return $matched === 1;
    }

    /** 获取当前周期剩余秒数 */
    public static function getRemainingSeconds(int $period = 30): int
    {
        $period = max(1, $period);
        return $period - (time() % $period);
    }

    /** 构造标准 otpauth://totp/ URI（可直接配合 QRcode::dataUri() 本地生成二维码） */
    public static function getOtpAuthUri(string $name, string $secret, ?string $title = null, int $period = 30, int $digits = 6): string
    {
        $label = rawurlencode($name);
        $query = [
            'secret' => strtoupper(str_replace([' ', '-', '='], '', $secret)),
            'period' => max(1, $period),
            'digits' => $digits > 0 ? $digits : 6,
        ];
        if ($title !== null && $title !== '') {
            $label = rawurlencode($title) . ':' . $label;
            $query['issuer'] = $title;
        }
        return 'otpauth://totp/' . $label . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** 计算单次 HOTP 验证码 */
    private static function hotp(string $secretBin, int $slice, string $algo, int $digits): string
    {
        if (!in_array($algo, ['sha1', 'sha256', 'sha512'], true)) {
            throw new InvalidArgumentException("不支持的 TOTP 哈希算法：{$algo}");
        }
        if ($digits < 1 || $digits > 10) {
            throw new InvalidArgumentException('验证码位数必须在 1 到 10 之间。');
        }
        $hash = hash_hmac($algo, pack('J', $slice), $secretBin, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $val = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % (10 ** $digits);

        return str_pad((string)$val, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Base32 解码为二进制串
     *
     * @param string $secret Base32 字符串
     * @return string|false
     */
    private static function base32Decode(string $secret)
    {
        $secret = strtoupper(str_replace([' ', '-', '='], '', $secret));
        $map = array_flip(str_split(self::BASE32));
        $buf = $bits = 0;
        $out = '';
        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            if (!isset($map[$secret[$i]])) {
                return false;
            }
            $buf = ($buf << 5) | $map[$secret[$i]];
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buf >> $bits) & 0xFF);
            }
        }
        return $out;
    }
}
