<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  数字人民币转中文大写
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

/**
 * 数字金额转中文人民币大写类（无静态配置）
 *
 * 说明：支持最高 20 位整数（至“京”）与 4 位小数（角/分/厘/毫），非法输入或非有限数、超范围金额返回 ''。
 */
class Rmb
{
    private const NUM = ['零', '壹', '贰', '叁', '肆', '伍', '陆', '柒', '捌', '玖'];
    private const INT = ['', '拾', '佰', '仟'];
    private const BIG = ['', '万', '亿', '兆', '京'];
    private const DEC = ['角', '分', '厘', '毫'];

    /**
     * 数字金额转中文人民币大写（非法输入返回空字符串）
     *
     * @param int|float|string $amount 数字金额（最高 20 位整数与 4 位小数）
     * @return string 中文大写金额；非法或超范围返回 ''
     */
    public static function rmbCapital($amount): string
    {
        if (!is_numeric($amount) || !is_finite((float)$amount)) {
            return '';
        }

        $neg = (float)$amount < 0;
        [$int, $dec] = explode('.', sprintf('%.4F', abs((float)$amount)));
        $int = ltrim($int, '0');
        $dec = rtrim($dec, '0');
        if (strlen($int) > 20) {
            return '';
        }

        $text = ($int === '' ? '零' : self::int2cn($int)) . '圆';
        if ($dec === '') {
            $text .= '整';
        } else {
            foreach (str_split($dec) as $i => $d) {
                $text .= self::NUM[(int)$d] . self::DEC[$i];
            }
        }

        return $neg && ($int !== '' || $dec !== '') ? '负' . $text : $text;
    }

    /**
     * 将整数部分字符串按 4 位分组转为中文大写
     *
     * @param string $int 非零数字字符串
     * @return string 中文大写整数部分
     */
    private static function int2cn(string $int): string
    {
        $groups = str_split(str_pad($int, (int)ceil(strlen($int) / 4) * 4, '0', STR_PAD_LEFT), 4);
        $last = count($groups) - 1;
        $out = $zero = '';

        foreach ($groups as $i => $group) {
            $value = (int)$group;
            if ($value === 0) {
                $zero = ($out !== '');
                continue;
            }
            if ($out !== '' && ($zero || $value < 1000)) {
                $out .= '零';
            }
            $out .= self::group2cn($group) . (self::BIG[$last - $i] ?? '');
            $zero = ($value % 1000 === 0);
        }

        return $out;
    }

    /**
     * 将 4 位数字组转为中文大写
     *
     * @param string $group 4 位数字串
     * @return string 组内中文大写
     */
    private static function group2cn(string $group): string
    {
        $out = '';
        $zero = false;

        foreach (str_split($group) as $pos => $d) {
            $d = (int)$d;
            if ($d === 0) {
                $zero = ($out !== '');
            } else {
                $out .= ($zero ? '零' : '') . self::NUM[$d] . self::INT[3 - $pos];
                $zero = false;
            }
        }

        return $out;
    }
}
