# PHP Extension Usage Analyzer

用于统计 PHP 项目中的扩展声明依赖、源码实际调用和扩展来源分布，服务于 PHP extension 生态研究与内存安全研究选题筛选。

截至 2026-07-22，项目内置全局符号库已收录 `417` 个扩展。

## 当前定位

本项目遵循三条原则：

- `composer.json` / `composer.lock` 统计“声明依赖”。
- 源码扫描统计“实际调用”。
- 运行时 PHP 环境只可作为构建符号时的补充来源，不作为项目使用结论。

因此，扫描结论会区分两类证据：项目声明了某个 `ext-*`，以及源码中实际调用了某个扩展的函数、类、方法、类常量或 `extension_loaded(...)`。对于 `json_post` 这类没有 userland 函数/类、主要通过配置或请求钩子生效的扩展，工具会把它记录为“声明/配置型扩展”，但源码调用次数保持为 0。

## 功能

- 扫描 PHP 源码中的扩展函数、类、静态调用、类常量、对象实例化、局部可推断方法调用和字面量形式的 `extension_loaded(...)`。
- 从 `composer.json` 和 `composer.lock` 提取 `ext-*` 声明，补充声明依赖视角。
- 输出项目扩展汇总、调用明细、Composer 声明、元数据，以及按需诊断文件。
- 将扩展映射到来源平台、能力类别、边界类型、外部组件和调用面。
- 对分类表未收录但被命中的扩展自动补充到 `resources/classification/ext-unclassified.json`。
- 从 Git 仓库、本地源码目录、本地压缩包、远程源码压缩包导入扩展符号到全局库。
- 支持 `*.stub.php`、`*.stubs.php`、`*_arginfo.h`、C/C++ PHP API 宏等多种扩展符号来源。
- 对无 userland 符号但有扩展证据的源码包，记录为空符号扩展而不是直接丢弃。
- 对高噪声仓库导入符号和常见冲突对做去噪。

## 工作原理

工具分三层工作：

1. 符号库层：维护 extension 到函数、类、方法的映射，同时记录符号来源和是否存在 userland 符号。
2. 项目分析层：用 AST 遍历目标项目，识别扩展调用点、Composer 声明和未解析节点。
3. 聚合分类层：把调用结果、Composer 结果、分类表和扫描元数据合并输出。

具体实现：

- CLI 使用 PHP 编写，入口为 `bin/extscan`。
- 使用 `nikic/php-parser` 解析 PHP 源码和扩展 stub 文件。
- 扫描项目时采用流式文件处理，避免大型项目一次性常驻完整 AST。
- Composer 分析直接读取 `composer.json` / `composer.lock` 中的 `ext-*` 约束。
- 扩展源码导入会递归扫描源码目录，识别 `config.m4`、`config.w32`、`package.xml`、`zend_module_entry`、`PHP_FE`、`ZEND_FE`、`PHP_ME`、`ZEND_ME`、`ZEND_FUNCTION`、`ZEND_METHOD`、stub 类和函数等证据。
- 导入命令会为 repo-file 维护 `.status.jsonl` 状态文件，支持断点续跑、跳过已成功目标、跳过已确认无 userland 符号目标。
- 符号库加载时会过滤部分高歧义仓库符号，降低 `count`、`find`、`query` 这类通用名称造成的误报。

技术栈：PHP 8.2+、Composer、`nikic/php-parser`、PHPUnit、CSV / JSON。

## 符号库与分类来源

主符号库文件：

```text
resources/symbols/ext-symbols.json
```

当前符号来源包括：

- 内置离线符号库，如 `resources/symbols/php-current.json`。
- 手工或批量导入的扩展源码仓库。
- 手工或批量导入的源码压缩包，如 PECL `get/*.tgz`。
- 扩展源码中的 stub、arginfo、C/C++ 宏和模块注册证据。

扩展分类主要参考：

```text
ext统计/ext_classified_wxc.xlsx
```

扫描输出中的 `channel` 常见取值：

- `bundled`：PHP 官方源码树或随 PHP 发行提供的扩展。
- `pecl`：PECL 平台发布的扩展。
- `pie`：PIE 平台发布的扩展。
- `unclassified`：已观察到但当前分类表未标注来源的平台扩展。

非 `bundled` 来源如果带版本号后缀，工具会先做名称归一化再匹配。分类表未收录的命中项会自动进入 `unclassified` 资源，便于后续人工补全。

## 安装

环境要求：

- PHP 8.2+
- Composer
- Git
- 可选：`curl` 或 Windows 上的 `curl.exe`，用于远程压缩包下载兜底

安装依赖：

```bash
composer install
```

查看帮助：

```bash
php bin/extscan help
```

## 使用方法

### 构建符号库

```bash
php bin/extscan build-symbols --config extscan.json --output output/symbols.json
```

日常扫描默认使用全局库 `resources/symbols/ext-symbols.json`。`build-symbols` 主要用于按配置生成额外符号库。

### 导入扩展源码

导入单个 Git 仓库：

```bash
php bin/extscan import-repos --repo https://github.com/phpolygon/php-vio.git
```

导入远程源码压缩包：

```bash
php bin/extscan import-repos --repo https://pecl.php.net/get/amfext-0.9.2.tgz
```

从文件批量导入，每行一个仓库或压缩包 URL：

```bash
php bin/extscan import-repos \
  --repo-file resources/symbols/ext-source-code-url.txt \
  --catalog resources/symbols/ext-symbols.json \
  --cache-dir output/repository-cache
```

支持的输入：

- Git 仓库 URL
- 本地 Git 仓库目录
- 本地 `.tgz`、`.tar.gz`、`.tar`、`.zip` 源码包
- 远程 `.tgz`、`.tar.gz`、`.tar`、`.zip` 源码包 URL
- 使用 `|` 分隔的候选镜像，如 `primary | mirror`

批量导入状态：

- 使用 `--repo-file` 时，默认状态文件为 `repo-file.status.jsonl`。
- `imported` 和 `no_public_symbols` 默认会在下次运行时跳过。
- 普通 `failed` 默认保留重试，因为可能是网络、代理、路径长度或远端临时错误。
- `--skip-attempted` 会跳过所有已尝试目标，包括 `failed`。
- `--retry-known` 会忽略状态文件，强制重跑。
- `--remaining-file path/to/next.txt` 可导出清理后的剩余目标列表。
- `--keep-cache` 可保留克隆或解压后的源码缓存，便于人工排查。

示例：

```bash
php bin/extscan import-repos \
  --repo-file resources/symbols/ext-source-code-url.txt \
  --catalog resources/symbols/ext-symbols.json \
  --cache-dir output/repository-cache \
  --remaining-file output/ext-source-code-url-next.txt
```

### 扫描项目

```bash
php bin/extscan scan --project /path/to/php-project --output output/result
```

指定额外符号库：

```bash
php bin/extscan scan --project /path/to/php-project --symbols output/symbols.json --output output/result
```

导出诊断文件：

```bash
php bin/extscan scan --project /path/to/php-project --output output/result --with-diagnostics
```

## 输出文件

默认核心输出：

- `summary.csv`
- `call-sites.csv`
- `metadata.json`

按需输出：

- `composer-extensions.csv`：项目存在 Composer 扩展声明或 lock 记录时生成。
- `parse-errors.csv`：存在 PHP 解析失败文件时生成。
- `unresolved.csv`：启用 `--with-diagnostics` 且存在未解析节点时生成。
- `symbol-warnings.txt`：启用 `--with-diagnostics` 且存在未抑制符号歧义时生成。
- `symbol-warning-suppressed-pairs.csv`：启用 `--with-diagnostics` 且存在已抑制常见冲突对时生成。

## 结果字段

### `summary.csv`

`summary.csv` 默认只保留本次实际观察到的扩展，不展开整个分类表或整个符号库。

主要字段：

- `extension`：扩展名。
- `channel`：来源平台，如 `bundled`、`pecl`、`pie`、`unclassified`。
- `category`：能力分类，如网络、数据库、加密、存储等。
- `boundary_class`：边界属性，如 `COMPUTE`、`CLIB`、`PEER`、`UNKNOWN`。
- `peer_type`：对端或依赖类型。
- `external_component`：相关外部组件或库名。
- `impl_lang`：主要实现语言。
- `invocation_surface`：典型调用面，如 `direct_call`、`class_const`、`extension_check`。
- `evidence_sources`：命中证据来源，如 `function_call`、`static_call`、`object_instantiation`。
- `status`：源码调用观察状态，常见为 `USED`、`TEST_ONLY`。旧结果或扩展展开式结果中可能出现 `NOT_OBSERVED`，表示该扩展在本次源码调用面没有被观察到。
- `production_calls`：生产代码命中次数。
- `test_calls`：测试代码命中次数。
- `production_files`：命中该扩展的生产文件数。
- `test_files`：命中该扩展的测试文件数。
- `unique_symbols`：命中的不同符号数量。
- `calls_per_kloc`：每千行生产代码命中次数。
- `exact_calls`：高置信度精确命中次数。
- `local_inferred_calls`：局部类型推断得到的命中次数。

### `call-sites.csv`

主要字段：

- `extension`：命中的扩展。
- `symbol`：命中的函数、类、方法、类常量或扩展检查目标。
- `file`：文件路径。
- `line`：行号。
- `file_position`：文件内字符位置。
- `node_type`：AST 节点类型。
- `scope`：`production` 或 `test`。
- `confidence`：如 `exact`、`local-inferred`。
- `evidence_source`：识别证据来源。

### `composer-extensions.csv`

主要字段：

- `source_file`：来源文件，如 `composer.json`、`composer.lock`。
- `section`：来源段，如 `require`、`require-dev`、`packages`、`packages-dev`。
- `scope`：`production` 或 `dev`。
- `extension`：Composer 声明的扩展名。
- `constraint`：版本约束或声明值。
- `package_name`：来自 lock 文件时的包名。
- `package_version`：来自 lock 文件时的包版本。

### `metadata.json`

主要字段：

- 目标项目路径、扫描时间、目标 PHP 版本、文件统计和物理行数统计。
- 活跃符号库路径、内置符号库路径和符号库来源列表。
- Composer 声明扩展统计。
- 分类表来源与自动补充的未分类扩展。
- 是否输出诊断文件，以及各报告路径。
- 符号歧义警告总数、保留数和抑制数。

## 可靠性与局限

较可靠的部分：

- 直接函数调用。
- `new Class`、静态调用、类常量。
- 字面量形式的 `extension_loaded('ext')`。
- Composer 中显式声明的 `ext-*`。
- 扩展源码中的标准 stub、arginfo 和 PHP C API 宏。

可能漏报的部分：

- 高动态变量函数、变量类名、反射、运行时代理。
- 运行期拼接出来的扩展名。
- 通过框架封装间接触发、但源码中没有显式扩展符号的场景。
- 只通过 `php.ini`、SAPI hook、请求生命周期 hook 生效的扩展，如果项目没有声明或配置证据，源码调用扫描无法证明使用。
- FFI、CLI 工具、系统命令、外部服务 SDK 等未经过 PHP extension 符号面的能力使用。

可能误报的部分：

- 同名用户函数、兼容层函数、polyfill 与扩展符号重名。
- 仅用于环境检测的 `extension_loaded(...)`，不一定代表业务强依赖。
- 第三方扩展源码仓库中的通用函数名和方法名可能带来噪声，工具已做过滤，但仍建议抽样复核高频项。

## 建议使用方式

- 先看 `summary.csv` 了解源码实际调用分布。
- 再看 `composer-extensions.csv` 补声明依赖视角。
- 对高频或安全敏感扩展，用 `call-sites.csv` 抽样复核。
- 需要排查漏报、动态调用或符号冲突时，开启 `--with-diagnostics`。
- 发现缺失扩展时，优先通过 `import-repos` 导入源码符号；若扩展无 userland 符号，则按声明/配置型扩展处理。
