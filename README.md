# PHP Extension Usage Analyzer

用于统计 PHP 项目中的扩展声明依赖、源码实际调用和扩展分布，服务于扩展生态研究与内存安全研究选题筛选。

截至 2026-07-22，项目内置全局符号库已收录 `417` 个扩展。

## 当前定位

本项目当前遵循三条原则：

- `composer.json` / `composer.lock` 统计“声明依赖”
- 源码扫描统计“实际调用”
- 运行时环境只作为“符号识别补充”，不作为最终结论依据

这意味着：

- 如果项目声明了 `ext-*`，但源码里没有直接命中，会体现在 Composer 结果中
- 如果源码直接调用了扩展函数、类、方法或 `extension_loaded(...)`，会体现在调用结果中
- 当前机器已安装哪些扩展，不会直接被当作“项目一定使用了这些扩展”

## 功能

- 扫描 PHP 源码中的扩展函数、类、静态调用、类常量、对象实例化和 `extension_loaded(...)`
- 从 `composer.json` 和 `composer.lock` 提取 `ext-*` 声明
- 输出扩展汇总、调用明细、Composer 声明、解析错误、诊断信息和元数据
- 将扩展映射到分类信息，包括来源平台、能力类别、边界类型和调用面
- 对扫描命中但分类表未收录的扩展自动补充到 `resources/classification/ext-unclassified.json`
- 从扩展源码仓库或源码压缩包中提取公开符号，并合并进全局符号库

## 工作原理

工具分三层工作：

1. 符号库层：维护一个扩展到函数、类、方法、类常量的映射表
2. 项目分析层：遍历目标项目 AST，识别扩展调用点与未解析节点
3. 聚合分类层：把调用结果与分类表、Composer 声明、元数据合并输出

当前实现方法：

- 使用 PHP 编写 CLI 工具，入口为 `bin/extscan`
- 使用 `nikic/php-parser` 解析 PHP 源码并遍历 AST
- 采用多轮流式扫描，避免把整个项目 AST 长时间常驻内存
- 基于符号库识别直接函数调用、静态调用、`new Class`、局部可推断方法调用和字面量形式的 `extension_loaded(...)`
- 直接解析 `composer.json` 与 `composer.lock` 中的 `ext-*` 约束，补足“声明依赖”视角
- 从 Git 仓库或源码压缩包中提取公开扩展符号，回写到全局符号库
- 对常见符号冲突对做去噪，诊断模式下再导出歧义详情

技术栈：

- PHP 8.2+
- Composer
- `nikic/php-parser`
- PHPUnit
- CSV / JSON

## 符号库与分类来源

### 符号库

主符号库文件：

- `resources/symbols/ext-symbols.json`

当前符号来源包括：

- 项目内置离线符号
- 手工或批量导入的扩展源码仓库
- 手工或批量导入的扩展源码压缩包，如 PECL `get/*.tgz`

### 分类来源

扩展分类主要参考：

- `ext统计/ext_classified_wxc.xlsx`

分类字段会被归一化后写入项目资源，扫描输出中常见的 `channel` 含义为：

- `bundled`：PHP 官方源码树或官方随发行提供的扩展
- `pecl`：PECL 平台发布的扩展
- `pie`：PIE 平台发布的扩展
- `unclassified`：当前分类表未标注来源的平台扩展

说明：

- 部分非 `bundled` 扩展在原始表中带版本后缀，工具会先去版本后缀再匹配
- 若扩展命中源码或符号库，但分类表未收录，会落入 `unclassified`

## 安装与命令

环境要求：

- PHP 8.2+
- Composer

安装依赖：

```bash
composer install
```

查看帮助：

```bash
php bin/extscan help
```

### 1. 构建或更新符号库

```bash
php bin/extscan build-symbols --config extscan.json --output output/symbols.json
```

说明：

- 该命令用于按配置生成一个符号库文件
- 日常扫描默认直接使用内置全局符号库 `resources/symbols/ext-symbols.json`

### 2. 导入扩展源码到全局符号库

```bash
php bin/extscan import-repos --repo https://github.com/phpolygon/php-vio.git
php bin/extscan import-repos --repo https://pecl.php.net/get/amfext-0.9.2.tgz
php bin/extscan import-repos --repo-file path/to/repository-list.txt
```

`import-repos` 当前支持：

- Git 仓库 URL
- 本地 Git 仓库目录
- 本地源码压缩包，如 `.tgz`、`.tar.gz`、`.tar`、`.zip`
- 远程源码压缩包 URL，如 `https://pecl.php.net/get/*.tgz`

说明：

- 导入成功后会直接更新 `resources/symbols/ext-symbols.json`
- 若源码包可下载但没有提取到公开扩展符号，会记为失败
- 若远程地址失效或返回 `404`，也会记为失败

### 3. 扫描项目

```bash
php bin/extscan scan --project D:\path\to\project --output output/result
```

指定额外符号库：

```bash
php bin/extscan scan --project D:\path\to\project --symbols output/symbols.json --output output/result
```

导出额外诊断信息：

```bash
php bin/extscan scan --project D:\path\to\project --output output/result --with-diagnostics
```

## 输出文件

默认只输出核心结果：

- `summary.csv`
- `call-sites.csv`
- `metadata.json`

按需输出：

- `composer-extensions.csv`：仅当项目存在 Composer 扩展声明或 lock 记录时生成
- `parse-errors.csv`：仅当存在解析失败文件时生成
- `unresolved.csv`：仅在启用 `--with-diagnostics` 且存在未解析节点时生成
- `symbol-warnings.txt`：仅在启用 `--with-diagnostics` 且存在未抑制符号歧义时生成
- `symbol-warning-suppressed-pairs.csv`：仅在启用 `--with-diagnostics` 且存在已抑制常见冲突对时生成

## 结果字段

### `summary.csv`

`summary.csv` 现在只保留“本次实际命中的扩展”，不会再把整个分类表或整个符号库里的未命中扩展全部展开进去。

主要字段：

- `extension`：扩展名
- `channel`：来源平台，如 `bundled`、`pecl`、`pie`、`unclassified`
- `category`：能力分类，如网络、数据库、加密、存储等
- `boundary_class`：边界属性，如 `COMPUTE`、`CLIB`、`PEER`、`UNKNOWN`
- `peer_type`：对端或依赖类型
- `external_component`：相关外部组件或库名
- `impl_lang`：主要实现语言
- `invocation_surface`：典型调用面，如 `direct_call`、`class_const`、`extension_check`
- `evidence_sources`：命中证据来源，如 `function_call`、`static_call`、`object_instantiation`
- `status`：当前只会出现 `USED` 或 `TEST_ONLY`
- `production_calls`：生产代码命中次数
- `test_calls`：测试代码命中次数
- `production_files`：命中该扩展的生产文件数
- `test_files`：命中该扩展的测试文件数
- `unique_symbols`：命中的不同符号数量
- `calls_per_kloc`：每千行生产代码命中次数
- `exact_calls`：高置信度精确命中次数
- `local_inferred_calls`：局部类型推断得到的命中次数

### `call-sites.csv`

主要字段：

- `extension`：命中的扩展
- `symbol`：命中的函数、类、方法、类常量或扩展检查目标
- `file`：文件路径
- `line`：行号
- `file_position`：文件内字符位置
- `node_type`：AST 节点类型
- `scope`：`production` 或 `test`
- `confidence`：如 `exact`、`local-inferred`
- `evidence_source`：识别证据来源

### `composer-extensions.csv`

主要字段：

- `source_file`：来源文件，如 `composer.json`、`composer.lock`
- `section`：来源段，如 `require`、`require-dev`、`packages`、`packages-dev`
- `scope`：`production` 或 `dev`
- `extension`：Composer 声明的扩展名
- `constraint`：版本约束或声明值
- `package_name`：若来自 lock 文件，对应包名
- `package_version`：若来自 lock 文件，对应包版本

### `unresolved.csv`

主要字段：

- `file`、`line`、`node_type`、`scope`：未解析调用的位置和范围
- `reason`：未能归属到扩展的原因
- `expression`：对应表达式文本

### `parse-errors.csv`

主要字段：

- `file`：解析失败文件
- `line`：错误行号
- `message`：错误信息
- `target_php_version`：扫描时采用的目标 PHP 版本

### `metadata.json`

主要字段：

- 目标项目路径、扫描时间、目标 PHP 版本、文件统计、物理行数统计
- 活跃符号库路径、内置符号库路径、符号库来源列表
- Composer 声明扩展统计
- 分类表来源与自动补充的未分类扩展
- 是否输出诊断文件，以及各报告路径
- 歧义警告总数、保留数、抑制数

## 可靠性与局限

较可靠的部分：

- 直接函数调用
- `new Class`
- 静态调用与类常量
- 字面量形式的 `extension_loaded('ext')`
- Composer 中显式声明的 `ext-*`

可能漏报的部分：

- 高动态变量函数、变量类名、反射、运行时代理
- 运行期拼接出来的扩展名
- 通过框架封装间接触发、但源码中没有显式扩展符号的场景
- FFI、CLI 工具、系统命令、外部服务 SDK 等“未经过扩展符号面”的能力使用

可能误报的部分：

- 同名用户函数、兼容层函数、polyfill 与扩展符号重名
- 仅用于环境检测的 `extension_loaded(...)`，不一定代表业务强依赖
- 某些历史源码包虽然可下载，但并不包含稳定公开符号，导入时可能失败

## 建议使用方式

- 先看 `summary.csv` 做总体分布统计
- 再结合 `call-sites.csv` 抽样复核高频扩展
- 再结合 `composer-extensions.csv` 补“声明依赖”视角
- 需要排查漏报或符号冲突时，再开启 `--with-diagnostics`
- 发现缺失扩展时，优先通过 `import-repos` 补充该扩展的源码符号