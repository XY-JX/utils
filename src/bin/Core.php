<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  内部公用核心工具（全局 ID 与 2~62 进制转换）
// +----------------------------------------------------------------------
namespace xy_jx\Utils\bin;

/**
 * 内部公用工具类（供 Jwt 与 helpers.php 复用）
 */
class Core
{
    private const BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const BASE36 = '0123456789abcdefghijklmnopqrstuvwxyz';

    /** 生成 39 位时间前缀全局唯一 ID */
    public static function globalId(): string
    {
        $hex = sprintf('%08x', time()) . bin2hex(random_bytes(12));
        $hex[12] = '4';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return implode('-', str_split($hex, 4));
    }

    /**
     * 2~62 进制任意精度转换（非法输入返回 false）
     *
     * @param mixed $num 待转换数值
     * @param int $from 原进制（2~62）
     * @param int $to 目标进制（2~62）
     * @return string|false
     */
    public static function baseConvert($num, int $from = 10, int $to = 36)
    {
        if ($from < 2 || $from > 62 || $to < 2 || $to > 62) {
            return false;
        }

        $str = self::parseInput($num);
        if ($str === '') {
            return false;
        }

        $neg = $str[0] === '-';
        if ($neg || $str[0] === '+') {
            $str = substr($str, 1);
        }
        if ($from === 16 && stripos($str, '0x') === 0) {
            $str = substr($str, 2);
        }
        if ($from <= 36) {
            $str = strtolower($str);
        }

        $chars = $from <= 36 ? self::BASE36 : self::BASE62;
        if ($str === '' || strspn($str, substr($chars, 0, $from)) !== strlen($str)) {
            return false;
        }

        $digits = ltrim($str, '0');
        if ($digits === '') {
            return '0';
        }

        if ($from === $to) {
            $res = $digits;
        } else {
            $res = self::native($digits, $from, $to);
            if ($res === null) {
                $ten = $from === 10 ? $digits : self::toDecimal($digits, $from);
                $res = self::fromDecimal($ten, $to);
            }
        }
        return ($neg && $res !== '0') ? '-' . $res : $res;
    }

    /**
     * 将输入值规范化为待转换字符串
     *
     * @param mixed $num 待转换数值
     * @return string
     */
    private static function parseInput($num): string
    {
        if (is_int($num) || is_string($num)) {
            return trim((string)$num);
        }
        return is_float($num) && is_finite($num) && floor($num) === $num && abs($num) <= 9007199254740991.0 ? sprintf('%.0f', $num) : '';
    }

    /** 优先调用 PHP 原生进制转换函数（2~36 进制且在 int 精度范围内） */
    private static function native(string $digits, int $from, int $to): ?string
    {
        if ($from > 36 || $to > 36) {
            return null;
        }

        $max = (string)PHP_INT_MAX;
        $fits = $from === 10
            ? (strlen($digits) < strlen($max) || (strlen($digits) === strlen($max) && $digits <= $max))
            : strlen($digits) <= (PHP_INT_SIZE >= 8 ? 12 : 5);
        if (!$fits) {
            return null;
        }

        switch ("{$from}>{$to}") {
            case '10>2':  return decbin((int)$digits);
            case '10>8':  return decoct((int)$digits);
            case '10>16': return dechex((int)$digits);
            case '2>10':  return (string)bindec($digits);
            case '8>10':  return (string)octdec($digits);
            case '16>10': return (string)hexdec($digits);
        }

        return base_convert($digits, $from, $to);
    }

    /** 任意进制数字串转为十进制字符串 */
    private static function toDecimal(string $digits, int $from): string
    {
        $inChars = $from <= 36 ? self::BASE36 : self::BASE62;
        if (!function_exists('bcdiv')) {
            return self::longDivide($digits, $from, 10, $inChars, self::BASE36);
        }

        $ten = '0';
        foreach (str_split($digits) as $ch) {
            $ten = bcadd(bcmul($ten, (string)$from, 0), (string)strpos($inChars, $ch), 0);
        }
        return $ten;
    }

    /** 十进制字符串转为目标进制数字串（优先 PHP 原生函数与 bcmath） */
    private static function fromDecimal(string $ten, int $to): string
    {
        $native = $to <= 36 ? self::native($ten, 10, $to) : null;
        if ($native !== null) {
            return $native;
        }

        $outChars = $to <= 36 ? self::BASE36 : self::BASE62;
        if (!function_exists('bcdiv')) {
            return self::longDivide($ten, 10, $to, self::BASE36, $outChars);
        }

        $out = '';
        while (bccomp($ten, '0', 0) > 0) {
            $out = $outChars[(int)bcmod($ten, (string)$to, 0)] . $out;
            $ten = bcdiv($ten, (string)$to, 0);
        }
        return $out;
    }

    /** 纯字符串长除法 */
    private static function longDivide(string $digits, int $from, int $to, string $inChars, string $outChars): string
    {
        $map = array_flip(str_split($inChars));
        $cur = $digits;
        $out = '';
        while ($cur !== '') {
            $q = '';
            $carry = 0;
            for ($i = 0, $len = strlen($cur); $i < $len; $i++) {
                $acc = $carry * $from + $map[$cur[$i]];
                $div = intdiv($acc, $to);
                $carry = $acc % $to;
                if ($q !== '' || $div > 0) {
                    $q .= $inChars[$div];
                }
            }
            $out = $outChars[$carry] . $out;
            $cur = $q;
        }
        return $out;
    }
}
