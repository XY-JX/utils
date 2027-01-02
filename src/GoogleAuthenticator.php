<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  谷歌二步验证 TOTP 工具类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;

/**
 * 谷歌二步验证 TOTP 工具类（RFC 6238 / RFC 4226，无共享静态配置）
 *
 * 常用参数默认值：
 * - secret      : Base32 编码的随机密钥（createSecret 默认 32 字符，长度限制 16~128）
 * - period      : 时间步长周期（秒），默认 30（最小 1）
 * - algo        : 哈希算法，默认 'SHA1'（支持 'SHA1' / 'SHA256' / 'SHA512'）
 * - digits      : 验证码位数，默认 6（范围 1~10）
 * - discrepancy : 允许时间漂移窗口（单位为周期），默认 1
 */
class GoogleAuthenticator
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * 生成 Base32 编码的随机密钥
     *
     * @param int $length 密钥长度（16~128），默认 32
     * @return string Base32 密钥
     */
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

    /**
     * 计算指定时间片的 TOTP 验证码
     *
     * @param string $secret Base32 编码的密钥
     * @param int|null $timeSlice 可选时间片编号（默认按当前时间计算）
     * @param int $period 周期秒数，默认 30
     * @param string $algo 哈希算法（'SHA1'/'SHA256'/'SHA512'），默认 'SHA1'
     * @param int $digits 验证码位数（1~10），默认 6
     * @return string 补齐前导零的 TOTP 验证码
     */
    public static function getCode(string $secret, ?int $timeSlice = null, int $period = 30, string $algo = 'SHA1', int $digits = 6): string
    {
        $bin = self::base32Decode($secret);
        if ($bin === false || $bin === '') {
            throw new InvalidArgumentException('无效的 Base32 密钥。');
        }
        $period = max(1, $period);
        return self::hotp($bin, $timeSlice ?? intdiv(time(), $period), strtolower($algo), $digits);
    }

    /**
     * 验证 TOTP 验证码（支持时间漂移窗口与恒定时间比对）
     *
     * @param string $secret Base32 编码的密钥
     * @param string $code 用户输入的验证码
     * @param int $discrepancy 允许漂移周期数，默认 1
     * @param int|null $currentTimeSlice 可选当前时间片编号
     * @param int $period 周期秒数，默认 30
     * @param string $algo 哈希算法（'SHA1'/'SHA256'/'SHA512'），默认 'SHA1'
     * @param int $digits 验证码位数，默认 6
     * @return bool 验证通过返回 true，否则返回 false
     */
    public static function verifyCode(string $secret, string $code, int $discrepancy = 1, ?int $currentTimeSlice = null, int $period = 30, string $algo = 'SHA1', int $digits = 6): bool
    {
        $code = trim($code);
        $bin = $code === '' ? false : self::base32Decode($secret);
        if ($bin === false || $bin === '') {
            return false;
        }

        $period = max(1, $period);
        $slice = $currentTimeSlice ?? intdiv(time(), $period);
        $algo = strtolower($algo);
        $matched = 0;
        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            $matched |= hash_equals(self::hotp($bin, $slice + $i, $algo, $digits), $code) ? 1 : 0;
        }
        return $matched === 1;
    }

    /**
     * 获取当前周期剩余秒数
     *
     * @param int $period 周期秒数，默认 30
     * @return int 当前周期剩余秒数
     */
    public static function getRemainingSeconds(int $period = 30): int
    {
        $period = max(1, $period);
        return $period - (time() % $period);
    }

    /**
     * 构造标准 otpauth://totp/ URI
     *
     * @param string $name 账户名或标识
     * @param string $secret Base32 编码的密钥
     * @param string|null $title 可选签发方名称（issuer）
     * @param int $period 周期秒数，默认 30
     * @param int $digits 验证码位数，默认 6
     * @return string 标准 otpauth URI
     */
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

    /**
     * 计算 RFC 4226 HOTP 动态口令
     *
     * @param string $secretBin 解码后的二进制密钥
     * @param int $slice 时间片计数器
     * @param string $algo 小写哈希算法名
     * @param int $digits 验证码位数
     * @return string 补齐前导零的动态口令
     */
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
     * 将 Base32 字符串解码为二进制数据
     *
     * @param string $secret Base32 字符串
     * @return string|false 二进制数据；含非法字符返回 false
     */
    private static function base32Decode(string $secret)
    {
        $secret = strtoupper(str_replace([' ', '-', '='], '', $secret));
        $buf = $bits = 0;
        $out = '';
        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            $pos = strpos(self::BASE32, $secret[$i]);
            if ($pos === false) {
                return false;
            }
            $buf = ($buf << 5) | $pos;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buf >> $bits) & 0xFF);
            }
        }
        return $out;
    }
}
