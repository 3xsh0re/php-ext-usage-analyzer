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

扫描项目：

```bash
php bin/extscan scan --project D:\path\to\project --symbols output/symbols.json --output output/result
```

输出目录通常包括：

- `summary.csv`
- `call-sites.csv`
- `composer-extensions.csv`
- `unresolved.csv`
- `parse-errors.csv`
- `metadata.json`

## 结果字段

`summary.csv` 主要字段：

- `extension`：扩展名
- `status`：`USED` 表示被源码调用或被运行条件检测命中；`DECLARED_ONLY` 表示仅在 Composer 中声明
- `call_sites`：命中的调用点数量
- `composer_declared`：是否在 Composer 中声明
- `composer_json`：是否出现在 `composer.json`
- `composer_lock`：是否出现在 `composer.lock`
- `files`：命中该扩展的文件数
- `share_of_files`：命中文件数占全部已解析文件的比例
- `channel`：来源平台，如 `bundled`、`pecl`、`pie`、`unclassified`
- `category`：能力分类，如网络、数据库、加密、存储等
- `boundary_class`：边界属性，如是否直接接触外部输入、网络、文件系统、原生库
- `peer_type`：对端或依赖类型
- `external_component`：相关外部组件或库名
- `impl_lang`：主要实现语言
- `invocation_surface`：典型调用面，如 `direct_call`、`class_const`、`extension_check`

`call-sites.csv` 主要字段：

- `extension`：命中的扩展
- `symbol`：命中的函数、类、常量或检查目标
- `kind`：命中类型
- `file`：文件路径
- `line`：行号

`composer-extensions.csv` 主要字段：

- `extension`：Composer 声明的扩展名
- `source`：来源于 `composer.json`、`composer.lock` 或两者
- `constraint`：版本约束或声明值

`unresolved.csv` 主要字段：

- 未能可靠归属到扩展的调用信息，用于人工复核漏报

`parse-errors.csv` 主要字段：

- 解析失败文件及错误信息

`metadata.json` 主要字段：

- 扫描时间、目标项目、文件统计、PHP 目标版本、分类表来源、未分类扩展列表等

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
- 对 `DECLARED_ONLY` 和 `unresolved.csv` 单独分析，以补足源码面未命中的情况


