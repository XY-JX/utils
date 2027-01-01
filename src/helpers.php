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
    /** @return string|false URL-safe Base64 严格解码（失败返回 false） */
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
     * @param mixed $data 待编码数组或字符串
     */
    function encode_data($data): string
    {
        return is_array($data) ? 'A:' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : 'S:' . (string)$data;
    }
}

if (!function_exists('decode_data')) {
    /**
     * 按类型前缀还原数组或字符串（非法格式返回 false）
     *
     * @return mixed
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
    /**
     * 数字人民币转中文大写
     *
     * @param int|float|string $amount 金额
     */
    function rmb_capital($amount): string
    {
        return Rmb::rmbCapital($amount);
    }
}

if (!function_exists('encrypt_data')) {
    /**
     * 快捷对称加密字符串或数组
     *
     * @param mixed $data 待加密数据
     */
    function encrypt_data($data, string $key = ''): string
    {
        return Encryption::encrypt($data, $key);
    }
}

if (!function_exists('decrypt_data')) {
    /**
     * 快捷对称解密密文（失败返回 false）
     *
     * @return mixed
     */
    function decrypt_data(string $payload, string $key = '')
    {
        return Encryption::decrypt($payload, $key);
    }
}

if (!function_exists('generate_key')) {
    /**
     * 生成 RSA 密钥对（路径为空则直接回填 PEM 内容，路径非空则写入文件）
     *
     * @param string &$public_key 公钥文件路径或留空接收公钥内容
     * @param string &$private_key 私钥文件路径或留空接收私钥内容
     * @return bool
     */
    function generate_key(string &$public_key, string &$private_key, int $bits = 2048, string $passphrase = ''): bool
    {
        $pair = Rsa::generateKeyPair($bits, $passphrase);
        if ($public_key === '') {
            $public_key = $pair['publicKey'];
        } elseif (@file_put_contents($public_key, $pair['publicKey']) === false) {
            return false;
        }
        if ($private_key === '') {
            $private_key = $pair['privateKey'];
        } elseif (@file_put_contents($private_key, $pair['privateKey']) === false) {
            return false;
        }
        return true;
    }
}

if (!function_exists('order_no')) {
    /** 生成 20 位订单号（年月日时分秒 + 8 位随机数） */
    function order_no(): string
    {
        return date('ymdHis') . random_int(10000000, 99999999);
    }
}

if (!function_exists('rand_string')) {
    /** 生成加密安全随机字符串（支持 ASCII 与 UTF-8 字符集） */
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
    /** 获取当天剩余秒数（不低于 $min） */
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
     * @param int|float|string $distance 半径（km）
     * @return array{lat_start: float, lat_end: float, lng_start: float, lng_end: float}
     */
    function location_range($lng, $lat, $distance = 2): array
    {
        $lng = (float)$lng;
        $lat = (float)$lat;
        $distance = (float)$distance;
        $earthRadius = 6378.137;
        $dLat = rad2deg($distance / $earthRadius);
        $dLng = rad2deg(2 * asin(sin($distance / (2 * $earthRadius)) / max(cos(deg2rad($lat)), 1e-12)));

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
     * @param int|float|string $lng1 经度 1
     * @param int|float|string $lat1 纬度 1
     * @param int|float|string $lng2 经度 2
     * @param int|float|string $lat2 纬度 2
     */
    function get_location_distance($lng1, $lat1, $lng2, $lat2): float
    {
        $rLat1 = deg2rad((float)$lat1);
        $rLat2 = deg2rad((float)$lat2);
        $dLat = $rLat1 - $rLat2;
        $dLng = deg2rad((float)$lng1) - deg2rad((float)$lng2);
        $h = max(0.0, min(1.0, sin($dLat / 2) ** 2 + cos($rLat1) * cos($rLat2) * (sin($dLng / 2) ** 2)));

        return (float)round(2 * asin(sqrt($h)) * 6370996.0, 0);
    }
}

if (!function_exists('get_location_distance_format')) {
    /**
     * 格式化两点距离（自动输出 km 或 m）
     *
     * @param int|float|string $lng1 经度 1
     * @param int|float|string $lat1 纬度 1
     * @param int|float|string $lng2 经度 2
     * @param int|float|string $lat2 纬度 2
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
     * @param array<mixed, mixed> $array 原始数组
     * @param array<int|string, int|string> $keys 保留键集合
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
     * 格式化二维数组（可指定多列与索引列）
     *
     * @param array<int|string, mixed> $array 二维数组
     * @param array<int|string, int|string> $keys 保留列键
     * @param int|string|null $index_key 索引列键
     * @param mixed $default 缺失默认值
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
     * @param array<int|string, mixed> $data 扁平节点列表
     * @param int|string $value 根父节点 ID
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
     * @param array<int|string, mixed> $array 奖品列表
     * @param string|false $stock 库存字段名（false 不校验库存）
     * @return array<string, mixed>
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
     * @param mixed $num 待转换数值
     * @return string|false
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
     * @param array<mixed, mixed> $array 待转换数组
     */
    function array_to_xml(array $array, string $root = 'xml'): string
    {
        if ($array === []) {
            return '';
        }

        $tag = static function (string $name): string {
            $name = preg_replace('/[^a-zA-Z0-9_\-.:]/', '', $name) ?? '';
            if ($name === '') {
                return 'item';
            }
            return preg_match('/^[a-zA-Z_:]/', $name) === 1 ? $name : '_' . $name;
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
     * @return mixed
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
    /** 生成纯 Base64 格式二维码（不写入服务器文件） */
    function generate_qrcode(string $text, string $level = 'M', int $size = 4, int $margin = 1): string
    {
        return QRcode::base64($text, $level, $size, $margin);
    }
}

if (!function_exists('generate_base64_qrcode')) {
    /** 生成 Base64 Data URI 格式二维码（纯内存，不写入服务器文件） */
    function generate_base64_qrcode(string $text, string $level = 'M', int $size = 4, int $margin = 1): string
    {
        return QRcode::dataUri($text, $level, $size, $margin);
    }
}
