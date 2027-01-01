<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  MurmurHash3 (32-bit) 散列工具类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

/**
 * MurmurHash3 32 位散列工具类
 */
class MurmurHash
{
    private const C1 = 0xcc9e2d51;
    private const C2 = 0x1b873593;

    /** 计算字符串的 32 位无符号正整数 MurmurHash3 散列值 */
    public static function hash3Int(string $key, int $seed = 0): int
    {
        $len = strlen($key);
        $h1 = abs($seed) & 0xffffffff;
        $blocks = $len >> 2;

        for ($i = 0; $i < $blocks; $i++) {
            $j = $i << 2;
            $k1 = ord($key[$j]) | (ord($key[$j + 1]) << 8) | (ord($key[$j + 2]) << 16) | (ord($key[$j + 3]) << 24);
            $k1 = self::mul(self::rotl(self::mul($k1, self::C1), 15), self::C2);
            $h1 = self::rotl($h1 ^ $k1, 13);
            $h1 = (self::mul($h1, 5) + 0xe6546b64) & 0xffffffff;
        }

        $tail = $blocks << 2;
        $rem = $len & 3;
        if ($rem > 0) {
            $k1 = ord($key[$tail]);
            if ($rem >= 2) {
                $k1 ^= ord($key[$tail + 1]) << 8;
            }
            if ($rem === 3) {
                $k1 ^= ord($key[$tail + 2]) << 16;
            }
            $h1 ^= self::mul(self::rotl(self::mul($k1, self::C1), 15), self::C2);
        }

        $h1 ^= $len;
        $h1 ^= ($h1 >> 16) & 0xffffffff;
        $h1 = self::mul($h1, 0x85ebca6b);
        $h1 ^= ($h1 >> 13) & 0xffffffff;
        $h1 = self::mul($h1, 0xc2b2ae35);
        $h1 ^= ($h1 >> 16) & 0xffffffff;

        return $h1 & 0xffffffff;
    }

    /** 计算 32 进制编码 MurmurHash3 散列值 */
    public static function hash3(string $key, int $seed = 0): string
    {
        return base_convert((string)self::hash3Int($key, $seed), 10, 32);
    }

    /** 计算 8 位十六进制 MurmurHash3 散列值 */
    public static function hash3Hex(string $key, int $seed = 0): string
    {
        return sprintf('%08x', self::hash3Int($key, $seed));
    }

    /** 32 位无符号循环左移 */
    private static function rotl(int $val, int $shift): int
    {
        $val &= 0xffffffff;
        return (($val << $shift) | ($val >> (32 - $shift))) & 0xffffffff;
    }

    /** 32 位无符号乘法（防止 64 位有符号整数溢出） */
    private static function mul(int $a, int $b): int
    {
        $a &= 0xffffffff;
        $b &= 0xffffffff;
        return (($a & 0xffff) * $b + ((((($a >> 16) & 0xffff) * $b) & 0xffff) << 16)) & 0xffffffff;
    }
}
