<?php
// +----------------------------------------------------------------------
// | Author: xy <zhangschooi@qq.com>
// +----------------------------------------------------------------------
// | Notes:  Excel 导入导出工具类（需安装 phpoffice/phpspreadsheet）
// +----------------------------------------------------------------------
namespace xy_jx\Utils;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;

/**
 * Excel 导入导出工具类（独立实例链式构建，无共享静态配置，需安装 phpoffice/phpspreadsheet）
 *
 * 实例与方法配置项：
 * - create($title, $subtitle) / header($header, $title, $subtitle)
 *   - title    : 表格标题与工作表名（自动过滤非法字符并限长 31 字符），默认 ''
 *   - subtitle : 副标题，默认 ''
 *   - header   : 表头定义，支持关联数组 ['id' => '编号'] 或索引数组 ['编号', '名称']
 * - content($list) : 数据行列表（支持二维数组与 Generator 惰性写入）
 * - save($writerType, $browser, $filename) / toString($writerType) : 支持 Xlsx / Xls / Csv / Ods / Html
 * - getFileData($filePath, $cols, $readerType, $start, $sheetIndex) : 读取工作表并返回二维数组
 */
class Excel
{
    private const STYLE = [
        'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        'borders'   => ['outline' => ['borderStyle' => 'thin', 'color' => ['argb' => '000000']]],
        'font'      => ['name' => '黑体', 'bold' => true, 'size' => 14],
    ];

    private const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls'  => 'application/vnd.ms-excel',
        'csv'  => 'text/csv; charset=UTF-8',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'html' => 'text/html; charset=UTF-8',
    ];

    /** @var Spreadsheet|null */
    private $spreadsheet;
    /** @var \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet|null */
    private $worksheet;
    /** @var string */
    private $title = '';
    /** @var string */
    private $subtitle = '';
    /** @var int */
    private $row = 1;
    /** @var array<int|string, mixed> */
    private $header = [];
    /** @var bool */
    private $assocHeader = false;

    /**
     * 创建独立 Excel 实例
     *
     * @param string $title 可选表格标题与工作表名，默认 ''
     * @param string $subtitle 可选副标题，默认 ''
     * @return self 新 Excel 实例
     */
    public static function create(string $title = '', string $subtitle = ''): self
    {
        self::assertInstalled();
        $instance = new self();
        $instance->title = trim($title);
        $instance->subtitle = trim($subtitle);
        $instance->initSheet();
        return $instance;
    }

    /**
     * 一行导出 Excel 到浏览器或指定文件
     *
     * @param string $title 表格标题与文件名
     * @param array<int|string, mixed> $header 表头定义
     * @param iterable<int, mixed> $list 数据行列表
     * @param string $writerType 导出格式（Xlsx/Xls/Csv/Ods/Html），默认 'Xlsx'
     * @param bool $browser 是否在 Web 环境输出下载响应头，默认 true
     * @param string $filename 保存路径或输出流，默认 'php://output'
     * @param string $subtitle 可选副标题，默认 ''
     * @return void
     */
    public static function export(string $title, array $header, iterable $list = [], string $writerType = 'Xlsx', bool $browser = true, string $filename = 'php://output', string $subtitle = ''): void
    {
        self::create()->header($header, $title, $subtitle)->content($list)->save($writerType, $browser, $filename);
    }

    /**
     * 读取 Excel 指定工作表并返回二维数组
     *
     * @param string $filePath Excel 文件路径
     * @param array<int, string> $cols 可选列名映射（从第 1 列起依次对应，为空则按列序号索引）
     * @param string $readerType 读取器类型（Xlsx/Xls/Csv/Ods/Html），默认 'Xlsx'
     * @param int $start 起始行号（1-based），默认 2（跳过表头）
     * @param int $sheetIndex 工作表索引（0-based），默认 0
     * @return array<int, array<mixed, mixed>> 读取到的二维数据
     */
    public static function getFileData(string $filePath, array $cols = [], string $readerType = 'Xlsx', int $start = 2, int $sheetIndex = 0): array
    {
        self::assertInstalled();
        if (!is_file($filePath)) {
            throw new InvalidArgumentException("Excel 文件不存在：{$filePath}");
        }

        $reader = IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        try {
            $sheet = $spreadsheet->getSheet(max(0, $sheetIndex));
            $start = max(1, $start);
            $highest = $sheet->getHighestRow();
            if ($highest < $start) {
                return [];
            }

            $result = [];
            $maxCol = $cols === [] ? Coordinate::columnIndexFromString($sheet->getHighestColumn()) : 0;
            for ($r = $start; $r <= $highest; $r++) {
                if ($cols !== []) {
                    $row = [];
                    foreach ($cols as $i => $name) {
                        $row[$name] = $sheet->getCell(Coordinate::stringFromColumnIndex($i + 1) . $r)->getValue();
                    }
                    $result[] = $row;
                } else {
                    $row = [];
                    for ($c = 1; $c <= $maxCol; $c++) {
                        $row[] = $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getValue();
                    }
                    $result[] = $row;
                }
            }
            return $result;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /** 析构时释放 PhpSpreadsheet 内存 */
    public function __destruct()
    {
        $this->release();
    }

    /**
     * 写入标题与表头定义（支持 ['id' => '编号'] 或 ['编号', '名称']）
     *
     * @param array<int|string, mixed> $header 表头定义
     * @param string $title 可选表格标题（为空时沿用 create() 传入的标题）
     * @param string $subtitle 可选副标题（为空时沿用 create() 传入的副标题）
     * @return self 当前实例
     */
    public function header(array $header, string $title = '', string $subtitle = ''): self
    {
        if ($header === []) {
            throw new InvalidArgumentException('Excel 表头不能为空。');
        }
        $prevTitle = $this->title;
        $prevSubtitle = $this->subtitle;
        if ($this->spreadsheet !== null) {
            $this->release();
        }
        $this->initSheet();
        $this->title = trim($title) ?: $prevTitle;
        $this->subtitle = trim($subtitle) ?: $prevSubtitle;
        $this->header = $header;
        $this->assocHeader = array_keys($header) !== range(0, count($header) - 1);

        $lastCol = Coordinate::stringFromColumnIndex(count($header));
        $subStyle = self::STYLE;
        $subStyle['font']['size'] = 12;

        if ($this->title !== '') {
            $sheetTitle = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->title) ?: 'Sheet1';
            $this->worksheet->setTitle(mb_substr($sheetTitle, 0, 31, 'UTF-8'));
            $this->writeBanner($this->title, $lastCol, self::STYLE);
            if ($this->subtitle !== '') {
                $this->row++;
                $this->writeBanner($this->subtitle, $lastCol, $subStyle);
            }
            $this->row++;
        } elseif ($this->subtitle !== '') {
            $this->writeBanner($this->subtitle, $lastCol, $subStyle);
            $this->row++;
        }

        $col = 1;
        foreach ($this->header as $label) {
            $this->worksheet->setCellValue(Coordinate::stringFromColumnIndex($col++) . $this->row, (string)$label);
        }
        $this->worksheet->getStyle('A' . $this->row . ':' . $lastCol . $this->row)->applyFromArray($subStyle);
        return $this;
    }

    /**
     * 写入数据行（支持数组与 Generator）
     *
     * @param iterable<int, mixed> $list 数据行集合
     * @return self 当前实例
     */
    public function content(iterable $list): self
    {
        $this->assertReady();
        $letters = [];
        foreach (array_keys($this->header) as $i => $_) {
            $letters[] = Coordinate::stringFromColumnIndex($i + 1);
        }

        foreach ($list as $item) {
            $itemArr = is_array($item) ? $item : [];
            $this->row++;
            $i = 0;
            foreach ($this->header as $key => $label) {
                if ($this->assocHeader) {
                    $val = $itemArr[$key] ?? '';
                } else {
                    $val = $itemArr[(string)$label] ?? ($itemArr[$i] ?? '');
                }
                $this->worksheet->setCellValue($letters[$i++] . $this->row, $val);
            }
        }
        return $this;
    }

    /**
     * 导出表格并自动释放内存
     *
     * @param string $writerType 导出格式（Xlsx/Xls/Csv/Ods/Html），默认 'Xlsx'
     * @param bool $browser 是否在 Web 环境输出下载响应头，默认 true
     * @param string $filename 保存路径或输出流，默认 'php://output'
     * @return void
     */
    public function save(string $writerType = 'Xlsx', bool $browser = true, string $filename = 'php://output'): void
    {
        $this->assertReady();
        $ext = strtolower($writerType);
        if ($browser && PHP_SAPI !== 'cli' && !headers_sent()) {
            $name = $this->title !== '' ? $this->title : 'excel';
            if (substr($name, -strlen($ext) - 1) !== '.' . $ext) {
                $name .= '.' . $ext;
            }
            header('Content-Type: ' . (self::MIME[$ext] ?? 'application/octet-stream'));
            header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('Cache-Control: max-age=0');
        }

        try {
            IOFactory::createWriter($this->spreadsheet, $writerType)->save($filename);
        } finally {
            $this->release();
        }
    }

    /**
     * 导出表格为二进制字符串并自动释放内存（不发 HTTP 头，适用于框架响应与 OSS）
     *
     * @param string $writerType 导出格式（Xlsx/Xls/Csv/Ods/Html），默认 'Xlsx'
     * @return string Excel 文件二进制内容
     */
    public function toString(string $writerType = 'Xlsx'): string
    {
        $this->assertReady();
        ob_start();
        try {
            IOFactory::createWriter($this->spreadsheet, $writerType)->save('php://output');
            return (string)ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        } finally {
            $this->release();
        }
    }

    /**
     * 初始化工作表与默认列宽
     *
     * @return void
     */
    private function initSheet(): void
    {
        $this->spreadsheet = new Spreadsheet();
        $this->worksheet = $this->spreadsheet->getActiveSheet();
        $this->worksheet->getDefaultColumnDimension()->setWidth(12);
    }

    /**
     * 断言已调用 header() 初始化表头
     *
     * @return void
     */
    private function assertReady(): void
    {
        if ($this->spreadsheet === null || $this->header === []) {
            throw new RuntimeException('请先调用 header() 初始化表头。');
        }
    }

    /**
     * 合并单元格并写入标题横幅
     *
     * @param string $text 横幅文本
     * @param string $lastCol 末列字母
     * @param array<string, mixed> $style 单元格样式数组
     * @return void
     */
    private function writeBanner(string $text, string $lastCol, array $style): void
    {
        $range = 'A' . $this->row . ':' . $lastCol . $this->row;
        $this->worksheet->mergeCells($range);
        $this->worksheet->getStyle($range)->applyFromArray($style);
        $this->worksheet->setCellValue('A' . $this->row, $text);
    }

    /**
     * 断开工作表并重置实例状态
     *
     * @return void
     */
    private function release(): void
    {
        if ($this->spreadsheet !== null) {
            $this->spreadsheet->disconnectWorksheets();
        }
        $this->spreadsheet = $this->worksheet = null;
        $this->title = $this->subtitle = '';
        $this->row = 1;
        $this->header = [];
        $this->assocHeader = false;
    }

    /**
     * 断言已安装 phpoffice/phpspreadsheet 依赖
     *
     * @return void
     */
    private static function assertInstalled(): void
    {
        if (!class_exists(Spreadsheet::class)) {
            throw new RuntimeException('未安装 PhpOffice\PhpSpreadsheet，请执行：composer require phpoffice/phpspreadsheet');
        }
    }
}
