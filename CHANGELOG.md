# Changelog

本项目所有重要变更均记录于此文件。

## [1.2.1] - 2027-01-02

### Added

- `Jwt::verify()`、`parse()`、`getTokenData()` 自动去除 `Bearer ` 前缀及首尾空白/引号/代理折叠逗号。

## [1.2.0] - 2027-01-02

### Added

- `Crypto` 新增 `setCipher()` / `getCipher()` 方法，`Crypto::encrypt()` / `decrypt()` 与 `helpers.php` 的 `encrypt_data()` / `decrypt_data()` 支持可选 `$cipher` 参数（默认 `'aes-256-gcm'`）；`Encryption` 新增独立 `$cipher` 静态配置，与 `Crypto` 完全隔离。

### Changed

- `Crypto` 精简为直接调用 `openssl_encrypt()` / `openssl_decrypt()` 的原始二进制密文模式：移除 `hash('sha256', ...)` 隐式密钥变换、版本前缀路由、`APP_KEY`/环境变量隐式探测；`$iv` / `$tag` 默认值统一为 `''`，不自动生成密钥或 IV；`decrypt()` 兼容本库 `encode_data()` 格式与第三方原始 JSON/纯文本密文。
- `WXBizDataCrypt::decrypt()` 改为直接调用 `Crypto::decrypt()` 执行 `AES-128-CBC` 解密。
- `Jwt` 保持继承 `Crypto` 复用 Sodium AEAD（`XChaCha20-Poly1305-IETF`），重写 `reset()` 仅清理自身密钥，移除旧引用输出方法 `getUser()` 及多余的 `$iv` / `$tag` 静态声明。
- `Captcha` 精简为独立密钥配置（缺密钥直接抛 `SodiumException`），移除 `trim($key)`，并为 `create()` / `check()` 补全清晰配置说明。
- `Rsa` 直接使用 `random_bytes(32)` 生成信封密钥、补充 AES 加密失败检查，并在加解密时显式传入 `'aes-256-gcm'`。
- `Excel::header()` 清洗工作表名称中的非法字符（`: \ / ? * [ ]`）。
- 全库源码类注释与 `src/helpers.php` 函数注释补全参数、默认值与返回值说明；同步梳理 `README.md`。

### Fixed

- 修复 `Captcha::check()` 解密载荷缺少 `e` 键时在 PHP 8 下报 `Undefined array key "e"` 警告的问题。
- 修复 `MurmurHash::hash3Int()` 在传入 `PHP_INT_MIN` 时 `abs()` 溢出为 float 导致的 PHP 8 弃用告警。
- 修复 `Rmb::rmbCapital()` 在金额超过 `10^20` 范围时高位截断错误的问题。

### Removed

- 移除 `Crypto` 的 `isConfigured()`、`generateKey()`、`MIN_KEY_LEN`、`set()`/`get()` 魔法兼容及隐式环境变量/框架配置回退。
- 移除 `Jwt::getUser()` 引用输出方法。
- 移除 `Captcha` 对 0.8.x bcrypt 哈希（`$2y$`/`$2b$`）的兼容提示逻辑。

## [1.1.1] - 2027-01-01

### Added

- `Captcha` 新增 `reset(): void` 方法，与 `Crypto`、`Encryption`、`Jwt`、`Rsa`、`Sign` 保持一致的静态配置清理入口。

### Fixed

- 修复 `Jwt` 未独立声明 `$ciphers` / `$prefix` 导致调用 `Jwt::setCipher()` 或 `Jwt::reset()` 时污染 `Crypto` 算法配置的问题。
- 修复 `Crypto::encrypt()` / `decrypt()` / `seal()` / `open()` 使用 `self::getKey()` 导致 `Jwt::encrypt()` / `Jwt::seal()` 未能使用 `Jwt` 自身密钥的问题。
- 修复 `Rsa::setKeys('', '')` 抛出 `InvalidArgumentException` 的问题，现与 `Sign::setKeys('', '')` 行为一致，支持双空串清空配置。

## [1.1.0] - 2027-01-01

### Added

- `Jwt` 新增无引用输出的 `parse(string $token, $config = null): array` 方法，返回 `['user', 'uuid', 'auth', 'iat', 'exp']`，`getUser()` 内部复用该方法。
- `Crypto`（及子类 `Encryption`、`Jwt`）新增 `isConfigured(): bool` 供启动期 fail-fast 检查，未配置密钥时抛出的 `RuntimeException` 携带具体类名。
- `Captcha` 新增独立密钥配置 `setKey(string $key): void`（为空时回退全局默认密钥），缺密钥报错携带类名；`create()` 新增测试/联用 `code` 选项。
- `Captcha::check()` 检测到旧版 0.8.x bcrypt 哈希（`$2y$`/`$2b$`/`$2a$`）时抛出带迁移说明的 `InvalidArgumentException`。
- `README.md` 补充 ThinkPHP / Laravel / 常驻内存框架（Octane / TP-Swoole / Webman）兼容说明与 0.8.14 升级必读提示。

### Fixed

- 修复 `Crypto::open()`（以及 `Jwt::verify()` / `Jwt::parse()`）在未配置密钥或传入过短密钥时吞掉异常、静默返回 `false` / `[]` 的问题，与 `Crypto::decrypt()` 行为保持一致。
- 修复 GitHub Actions CI 工作流因 `composer.json` 无 `require-dev` 导致缺少 `phpunit`/`phpstan` 及缺少 `bcmath` 扩展而失败的问题。

## [1.0.0] - 2026-12-26

面向“专业、简单、易懂、方便”目标的彻底清库重构（从 `0.8.14` 跨入 `1.0.0`，零第三方包依赖，无冗余兼容层）。

### Added

- 新增加解密基类 `Crypto`（`src/Crypto.php`）：封装统一密钥管理（子类独立静态覆盖，自动回退全局密钥或 `APP_KEY`）、可配置版本前缀对称加解密（默认 `v1.` / `aes-256-gcm`，支持 `setCipher()` 平滑升级算法且向后解密旧版本密文）及 Sodium AEAD 认证加解密（`seal()` / `open()`）。
- 新增独立加解密与工具类：`Encryption`、`Jwt`（继承 `Crypto` 复用密钥管理与 AEAD）；`Rsa`（RSA + AES-256-GCM 混合信封加解密与密钥对生成）、`Sign`（基于原生 `ext-sodium` 的 Ed25519 数字签名与验签）、`WXBizDataCrypt`（微信小程序加密数据解密）保持独立静态类，职责清晰不暴露无关方法。
- 保留 `src/bin/` 仅存放内部公用组件：`Png`（供 `Captcha` 与 `QRcode` 共用的纯 PHP 无 GD PNG 编码器）与 `Core`（供 `Jwt` 与 `helpers.php` 共用的全局 ID 与 2~62 进制高精度转换）。
- `Excel` 新增独立实例链式构建 `Excel::create()->header()->content()->save()` 及二进制导出 `toString()`，`content()` 支持 `Generator`，无共享静态状态。
- `Crypto` / `Rsa` / `Sign` 新增 `reset()` 方法便于常驻内存框架清理静态状态；`Crypto::getKey()` 在环境变量 `APP_KEY` 为空时自动兼容 Laravel `config:cache` 下的 `config('app.key')`。
- `Captcha` 精简配置项：`create()` 仅保留 `secretKey`、`expire`、`length`、`math`、`dataUri` 5 项并新增 `dataUri => false` 纯 Base64 输出；`check()` 仅保留 `secretKey`、`onVerified` 2 项，有效期直接以生成时签入令牌的 `expireAt` 为准。
- `src/helpers.php` 新增自动数据类型编解码 `encode_data()` / `decode_data()` 与纯 Base64 二维码函数 `generate_qrcode()` / `generate_base64_qrcode()`，全部带 `function_exists()` 防护；同步简化 `generate_key()`、`location_range()`、`recursion()`、`luck_draw()` 签名与实现。
- 新增完整 PHPUnit 测试套件（含独立 ISO/IEC 18004 解码器与 GF(256) RS 伴随式校验器、RFC 6238 官方向量、Ed25519 与加解密升级隔离测试）。

### Changed

- 精简 `composer.json`：仅声明 `php >= 7.3.0`、`ext-openssl`、`ext-sodium`、`suggest: phpoffice/phpspreadsheet` 及 PSR-4 / `files` 自动加载，移除第三方依赖与冗余配置。
- 统一代码规范：所有 PHP 源码采用 LF 换行与统一文件头注释，移除冗余防御代码与 `set($name, $val)` / `get($name)` 字符串魔法方法。
- `Openssl` 重命名为 `Rsa`，消除与 `Encryption` 的命名混淆。
- `Jwt` 保持 Sodium AEAD（`XChaCha20-Poly1305-IETF`）加密方案不变，移除 `set()`/`get()` 魔法方法，改用 `Jwt::setKey()` / `Crypto::setKey()` 或调用时直接传入密钥/配置数组。
- `QRcode` 升级为公开类 `xy_jx\Utils\QRcode`，严格改为纯内存 Base64 输出（`base64()` / `dataUri()`），绝不写入服务器文件、绝不调用 `header()` 或 `echo`。
- `WXBizDataCrypt` 精简为独立静态 `decrypt(string $appid, string $sessionKey, string $encryptedData, string $iv): array` 方法：成功返回用户数组，失败抛出带标准错误码（`-41001` / `-41002` / `-41003`）的 `RuntimeException`。
- `Excel` 移除旧 `setHeader()` / `addRows()` 与静态共享状态，改为实例链式构建 `header()` / `content()` / `save()` + 一行 `export()` + `getFileData()`，`content()` 支持 `Generator`，`save()` 在 CLI 模式自动跳过 HTTP 响应头、自动释放内存并输出标准 UTF-8 文件名响应头。
- `GoogleAuthenticator` 移除共享静态可变状态 `$codeLength` / `setCodeLength()` 与第三方外链 `getQRCodeGoogleUrl()`，改为内置随机密钥生成并配合本地 `QRcode::dataUri()` 离线出码。
- 移除 `MurmurHash` 中孤立的 `declare(strict_types=1);`，统一全库编码风格。

### Fixed

- 修复 `Crypto::getKey()` 在 `$_ENV['APP_KEY']` 为空字符串时未能继续回退至 `$_SERVER['APP_KEY']` / `getenv('APP_KEY')` 的问题。
- 修复 `Encryption::setCipher()` 会意外污染 `Crypto` 基类算法配置的问题，实现类间完全隔离。
- 修复 `WXBizDataCrypt::decrypt()` 继承 `Crypto::decrypt()` 时的参数签名兼容性问题。
- 修复 `Excel` 索引表头配合索引数据行时的取值问题，并在 `getFileData()` 中通过 `finally` 确保工作表内存释放。
- 修复 `Rmb::rmbCapital()` 中间零进位、四舍五入进位至整数与超大数精度问题。
- 修复 `array_to_xml()` / `xml_to_array()` 标签名清洗、`]]>` 转义与 `LIBXML_NONET` 防 XXE 防护。

### Removed

- 删除旧公开类 `Openssl`、`Str`、`Arr`、`Geo`、`Convert`（能力已分别归并至 `Rsa`、`src/helpers.php` 与 `src/bin/Core.php`）。
- 删除旧内部文件 `src/bin/Cipher.php`、`src/bin/Str.php`、`src/bin/Xml.php`、`src/bin/QRcode.php` 及旧安装脚本 `src/Install.php`、`src/bin/Install.php`。
- 删除误提交的私钥/公钥证书文件（`cert/`）、外部字体文件（`Font/`）与硬编码默认密钥。
- 移除 `QRcode` 的文件落盘及 `echo`/HTTP Header 输出接口。
- 移除 `Jwt::set()` / `Jwt::get()` 字符串魔法方法与 `Crypto::DOMAIN_*` 作用域常量迷宫。
