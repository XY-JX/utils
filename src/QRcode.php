<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  无 GD 纯 PHP 二维码编码类（纯内存 Base64 输出，ISO/IEC 18004 v1~v40）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use xy_jx\Utils\bin\Png;

/**
 * 无 GD 纯 PHP 二维码编码类
 *
 * 完整支持 ISO/IEC 18004 v1~v40 与 L/M/Q/H 四档纠错，纯内存生成 Base64 与 Data URI，不写入服务器文件。
 */
class QRcode
{
    private const EC_L = 0;
    private const EC_M = 1;
    private const EC_Q = 2;
    private const EC_H = 3;
    private const ALNUM = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';
    private const EC_FMT = [1, 0, 3, 2];
    private const MAX_PNG = 1024;

    private const RS_SPEC = [
        '7,1,10,1,13,1,17,1', '10,1,16,1,22,1,28,1', '15,1,26,1,18,2,22,2', '20,1,18,2,26,2,16,4',
        '26,1,24,2,18,4,22,4', '18,2,16,4,24,4,28,4', '20,2,18,4,18,6,26,5', '24,2,22,4,22,6,26,6',
        '30,2,22,5,20,8,24,8', '18,4,26,5,24,8,28,8', '20,4,30,5,28,8,24,11', '24,4,22,8,26,10,28,11',
        '26,4,22,9,24,12,22,16', '30,4,24,9,20,16,24,16', '22,6,24,10,30,12,24,18', '24,6,28,10,24,17,30,16',
        '28,6,28,11,28,16,28,19', '30,6,26,13,28,18,28,21', '28,7,26,14,26,21,26,25', '28,8,26,16,30,20,28,25',
        '28,8,26,17,28,23,30,25', '28,9,28,17,30,23,24,34', '30,9,28,18,30,25,30,30', '30,10,28,20,30,27,30,32',
        '26,12,28,21,30,29,30,35', '28,12,28,23,28,34,30,37', '30,12,28,25,30,34,30,40', '30,13,28,26,30,35,30,42',
        '30,14,28,28,30,38,30,45', '30,15,28,29,30,40,30,48', '30,16,28,31,30,43,30,51', '30,17,28,33,30,45,30,54',
        '30,18,28,35,30,48,30,57', '30,19,28,37,30,51,30,60', '30,19,28,38,30,53,30,63', '30,20,28,40,30,56,30,66',
        '30,21,28,43,30,59,30,70', '30,22,28,45,30,62,30,74', '30,24,28,47,30,65,30,77', '30,25,28,49,30,68,30,81',
    ];

    private const ALIGN_SPEC = [
        '', '6,18', '6,22', '6,26', '6,30', '6,34', '6,22,38', '6,24,42', '6,26,46', '6,28,50', '6,30,54', '6,32,58', '6,34,62',
        '6,26,46,66', '6,26,48,70', '6,26,50,74', '6,30,54,78', '6,30,56,82', '6,30,58,86', '6,34,62,90',
        '6,28,50,72,94', '6,26,50,74,98', '6,30,54,78,102', '6,28,54,80,106', '6,32,58,84,110', '6,30,58,86,114', '6,34,62,90,118',
        '6,26,50,74,98,122', '6,30,54,78,102,126', '6,26,52,78,104,130', '6,30,56,82,108,134', '6,34,60,86,112,138', '6,30,58,86,114,142', '6,34,62,90,118,146',
        '6,30,54,78,102,126,150', '6,24,50,76,102,128,154', '6,28,54,80,106,132,158', '6,32,58,84,110,136,162', '6,26,54,82,110,138,166', '6,30,58,86,114,142,170',
    ];

    /** @var int[]|null GF(256) 指数表 */
    private static $exp;

    /** @var int[]|null GF(256) 对数表 */
    private static $log;

    /** @var array<int, int[]> RS 生成多项式缓存 */
    private static $genPoly = [];

    /** @var array<int, int|null> 字母数字映射 */
    private static $alnumMap;

    /** @var array<int, array{0: array<int, int[]>, 1: array<int, bool[]>}> 骨架缓存 */
    private static $frames = [];

    /** 禁止实例化，直接静态调用 */
    private function __construct()
    {
    }

    /**
     * 生成纯 Base64 格式 PNG 二维码字符串（不写入服务器文件）
     *
     * @param string $text 待编码文本
     * @param string|int $level 纠错等级（L/M/Q/H 或 0..3，默认 M）
     * @param int $size 单模块像素倍数（默认 4）
     * @param int $margin 白边模块数（默认 1）
     * @return string
     */
    public static function base64(string $text, $level = 'M', int $size = 4, int $margin = 1): string
    {
        $data = self::matrix($text, $level);
        $margin = max(0, $margin);
        $pixel = min(max(1, $size), max(1, intdiv(self::MAX_PNG, $data['width'] + 2 * $margin)));

        return base64_encode(Png::from1Bit($data['modules'], $pixel, $margin));
    }

    /**
     * 生成 Base64 Data URI 格式 PNG 二维码（不写入服务器文件）
     *
     * @param string $text 待编码文本
     * @param string|int $level 纠错等级（L/M/Q/H 或 0..3，默认 M）
     * @param int $size 单模块像素倍数（默认 4）
     * @param int $margin 白边模块数（默认 1）
     * @return string
     */
    public static function dataUri(string $text, $level = 'M', int $size = 4, int $margin = 1): string
    {
        return 'data:image/png;base64,' . self::base64($text, $level, $size, $margin);
    }

    /**
     * 将文本编码为 0/1 模块矩阵 ['version' => int, 'width' => int, 'modules' => string[]]
     *
     * @param string $text 待编码文本
     * @param string|int $level 纠错等级（L/M/Q/H 或 0..3，默认 M）
     * @param int $minVersion 最小版本号（1~40）
     * @param int|null $mask 强制掩码（0~7，null 自动优选）
     * @return array{version: int, width: int, modules: string[]}
     */
    public static function matrix(string $text, $level = 'M', int $minVersion = 1, ?int $mask = null): array
    {
        if ($text === '') {
            throw new InvalidArgumentException('二维码内容不能为空。');
        }
        $ec = self::parseLevel($level);
        if ($mask !== null && ($mask < 0 || $mask > 7)) {
            throw new InvalidArgumentException('二维码掩码编号必须在 0 到 7 之间。');
        }

        $minVersion = max(1, min(40, $minVersion));
        [$version, $bytes] = self::buildBytes(self::splitSegments($text), $ec, $minVersion);
        $bits = self::interleaveEcc($bytes, $version, $ec);
        [$mod, $func] = self::buildFrame($version);
        $w = count($mod);

        self::placeBits($mod, $func, $bits, $w);
        $final = $mask !== null ? self::applyMask($mod, $func, $mask, $ec, $w) : self::bestMask($mod, $func, $ec, $w);

        $rows = [];
        for ($y = 0; $y < $w; $y++) {
            $row = '';
            for ($x = 0; $x < $w; $x++) {
                $row .= $final[$y][$x] ? '1' : '0';
            }
            $rows[] = $row;
        }

        return ['version' => $version, 'width' => $w, 'modules' => $rows];
    }

    /**
     * 解析纠错等级（L/M/Q/H 或 0..3）
     *
     * @param string|int $level 纠错等级
     * @return int
     */
    private static function parseLevel($level): int
    {
        $map = ['0' => self::EC_L, 'l' => self::EC_L, '1' => self::EC_M, 'm' => self::EC_M, '2' => self::EC_Q, 'q' => self::EC_Q, '3' => self::EC_H, 'h' => self::EC_H];
        $key = strtolower((string)$level);
        if (!isset($map[$key])) {
            throw new InvalidArgumentException("无效的纠错等级：{$level}");
        }
        return $map[$key];
    }

    /**
     * 按数字 / 字母数字 / 字节模式切分输入
     *
     * @param string $text 原始文本
     * @return array<int, array{0: int, 1: string}>
     */
    private static function splitSegments(string $text): array
    {
        $len = strlen($text);
        if ($len === strspn($text, '0123456789')) {
            return [[1, $text]];
        }
        if (self::$alnumMap === null) {
            self::$alnumMap = array_flip(str_split(self::ALNUM));
        }
        if (strspn($text, self::ALNUM) === $len) {
            return [[2, $text]];
        }

        $segments = [];
        $pos = 0;
        while ($pos < $len) {
            $numLen = strspn($text, '0123456789', $pos);
            if ($numLen >= 8) {
                $segments[] = [1, substr($text, $pos, $numLen)];
                $pos += $numLen;
                continue;
            }
            $start = $pos++;
            while ($pos < $len) {
                $next = strspn($text, '0123456789', $pos);
                if ($next >= 8) {
                    break;
                }
                $pos += max(1, $next);
            }
            $segments[] = [4, substr($text, $start, $pos - $start)];
        }
        return $segments;
    }

    /**
     * 查询指定版本与纠错等级的 [每块纠错码字数, 总块数]
     *
     * @param int $version 版本号（1~40）
     * @param int $ec 纠错等级（0..3）
     * @return array{0: int, 1: int}
     */
    private static function rsSpec(int $version, int $ec): array
    {
        $nums = array_map('intval', explode(',', self::RS_SPEC[$version - 1]));
        return [$nums[$ec * 2], $nums[$ec * 2 + 1]];
    }

    /** 计算指定版本与纠错等级的数据码字容量 */
    private static function dataCapacity(int $version, int $ec): int
    {
        $raw = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $n = intdiv($version, 7) + 2;
            $raw -= (25 * $n - 10) * $n - 55 + ($version >= 7 ? 36 : 0);
        }
        [$ecc, $blocks] = self::rsSpec($version, $ec);
        return intdiv($raw, 8) - $ecc * $blocks;
    }

    /** 返回模式计数位宽 */
    private static function countBits(int $mode, int $version): int
    {
        $g = $version <= 9 ? 0 : ($version <= 26 ? 1 : 2);
        return ($mode === 1 ? [10, 12, 14] : ($mode === 2 ? [9, 11, 13] : [8, 16, 16]))[$g];
    }

    /**
     * 构造带终止符与填充字节的码字流，返回 [version, bytes]
     *
     * @param array<int, array{0: int, 1: string}> $segments 分段列表
     * @param int $ec 纠错等级
     * @param int $minVer 最小版本号
     * @return array{0: int, 1: int[]}
     */
    private static function buildBytes(array $segments, int $ec, int $minVer): array
    {
        $ver = $minVer;
        while ($ver <= 40) {
            $need = 0;
            foreach ($segments as [$mode, $str]) {
                $l = strlen($str);
                $need += 4 + self::countBits($mode, $ver) + ($mode === 1 ? intdiv($l, 3) * 10 + [0, 4, 7][$l % 3] : ($mode === 2 ? intdiv($l, 2) * 11 + ($l & 1 ? 6 : 0) : $l * 8));
            }
            if ($need <= self::dataCapacity($ver, $ec) * 8) {
                break;
            }
            $ver++;
        }
        if ($ver > 40) {
            throw new InvalidArgumentException('数据过长，超出二维码最大容量（v40）。');
        }

        $cap = self::dataCapacity($ver, $ec) * 8;
        $bits = [];
        foreach ($segments as [$mode, $str]) {
            self::pushBits($bits, $mode, 4);
            $len = strlen($str);
            self::pushBits($bits, $len, self::countBits($mode, $ver));
            if ($mode === 1) {
                for ($i = 0; $i < $len; $i += 3) {
                    $rem = $len - $i;
                    self::pushBits($bits, (int)substr($str, $i, 3), $rem >= 3 ? 10 : ($rem === 2 ? 7 : 4));
                }
            } elseif ($mode === 2) {
                for ($i = 0; $i < $len; $i += 2) {
                    $rem = $len - $i;
                    self::pushBits($bits, $rem >= 2 ? self::$alnumMap[$str[$i]] * 45 + self::$alnumMap[$str[$i + 1]] : self::$alnumMap[$str[$i]], $rem >= 2 ? 11 : 6);
                }
            } else {
                for ($i = 0; $i < $len; $i++) {
                    self::pushBits($bits, ord($str[$i]), 8);
                }
            }
        }

        for ($i = 0, $term = min(4, $cap - count($bits)); $i < $term; $i++) {
            $bits[] = 0;
        }
        while (count($bits) & 7) {
            $bits[] = 0;
        }

        $bytes = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $b = 0;
            for ($j = 0; $j < 8; $j++) {
                $b = ($b << 1) | $bits[$i + $j];
            }
            $bytes[] = $b;
        }
        $pad = 0;
        for ($target = intdiv($cap, 8); count($bytes) < $target; $pad++) {
            $bytes[] = ($pad & 1) === 0 ? 0xEC : 0x11;
        }

        return [$ver, $bytes];
    }

    /**
     * 在 GF(256) 上生成 RS 纠错码字并交织为比特序列
     *
     * @param int[] $bytes 数据码字
     * @param int $version 版本号
     * @param int $ec 纠错等级
     * @return int[]
     */
    private static function interleaveEcc(array $bytes, int $version, int $ec): array
    {
        if (self::$exp === null) {
            self::initGf();
        }
        [$eccLen, $blocks] = self::rsSpec($version, $ec);
        $total = count($bytes);
        $short = intdiv($total, $blocks);
        $long = $total % $blocks;
        $numShort = $blocks - $long;
        $gen = self::genPoly($eccLen);

        $dataBlk = $eccBlk = [];
        $off = 0;
        for ($b = 0; $b < $blocks; $b++) {
            $len = $short + ($b >= $numShort ? 1 : 0);
            $chunk = array_slice($bytes, $off, $len);
            $off += $len;
            $dataBlk[] = $chunk;
            $eccBlk[] = self::rsEncode($chunk, $gen, $eccLen);
        }

        $all = [];
        for ($i = 0, $max = $short + ($long > 0 ? 1 : 0); $i < $max; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                if (isset($dataBlk[$b][$i])) {
                    $all[] = $dataBlk[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $eccLen; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $all[] = $eccBlk[$b][$i];
            }
        }

        $bits = [];
        foreach ($all as $byte) {
            self::pushBits($bits, $byte, 8);
        }
        return $bits;
    }

    /** 初始化 GF(256) 指数与对数表 */
    private static function initGf(): void
    {
        self::$exp = array_fill(0, 512, 0);
        self::$log = array_fill(0, 256, 0);
        for ($i = 0, $x = 1; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    /**
     * 获取 degree 次 RS 生成多项式
     *
     * @param int $deg 纠错码字数
     * @return int[]
     */
    private static function genPoly(int $deg): array
    {
        if (isset(self::$genPoly[$deg])) {
            return self::$genPoly[$deg];
        }
        $poly = [1];
        for ($i = 0; $i < $deg; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $la = self::$log[self::$exp[$i]];
            foreach ($poly as $j => $c) {
                $next[$j] ^= $c;
                if ($c !== 0) {
                    $next[$j + 1] ^= self::$exp[self::$log[$c] + $la];
                }
            }
            $poly = $next;
        }
        return self::$genPoly[$deg] = $poly;
    }

    /**
     * 计算单块 RS 纠错码字
     *
     * @param int[] $data 数据块
     * @param int[] $gen 生成多项式
     * @param int $ecLen 纠错码字数
     * @return int[]
     */
    private static function rsEncode(array $data, array $gen, int $ecLen): array
    {
        $rem = array_fill(0, $ecLen, 0);
        $last = $ecLen - 1;
        foreach ($data as $byte) {
            $f = $byte ^ $rem[0];
            for ($j = 0; $j < $last; $j++) {
                $g = $gen[$j + 1];
                $rem[$j] = $rem[$j + 1] ^ ($f !== 0 && $g !== 0 ? self::$exp[self::$log[$g] + self::$log[$f]] : 0);
            }
            $g = $gen[$ecLen];
            $rem[$last] = $f !== 0 && $g !== 0 ? self::$exp[self::$log[$g] + self::$log[$f]] : 0;
        }
        return $rem;
    }

    /**
     * 构建固定图案骨架，返回 [modules, isFunc]
     *
     * @param int $version 版本号
     * @return array{0: array<int, int[]>, 1: array<int, bool[]>}
     */
    private static function buildFrame(int $version): array
    {
        if (isset(self::$frames[$version])) {
            return self::$frames[$version];
        }
        $w = 17 + 4 * $version;
        $mod = array_fill(0, $w, array_fill(0, $w, 0));
        $func = array_fill(0, $w, array_fill(0, $w, false));

        foreach ([[0, 0], [$w - 7, 0], [0, $w - 7]] as [$ox, $oy]) {
            $pat = ['1111111', '1000001', '1011101', '1011101', '1011101', '1000001', '1111111'];
            for ($dy = 0; $dy < 7; $dy++) {
                for ($dx = 0; $dx < 7; $dx++) {
                    $mod[$oy + $dy][$ox + $dx] = (int)$pat[$dy][$dx];
                    $func[$oy + $dy][$ox + $dx] = true;
                }
            }
            for ($y = max(0, $oy - 1); $y <= min($w - 1, $oy + 7); $y++) {
                for ($x = max(0, $ox - 1); $x <= min($w - 1, $ox + 7); $x++) {
                    if (!$func[$y][$x]) {
                        $mod[$y][$x] = 0;
                        $func[$y][$x] = true;
                    }
                }
            }
        }

        for ($i = 8; $i < $w - 8; $i++) {
            $bit = ($i & 1) === 0 ? 1 : 0;
            $mod[6][$i] = $mod[$i][6] = $bit;
            $func[6][$i] = $func[$i][6] = true;
        }

        $alStr = self::ALIGN_SPEC[$version - 1];
        if ($alStr !== '') {
            $centers = array_map('intval', explode(',', $alStr));
            $cnt = count($centers);
            $ap = ['11111', '10001', '10101', '10001', '11111'];
            for ($iy = 0; $iy < $cnt; $iy++) {
                for ($ix = 0; $ix < $cnt; $ix++) {
                    if (($ix === 0 && ($iy === 0 || $iy === $cnt - 1)) || ($iy === 0 && $ix === $cnt - 1)) {
                        continue;
                    }
                    for ($dy = -2; $dy <= 2; $dy++) {
                        for ($dx = -2; $dx <= 2; $dx++) {
                            $mod[$centers[$iy] + $dy][$centers[$ix] + $dx] = (int)$ap[$dy + 2][$dx + 2];
                            $func[$centers[$iy] + $dy][$centers[$ix] + $dx] = true;
                        }
                    }
                }
            }
        }

        for ($i = 0; $i <= 8; $i++) {
            $func[8][$i] = $func[$i][8] = true;
        }
        for ($i = $w - 8; $i < $w; $i++) {
            $func[8][$i] = $func[$i][8] = true;
        }
        $mod[$w - 8][8] = 1;
        $func[$w - 8][8] = true;

        if ($version >= 7) {
            $rem = $version << 12;
            for ($i = 5; $i >= 0; $i--) {
                if ($rem & (1 << ($i + 12))) {
                    $rem ^= 0x1F25 << $i;
                }
            }
            $vinfo = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vinfo >> $i) & 1;
                $a = intdiv($i, 3);
                $b = $w - 11 + ($i % 3);
                $mod[$b][$a] = $mod[$a][$b] = $bit;
                $func[$b][$a] = $func[$a][$b] = true;
            }
        }

        return self::$frames[$version] = [$mod, $func];
    }

    /**
     * 蛇形填入码字比特
     *
     * @param array<int, int[]> &$mod 模块矩阵
     * @param array<int, bool[]> $func 固定图案掩码
     * @param int[] $bits 比特流
     * @param int $w 矩阵宽
     * @return void
     */
    private static function placeBits(array &$mod, array $func, array $bits, int $w): void
    {
        $idx = 0;
        $total = count($bits);
        $up = true;
        for ($right = $w - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($s = 0; $s < $w; $s++) {
                $y = $up ? ($w - 1 - $s) : $s;
                for ($dx = 0; $dx < 2; $dx++) {
                    $x = $right - $dx;
                    if (!$func[$y][$x]) {
                        $mod[$y][$x] = $idx < $total ? $bits[$idx++] : 0;
                    }
                }
            }
            $up = !$up;
        }
    }

    /**
     * 对数据区应用指定掩码并写入格式信息
     *
     * @param array<int, int[]> $mod 模块矩阵
     * @param array<int, bool[]> $func 固定图案掩码
     * @param int $mask 掩码编号（0~7）
     * @param int $ec 纠错等级
     * @param int $w 矩阵宽
     * @return array<int, int[]>
     */
    private static function applyMask(array $mod, array $func, int $mask, int $ec, int $w): array
    {
        $out = $mod;
        for ($y = 0; $y < $w; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ($func[$y][$x]) {
                    continue;
                }
                $flip = false;
                switch ($mask) {
                    case 0: $flip = (($x + $y) & 1) === 0; break;
                    case 1: $flip = ($y & 1) === 0; break;
                    case 2: $flip = ($x % 3) === 0; break;
                    case 3: $flip = (($x + $y) % 3) === 0; break;
                    case 4: $flip = ((intdiv($y, 2) + intdiv($x, 3)) & 1) === 0; break;
                    case 5: $flip = (($x * $y) % 6) === 0; break;
                    case 6: $flip = (((($x * $y) & 1) + (($x * $y) % 3)) & 1) === 0; break;
                    default: $flip = (((($x + $y) & 1) + (($x * $y) % 3)) & 1) === 0; break;
                }
                if ($flip) {
                    $out[$y][$x] ^= 1;
                }
            }
        }
        self::writeFormat($out, $mask, $ec, $w);
        return $out;
    }

    /**
     * 在 8 种标准掩码中按惩罚分选择最优矩阵
     *
     * @param array<int, int[]> $mod 模块矩阵
     * @param array<int, bool[]> $func 固定图案掩码
     * @param int $ec 纠错等级
     * @param int $w 矩阵宽
     * @return array<int, int[]>
     */
    private static function bestMask(array $mod, array $func, int $ec, int $w): array
    {
        $best = $mod;
        $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $cand = self::applyMask($mod, $func, $m, $ec, $w);
            $score = self::penalty($cand, $w);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $cand;
            }
        }
        return $best;
    }

    /**
     * 写入 15 位 BCH 格式信息
     *
     * @param array<int, int[]> &$mod 模块矩阵
     * @param int $mask 掩码编号
     * @param int $ec 纠错等级
     * @param int $w 矩阵宽
     * @return void
     */
    private static function writeFormat(array &$mod, int $mask, int $ec, int $w): void
    {
        $data = (self::EC_FMT[$ec] << 3) | $mask;
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if ($rem & (1 << ($i + 10))) {
                $rem ^= 0x537 << $i;
            }
        }
        $fmt = (($data << 10) | $rem) ^ 0x5412;
        for ($i = 0; $i < 8; $i++) {
            $bit = ($fmt >> $i) & 1;
            $mod[8][$w - 1 - $i] = $bit;
            $mod[$i < 6 ? $i : $i + 1][8] = $bit;
        }
        for ($i = 0; $i < 7; $i++) {
            $bit = ($fmt >> ($i + 8)) & 1;
            $mod[$w - 7 + $i][8] = $bit;
            $mod[8][$i === 0 ? 7 : 6 - $i] = $bit;
        }
        $mod[$w - 8][8] = 1;
    }

    /**
     * 计算 ISO/IEC 18004 N1~N4 惩罚分
     *
     * @param array<int, int[]> $mod 模块矩阵
     * @param int $w 矩阵宽
     * @return int
     */
    private static function penalty(array $mod, int $w): int
    {
        $dark = $score = 0;
        for ($y = 0; $y < $w; $y++) {
            $rRun = $cRun = 1;
            for ($x = 0; $x < $w; $x++) {
                $v = $mod[$y][$x];
                $dark += $v;
                if ($x > 0) {
                    if ($v === $mod[$y][$x - 1]) {
                        $rRun++;
                    } else {
                        if ($rRun >= 5) {
                            $score += 3 + ($rRun - 5);
                        }
                        $rRun = 1;
                    }
                    $prev = $y - 1;
                    if ($y > 0 && $v === $mod[$prev][$x] && $v === $mod[$prev][$x - 1]) {
                        $score += 3;
                    }
                }
                if ($y > 0) {
                    if ($v === $mod[$y - 1][$x]) {
                        $cRun++;
                    } else {
                        if ($cRun >= 5) {
                            $score += 3 + ($cRun - 5);
                        }
                        $cRun = 1;
                    }
                }
            }
            if ($rRun >= 5) {
                $score += 3 + ($rRun - 5);
            }
        }

        $pct = intdiv($dark * 100, $w * $w);
        return $score + intdiv(abs($pct - 50), 5) * 10;
    }

    /**
     * 按高位优先写入比特
     *
     * @param int[] &$bits 比特数组引用
     * @param int $val 数值
     * @param int $len 位宽
     * @return void
     */
    private static function pushBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }
}
