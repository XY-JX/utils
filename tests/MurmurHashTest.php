<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  MurmurHash3 32 位散列单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
use xy_jx\Utils\MurmurHash;

/**
 * MurmurHash 类单元测试
 */
class MurmurHashTest extends TestCase
{
    /** 测试标准 MurmurHash3 32 位官方校验值 */
    public function testStandardVectors(): void
    {
        $this->assertSame('00000000', MurmurHash::hash3Hex('', 0));
        $this->assertSame(0, MurmurHash::hash3Int('', 0));

        $this->assertSame('248bfa47', MurmurHash::hash3Hex('hello', 0));
        $this->assertSame(0x248bfa47, MurmurHash::hash3Int('hello', 0));

        $this->assertSame('bb4abcad', MurmurHash::hash3Hex('hello', 1));
        $this->assertSame('a4c4d4bd', MurmurHash::hash3Hex('foobar', 0));
        $this->assertSame('2e4ff723', MurmurHash::hash3Hex('The quick brown fox jumps over the lazy dog', 0));
    }

    /** 测试多种字符串长度、默认种子、负数种子、长文本与 UTF-8 */
    public function testVariousLengthsAndFormats(): void
    {
        foreach (['', 'a', 'ab', 'abc', 'abcd', 'abcde', 'abcdefg', 'abcdefgh', 'abcdefghi', '中文散列测试', str_repeat('xy_jx-', 200)] as $s) {
            $int = MurmurHash::hash3Int($s);
            $hex = MurmurHash::hash3Hex($s);
            $b32 = MurmurHash::hash3($s);
            $this->assertGreaterThanOrEqual(0, $int);
            $this->assertLessThanOrEqual(0xffffffff, $int);
            $this->assertSame(8, strlen($hex));
            $this->assertSame($int, (int)hexdec($hex));
            $this->assertSame(base_convert((string)$int, 10, 32), $b32);
        }

        // 默认种子等价于 0，负数种子与 PHP_INT_MIN 安全归约为 32 位无符号整数且不触发弃用告警
        $this->assertSame(MurmurHash::hash3Hex('abc'), MurmurHash::hash3Hex('abc', 0));
        foreach ([-1, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            $neg = MurmurHash::hash3Int('abc', $seed);
            $this->assertGreaterThanOrEqual(0, $neg);
            $this->assertLessThanOrEqual(0xffffffff, $neg);
        }
    }
}
