<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Rmb 数字人民币转中文大写单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use PHPUnit\Framework\TestCase;
use xy_jx\Utils\Rmb;

/**
 * Rmb 类单元测试
 */
class RmbTest extends TestCase
{
    /** 测试常见整数、小数、浮点输入、中间零、进位、负数与超大数 */
    public function testStandardCases(): void
    {
        $cases = [
            '0'                 => '零圆整',
            '0.00'              => '零圆整',
            '0.5'               => '零圆伍角',
            '0.05'              => '零圆零角伍分',
            '0.005'             => '零圆零角零分伍厘',
            '0.0001'            => '零圆零角零分零厘壹毫',
            '123.4567'          => '壹佰贰拾叁圆肆角伍分陆厘柒毫',
            '1'                 => '壹圆整',
            '10'                => '壹拾圆整',
            '1005'              => '壹仟零伍圆整',
            '10005'             => '壹万零伍圆整',
            '100050'            => '壹拾万零伍拾圆整',
            '100000005'         => '壹亿零伍圆整',
            '100000000'         => '壹亿圆整',
            '1000000000000'     => '壹兆圆整',
            '10000000000000000' => '壹京圆整',
            '100.00'            => '壹佰圆整',
            '10050.5'           => '壹万零伍拾圆伍角',
            '123456.78'         => '壹拾贰万叁仟肆佰伍拾陆圆柒角捌分',
            '0.99999'           => '壹圆整',
            '99.99999'          => '壹佰圆整',
            '-12.34'            => '负壹拾贰圆叁角肆分',
            '-0'                => '零圆整',
            '-0.0'              => '零圆整',
            '1e5'               => '壹拾万圆整',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, Rmb::rmbCapital((string)$input), "金额 [{$input}] 转换不符");
        }

        // 原生 int / float 输入
        $this->assertSame('壹佰圆整', Rmb::rmbCapital(100));
        $this->assertSame('壹拾贰圆叁角肆分', Rmb::rmbCapital(12.34));
        $this->assertSame('负零圆伍角', Rmb::rmbCapital(-0.5));
        $this->assertSame('负零圆伍角', Rmb::rmbCapital('-0.5'));
        $this->assertSame('零圆整', Rmb::rmbCapital(0.0));
        $this->assertSame('零圆整', Rmb::rmbCapital(-0.0));
    }

    /** 测试非法输入与 NAN/INF 返回空字符串 */
    public function testInvalidInputs(): void
    {
        foreach (['', '   ', 'abc', '12.3.4', 'NaN', 'INF'] as $bad) {
            $this->assertSame('', Rmb::rmbCapital($bad), "非法输入 [{$bad}] 应返回空串");
        }
        $this->assertSame('', Rmb::rmbCapital(NAN));
        $this->assertSame('', Rmb::rmbCapital(INF));
        $this->assertSame('', Rmb::rmbCapital('1e20'));
        $this->assertSame('', Rmb::rmbCapital('1e30'));
    }
}
