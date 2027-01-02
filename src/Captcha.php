<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  纯 PHP 无 GD 验证码生成与校验类
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use xy_jx\Utils\bin\Png;

/**
 * 纯 PHP 无 GD 验证码类（位图渲染 + Sodium AEAD 无状态校验，无 GD、无外部字体）
 *
 * 静态配置项（与 Crypto、Encryption、Jwt 完全隔离，不跨类回退、不读环境变量）：
 * - key        : 验证码独立密钥，默认 ''（精确 32 字节原始密钥，支持 32 字节二进制或 32 位十六进制字符串）
 *
 * create($config) 配置项：
 * - secretKey  : 独立密钥，默认 ''（为空时使用 Captcha::setKey()；均未设置时抛 SodiumException）
 * - expire     : 有效期（秒），默认 300（<= 0 永不过期）
 * - length     : 非算术模式字符长度，默认 4
 * - math       : 是否生成算术验证码，默认 false
 * - dataUri    : 是否返回 data:image/png;base64,...，默认 true（false 时返回纯 Base64 字符串）
 * - code       : 指定固定验证码明文（仅测试/联用），默认 ''
 *
 * check($code, $key, $config) 配置项：
 * - secretKey  : 独立密钥，默认 ''（为空时使用 Captcha::setKey()）
 * - onVerified : 校验通过后的防重放回调 callable(string $key, string $code): bool（返回 false 则校验失败），默认 null
 */
class Captcha
{
    private const CODE_SET = '2345678abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY';

    /** @var string 验证码独立密钥（精确 32 字节原始密钥） */
    private static $key = '';

    private function __construct()
    {
    }

    /**
     * 设置验证码独立密钥（精确 32 字节原始密钥）
     *
     * @param string $key 32 字节原始密钥
     * @return void
     */
    public static function setKey(string $key): void
    {
        self::$key = $key;
    }

    /**
     * 清空验证码独立密钥配置
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$key = '';
    }

    /**
     * 生成验证码图片、明文与 AEAD 签名密钥
     *
     * @param array<string, mixed> $config
     * @return array{key: string, code: string, img: string}
     */
    public static function create(array $config = []): array
    {
        $secretKey = self::resolveKey($config);
        $expire = (int)($config['expire'] ?? 300);
        $length = (int)($config['length'] ?? 4);
        $fixed = trim((string)($config['code'] ?? ''));

        if ($fixed !== '') {
            $display = $fixed;
            $code = strtolower($fixed);
        } elseif (!empty($config['math'])) {
            $a = random_int(1, 30);
            $b = random_int(1, 30);
            if ($a < $b) {
                [$a, $b] = [$b, $a];
            }
            if (random_int(0, 1) === 1) {
                $display = "{$a} + {$b} = ?";
                $code = (string)($a + $b);
            } else {
                $display = "{$a} - {$b} = ?";
                $code = (string)($a - $b);
            }
        } else {
            $display = self::randomChars($length);
            $code = strtolower($display);
        }

        $expireAt = $expire > 0 ? time() + $expire : 0;
        $b64 = base64_encode(self::render($display));

        return [
            'key'  => Crypto::seal(['t' => 'captcha', 'c' => $code, 'e' => $expireAt], $secretKey),
            'code' => $code,
            'img'  => ($config['dataUri'] ?? true) ? 'data:image/png;base64,' . $b64 : $b64,
        ];
    }

    /**
     * 校验用户输入的验证码与签名密钥（支持 secretKey、onVerified 防重放回调）
     *
     * @param string $code 用户输入的验证码明文
     * @param string $key create() 返回的签名密钥
     * @param array<string, mixed> $config 可选配置（secretKey、onVerified）
     * @return bool 校验通过返回 true，否则返回 false
     */
    public static function check(string $code, string $key, array $config = []): bool
    {
        $code = strtolower(trim($code));
        if ($code === '' || $key === '') {
            return false;
        }

        $onVerified = $config['onVerified'] ?? null;
        if ($onVerified !== null && !is_callable($onVerified)) {
            throw new InvalidArgumentException('onVerified 回调必须为可调用对象或 null。');
        }

        $data = Crypto::open($key, self::resolveKey($config));
        if (!is_array($data) || ($data['t'] ?? '') !== 'captcha' || (($data['e'] ?? 0) > 0 && time() > $data['e']) || !hash_equals((string)$data['c'], $code)) {
            return false;
        }

        return $onVerified === null || call_user_func($onVerified, $key, $code) !== false;
    }

    /**
     * 解析验证码独立密钥（禁止跨类回退到 Crypto）
     *
     * @param array<string, mixed> $config 可选配置
     * @return string 32 字节原始密钥
     */
    private static function resolveKey(array $config): string
    {
        $key = (string)($config['secretKey'] ?? '') ?: self::$key;
        if ($key === '') {
            throw new \SodiumException('未配置验证码密钥。');
        }
        return $key;
    }

    /**
     * 从安全字符集中生成随机验证码字符串
     *
     * @param int $length 字符长度
     * @return string 随机字符串
     */
    private static function randomChars(int $length): string
    {
        $max = strlen(self::CODE_SET) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::CODE_SET[random_int(0, $max)];
        }
        return $out;
    }

    /**
     * 纯 PHP 渲染验证码 RGB 画布并编码为 PNG 二进制串
     *
     * @param string $text 待绘制文本
     * @return string PNG 二进制数据
     */
    private static function render(string $text): string
    {
        $chars = str_split($text);
        $cell = (int)round((count($chars) > 6 ? 21 : 25) / 7);
        $charW = 5 * $cell;
        $charH = 7 * $cell;
        $stepX = $charW + $cell * 2;

        $v = random_int(180, 255);
        $bg = [$v, $v, $v];
        $fg = [random_int(18, 95), random_int(24, 105), random_int(42, 130)];

        $w = max(96, count($chars) * $stepX + $cell * 4);
        $h = max(36, $charH + $cell * 5);
        $canvas = array_fill(0, $h, array_fill(0, $w, $bg));

        $dots = max(16, (int)(($w * $h) / 260));
        for ($i = 0; $i < $dots; $i++) {
            $canvas[random_int(0, $h - 1)][random_int(0, $w - 1)] = [random_int(175, 228), random_int(175, 228), random_int(175, 228)];
        }

        $curve = [(int)round($bg[0] + ($fg[0] - $bg[0]) * 0.28), (int)round($bg[1] + ($fg[1] - $bg[1]) * 0.28), (int)round($bg[2] + ($fg[2] - $bg[2]) * 0.28)];
        $amp = (int)($h * 0.14);
        $freq = random_int(16, 28) / 100.0;
        $phase = random_int(0, 314) / 100.0;
        for ($x = 0; $x < $w; $x++) {
            $cy = (int)round($h * 0.5 + $amp * sin($x * $freq + $phase));
            $canvas[$cy][$x] = $curve;
        }

        $totalW = count($chars) * $stepX - $cell * 2;
        $startX = max(2, (int)(($w - $totalW) / 2));
        $baseY = max(2, (int)(($h - $charH) / 2));
        $glyphs = self::glyphs();

        foreach ($chars as $idx => $ch) {
            $rows = $glyphs[$ch] ?? $glyphs['?'];
            $ox = $startX + $idx * $stepX;
            $oy = $baseY + random_int(-$cell, $cell);
            for ($r = 0; $r < 7; $r++) {
                $bits = $rows[$r];
                for ($c = 0; $c < 5; $c++) {
                    if (!($bits & (1 << (4 - $c)))) {
                        continue;
                    }
                    $px = $ox + $c * $cell;
                    $py = $oy + $r * $cell;
                    for ($dy = 0; $dy < $cell; $dy++) {
                        for ($dx = 0; $dx < $cell; $dx++) {
                            $canvas[$py + $dy][$px + $dx] = $fg;
                        }
                    }
                }
            }
        }

        $raw = '';
        foreach ($canvas as $row) {
            $raw .= "\x00";
            foreach ($row as $rgb) {
                $raw .= chr($rgb[0]) . chr($rgb[1]) . chr($rgb[2]);
            }
        }

        return Png::fromRgb($w, $h, $raw);
    }

    /** @return array<string, int[]> 内置 5x7 位图字形库 */
    private static function glyphs(): array
    {
        static $map;
        if ($map !== null) {
            return $map;
        }

        $hex = [
            '0' => '0E11131519110E', '1' => '040C040404040E', '2' => '0E11010204081F', '3' => '0E11010601110E',
            '4' => '02060A121F0202', '5' => '1F101E0101110E', '6' => '0608101E11110E', '7' => '1F010204080808',
            '8' => '0E11110E11110E', '9' => '0E11110F01020C',
            'a' => '00000E011F110F', 'b' => '1010161911111E', 'c' => '00000E1110110E', 'd' => '01010F1111110F',
            'e' => '00000E111F100E', 'f' => '0609081C080808', 'g' => '00000F11110F010E', 'h' => '10101619111111',
            'i' => '04000C0404040E', 'j' => '0200060202120C', 'k' => '10101214181412', 'l' => '0C04040404040E',
            'm' => '00001A15151515', 'n' => '00001619111111', 'o' => '00000E1111110E', 'p' => '00001E11111E1010',
            'q' => '00000F11110F0101', 'r' => '00001619101010', 's' => '00000F100E011E', 't' => '08081C08080906',
            'u' => '0000111111110F', 'v' => '00001111110A04', 'w' => '0000111515150A', 'x' => '0000110A040A11',
            'y' => '00001111110F010E', 'z' => '00001F0204081F',
            'A' => '0E11111F111111', 'B' => '1E11111E11111E', 'C' => '0E11101010110E', 'D' => '1E11111111111E',
            'E' => '1F10101E10101F', 'F' => '1F10101E101010', 'G' => '0E11101711110F', 'H' => '1111111F111111',
            'I' => '0E04040404040E', 'J' => '0702020212120C', 'K' => '11121418141211', 'L' => '1010101010101F',
            'M' => '111B1515111111', 'N' => '11191915131311', 'O' => '0E11111111110E', 'P' => '1E11111E101010',
            'Q' => '0E11111115120D', 'R' => '1E11111E141211', 'S' => '0F10100E01111E', 'T' => '1F040404040404',
            'U' => '1111111111110E', 'V' => '11111111110A04', 'W' => '1111111515150A', 'X' => '11110A040A1111',
            'Y' => '11110A04040404', 'Z' => '1F01020408101F',
            '+' => '0004041F040400', '-' => '0000001F000000', '=' => '00001F001F0000', '?' => '0E110102040004',
            '*' => '00150E1F0E1500', '/' => '01010204081010', '.' => '00000000000C0C', ':' => '000C0C000C0C00',
            '!' => '04040404040004', ' ' => '00000000000000',
        ];

        $map = [];
        foreach ($hex as $ch => $h) {
            $map[$ch] = array_map('hexdec', str_split($h, 2));
        }
        return $map;
    }
}
