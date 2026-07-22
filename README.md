# PHP Extension Usage Analyzer

用于统计 PHP 项目中扩展的声明、调用和使用频率，帮助研究扩展生态与内存安全分析价值。

## 功能

- 扫描 PHP 源码中的扩展函数、类、静态调用、常量和 `extension_loaded(...)`
- 从 `composer.json` 和 `composer.lock` 提取扩展声明
- 输出扩展汇总、调用明细、Composer 声明、未解析调用、解析错误和元数据
- 将扩展映射到分类信息，包括来源平台、能力类别、边界类型和调用面
- 对未收录扩展自动补充到 `resources/classification/ext-unclassified.json`

## 工作原理

工具分两层识别扩展：

1. 符号层：基于扩展符号库，将函数、类、类常量等与扩展名关联。
2. 项目层：遍历目标项目 AST，识别直接调用、静态调用、`new Class`、`extension_loaded(...)`、局部可推断方法调用，以及 Composer 中声明的 `ext-*` 依赖。

具体实现方法：

- 使用 PHP 编写 CLI 工具，入口为 `bin/extscan`
- 使用 `nikic/php-parser` 解析 PHP 源码并遍历 AST
- 采用流式多轮扫描，而不是把整个项目 AST 常驻内存，以降低大项目扫描时的内存压力
- 扫描器会分别收集调用点、未解析调用、解析错误和项目元数据，再统一聚合
- Composer 侧直接解析 `composer.json` 与 `composer.lock` 中的 `ext-*` 约束，补足“源码未显式调用但项目声明依赖”的扩展
- 分类侧将 Excel 参考表预处理为 JSON 资源，在扫描阶段直接加载并合并到结果中

技术栈：

- PHP 8.2+
- Composer
- `nikic/php-parser`：语法解析与 AST 遍历
- `phpunit/phpunit`：单元测试
- CSV / JSON：结果输出格式

最后将识别结果按扩展聚合，并与分类表合并，生成 CSV/JSON 报告。

## ext 统计来源平台

项目内的扩展分类主要参考 `ext统计/ext_classified_wxc.xlsx` 的 `name` 列，并归一化为 JSON 资源。

当前来源平台含义：

- `bundled`：PHP 官方源码树或官方随发行提供的扩展
- `pecl`：PECL 平台发布的扩展
- `pie`：PIE 平台发布的扩展
- `unclassified`：扫描中观测到，但当前分类表未标注来源的平台扩展

说明：

- 部分非 `bundled` 扩展在原始表中带版本后缀，工具会自动去除版本尾缀后再匹配
- 如果扩展未命中现有分类表，会落入 `unclassified / non-mainstream-or-unlabeled`

## 部署与使用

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

构建符号库：

```bash
php bin/extscan build-symbols --config extscan.json --output output/symbols.json
```

导入扩展源码到全局符号库：

```bash
php bin/extscan import-repos --repo https://github.com/phpolygon/php-vio.git
php bin/extscan import-repos --repo https://pecl.php.net/get/amfext-0.9.2.tgz
php bin/extscan import-repos --repo-file path/to/repository-list.txt
```

`import-repos` 同时支持：

- Git 仓库 URL
- 本地 Git 仓库目录
- 本地源码压缩包，如 `.tgz`、`.tar.gz`、`.tar`、`.zip`
- 远程源码压缩包 URL，如 `https://pecl.php.net/get/*.tgz`

扫描项目：

```bash
php bin/extscan scan --project D:\path\to\project --symbols output/symbols.json --output output/result
```

需要额外诊断信息时：

```bash
php bin/extscan scan --project D:\path\to\project --symbols output/symbols.json --output output/result --with-diagnostics
```

默认输出目录只保留核心结果：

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

`summary.csv` 主要字段：

- `extension`：扩展名
- `channel`：来源平台，如 `bundled`、`pecl`、`pie`、`unclassified`
- `category`：能力分类，如网络、数据库、加密、存储等
- `boundary_class`：边界属性，如 `COMPUTE`、`CLIB`、`PEER`、`UNKNOWN`
- `peer_type`：对端或依赖类型
- `external_component`：相关外部组件或库名
- `impl_lang`：主要实现语言
- `invocation_surface`：典型调用面，如 `direct_call`、`class_const`、`extension_check`
- `status`：扩展在本次扫描中的观察状态。`USED` 表示生产代码命中；`TEST_ONLY` 表示仅测试代码命中；`NOT_OBSERVED` 表示扩展存在于符号库或分类表中，但本次项目扫描没有命中任何调用点
- `production_calls`：生产代码中的命中次数
- `test_calls`：测试代码中的命中次数
- `production_files`：命中该扩展的生产文件数
- `test_files`：命中该扩展的测试文件数
- `unique_symbols`：命中的不同符号数量
- `calls_per_kloc`：每千行生产代码的命中次数
- `exact_calls`：高置信度精确命中次数
- `local_inferred_calls`：通过局部类型推断得到的命中次数

`call-sites.csv` 主要字段：

- `extension`：命中的扩展
- `symbol`：命中的函数、类、方法、类常量或扩展检查目标
- `file`：文件路径
- `line`：行号
- `file_position`：文件内字符位置
- `node_type`：AST 节点类型
- `scope`：`production` 或 `test`
- `confidence`：如 `exact`、`local-inferred`

`composer-extensions.csv` 主要字段：

- `source_file`：来源文件，如 `composer.json`、`composer.lock`
- `section`：来源段，如 `require`、`require-dev`、`packages`、`packages-dev`
- `scope`：`production` 或 `dev`
- `extension`：Composer 声明的扩展名
- `constraint`：版本约束或声明值
- `package_name`：若来自 lock 文件，对应包名
- `package_version`：若来自 lock 文件，对应包版本

`unresolved.csv` 主要字段：

- `file`、`line`、`node_type`、`scope`：未解析调用的位置和范围
- `reason`：未能归属到扩展的原因
- `expression`：对应表达式文本

`parse-errors.csv` 主要字段：

- `file`：解析失败文件
- `line`：错误行号
- `message`：错误信息
- `target_php_version`：扫描时采用的目标 PHP 版本

`metadata.json` 主要字段：

- 扫描时间、目标项目、文件统计、PHP 目标版本、符号库路径、Composer 扩展统计、分类表来源、未分类扩展列表、是否输出诊断文件及各报告路径等

## 可靠性分析

本工具适合做“扩展使用情况统计”和“研究对象筛选”，但不应被视为完整语义分析器。

较可靠的部分：

- 直接函数调用
- `new Class`
- 静态调用与类常量
- 字面量形式的 `extension_loaded('ext')`
- Composer 中显式声明的 `ext-*`

可能漏报的部分：

- 高度动态的变量函数、变量类名、反射、动态代理
- 运行期拼接出来的扩展名
- 通过框架封装间接触发、但源码中没有显式符号的扩展使用
- FFI、CLI 外部工具、系统库调用等“未经过 PHP 扩展符号面”的能力使用

可能误报的部分：

- 同名用户函数或兼容层函数与扩展符号重名
- 仅用于环境检测的 `extension_loaded(...)`，不一定代表实际业务强依赖

建议使用方式：

- 先看 `summary.csv` 做总体分布统计
- 再结合 `call-sites.csv` 抽样复核高频扩展
- 再结合 `composer-extensions.csv` 与 `unresolved.csv`（如有导出）补足“声明依赖”和“未解析节点”视角



