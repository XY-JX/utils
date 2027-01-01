<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  QRcode 纯内存 Base64 二维码与独立 ISO/IEC 18004 解码回归测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use xy_jx\Utils\QRcode;

/**
 * QRcode 单元测试（内置独立 ISO/IEC 18004 解码器与 GF(256) RS 伴随式校验器）
 */
class QRcodeTest extends TestCase
{
    private const RS_TABLE = [
        1 => [[7, 1], [10, 1], [13, 1], [17, 1]],
        2 => [[10, 1], [16, 1], [22, 1], [28, 1]],
        3 => [[15, 1], [26, 1], [18, 2], [22, 2]],
        4 => [[20, 1], [18, 2], [26, 2], [16, 4]],
        5 => [[26, 1], [24, 2], [18, 4], [22, 4]],
        6 => [[18, 2], [16, 4], [24, 4], [28, 4]],
        7 => [[20, 2], [18, 4], [18, 6], [26, 5]],
        8 => [[24, 2], [22, 4], [22, 6], [26, 6]],
        9 => [[30, 2], [22, 5], [20, 8], [24, 8]],
        10 => [[18, 4], [26, 5], [24, 8], [28, 8]],
        11 => [[20, 4], [30, 5], [28, 8], [24, 11]],
        12 => [[24, 4], [22, 8], [26, 10], [28, 11]],
        13 => [[26, 4], [22, 9], [24, 12], [22, 16]],
        14 => [[30, 4], [24, 9], [20, 16], [24, 16]],
        15 => [[22, 6], [24, 10], [30, 12], [24, 18]],
        16 => [[24, 6], [28, 10], [24, 17], [30, 16]],
        17 => [[28, 6], [28, 11], [28, 16], [28, 19]],
        18 => [[30, 6], [26, 13], [28, 18], [28, 21]],
        19 => [[28, 7], [26, 14], [26, 21], [26, 25]],
        20 => [[28, 8], [26, 16], [30, 20], [28, 25]],
        21 => [[28, 8], [26, 17], [28, 23], [30, 25]],
        22 => [[28, 9], [28, 17], [30, 23], [24, 34]],
        23 => [[30, 9], [28, 18], [30, 25], [30, 30]],
        24 => [[30, 10], [28, 20], [30, 27], [30, 32]],
        25 => [[26, 12], [28, 21], [30, 29], [30, 35]],
        26 => [[28, 12], [28, 23], [28, 34], [30, 37]],
        27 => [[30, 12], [28, 25], [30, 34], [30, 40]],
        28 => [[30, 13], [28, 26], [30, 35], [30, 42]],
        29 => [[30, 14], [28, 28], [30, 38], [30, 45]],
        30 => [[30, 15], [28, 29], [30, 40], [30, 48]],
        31 => [[30, 16], [28, 31], [30, 43], [30, 51]],
        32 => [[30, 17], [28, 33], [30, 45], [30, 54]],
        33 => [[30, 18], [28, 35], [30, 48], [30, 57]],
        34 => [[30, 19], [28, 37], [30, 51], [30, 60]],
        35 => [[30, 19], [28, 38], [30, 53], [30, 63]],
        36 => [[30, 20], [28, 40], [30, 56], [30, 66]],
        37 => [[30, 21], [28, 43], [30, 59], [30, 70]],
        38 => [[30, 22], [28, 45], [30, 62], [30, 74]],
        39 => [[30, 24], [28, 47], [30, 65], [30, 77]],
        40 => [[30, 25], [28, 49], [30, 68], [30, 81]],
    ];

    private const ALIGN = [
        1 => [],
        2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50], 11 => [6, 30, 54], 12 => [6, 32, 58], 13 => [6, 34, 62],
        14 => [6, 26, 46, 66], 15 => [6, 26, 48, 70], 16 => [6, 26, 50, 74], 17 => [6, 30, 54, 78], 18 => [6, 30, 56, 82], 19 => [6, 30, 58, 86], 20 => [6, 34, 62, 90],
        21 => [6, 28, 50, 72, 94], 22 => [6, 26, 50, 74, 98], 23 => [6, 30, 54, 78, 102], 24 => [6, 28, 54, 80, 106], 25 => [6, 32, 58, 84, 110], 26 => [6, 30, 58, 86, 114], 27 => [6, 34, 62, 90, 118],
        28 => [6, 26, 50, 74, 98, 122], 29 => [6, 30, 54, 78, 102, 126], 30 => [6, 26, 52, 78, 104, 130], 31 => [6, 30, 56, 82, 108, 134], 32 => [6, 34, 60, 86, 112, 138], 33 => [6, 30, 58, 86, 114, 142], 34 => [6, 34, 62, 90, 118, 146],
        35 => [6, 30, 54, 78, 102, 126, 150], 36 => [6, 24, 50, 76, 102, 128, 154], 37 => [6, 28, 54, 80, 106, 132, 158], 38 => [6, 32, 58, 84, 110, 136, 162], 39 => [6, 26, 54, 82, 110, 138, 166], 40 => [6, 30, 58, 86, 114, 142, 170],
    ];

    /** 测试数字、字母数字、URL、中文 UTF-8 与混合模式在 L/M/Q/H 四档纠错下的完整编解码 */
    public function testEncodeAndIndependentDecodeAcrossModesAndLevels(): void
    {
        $samples = [
            '01234567890123456789',
            'HELLO WORLD $%*+-./: 2026',
            'https://example.com/pay?order=20261226000001&amount=99.00',
            '你好世界！纯 PHP 无 GD 二维码引擎测试 https://xy-jx.cn/utils',
            'Mixed1234567890中文ABC',
            '1',
        ];

        foreach ($samples as $text) {
            foreach (['L', 'M', 'Q', 'H'] as $level) {
                $mat = QRcode::matrix($text, $level);
                $this->assertSame(17 + 4 * $mat['version'], $mat['width']);
                $decoded = $this->decodeMatrix($mat['modules']);
                $this->assertSame($text, $decoded['text'], "解码失败 level={$level} text={$text}");
                $this->assertSame(strtoupper($level), $decoded['level']);
                $this->assertSame($mat['version'], $decoded['version']);
            }
        }
    }

    /** 测试 0~7 全部 8 种标准掩码均可无损独立解码 */
    public function testAllEightMasksDecodeLosslessly(): void
    {
        $text = 'MASK-TEST-1234567890-掩码校验';
        for ($mask = 0; $mask < 8; $mask++) {
            $mat = QRcode::matrix($text, 'M', 1, $mask);
            $decoded = $this->decodeMatrix($mat['modules']);
            $this->assertSame($text, $decoded['text']);
            $this->assertSame($mask, $decoded['mask']);
        }
    }

    /** 测试跨越 v1 至 v40（含 v7+ 版本信息与多块 RS 交织）的独立解码与 RS 伴随式校验 */
    public function testVersionsUpToV40(): void
    {
        $targets = [
            [1, 'V1'],
            [5, str_repeat('A', 60)],
            [7, 'https://example.com/v7/' . str_repeat('xy', 30)],
            [12, str_repeat('中文测试v12-', 12)],
            [20, str_repeat('V20-DATA-', 35)],
            [27, str_repeat('V27-DATA-', 55)],
            [40, str_repeat('0123456789', 290)],
        ];

        foreach ($targets as [$minVer, $payload]) {
            $mat = QRcode::matrix($payload, 'L', $minVer);
            $this->assertGreaterThanOrEqual($minVer, $mat['version']);
            $decoded = $this->decodeMatrix($mat['modules']);
            $this->assertSame($payload, $decoded['text'], "v{$mat['version']} 解码不匹配");
            $this->assertSame($mat['version'], $decoded['version']);
        }
    }

    /** 测试纯内存 Base64 与 Data URI 输出、无落盘方法与异常边界 */
    public function testPureBase64OutputsAndErrors(): void
    {
        // 确认不提供写文件/echo 类旧方法
        $this->assertFalse(method_exists(QRcode::class, 'png'));
        $this->assertFalse(method_exists(QRcode::class, 'pngString'));
        $this->assertFalse(method_exists(QRcode::class, 'text'));
        $this->assertFalse(method_exists(QRcode::class, 'raw'));

        $b64 = QRcode::base64('https://example.com', 'M', 4, 2);
        $png = base64_decode($b64, true);
        $this->assertIsString($png);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
        $this->assertSame('IHDR', substr($png, 12, 4));
        $dims = unpack('Nw/Nh', substr($png, 16, 8));
        $this->assertGreaterThan(40, $dims['w']);
        $this->assertSame($dims['w'], $dims['h']);
        $this->assertStringContainsString('PLTE', $png);
        $this->assertStringContainsString('IEND', substr($png, -16));

        $uri = QRcode::dataUri('https://example.com', 'M', 4, 2);
        $this->assertSame('data:image/png;base64,' . $b64, $uri);

        // 兼容大小写与数字形式的纠错等级，以及非正 size/margin 安全钳制
        foreach (['l', 'm', 'q', 'h', '0', 1, 2, 3] as $lvl) {
            $mat = QRcode::matrix('LEVEL-TEST', $lvl);
            $this->assertSame(21, $mat['width']);
        }
        $clampedEdgePng = base64_decode(QRcode::base64('edge', 'L', 0, -5), true);
        $edgeDims = unpack('Nw/Nh', substr((string)$clampedEdgePng, 16, 8));
        $this->assertSame(21, $edgeDims['w']);
        $this->assertSame(21, $edgeDims['h']);

        // 超大 size 自动限幅在 1024px 以内，避免内存暴涨
        $clampedPng = base64_decode(QRcode::base64('clamp-test', 'L', 99999, 1), true);
        $clampedDims = unpack('Nw/Nh', substr((string)$clampedPng, 16, 8));
        $this->assertLessThanOrEqual(1024, $clampedDims['w']);
        $this->assertLessThanOrEqual(1024, $clampedDims['h']);

        // 异常输入拦截
        try {
            QRcode::matrix('');
            $this->fail('空文本应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            QRcode::base64('abc', 'Z');
            $this->fail('非法纠错等级应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            QRcode::matrix('abc', 'M', 1, 9);
            $this->fail('非法掩码编号应抛出 InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        QRcode::base64(str_repeat('X', 5000), 'H');
    }

    /**
     * 独立 ISO/IEC 18004 解码与 Reed-Solomon 伴随式校验器
     *
     * @param array<int, string> $rows ['0101...', ...]
     * @return array{text: string, version: int, mask: int, level: string}
     */
    private function decodeMatrix(array $rows): array
    {
        $w = count($rows);
        $version = intdiv($w - 17, 4);
        $this->assertSame($w, 17 + 4 * $version);

        $m = [];
        for ($y = 0; $y < $w; $y++) {
            $m[$y] = array_map('intval', str_split($rows[$y]));
        }

        // 校验两处 15 位格式信息一致且 BCH(15,5) 合法
        $fmt1 = 0;
        for ($i = 0; $i <= 5; $i++) {
            $fmt1 |= $m[$i][8] << $i;
        }
        $fmt1 |= $m[7][8] << 6;
        $fmt1 |= $m[8][8] << 7;
        $fmt1 |= $m[8][7] << 8;
        for ($i = 9; $i < 15; $i++) {
            $fmt1 |= $m[8][14 - $i] << $i;
        }

        $fmt2 = 0;
        for ($i = 0; $i < 8; $i++) {
            $fmt2 |= $m[8][$w - 1 - $i] << $i;
        }
        for ($i = 0; $i < 7; $i++) {
            $fmt2 |= $m[$w - 7 + $i][8] << ($i + 8);
        }
        $this->assertSame($fmt1, $fmt2, '两处格式信息不一致');

        $unmaskedFmt = $fmt1 ^ 0x5412;
        $data5 = ($unmaskedFmt >> 10) & 0x1F;
        $rem10 = $unmaskedFmt & 0x3FF;
        $checkRem = ($data5 << 10);
        for ($i = 4; $i >= 0; $i--) {
            if ($checkRem & (1 << ($i + 10))) {
                $checkRem ^= 0x537 << $i;
            }
        }
        $this->assertSame($checkRem, $rem10, '格式信息 BCH 校验失败');

        $ecBits = ($data5 >> 3) & 3;
        $mask = $data5 & 7;
        $ecNameMap = [1 => 'L', 0 => 'M', 3 => 'Q', 2 => 'H'];
        $ecIdxMap = [1 => 0, 0 => 1, 3 => 2, 2 => 3];
        $ec = $ecIdxMap[$ecBits];
        $level = $ecNameMap[$ecBits];

        // v >= 7 校验两处 18 位版本信息
        if ($version >= 7) {
            $v1 = 0;
            $v2 = 0;
            for ($i = 0; $i < 18; $i++) {
                $a = intdiv($i, 3);
                $b = $w - 11 + ($i % 3);
                $v1 |= $m[$b][$a] << $i;
                $v2 |= $m[$a][$b] << $i;
            }
            $this->assertSame($v1, $v2, '两处版本信息不一致');
            $this->assertSame(($v1 >> 12) & 0x3F, $version, '版本号 BCH 不匹配');
        }

        // 构建固定图案区掩码
        $isFunc = array_fill(0, $w, array_fill(0, $w, false));
        $markRect = static function (int $x0, int $y0, int $rw, int $rh) use (&$isFunc, $w): void {
            for ($y = max(0, $y0); $y < min($w, $y0 + $rh); $y++) {
                for ($x = max(0, $x0); $x < min($w, $x0 + $rw); $x++) {
                    $isFunc[$y][$x] = true;
                }
            }
        };
        $markRect(0, 0, 9, 9);
        $markRect($w - 8, 0, 8, 9);
        $markRect(0, $w - 8, 9, 8);
        for ($i = 0; $i < $w; $i++) {
            $isFunc[6][$i] = true;
            $isFunc[$i][6] = true;
        }
        $centers = self::ALIGN[$version];
        $cnt = count($centers);
        for ($iy = 0; $iy < $cnt; $iy++) {
            for ($ix = 0; $ix < $cnt; $ix++) {
                if (($ix === 0 && $iy === 0) || ($ix === 0 && $iy === $cnt - 1) || ($ix === $cnt - 1 && $iy === 0)) {
                    continue;
                }
                $markRect($centers[$ix] - 2, $centers[$iy] - 2, 5, 5);
            }
        }
        if ($version >= 7) {
            $markRect(0, $w - 11, 6, 3);
            $markRect($w - 11, 0, 3, 6);
        }

        // 去掩码并按蛇形读取全部码字
        $bits = [];
        $upward = true;
        for ($right = $w - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $w; $step++) {
                $y = $upward ? ($w - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $x = $right - $dx;
                    if (!$isFunc[$y][$x]) {
                        $v = $m[$y][$x];
                        $flip = false;
                        switch ($mask) {
                            case 0: $flip = (($x + $y) % 2) === 0; break;
                            case 1: $flip = ($y % 2) === 0; break;
                            case 2: $flip = ($x % 3) === 0; break;
                            case 3: $flip = (($x + $y) % 3) === 0; break;
                            case 4: $flip = ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0; break;
                            case 5: $flip = (($x * $y) % 6) === 0; break;
                            case 6: $flip = (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0; break;
                            case 7: $flip = (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0; break;
                        }
                        $bits[] = $flip ? ($v ^ 1) : $v;
                    }
                }
            }
            $upward = !$upward;
        }

        $totalCodewords = intdiv(count($bits), 8);
        $codewords = [];
        for ($i = 0; $i < $totalCodewords; $i++) {
            $b = 0;
            for ($j = 0; $j < 8; $j++) {
                $b = ($b << 1) | $bits[$i * 8 + $j];
            }
            $codewords[] = $b;
        }

        // 去交织为数据块与 RS 纠错块，并在 GF(256) 上校验每个块的 RS 伴随式全为 0
        [$eccPerBlock, $totalBlocks] = self::RS_TABLE[$version][$ec];
        $rawModules = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $rawModules -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($version >= 7) {
                $rawModules -= 36;
            }
        }
        $totalData = intdiv($rawModules, 8) - $eccPerBlock * $totalBlocks;
        $shortLen = intdiv($totalData, $totalBlocks);
        $numLong = $totalData % $totalBlocks;
        $numShort = $totalBlocks - $numLong;

        $dataBlocks = array_fill(0, $totalBlocks, []);
        $eccBlocks = array_fill(0, $totalBlocks, []);
        $pos = 0;
        $maxDataLen = $shortLen + ($numLong > 0 ? 1 : 0);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $blen = $shortLen + ($b >= $numShort ? 1 : 0);
                if ($i < $blen) {
                    $dataBlocks[$b][] = $codewords[$pos++];
                }
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            for ($b = 0; $b < $totalBlocks; $b++) {
                $eccBlocks[$b][] = $codewords[$pos++];
            }
        }

        // GF(256) 伴随式检验：多项式在 α^0..α^(ecLen-1) 处求值必须全为 0
        for ($b = 0; $b < $totalBlocks; $b++) {
            $fullPoly = array_merge($dataBlocks[$b], $eccBlocks[$b]);
            for ($s = 0; $s < $eccPerBlock; $s++) {
                $val = 0;
                $x = 1;
                $aS = $this->gfPow($s);
                for ($k = count($fullPoly) - 1; $k >= 0; $k--) {
                    if ($fullPoly[$k] !== 0) {
                        $val ^= $this->gfMul($fullPoly[$k], $x);
                    }
                    $x = $this->gfMul($x, $aS);
                }
                $this->assertSame(0, $val, "v{$version} block {$b} RS 伴随式 {$s} 非零");
            }
        }

        // 按版本拼接原始数据流并解析各分段
        $streamBytes = [];
        for ($b = 0; $b < $totalBlocks; $b++) {
            foreach ($dataBlocks[$b] as $byte) {
                $streamBytes[] = $byte;
            }
        }
        $streamBits = [];
        foreach ($streamBytes as $byte) {
            for ($j = 7; $j >= 0; $j--) {
                $streamBits[] = ($byte >> $j) & 1;
            }
        }

        $idx = 0;
        $readBits = static function (int $n) use (&$idx, $streamBits): int {
            $v = 0;
            for ($i = 0; $i < $n; $i++) {
                $v = ($v << 1) | ($streamBits[$idx++] ?? 0);
            }
            return $v;
        };
        $cntBits = static function (int $mode) use ($version): int {
            $g = $version <= 9 ? 0 : ($version <= 26 ? 1 : 2);
            return $mode === 1 ? [10, 12, 14][$g] : ($mode === 2 ? [9, 11, 13][$g] : [8, 16, 16][$g]);
        };

        $alnum = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';
        $text = '';
        $total = count($streamBits);
        while ($idx + 4 <= $total) {
            $mode = $readBits(4);
            if ($mode === 0) {
                break;
            }
            $len = $readBits($cntBits($mode));
            if ($mode === 1) {
                $rem = $len;
                while ($rem >= 3) {
                    $text .= str_pad((string)$readBits(10), 3, '0', STR_PAD_LEFT);
                    $rem -= 3;
                }
                if ($rem === 2) {
                    $text .= str_pad((string)$readBits(7), 2, '0', STR_PAD_LEFT);
                } elseif ($rem === 1) {
                    $text .= (string)$readBits(4);
                }
            } elseif ($mode === 2) {
                $rem = $len;
                while ($rem >= 2) {
                    $v = $readBits(11);
                    $text .= $alnum[intdiv($v, 45)] . $alnum[$v % 45];
                    $rem -= 2;
                }
                if ($rem === 1) {
                    $text .= $alnum[$readBits(6)];
                }
            } elseif ($mode === 4) {
                $buf = '';
                for ($i = 0; $i < $len; $i++) {
                    $buf .= chr($readBits(8));
                }
                $text .= $buf;
            } else {
                $this->fail("未预期的模式指示符：{$mode}");
            }
        }

        return ['text' => $text, 'version' => $version, 'mask' => $mask, 'level' => $level];
    }

    /** GF(256) 乘法（本原多项式 0x11D） */
    private function gfMul(int $a, int $b): int
    {
        $r = 0;
        while ($b > 0) {
            if ($b & 1) {
                $r ^= $a;
            }
            $a <<= 1;
            if ($a & 0x100) {
                $a ^= 0x11D;
            }
            $b >>= 1;
        }

        return $r;
    }

    /** GF(256) 幂运算 2^exp */
    private function gfPow(int $exp): int
    {
        $r = 1;
        $base = 2;
        while ($exp > 0) {
            if ($exp & 1) {
                $r = $this->gfMul($r, $base);
            }
            $base = $this->gfMul($base, $base);
            $exp >>= 1;
        }

        return $r;
    }
}
