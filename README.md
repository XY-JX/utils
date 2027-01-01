# xy_jx/utils

[![Latest Stable Version](https://poser.pugx.org/xy_jx/utils/v)](https://packagist.org/packages/xy_jx/utils)
[![Total Downloads](https://poser.pugx.org/xy_jx/utils/downloads)](https://packagist.org/packages/xy_jx/utils)
[![License](https://poser.pugx.org/xy_jx/utils/license)](https://packagist.org/packages/xy_jx/utils)
[![PHP Version Require](https://poser.pugx.org/xy_jx/utils/require/php)](https://packagist.org/packages/xy_jx/utils)

专业、简洁、零第三方依赖的 PHP 通用工具库，覆盖安全加解密、数字签名、加密令牌、无 GD 验证码与二维码、二步验证、Excel 导入导出及常用业务辅助函数。

## 环境要求

- PHP `>= 7.3.0`
- 必装扩展：`openssl`、`sodium`
- 可选依赖：`phpoffice/phpspreadsheet`（仅使用 `Excel` 导入导出时需要）
- 无需 GD 扩展、无需外部字体文件

## 安装

```bash
composer require xy_jx/utils
```

如需使用 Excel 导入导出能力，请额外安装：

```bash
composer require phpoffice/phpspreadsheet
```

## 功能模块一览

| 模块 | 类名 / 入口 | 说明 | 极简调用 |
| --- | --- | --- | --- |
| 加解密基类 | `Crypto` | 密钥管理、可配置版本前缀对称加密、Sodium AEAD | `Crypto::setKey('...')` / `Crypto::encrypt($d)` / `Crypto::seal($d)` |
| 对称加解密 | `Encryption` | 独立密钥与算法空间的对称加解密（默认 `v1.` / `aes-256-gcm`） | `Encryption::encrypt($data, $key)` / `Encryption::decrypt($ct, $key)` |
| RSA 信封加解密 | `Rsa` | RSA + AES-256-GCM 混合信封加解密与密钥对生成 | `Rsa::generateKeyPair()` / `Rsa::encrypt($d, $priv)` / `Rsa::decrypt($ct, $pub)` |
| Ed25519 签名验签 | `Sign` | 基于原生 `ext-sodium` 的现代数字签名与验签 | `Sign::generateKeyPair()` / `Sign::sign($d, $sec)` / `Sign::verify($d, $sig, $pub)` |
| 加密令牌 | `Jwt` | Sodium AEAD 加密不透明令牌（支持 `parse()`） | `Jwt::getToken(...)` / `Jwt::parse($t)` / `Jwt::verify($t)` |
| 微信小程序解密 | `WXBizDataCrypt` | 微信小程序加密数据解密与 AppID 水印校验 | `WXBizDataCrypt::decrypt($appid, $sessionKey, $encrypted, $iv)` |
| 无 GD 验证码 | `Captcha` | 纯 PHP 位图渲染 + AEAD 无状态校验 + 独立密钥 + 防重放回调 | `Captcha::setKey(...)` / `Captcha::create()` / `Captcha::check($code, $key)` |
| 纯内存二维码 | `QRcode` | ISO/IEC 18004 v1~v40，不落盘，纯 Base64 / Data URI | `QRcode::base64($text)` / `QRcode::dataUri($text)` |
| 谷歌二步验证 | `GoogleAuthenticator` | RFC 6238 / RFC 4226 标准 TOTP | `GoogleAuthenticator::createSecret()` / `getCode($s)` / `verifyCode($s, $c)` |
| Excel 导入导出 | `Excel` | 独立实例链式构建（支持 `Generator`）与一行导出 | `Excel::create()->header(...)->content(...)->save(...)` / `Excel::export(...)` |
| 人民币大写 / 散列 | `Rmb` / `MurmurHash` | 数字金额转中文大写；MurmurHash3 32 位散列 | `Rmb::rmbCapital('100.5')` / `MurmurHash::hash3Hex('hello')` |
| 全局辅助函数 | `src/helpers.php` | 常用业务工具与编码/加解密/二维码便捷函数 | `UUID()`、`order_no()`、`encrypt_data()`、`generate_qrcode()`、`many_convert()` |

内部公用组件位于 `src/bin/`（`Png` 供 `Captcha` 与 `QRcode` 共用，`Core` 供 `Jwt` 与 `helpers.php` 共用），业务侧无需直接调用。

## 快速上手

### 1. 统一密钥、对称加密、RSA 与 Ed25519 签名

本库不内置硬编码默认密钥。既支持直接传参无状态调用，也支持全局配置一次（子类各自独立，互不影响，未单独设置时自动回退到 `Crypto::setKey()` 或环境变量 `APP_KEY`）。

```php
use xy_jx\Utils\Captcha;
use xy_jx\Utils\Crypto;
use xy_jx\Utils\Encryption;
use xy_jx\Utils\Jwt;
use xy_jx\Utils\Rsa;
use xy_jx\Utils\Sign;

// 方式一：全局统一配置一次（各子类均可独立设置密钥，未单独设置时自动回退）
Crypto::setKey(Crypto::generateKey());
Encryption::setKey('your-encryption-key-at-least-16b');
Jwt::setKey('your-jwt-secret-key-at-least-16b');
Captcha::setKey('your-captcha-secret-key-16b');

// 启动期可调用 isConfigured() 做 fail-fast 检查
if (!Crypto::isConfigured() || !Jwt::isConfigured()) {
    throw new RuntimeException('请先配置有效密钥');
}

// 方式二：直接传参调用（多租户 / 协程无状态）
$ct   = Encryption::encrypt(['id' => 5, 'name' => '张三'], 'inline-secret-key-16b');
$data = Encryption::decrypt($ct, 'inline-secret-key-16b');

// 对称加密平滑升级算法与版本前缀（旧版本 v1. 密文仍可自动解密）
Encryption::setCipher('aes-256-cbc', 'v2.');

// RSA 混合信封加解密
$pair = Rsa::generateKeyPair(2048, 'my-passphrase');
$rsaCt   = Rsa::encrypt(['id' => 5], $pair['privateKey'], 'my-passphrase']);
$rsaData = Rsa::decrypt($rsaCt, $pair['publicKey']);

// Ed25519 数字签名与验签（原生 ext-sodium）
$ed  = Sign::generateKeyPair();
$sig = Sign::sign('order=1001&amount=88.00', $ed['secretKey']);
$ok  = Sign::verify('order=1001&amount=88.00', $sig, $ed['publicKey']);

// Sodium AEAD 认证令牌加解密
$token = Crypto::seal(['uid' => 5]);
$plain = Crypto::open($token);
```

### 2. 加密令牌（Jwt）与微信小程序解密

`Jwt` 基于 Sodium AEAD（`XChaCha20-Poly1305-IETF`）签发加密不透明令牌（非 RFC 7519 明文 JWS），无 `set()`/`get()` 字符串魔法方法。

```php
use xy_jx\Utils\Jwt;
use xy_jx\Utils\WXBizDataCrypt;

// 使用全局密钥或局部密钥/配置数组
$cfg = ['key' => 'your-jwt-secret-key-at-least-16b', 'iss' => 'api', 'aud' => 'web', 'expires' => 3600];
$res    = Jwt::getToken(['id' => 5, 'name' => 'Alice'], ['role' => 'admin'], 0, $cfg);
$ok     = Jwt::verify($res['token'], $cfg);
$parsed = Jwt::parse($res['token'], $cfg); // ['user' => ..., 'uuid' => ..., 'auth' => ..., 'iat' => ..., 'exp' => ...]

// 微信小程序加密数据解密（成功返回数组，失败抛出带错误码的 RuntimeException）
$userInfo = WXBizDataCrypt::decrypt($appid, $sessionKey, $encryptedData, $iv);
```

### 3. 无 GD 验证码与纯内存 Base64 二维码

```php
use xy_jx\Utils\Captcha;
use xy_jx\Utils\QRcode;

// 验证码（支持 Captcha::setKey() 独立密钥；create 6 项配置：secretKey / expire / length / math / dataUri / code[仅测试用]）
$cap = Captcha::create([
    'secretKey'  => 'your-captcha-secret-key-16b',
    'length'     => 4,
    'math'       => true,
    'expire'     => 300,
    'dataUri'    => true,
]);
$ok = Captcha::check($userInput, $cap['key'], [
    'secretKey'  => 'your-captcha-secret-key-16b',
    'onVerified' => function (string $key, string $code) use (&$used): bool {
        if (isset($used[$key])) {
            return false;
        }
        $used[$key] = true;
        return true;
    },
]);

// 二维码（纯内存生成，绝不写入服务器文件，绝不触发 header/echo）
$base64  = QRcode::base64('https://example.com');   // 纯 Base64 字符串
$dataUri = QRcode::dataUri('https://example.com');  // data:image/png;base64,...
```

### 4. 谷歌二步验证、Excel 导入导出与常用辅助函数

```php
use xy_jx\Utils\Excel;
use xy_jx\Utils\GoogleAuthenticator;
use xy_jx\Utils\MurmurHash;
use xy_jx\Utils\Rmb;

// 谷歌二步验证（RFC 6238，配合本地 QRcode::dataUri() 离线出码）
$secret = GoogleAuthenticator::createSecret();
$code   = GoogleAuthenticator::getCode($secret);
$valid  = GoogleAuthenticator::verifyCode($secret, $code);
$uri    = GoogleAuthenticator::getOtpAuthUri('alice@example.com', $secret, 'MyApp');
$qrDataUri = QRcode::dataUri($uri);

// Excel 导入导出（需额外安装 phpoffice/phpspreadsheet）
// 链式构建（无共享静态状态，协程安全，支持 Generator 防内存溢出）
Excel::create('销售报表', '2026 年度')
    ->header(['id' => '编号', 'name' => '名称'])
    ->content((function () {
        yield ['id' => 1, 'name' => '张三'];
        yield ['id' => 2, 'name' => '李四'];
    })())
    ->save('Xlsx', true, '销售报表.xlsx');

// 一行静态导出、读取与二进制输出（toString 不发 HTTP 头，适用于 Laravel / ThinkPHP 响应与 OSS）
Excel::export('销售报表', ['id' => '编号', 'name' => '名称'], $list, 'Xlsx', true, '销售报表.xlsx');
$rows = Excel::getFileData('销售报表.xlsx', ['id', 'name']);
$bin  = Excel::create('销售报表')->header(['id' => '编号', 'name' => '名称'])->content($list)->toString('Xlsx');

// 金额大写与散列
$capital = Rmb::rmbCapital('10050.5');      // 壹万零伍拾圆伍角
$hash    = MurmurHash::hash3Hex('hello');   // 248bfa47
```

`src/helpers.php` 在 Composer 自动加载后开箱即用（全部带 `function_exists` 保护）：

```php
order_no();                      // 20 位订单号
UUID();                          // RFC 4122 UUID v4
global_id();                     // 39 位时间前缀全局唯一 ID
rand_string(8);                  // 加密安全随机串
rmb_capital('10050.5');          // 人民币中文大写
encrypt_data(['id' => 1], $key); // 快捷对称加密
decrypt_data($ct, $key);         // 快捷对称解密
generate_key($pub, $pri);        // 生成 RSA 密钥对（支持传路径写文件）
generate_qrcode($text);          // 纯 Base64 二维码（不落盘）
generate_base64_qrcode($text);   // Base64 Data URI 二维码（不落盘）
array_to_xml($arr);              // 数组转安全 XML
xml_to_array($xml);              // XML 转数组（禁用外部网络访问）
recursion($flatRows);            // 扁平数组递归构树
luck_draw($prizes);              // 按权重抽奖
location_range($lng, $lat, 5);   // 经纬度半径边界
get_location_distance(...);      // 两点球面距离
many_convert('123', 10, 62);     // 2~62 进制高精度转换
```

## 框架兼容与注意事项

- **ThinkPHP 6.1 / ThinkPHP 8**：要求 PHP `>= 7.3.0` 且已启用 `openssl`、`sodium` 扩展（老版本 TP6.1 需确认 PHP 版本与扩展）。`src/helpers.php` 全部带 `if (!function_exists(...))` 防护，但因 Composer `autoload.files` 加载早于应用公共函数文件，若项目自身 `common.php` 定义了 `rand_string`、`UUID`、`recursion`、`format_array`、`array_to_xml` 等同名函数，建议同样加 `function_exists` 保护。
- **Laravel（9 / 10 / 11 / 12）**：零第三方包依赖，与内置 `Crypt` / `Encrypter` 无冲突。已兼容 Laravel `config:cache` 模式（`Crypto::getKey()` 在环境变量 `APP_KEY` 为空时自动回退读取 `config('app.key')`）。导出 Excel 建议使用 `toString()` 配合 `response()` 或 `streamDownload()`。
- **常驻内存框架（Laravel Octane / TP-Swoole / Webman）**：加解密类在启动期配置一次密钥即可，并可结合 `isConfigured()` 做启动期 fail-fast；多租户或按次隔离建议调用时直接传入 `$key` 参数；如需清理静态配置，可调用 `Crypto::reset()` / `Encryption::reset()` / `Jwt::reset()` / `Rsa::reset()` / `Sign::reset()`（验证码可通过 `Captcha::setKey('')` 清空独立密钥）。

## 从 0.8.14 升级到 1.0.0 对照

> **升级必读**：
> 1. **所有旧版已签发 Token 立即失效**：`Jwt` 由 `aes-256-xts` 切换为 Sodium AEAD（`XChaCha20-Poly1305-IETF`），升级上线后全量用户需重新登录。
> 2. **图形验证码校验机制已变更**：`Captcha::check()` 由旧版 bcrypt 哈希（`password_verify`）改为 Sodium AEAD 令牌校验（检测到 `$2y$`/`$2b$`/`$2a$` 旧哈希将抛出带迁移说明的异常）；升级上线时请清理旧的验证码缓存（如 `login:captcha:*`）。
> 3. **升级后请刷新自动加载**：请执行 `composer dump-autoload`（Laravel 可执行 `php artisan optimize:clear`），确保 `src/helpers.php` 中的 `UUID()` 等全局函数正确加载。

| 旧版（0.8.x） | 新版（1.0.0） | 说明 |
| --- | --- | --- |
| `Crypto::setKey($k, Crypto::DOMAIN_JWT)` | `Jwt::setKey($k)` / `Encryption::setKey($k)` / `Captcha::setKey($k)` / `Crypto::setKey($k)` | 移除 domain 字符串迷宫，各类独立密钥（`Crypto`/`Encryption`/`Jwt` 支持 `isConfigured()` 与 `reset()`），未设时自动回退 |
| `Openssl::*` | `Rsa::*` | 消除与 `Encryption` 的命名混淆 |
| 无 | `Sign::*` | 新增原生 `ext-sodium` Ed25519 签名与验签 |
| `Jwt::set('key', ...)` / `Jwt::get('iss')` | `Jwt::setKey(...)` / `Jwt::parse($t)` / 传配置数组 `['key' => ..., 'iss' => ...]` | 移除 `set()`/`get()` 魔法方法，改用 Sodium AEAD（`XChaCha20-Poly1305-IETF`）加密（**旧版 token 全部失效，用户需重新登录**） |
| `QRcode::png($text, $file)` | `QRcode::base64($text)` / `QRcode::dataUri($text)` | 彻底移除服务器写文件与 `echo`/HTTP Header |
| `Captcha::create()` 13 项样式配置；`check()` 使用 `password_verify` | `create()` 精简为 6 项（含测试用 `code`），`check()` 改用 Sodium AEAD 令牌校验 | 默认自动适配尺寸与样式，检测到旧版 `$2y$`/`$2b$` 哈希时抛出明确迁移提示，请清理旧验证码缓存 |
| `WXBizDataCrypt::decryptWithCode()` / `decryptOrFail()` | 统一为 `WXBizDataCrypt::decrypt($appid, $sessionKey, $encryptedData, $iv)` | 成功返回数组，失败抛出带错误码的 `RuntimeException` |
| `Excel::create()->setHeader()->addRows()->save()` | `Excel::create()->header()->content()->save()` | 支持 `Generator` 惰性写入，独立实例无共享状态 |
| `generate_key($config, $pub, $pri)` | `generate_key($pub, $pri, $bits = 2048, $passphrase = '')` | 简化签名，与 `Rsa::generateKeyPair()` 对齐 |
| `Str` / `Arr` / `Geo` / `Convert` 类 | 统一收拢至 `src/helpers.php` 与 `src/bin/Core.php` | 减少冗余公开类，开箱调用 |

## 开发与测试

本地安装开发依赖（如 PHPUnit / PHPStan）后可执行完整检查：

```bash
vendor/bin/phpunit --testdox
vendor/bin/phpstan analyse --no-progress
```

## 许可证

本项目基于 [MIT License](LICENSE) 开源。
