<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Excel、内部公用工具（Core/Png）与 helpers.php 全量单元测试
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace xy_jx\Utils\Tests;

use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use xy_jx\Utils\bin\Core;
use xy_jx\Utils\bin\Png;
use xy_jx\Utils\Excel;

/**
 * Excel、内部基础工具类与全局辅助函数综合测试
 */
class HelpersAndUtilsTest extends TestCase
{
    /** 初始化基础密钥环境 */
    protected function setUp(): void
    {
        \xy_jx\Utils\Encryption::setKey(str_pad('helpers-unit-test-key', 32, '!'));
    }

    /** 清理全局密钥 */
    protected function tearDown(): void
    {
        \xy_jx\Utils\Encryption::reset();
    }

    /** 测试 encode_data / decode_data 与 url_safe_encode / url_safe_decode */
    public function testDataEncodingAndUrlSafeBase64(): void
    {
        $this->assertSame('S:hello', encode_data('hello'));
        $this->assertSame('S:', encode_data(''));
        $this->assertSame('S:123', encode_data(123));
        $this->assertSame('hello', decode_data('S:hello'));
        $this->assertSame(['a' => 1, '中文' => '值'], decode_data(encode_data(['a' => 1, '中文' => '值'])));
        $this->assertSame([], decode_data(encode_data([])));
        $this->assertFalse(decode_data('invalid'));
        $this->assertFalse(decode_data('A:{broken'));

        try {
            encode_data(["\xB1\x31"]);
            $this->fail('非法 UTF-8 数组应抛出 JsonException');
        } catch (JsonException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $raw = random_bytes(48) . "\x00\xff\xfe";
        $enc = url_safe_encode($raw);
        $this->assertStringNotContainsString('=', $enc);
        $this->assertStringNotContainsString('+', $enc);
        $this->assertStringNotContainsString('/', $enc);
        $this->assertSame($raw, url_safe_decode($enc));
        $this->assertFalse(url_safe_decode(''));
        $this->assertFalse(url_safe_decode('abc==='));
        $this->assertFalse(url_safe_decode('!!!invalid!!!'));
    }

    /** 测试 bin\Core::globalId、Core::baseConvert 与 many_convert() 全范围 2~62 进制转换 */
    public function testCoreAndBaseConvert(): void
    {
        $g1 = Core::globalId();
        $g2 = Core::globalId();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{4}(-[0-9a-f]{4}){7}$/', $g1);
        $this->assertNotSame($g1, $g2);

        $this->assertSame('11111111', many_convert('255', 10, 2));
        $this->assertSame('255', many_convert('11111111', 2, 10));
        $this->assertSame('377', many_convert('255', 10, 8));
        $this->assertSame('255', many_convert('377', 8, 10));
        $this->assertSame('ff', many_convert('255', 10, 16));
        $this->assertSame('255', many_convert('0xFF', 16, 10));
        $this->assertSame('255', many_convert('ff', 16, 10));
        $this->assertSame('ff', many_convert('ff', 16, 16));
        $this->assertSame('1y2p0ij32e8e7', many_convert('9223372036854775807', 10, 36));
        $this->assertSame('9223372036854775807', many_convert('7fffffffffffffff', 16, 10));
        $this->assertSame('ff', many_convert('47', 62, 16));
        $this->assertSame('-ff', many_convert('-255', 10, 16));
        $this->assertSame('ff', many_convert(255, 10, 16));
        $this->assertSame('ff', many_convert(255.0, 10, 16));
        $this->assertSame('1000000000000000', many_convert(1e15, 10, 10));
        $this->assertFalse(many_convert('--1', 10, 10));
        $this->assertFalse(many_convert('++1', 10, 10));
        $this->assertFalse(many_convert('0x', 16, 10));
        $this->assertSame('0', many_convert('0x0', 16, 10));
        $this->assertSame('-255', many_convert('-0xFF', 16, 10));
        $this->assertSame('0', many_convert('-0', 10, 2));
        $this->assertSame('0', many_convert('0000', 10, 62));
        $this->assertSame('A', many_convert('10', 10, 62));
        $this->assertSame('Z', many_convert('35', 10, 62));
        $this->assertSame('a', many_convert('36', 10, 62));
        $this->assertSame('z', many_convert('61', 10, 62));
        $this->assertSame('10', many_convert('62', 10, 62));
        $this->assertSame('1z', many_convert('123', 10, 62));
        $this->assertSame('123', many_convert('1z', 62, 10));
        $this->assertSame('97', many_convert('1Z', 62, 10));
        $this->assertSame('A', many_convert('a', 16, 62));
        $this->assertSame('A', many_convert('A', 16, 62));

        // Base16 -> Base62 -> Base2 -> Base10 任意精度大整数往返
        $huge = '1234567890123456789012345678901234567890123456789012345678901234567890';
        $b62 = Core::baseConvert($huge, 10, 62);
        $this->assertIsString($b62);
        $b2 = Core::baseConvert($b62, 62, 2);
        $this->assertIsString($b2);
        $this->assertSame($huge, Core::baseConvert($b2, 2, 10));

        // 2~62 全进制往返
        foreach (['0', '1', '42', '9223372036854775807'] as $dec) {
            for ($base = 2; $base <= 62; $base++) {
                $enc = many_convert($dec, 10, $base);
                $this->assertIsString($enc);
                $this->assertSame($dec, many_convert($enc, $base, 10));
            }
        }

        // 验证 bcmath 路径不污染全局 bcscale
        if (function_exists('bcscale')) {
            $prevScale = bcscale();
            bcscale(4);
            $b62Big = many_convert('12345678901234567890', 10, 62);
            $this->assertIsString($b62Big);
            $this->assertSame('12345678901234567890', many_convert($b62Big, 62, 10));
            $this->assertSame(4, bcscale());
            bcscale($prevScale);
        }

        // 非法输入返回 false
        $this->assertFalse(many_convert('10', 1, 10));
        $this->assertFalse(many_convert('10', 10, 63));
        $this->assertFalse(many_convert('', 10, 2));
        $this->assertFalse(many_convert('2', 2, 10));
        $this->assertFalse(many_convert('1g', 16, 10));
        $this->assertFalse(many_convert('1.5', 10, 2));
        $this->assertFalse(many_convert([], 10, 2));
        $this->assertFalse(many_convert(true, 10, 2));
        $this->assertFalse(many_convert(INF, 10, 2));
    }

    /** 测试 bin\Png RGB 与 1-bit 索引色编码 */
    public function testPngEncoder(): void
    {
        $rgb = "\x00" . "\xff\x00\x00\xff\x00\x00";
        $pngRgb = Png::fromRgb(2, 1, $rgb);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($pngRgb, 0, 8));
        $this->assertSame('', Png::fromRgb(0, 1, $rgb));
        $this->assertSame('', Png::fromRgb(2, 0, $rgb));
        $this->assertSame('', Png::fromRgb(2, 1, ''));

        $png1 = Png::from1Bit(['101', '010', '101'], 2, 1);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png1, 0, 8));
        $this->assertStringContainsString('PLTE', $png1);
        $this->assertSame('', Png::from1Bit([]));
        $this->assertSame("\x89PNG\r\n\x1a\n", substr(Png::from1Bit(['1', '0'], 1, 0), 0, 8));
    }

    /** 测试 Excel 链式构建、Generator 惰性写入、索引表头、一行导出与异常校验 */
    public function testExcelChainGeneratorAndExport(): void
    {
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            try {
                Excel::create();
                $this->fail('未安装 PhpSpreadsheet 时应抛出 RuntimeException');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('phpoffice/phpspreadsheet', $e->getMessage());
            }
            return;
        }

        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xy_excel_test_' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $file1 = $dir . DIRECTORY_SEPARATOR . 'chain.xlsx';
        $file2 = $dir . DIRECTORY_SEPARATOR . 'export.xlsx';
        $file3 = $dir . DIRECTORY_SEPARATOR . 'indexed.xlsx';

        try {
            // 链式构建 + Generator 惰性写入 + 连续 content() 追加
            $gen = (static function () {
                yield ['id' => 1, 'name' => '张三'];
                yield ['id' => 2, 'name' => '李四'];
            })();

            Excel::create('员工表', '内部演示')
                ->header(['id' => '编号', 'name' => '姓名'])
                ->content($gen)
                ->content([['id' => 3, 'name' => '王五']])
                ->save('Xlsx', false, $file1);

            $this->assertFileExists($file1);
            $rows = Excel::getFileData($file1, ['id', 'name'], 'Xlsx', 3);
            $this->assertSame([
                ['id' => 1, 'name' => '张三'],
                ['id' => 2, 'name' => '李四'],
                ['id' => 3, 'name' => '王五'],
            ], $rows);

            // 一行静态 export（无标题时首行为表头）
            Excel::export('', ['id' => 'ID', 'name' => '名称'], [['id' => 10, 'name' => '赵六']], 'Xlsx', false, $file2);
            $rows2 = Excel::getFileData($file2, ['id', 'name'], 'Xlsx', 2);
            $this->assertSame([['id' => 10, 'name' => '赵六']], $rows2);

            // 索引表头配合索引行与关联行
            Excel::create('索引表')
                ->header(['编号', '姓名'])
                ->content([[1, '甲'], ['姓名' => '乙', '编号' => 2]])
                ->save('Xlsx', false, $file3);
            $this->assertSame([[1, '甲'], [2, '乙']], Excel::getFileData($file3, [], 'Xlsx', 2));

            // CLI 模式下 browser=true 不触发 header() 报错，且调用后自动释放内存
            $cliCsv = $dir . DIRECTORY_SEPARATOR . 'cli.csv';
            Excel::create('CLI导出')
                ->header(['id' => 'ID', 'name' => '名称'])
                ->content([['id' => 1, 'name' => '测试']])
                ->save('Csv', true, $cliCsv);
            $this->assertFileExists($cliCsv);
            @unlink($cliCsv);

            // 未调用 header 直接调用 content/save 抛出 RuntimeException
            try {
                Excel::create()->content([]);
                $this->fail('未初始化表头调用 content() 应抛出 RuntimeException');
            } catch (RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }

            try {
                Excel::create()->save();
                $this->fail('未初始化表头调用 save() 应抛出 RuntimeException');
            } catch (RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }

            try {
                Excel::create()->header([]);
                $this->fail('空表头应抛出 InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }

            // 重复调用 header() 会重置旧数据但保留 create() 传入的标题
            $reheaderFile = $dir . DIRECTORY_SEPARATOR . 'reheader.xlsx';
            Excel::create('保留标题')
                ->header(['a' => '旧列'])
                ->content([['a' => 99]])
                ->header(['id' => '编号', 'name' => '姓名'])
                ->content([['id' => 5, 'name' => '新数据']])
                ->save('Xlsx', false, $reheaderFile);
            $this->assertSame([['id' => 5, 'name' => '新数据']], Excel::getFileData($reheaderFile, ['id', 'name'], 'Xlsx', 3));
            $this->assertSame('保留标题', Excel::getFileData($reheaderFile, [], 'Xlsx', 1)[0][0]);
            @unlink($reheaderFile);

            // toString() 导出二进制内容并自动释放内存（不发 HTTP 头）
            $bin = Excel::create('流式报表')
                ->header(['id' => 'ID', 'name' => '名称'])
                ->content([['id' => 9, 'name' => '流式']])
                ->toString('Xlsx');
            $this->assertNotEmpty($bin);

            try {
                Excel::create()->toString();
                $this->fail('未初始化表头调用 toString() 应抛出 RuntimeException');
            } catch (RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }

            $this->expectException(InvalidArgumentException::class);
            Excel::getFileData('/non/existent/file.xlsx');
        } finally {
            @unlink($file1);
            @unlink($file2);
            @unlink($file3);
            @rmdir($dir);
        }
    }

    /** 测试全部 25 个全局辅助函数 */
    public function testAllHelperFunctions(): void
    {
        $this->assertSame('壹万零伍拾圆伍角', rmb_capital('10050.5'));
        $this->assertSame('壹佰圆整', rmb_capital(100));
        $this->assertMatchesRegularExpression('/^\d{20}$/', order_no());
        $this->assertSame(substr(date('ymdHis'), 0, 6), substr(order_no(), 0, 6));

        $this->assertSame('', rand_string(0));
        $this->assertSame('', rand_string(-3));
        $this->assertSame('', rand_string(5, ''));
        $this->assertSame(8, strlen(rand_string(8)));
        $this->assertSame(4, mb_strlen(rand_string(4, '汉字测试字符集'), 'UTF-8'));
        $this->assertSame(4, mb_strlen(rand_string(4, 'a中b文c'), 'UTF-8'));

        $uuid1 = UUID();
        $uuid2 = UUID();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid1);
        $this->assertNotSame($uuid1, $uuid2);

        $gid1 = global_id();
        $gid2 = global_id();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{4}(-[0-9a-f]{4}){7}$/', $gid1);
        $this->assertNotSame($gid1, $gid2);
        $this->assertGreaterThanOrEqual(0, day_surplus_time());
        $this->assertGreaterThanOrEqual(1, day_surplus_time(1));
        $this->assertSame(999999, day_surplus_time(999999));

        $r = location_range(121.4737, 31.2304, 5.0);
        $this->assertLessThan(31.2304, $r['lat_start']);
        $this->assertGreaterThan(31.2304, $r['lat_end']);
        $this->assertLessThan(121.4737, $r['lng_start']);
        $this->assertGreaterThan(121.4737, $r['lng_end']);
        $rDefault = location_range('116.397', '39.908');
        $this->assertArrayHasKey('lng_start', $rDefault);

        $this->assertSame(0.0, get_location_distance(116.397, 39.908, 116.397, 39.908));
        $dist = get_location_distance('116.397', '39.908', '121.473', '31.230');
        $this->assertGreaterThan(1050000.0, $dist);
        $this->assertStringEndsWith('km', get_location_distance_format(116.397, 39.908, 121.473, 31.230));
        $this->assertStringEndsWith('m', get_location_distance_format(116.397, 39.908, 116.398, 39.908));

        // XML 互转、特殊字符转义、bool/null 与非法标签名清洗
        $this->assertSame('', array_to_xml([]));
        $arr = ['name' => '张三]]>测试', 'age' => 18, 'yes' => true, 'no' => false, 'empty' => null, 'list' => [1, 2]];
        $xml = array_to_xml($arr, 'root');
        $this->assertStringStartsWith('<root>', $xml);
        $this->assertStringContainsString('<![CDATA[张三]]]]><![CDATA[>测试]]>', $xml);
        $parsed = xml_to_array($xml);
        $this->assertSame('张三]]>测试', $parsed['name']);
        $this->assertSame('1', (string)$parsed['yes']);
        $this->assertSame('0', (string)$parsed['no']);
        $this->assertFalse(xml_to_array(''));
        $this->assertFalse(xml_to_array('   '));
        $this->assertFalse(xml_to_array('<broken'));
        $safeXml = array_to_xml(['<bad>tag' => 'ok', '123abc' => 'num']);
        $this->assertSame('ok', xml_to_array($safeXml)['badtag']);
        $this->assertSame('num', xml_to_array($safeXml)['_123abc']);

        // 二维码纯内存 Base64 与 Data URI 辅助函数
        $qrRaw = generate_qrcode('https://example.com', 'M', 3, 2);
        $this->assertStringStartsNotWith('data:image/png;base64,', $qrRaw);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr((string)base64_decode($qrRaw, true), 0, 8));
        $qrUri = generate_base64_qrcode('https://example.com', 'M', 3, 2);
        $this->assertSame('data:image/png;base64,' . $qrRaw, $qrUri);

        // 数组格式化、递归构树、权重抽奖
        $this->assertSame(['x' => 1, 'y' => ''], format_array(['x' => 1, 'z' => 2], ['x', 'y']));
        $this->assertSame(['x' => 1, 'z' => 2], format_array(['x' => 1, 'z' => 2], []));
        $this->assertSame([10 => ['name' => 'Alice', 'age' => 'N/A']], format_two_array([['uid' => 10, 'name' => 'Alice', 'extra' => 1], 'bad-row'], ['name', 'age'], 'uid', 'N/A'));
        $this->assertSame([['name' => 'Bob']], format_two_array([['name' => 'Bob', 'x' => 9]], ['name']));

        $flat = [
            ['id' => 1, 'pid' => 0, 'name' => 'root'],
            ['id' => 2, 'pid' => 1, 'name' => 'child1'],
            ['id' => 3, 'pid' => 2, 'name' => 'grandchild'],
            'skip-me',
        ];
        $tree = recursion($flat);
        $this->assertSame('grandchild', $tree[0]['child'][0]['child'][0]['name']);
        $this->assertSame([], recursion([]));
        $cycTree = recursion([
            ['id' => 1, 'pid' => 0, 'name' => 'a'],
            ['id' => 2, 'pid' => 1, 'name' => 'b'],
            ['id' => 1, 'pid' => 2, 'name' => 'a-loop'],
        ]);
        $this->assertSame('a-loop', $cycTree[0]['child'][0]['child'][0]['name']);
        $this->assertSame([], $cycTree[0]['child'][0]['child'][0]['child']);

        $this->assertSame([], luck_draw([]));
        $this->assertSame([], luck_draw([['id' => 1, 'chance' => 0], ['id' => 2, 'chance' => -5]]));
        $this->assertSame([], luck_draw([['id' => 1, 'chance' => 10, 'stock' => 0]], 'chance', 'stock'));
        $drawn = luck_draw([
            ['id' => 1, 'chance' => 100, 'stock' => 0],
            ['id' => 2, 'chance' => 10, 'stock' => 5],
            'invalid-item',
        ], 'chance', 'stock');
        $this->assertSame(2, $drawn['id']);
        $noStockDraw = luck_draw([['id' => 99, 'chance' => 5]]);
        $this->assertSame(99, $noStockDraw['id']);

        // generate_key（内存回填 + 写入文件 + 非法路径返回 false）与快捷加解密
        $pub = '';
        $pri = '';
        $this->assertTrue(generate_key($pub, $pri, 2048, 'pass-123456'));
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $pub);
        $this->assertStringContainsString('BEGIN ENCRYPTED PRIVATE KEY', $pri);

        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xy_gk_test_' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $pubFile = $dir . DIRECTORY_SEPARATOR . 'pub.pem';
        $priFile = $dir . DIRECTORY_SEPARATOR . 'pri.pem';
        try {
            $this->assertTrue(generate_key($pubFile, $priFile, 2048));
            $this->assertFileExists($pubFile);
            $this->assertFileExists($priFile);
            $this->assertStringContainsString('BEGIN PRIVATE KEY', (string)file_get_contents($priFile));

            $badPath = '/non/existent/dir/pub.pem';
            $tmpPri = '';
            $this->assertFalse(generate_key($badPath, $tmpPri, 1024));
        } finally {
            @unlink($pubFile);
            @unlink($priFile);
            @rmdir($dir);
        }

        $customKey = str_pad('custom-helper-key', 32, '!');
        $customIv = random_bytes(12);
        $helperTag = '';
        $helperCt = encrypt_data(['ok' => 1], $customKey, $customIv, $helperTag);
        $this->assertSame(['ok' => 1], decrypt_data($helperCt, $customKey, $customIv, $helperTag));
        $strTag = '';
        $this->assertSame('hi', decrypt_data(encrypt_data('hi', $customKey, $customIv, $strTag), $customKey, $customIv, $strTag));
        $this->assertFalse(decrypt_data('bad-ciphertext', $customKey, $customIv, $strTag));

        $cbcKey = random_bytes(16);
        $cbcIv = random_bytes(16);
        $cbcTag = '';
        $cbcCt = encrypt_data('cbc-helper', $cbcKey, $cbcIv, $cbcTag, 'AES-128-CBC');
        $this->assertSame('cbc-helper', decrypt_data($cbcCt, $cbcKey, $cbcIv, '', 'aes-128-cbc'));
    }
}
