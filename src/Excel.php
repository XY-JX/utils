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
 * Excel 导入导出工具类（实例链式构建，无共享静态状态，需额外安装 composer require phpoffice/phpspreadsheet）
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

    /** @var Spreadsheet|null 表格对象 */
    private $spreadsheet;

    /** @var \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet|null 活动工作表 */
    private $worksheet;

    /** @var string 标题 */
    private $title = '';

    /** @var string 副标题 */
    private $subtitle = '';

    /** @var int 当前行号 */
    private $row = 1;

    /** @var array<int, mixed> 表头定义 [key => label] */
    private $header = [];

    /** @var bool 表头是否为关联数组 */
    private $assocHeader = false;

    /** 创建独立 Excel 实例 */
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
     * @param string $title 标题
     * @param array<int|string, mixed> $header 表头定义
     * @param iterable<int, mixed> $list 数据行（支持数组与 Generator）
     * @param string $writerType 写入器类型（Xlsx/Xls/Csv/Ods/Html）
     * @param bool $browser 是否浏览器下载
     * @param string $filename 保存路径（默认 php://output）
     * @param string $subtitle 可选副标题
     * @return void
     */
    public static function export(string $title, array $header, iterable $list = [], string $writerType = 'Xlsx', bool $browser = true, string $filename = 'php://output', string $subtitle = ''): void
    {
        self::create()->header($header, $title, $subtitle)->content($list)->save($writerType, $browser, $filename);
    }

    /**
     * 读取 Excel 指定工作表并返回二维数组
     *
     * @param string $filePath 文件路径
     * @param array<int, string> $cols 可选列名映射
     * @param string $readerType 读取器类型
     * @param int $start 起始行号
     * @param int $sheetIndex 工作表索引
     * @return array<int, array<mixed, mixed>>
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
            $highest = $sheet->getHighestRow();
            $start = max(1, $start);
            if ($highest < $start) {
                return [];
            }

            $result = [];
            $maxCol = $cols === [] ? Coordinate::columnIndexFromString($sheet->getHighestColumn()) : 0;
            for ($r = $start; $r <= $highest; $r++) {
                $row = [];
                if ($cols !== []) {
                    foreach ($cols as $i => $name) {
                        $row[$name] = $sheet->getCell(Coordinate::stringFromColumnIndex($i + 1) . $r)->getValue();
                    }
                } else {
                    for ($c = 1; $c <= $maxCol; $c++) {
                        $row[] = $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getValue();
                    }
                }
                $result[] = $row;
            }
            return $result;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /** 释放未保存的表格资源 */
    public function __destruct()
    {
        $this->release();
    }

    /**
     * 写入标题与表头定义
     *
     * @param array<int|string, mixed> $header 表头定义（如 ['id' => '编号', 'name' => '名称'] 或 ['编号', '名称']）
     * @param string $title 可选标题（覆盖 create() 传入的标题）
     * @param string $subtitle 可选副标题（覆盖 create() 传入的副标题）
     * @return self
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
            $this->worksheet->setTitle(mb_substr($this->title, 0, 31, 'UTF-8'));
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
     * 写入数据行（支持数组与 Generator 惰性迭代）
     *
     * @param iterable<int, mixed> $list 数据行列表
     * @return self
     */
    public function content(iterable $list): self
    {
        if ($this->worksheet === null || $this->header === []) {
            throw new RuntimeException('请先调用 header() 初始化表头。');
        }

        $letters = [];
        foreach (array_keys($this->header) as $i => $_) {
            $letters[] = Coordinate::stringFromColumnIndex($i + 1);
        }

        foreach ($list as $item) {
            $this->row++;
            $itemArr = is_array($item) ? $item : [];
            $i = 0;
            foreach ($this->header as $key => $label) {
                $val = '';
                if ($this->assocHeader) {
                    $val = $itemArr[$key] ?? '';
                } elseif (array_key_exists((string)$label, $itemArr)) {
                    $val = $itemArr[(string)$label];
                } elseif (array_key_exists($i, $itemArr)) {
                    $val = $itemArr[$i];
                }
                $this->worksheet->setCellValue($letters[$i++] . $this->row, $val);
            }
        }
        return $this;
    }

    /**
     * 导出表格并自动释放内存
     *
     * @param string $writerType 写入器类型（Xlsx/Xls/Csv/Ods/Html）
     * @param bool $browser 是否浏览器下载
     * @param string $filename 保存路径（默认 php://output）
     * @return void
     */
    public function save(string $writerType = 'Xlsx', bool $browser = true, string $filename = 'php://output'): void
    {
        $this->assertReady();
        $ext = strtolower($writerType);
        if ($browser && PHP_SAPI !== 'cli' && !headers_sent()) {
            $downloadName = $this->title !== '' ? $this->title : 'excel';
            if (substr($downloadName, -strlen($ext) - 1) !== '.' . $ext) {
                $downloadName .= '.' . $ext;
            }
            header('Content-Type: ' . (self::MIME[$ext] ?? 'application/octet-stream'));
            header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
            header('Cache-Control: max-age=0');
        }

        try {
            IOFactory::createWriter($this->spreadsheet, $writerType)->save($filename);
        } finally {
            $this->release();
        }
    }

    /**
     * 导出表格为二进制字符串并自动释放内存（不发 HTTP 头、不写文件，适用于 Laravel / ThinkPHP 响应下载与 OSS 上传）
     *
     * @param string $writerType 写入器类型（Xlsx/Xls/Csv/Ods/Html）
     * @return string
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

    /** 初始化表格与默认列宽 */
    private function initSheet(): void
    {
        $this->spreadsheet = new Spreadsheet();
        $this->worksheet = $this->spreadsheet->getActiveSheet();
        $this->worksheet->getDefaultColumnDimension()->setWidth(12);
    }

    /** 确认已初始化表头 */
    private function assertReady(): void
    {
        if ($this->spreadsheet === null || $this->header === []) {
            throw new RuntimeException('请先调用 header() 初始化表头。');
        }
    }

    /**
     * 写入合并标题行
     *
     * @param string $text 标题文本
     * @param string $lastCol 最末列字母
     * @param array<string, mixed> $style 样式数组
     * @return void
     */
    private function writeBanner(string $text, string $lastCol, array $style): void
    {
        $range = 'A' . $this->row . ':' . $lastCol . $this->row;
        $this->worksheet->mergeCells($range);
        $this->worksheet->getStyle($range)->applyFromArray($style);
        $this->worksheet->setCellValue('A' . $this->row, $text);
    }

    /** 释放资源 */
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

    /** 检查 PhpSpreadsheet 是否已安装 */
    private static function assertInstalled(): void
    {
        if (!class_exists(Spreadsheet::class)) {
            throw new RuntimeException('未安装 PhpOffice\PhpSpreadsheet，请执行：composer require phpoffice/phpspreadsheet');
        }
    }
}
