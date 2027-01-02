<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  纯 PHP 无 GD PNG 编码工具
// +----------------------------------------------------------------------
namespace xy_jx\Utils\bin;

/**
 * 内部公用纯 PHP 无 GD PNG 编码器（无静态配置）
 *
 * 说明：支持 8-bit RGB 扫描行（fromRgb）与 1-bit 索引色矩阵（from1Bit），供 Captcha 与 QRcode 共用。
 */
class Png
{
    private const SIG = "\x89PNG\r\n\x1a\n";

    /**
     * 将 8-bit RGB 扫描行编码为 PNG 二进制串
     *
     * @param int $w 图像宽度（像素）
     * @param int $h 图像高度（像素）
     * @param string $rgb 逐行以 0x00 滤波字节开头的 RGB 原始数据
     * @return string PNG 二进制数据；参数非法返回 ''
     */
    public static function fromRgb(int $w, int $h, string $rgb): string
    {
        if ($w <= 0 || $h <= 0 || $rgb === '') {
            return '';
        }
        return self::SIG . self::chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . self::chunk('IDAT', gzcompress($rgb, 1)) . self::chunk('IEND', '');
    }

    /**
     * 将 01 矩阵编码为 1-bit 索引色黑白 PNG 二进制串
     *
     * @param array<int, string> $frame 01 字符串行数组
     * @param int $scale 单模块像素缩放倍数，默认 4
     * @param int $margin 白色静默区宽度（模块数），默认 4
     * @return string PNG 二进制数据；空矩阵返回 ''
     */
    public static function from1Bit(array $frame, int $scale = 4, int $margin = 4): string
    {
        $h = count($frame);
        if ($h === 0) {
            return '';
        }

        $w = strlen($frame[0]);
        $scale = max(1, $scale);
        $margin = max(0, $margin);
        $imgW = ($w + 2 * $margin) * $scale;
        $imgH = ($h + 2 * $margin) * $scale;
        $rowBytes = ($imgW + 7) >> 3;
        $padRows = $margin * $scale;
        $whiteRow = "\x00" . str_repeat("\x00", $rowBytes);
        $parts = $padRows > 0 ? [str_repeat($whiteRow, $padRows)] : [];

        $left = $margin * $scale;
        $mask = (1 << $scale) - 1;
        for ($y = 0; $y < $h; $y++) {
            $bytes = array_fill(0, $rowBytes, 0);
            $bit = $left;
            for ($x = 0; $x < $w; $x++) {
                if ($frame[$y][$x] === '1') {
                    $rem = $bit & 7;
                    $idx = $bit >> 3;
                    if ($rem + $scale <= 8) {
                        $bytes[$idx] |= ($mask << (8 - $rem - $scale)) & 0xFF;
                    } else {
                        $first = 8 - $rem;
                        $bytes[$idx] |= ((1 << $first) - 1) & 0xFF;
                        $remScale = $scale - $first;
                        while ($remScale >= 8) {
                            $bytes[++$idx] = 0xFF;
                            $remScale -= 8;
                        }
                        if ($remScale > 0) {
                            $bytes[++$idx] |= (((1 << $remScale) - 1) << (8 - $remScale)) & 0xFF;
                        }
                    }
                }
                $bit += $scale;
            }
            $line = "\x00" . pack('C*', ...$bytes);
            $parts[] = $scale === 1 ? $line : str_repeat($line, $scale);
        }

        if ($padRows > 0) {
            $parts[] = str_repeat($whiteRow, $padRows);
        }

        return self::SIG . self::chunk('IHDR', pack('NNCCCCC', $imgW, $imgH, 1, 3, 0, 0, 0)) . self::chunk('PLTE', "\xff\xff\xff\x00\x00\x00") . self::chunk('IDAT', gzcompress(implode('', $parts), 1)) . self::chunk('IEND', '');
    }

    /**
     * 组装单个 PNG 数据块（长度 + 类型 + 数据 + CRC32）
     *
     * @param string $type 4 字节块类型
     * @param string $data 块数据
     * @return string PNG 数据块二进制串
     */
    private static function chunk(string $type, string $data): string
    {
        $body = $type . $data;
        return pack('N', strlen($data)) . $body . pack('N', crc32($body));
    }
}
