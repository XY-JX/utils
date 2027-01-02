<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  全局便捷辅助函数
// +----------------------------------------------------------------------

use xy_jx\Utils\Encryption;
use xy_jx\Utils\QRcode;
use xy_jx\Utils\Rmb;
use xy_jx\Utils\Rsa;
use xy_jx\Utils\bin\Core;

if (!function_exists('url_safe_encode')) {
    /** URL-safe Base64 无填充编码 */
    function url_safe_encode(string $data): string
    {
        return sodium_bin2base64($data, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}

if (!function_exists('url_safe_decode')) {
    /**
     * URL-safe Base64 严格解码（失败返回 false）
     *
     * @param string $data URL-safe Base64 字符串
     * @return string|false 解码后的原始二进制字符串；失败返回 false
     */
    function url_safe_decode(string $data)
    {
        if ($data === '') {
            return false;
        }
        try {
            return sodium_base642bin($data, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING, '');
        } catch (\SodiumException $e) {
            return false;
        }
    }
}

if (!function_exists('encode_data')) {
    /**
     * 将数组或字符串编码为带类型前缀的字符串
     *
     * @param mixed $data 待加密的数组或字符串
     * @return string 带类型前缀（A: / S:）的明文字符串
     */
    function encode_data($data): string
    {
        return is_array($data) ? 'A:' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : 'S:' . (string)$data;
    }
}

if (!function_exists('decode_data')) {
    /**
     * 按类型前缀还原数组或字符串（失败返回 false）
     *
     * @param string $plain 待还原的明文字符串
     * @return mixed 还原后的数组或字符串；非法格式返回 false
     */
    function decode_data(string $plain)
    {
        if (strncmp($plain, 'A:', 2) === 0) {
            $decoded = json_decode(substr($plain, 2), true);
            return is_array($decoded) ? $decoded : false;
        }
        return strncmp($plain, 'S:', 2) === 0 ? substr($plain, 2) : false;
    }
}

if (!function_exists('rmb_capital')) {
    /** @param int|float|string $amount 数字人民币转中文大写（非法或超范围返回空串） */
    function rmb_capital($amount): string
    {
        return Rmb::rmbCapital($amount);
    }
}

if (!function_exists('encrypt_data')) {
    /**
     * 快捷对称加密字符串或数组（委托 Encryption::encrypt，原始二进制密文，不自动生成密钥或 IV）
     *
     * @param mixed $data 待加密的字符串或数组
     * @param string $key 可选密钥（为空时回退 Encryption::getKey()）
     * @param string $iv 可选初始向量（长度需匹配所选算法，为空时回退 Encryption::getIv()）
     * @param string &$tag 认证标签引用输出参数（AEAD 算法写入生成的认证标签）
     * @param string $cipher 可选加密算法（为空时回退 Encryption::getCipher()，默认 'aes-256-gcm'）
     * @return string|false 原始二进制密文；失败返回 false
     */
    function encrypt_data($data, string $key = '', string $iv = '', string &$tag = '', string $cipher = '')
    {
        return Encryption::encrypt($data, $key, $iv, $tag, $cipher);
    }
}

if (!function_exists('decrypt_data')) {
    /**
     * 快捷对称解密原始密文（委托 Encryption::decrypt，失败返回 false）
     *
     * @param string $payload 原始二进制密文（支持本库密文与第三方原始密文）
     * @param string $key 可选密钥（为空时回退 Encryption::getKey()）
     * @param string $iv 可选初始向量（为空时回退 Encryption::getIv()）
     * @param string $tag 可选认证标签（仅 AEAD 算法使用，为空时回退 Encryption::getTag()）
     * @param string $cipher 可选加密算法（为空时回退 Encryption::getCipher()，默认 'aes-256-gcm'）
     * @return mixed 还原后的字符串或数组；失败返回 false
     */
    function decrypt_data(string $payload, string $key = '', string $iv = '', string $tag = '', string $cipher = '')
    {
        return Encryption::decrypt($payload, $key, $iv, $tag, $cipher);
    }
}

if (!function_exists('generate_key')) {
    /**
     * 生成 RSA 密钥对（路径为空回填内容，路径非空写入文件）
     *
     * @param string &$public_key 公钥 PEM 输出变量或写入文件路径
     * @param string &$private_key 私钥 PEM 输出变量或写入文件路径
     * @param int $bits 密钥位宽，默认 2048
     * @param string $passphrase 私钥密码，默认 ''
     * @return bool 生成或写入文件成功返回 true，否则返回 false
     */
    function generate_key(string &$public_key, string &$private_key, int $bits = 2048, string $passphrase = ''): bool
    {
        $pair = Rsa::generateKeyPair($bits, $passphrase);
        foreach (['publicKey' => &$public_key, 'privateKey' => &$private_key] as $k => &$target) {
            if ($target === '') {
                $target = $pair[$k];
            } elseif (@file_put_contents($target, $pair[$k]) === false) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('order_no')) {
    /** 生成 20 位订单号（年月日时分秒 + 8 位加密安全随机数） */
    function order_no(): string
    {
        return date('ymdHis') . random_int(10000000, 99999999);
    }
}

if (!function_exists('rand_string')) {
    /**
     * 生成加密安全随机字符串（支持 ASCII 与 UTF-8 字符集）
     *
     * @param int $length 生成长度，默认 4
     * @param string $seeds 候选字符集，默认去除易混淆字符的字母数字
     */
    function rand_string(int $length = 4, string $seeds = '2345678abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY'): string
    {
        $chars = $seeds === '' ? [] : preg_split('//u', $seeds, -1, PREG_SPLIT_NO_EMPTY);
        $out = '';
        for ($i = 0, $max = count($chars) - 1; $i < $length && $max >= 0; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }
}

if (!function_exists('UUID')) {
    /** 生成 RFC 4122 标准 UUID v4 */
    function UUID(): string
    {
        $hex = bin2hex(random_bytes(16));
        $hex[12] = '4';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}

if (!function_exists('global_id')) {
    /** 生成 39 位时间前缀全局唯一 ID */
    function global_id(): string
    {
        return Core::globalId();
    }
}

if (!function_exists('day_surplus_time')) {
    /**
     * 获取当天剩余秒数（不低于 $min）
     *
     * @param int $min 最小返回秒数，默认 0
     */
    function day_surplus_time(int $min = 0): int
    {
        $now = time();
        return max(strtotime('tomorrow', $now) - $now, $min);
    }
}

if (!function_exists('location_range')) {
    /**
     * 根据经纬度与半径（km）返回边界经纬度范围
     *
     * @param int|float|string $lng 经度
     * @param int|float|string $lat 纬度
     * @param int|float|string $distance 半径（km），默认 2
     * @return array{lat_start: float, lat_end: float, lng_start: float, lng_end: float}
     */
    function location_range($lng, $lat, $distance = 2): array
    {
        $lng = (float)$lng;
        $lat = (float)$lat;
        $distance = (float)$distance;
        $r = 6378.137;
        $dLat = rad2deg($distance / $r);
        $dLng = rad2deg(2 * asin(sin($distance / (2 * $r)) / max(cos(deg2rad($lat)), 1e-12)));
        return [
            'lat_start' => round($lat - $dLat, 7),
            'lat_end'   => round($lat + $dLat, 7),
            'lng_start' => round($lng - $dLng, 7),
            'lng_end'   => round($lng + $dLng, 7),
        ];
    }
}

if (!function_exists('get_location_distance')) {
    /**
     * 计算两点球面距离（单位：m）
     *
     * @param int|float|string $lng1 起点经度
     * @param int|float|string $lat1 起点纬度
     * @param int|float|string $lng2 终点经度
     * @param int|float|string $lat2 终点纬度
     */
    function get_location_distance($lng1, $lat1, $lng2, $lat2): float
    {
        $rLat1 = deg2rad((float)$lat1);
        $rLat2 = deg2rad((float)$lat2);
        $h = max(0.0, min(1.0, sin(($rLat1 - $rLat2) / 2) ** 2 + cos($rLat1) * cos($rLat2) * (sin((deg2rad((float)$lng1) - deg2rad((float)$lng2)) / 2) ** 2)));
        return (float)round(2 * asin(sqrt($h)) * 6370996.0, 0);
    }
}

if (!function_exists('get_location_distance_format')) {
    /**
     * 格式化两点距离（自动输出 km 或 m）
     *
     * @param int|float|string $lng1 起点经度
     * @param int|float|string $lat1 起点纬度
     * @param int|float|string $lng2 终点经度
     * @param int|float|string $lat2 终点纬度
     */
    function get_location_distance_format($lng1, $lat1, $lng2, $lat2): string
    {
        $m = get_location_distance($lng1, $lat1, $lng2, $lat2);
        return $m > 1000 ? round($m / 1000, 1) . 'km' : $m . 'm';
    }
}

if (!function_exists('format_array')) {
    /**
     * 按指定键集合格式化一维数组
     *
     * @param array<mixed, mixed> $array 原始一维数组
     * @param array<int|string, int|string> $keys 保留的键名列表（为空则返回原数组）
     * @param string $default 缺失键填充的默认值
     * @return array<mixed, mixed>
     */
    function format_array(array $array, array $keys = [], string $default = ''): array
    {
        if ($keys === []) {
            return $array;
        }
        $item = [];
        foreach ($keys as $key) {
            $item[$key] = array_key_exists($key, $array) ? $array[$key] : $default;
        }
        return $item;
    }
}

if (!function_exists('format_two_array')) {
    /**
     * 格式化二维数组（可指定保留列与索引列）
     *
     * @param array<int|string, mixed> $array 原始二维数组
     * @param array<int|string, int|string> $keys 保留的键名列表（为空则保留全部）
     * @param int|string|null $index_key 作为返回数组键的列名，默认 null
     * @param mixed $default 缺失键填充的默认值，默认 ''
     * @return array<int|string, array<mixed, mixed>>
     */
    function format_two_array(array $array, array $keys = [], $index_key = null, $default = ''): array
    {
        $result = [];
        $hasIndex = $index_key !== null && $index_key !== '';
        foreach ($array as $v) {
            if (!is_array($v)) {
                continue;
            }
            $item = format_array($v, $keys, (string)$default);
            if ($hasIndex && array_key_exists($index_key, $v)) {
                $result[$v[$index_key]] = $item;
            } else {
                $result[] = $item;
            }
        }
        return $result;
    }
}

if (!function_exists('recursion')) {
    /**
     * 将扁平数组递归构建为树形结构
     *
     * @param array<int|string, mixed> $data 扁平数据列表
     * @param int|string $value 根节点父 ID 值，默认 0
     * @param string $child 子节点字段名，默认 'child'
     * @param string $pid 父 ID 字段名，默认 'pid'
     * @param string $id 主键 ID 字段名，默认 'id'
     * @return array<int, array<string, mixed>>
     */
    function recursion(array $data, $value = 0, string $child = 'child', string $pid = 'pid', string $id = 'id'): array
    {
        $tree = [];
        foreach ($data as $key => $item) {
            if (isset($item[$pid]) && $item[$pid] == $value) {
                unset($data[$key]);
                $item[$child] = isset($item[$id]) ? recursion($data, $item[$id], $child, $pid, $id) : [];
                $tree[] = $item;
            }
        }
        return $tree;
    }
}

if (!function_exists('luck_draw')) {
    /**
     * 按权重抽奖（传入 $stock 字段名时自动跳过无库存项）
     *
     * @param array<int|string, mixed> $array 奖品列表（每项包含权重字段）
     * @param string $chance 权重字段名，默认 'chance'
     * @param string|false $stock 库存字段名（false 表示不校验库存），默认 false
     * @return array<string, mixed> 中奖项；无效返回空数组
     */
    function luck_draw(array $array, string $chance = 'chance', $stock = false): array
    {
        $pool = [];
        foreach ($array as $item) {
            $w = (int)($item[$chance] ?? 0);
            if ($w > 0 && ($stock === false || (int)($item[$stock] ?? 0) > 0)) {
                $pool[] = $item;
            }
        }
        $sum = array_sum(array_column($pool, $chance));
        if ($sum <= 0) {
            return [];
        }
        $rand = random_int(1, $sum);
        foreach ($pool as $item) {
            $rand -= (int)$item[$chance];
            if ($rand <= 0) {
                return $item;
            }
        }
        return [];
    }
}

if (!function_exists('many_convert')) {
    /**
     * 多进制高精度转换（支持 2~62 进制）
     *
     * @param mixed $num 待转换的数值或字符串
     * @param int $current 原进制（2~62），默认 10
     * @param int $result 目标进制（2~62），默认 36
     * @return string|false 转换后的字符串；非法输入返回 false
     */
    function many_convert($num, int $current = 10, int $result = 36)
    {
        return Core::baseConvert($num, $current, $result);
    }
}

if (!function_exists('array_to_xml')) {
    /**
     * 将数组安全转换为 XML 字符串
     *
     * @param array<mixed, mixed> $array 待转换的数组
     * @param string $root 根节点标签名，默认 'xml'
     */
    function array_to_xml(array $array, string $root = 'xml'): string
    {
        if ($array === []) {
            return '';
        }

        $tag = static function (string $name): string {
            $name = preg_replace('/[^a-zA-Z0-9_\-.:]/', '', $name) ?? '';
            return $name === '' ? 'item' : (preg_match('/^[a-zA-Z_:]/', $name) === 1 ? $name : '_' . $name);
        };

        $render = static function (array $items, string $rootTag) use (&$render, $tag): string {
            $xml = '<' . $rootTag . '>';
            foreach ($items as $k => $v) {
                $t = is_int($k) ? 'item' : $tag((string)$k);
                if (is_array($v)) {
                    $xml .= $render($v, $t);
                } elseif ($v === null) {
                    $xml .= '<' . $t . '/>';
                } elseif (is_bool($v)) {
                    $xml .= '<' . $t . '>' . ($v ? '1' : '0') . '</' . $t . '>';
                } elseif (is_int($v) || is_float($v)) {
                    $xml .= '<' . $t . '>' . $v . '</' . $t . '>';
                } else {
                    $xml .= '<' . $t . '><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string)$v) . ']]></' . $t . '>';
                }
            }
            return $xml . '</' . $rootTag . '>';
        };

        return $render($array, $tag($root));
    }
}

if (!function_exists('xml_to_array')) {
    /**
     * 将 XML 字符串解析为数组（禁用外部网络访问，失败返回 false）
     *
     * @param string $xml XML 字符串
     * @return mixed 解析后的数组；失败返回 false
     */
    function xml_to_array(string $xml)
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $el = simplexml_load_string(trim($xml), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
            return $el === false ? false : json_decode((string)json_encode($el), true);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }
}

if (!function_exists('generate_qrcode')) {
    /**
     * 生成纯 Base64 格式二维码（不写入服务器文件）
     *
     * @param string $text 二维码内容
     * @param string $level 纠错等级（'L'/'M'/'Q'/'H'），默认 'M'
     * @param int $size 单模块像素缩放倍数，默认 4
     * @param int $margin 静默区宽度（模块数），默认 1
     */
    function generate_qrcode(string $text, string $level = 'M', int $size = 4, int $margin = 1): string
    {
        return QRcode::base64($text, $level, $size, $margin);
    }
}

if (!function_exists('generate_base64_qrcode')) {
    /**
     * 生成 Base64 Data URI 格式二维码（纯内存，不写入服务器文件）
     *
     * @param string $text 二维码内容
     * @param string $level 纠错等级（'L'/'M'/'Q'/'H'），默认 'M'
     * @param int $size 单模块像素缩放倍数，默认 4
     * @param int $margin 静默区宽度（模块数），默认 1
     */
    function generate_base64_qrcode(string $text, string $level = 'M', int $size = 4, int $margin = 1): string
    {
        return QRcode::dataUri($text, $level, $size, $margin);
    }
}
