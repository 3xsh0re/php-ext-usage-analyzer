from __future__ import annotations

import csv
from collections import defaultdict
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Font
from openpyxl.utils import get_column_letter


@dataclass(frozen=True)
class ProjectMeta:
    name: str
    stars: int
    description: str
    url: str
    output_dir: str


PROJECT_CATALOG = [
    ProjectMeta("Coolify", 59031, "开源自托管 PaaS 平台，支持部署应用和 280+ 一键服务", "https://github.com/coollabsio/coolify", "coolify_scan_output"),
    ProjectMeta("Nextcloud Server", 36213, "安全的数据存储和协作平台，支持云盘、日历、联系人", "https://github.com/nextcloud/server", "server_scan_output"),
    ProjectMeta("Laravel", 34805, "Laravel Web 应用框架", "https://github.com/laravel/framework", "Laravel_scan_output"),
    ProjectMeta("filament", 31528, "Laravel 的开源 UI/管理面板框架", "https://github.com/filamentphp/filament", "filament_scan_output"),
    ProjectMeta("symfony", 31107, "Symfony PHP 框架", "https://github.com/symfony/symfony", "symfony_scan_output"),
    ProjectMeta("Bagisto", 27763, "免费开源的 Laravel 电商平台", "https://github.com/bagisto/bagisto", "bagisto_scan_output"),
    ProjectMeta("Monica", 24876, "个人 CRM 应用，管理人脉关系", "https://github.com/monicahq/monica", "monica_scan_output"),
    ProjectMeta("Firefly III", 24080, "个人财务管理应用", "https://github.com/firefly-iii/firefly-iii", "fireflyiii_scan_output"),
    ProjectMeta("guzzle", 23454, "可扩展的 PHP HTTP 客户端库", "https://github.com/guzzle/guzzle", "guzzle_scan_output"),
    ProjectMeta("PHPMailer", 22255, "经典的 PHP 邮件发送库", "https://github.com/PHPMailer/PHPMailer", "phpmailer_scan_output"),
    ProjectMeta("Matomo", 21705, "开源网站分析平台（Google Analytics 替代品）", "https://github.com/matomo-org/matomo", "matomo_scan_output"),
    ProjectMeta("WordPress", 21267, "最受欢迎的内容管理系统（CMS）", "https://github.com/WordPress/WordPress", "wordpress_scan_output"),
    ProjectMeta("BookStack", 18915, "知识库文档管理系统", "https://github.com/BookStackApp/BookStack", "bookstack_scan_output"),
    ProjectMeta("CodeIgniter", 18167, "轻量级 PHP 网络应用框架", "https://github.com/bcit-ci/CodeIgniter", "codeigniter_scan_output"),
    ProjectMeta("Koel", 17197, "个人音乐流媒体平台", "https://github.com/koel/koel", "koel_scan_output"),
    ProjectMeta("Flarum", 16357, "现代论坛软件平台", "https://github.com/flarum/flarum", "flarum_scan_output"),
    ProjectMeta("Grav", 15577, "现代平面文件 CMS 系统", "https://github.com/getgrav/grav", "grav_scan_output"),
    ProjectMeta("FreshRSS", 15573, "免费自托管 RSS 新闻聚合器", "https://github.com/FreshRSS/FreshRSS", "freshrss_scan_output"),
    ProjectMeta("Cachet", 15143, "开源自托管状态页面系统", "https://github.com/cachethq/core", "cachet_scan_output"),
    ProjectMeta("Yii 2", 14303, "快速安全的 PHP 框架", "https://github.com/yiisoft/yii2", "yii2_scan_output"),
    ProjectMeta("Snipe-IT", 14083, "免费开源 IT 资产/许可证管理系统", "https://github.com/grokability/snipe-it", "snipeit_scan_output"),
    ProjectMeta("QloApps", 14065, "酒店管理和预订系统", "https://github.com/Qloapps/QloApps", "qloapps_scan_output"),
    ProjectMeta("DVWA", 13385, "易受攻击的 Web 应用（安全学习平台）", "https://github.com/digininja/DVWA", "dvwa_scan_output"),
    ProjectMeta("Wallabag", 12845, "自托管网页保存和阅读应用", "https://github.com/wallabag/wallabag", "wallabag_scan_output"),
    ProjectMeta("ShowDoc", 12840, "在线 API 和技术文档工具", "https://github.com/star7th/showdoc", "showdoc_scan_output"),
    ProjectMeta("Sage", 13240, "WordPress 现代化主题框架（Laravel Blade + Tailwind）", "https://github.com/roots/sage", "sage_scan_output"),
    ProjectMeta("Whoops", 13240, "PHP 错误处理和调试工具", "https://github.com/filp/whoops", "whoops_scan_output"),
    ProjectMeta("Parsedown", 15059, "优秀的 Markdown 解析器", "https://github.com/erusev/parsedown", "parsedown_scan_output"),
    ProjectMeta("Image", 14353, "PHP 图像处理库", "https://github.com/Intervention/image", "image_scan_output"),
    ProjectMeta("Laravel-Excel", 12688, "Laravel 超级强大的 Excel 导入导出工具", "https://github.com/SpartnerNL/Laravel-Excel", "laravelexcel_scan_output"),
    ProjectMeta("phpmyadmin", 7931, "MySQL 和 MariaDB 的 Web 界面", "https://github.com/phpmyadmin/phpmyadmin", "phpmyadmin_scan_output"),
]

KNOWN_CHANNELS = ("bundled", "pecl", "pie", "unclassified", "unknown")


def normalize_channel(value: str) -> str:
    text = (value or "").strip().lower()
    return text if text else "unknown"


def safe_int(value: str) -> int:
    if value is None or value == "":
        return 0
    return int(float(value))


def autosize(worksheet) -> None:
    for column_cells in worksheet.columns:
        max_length = 0
        column_index = column_cells[0].column
        for cell in column_cells:
            value = "" if cell.value is None else str(cell.value)
            max_length = max(max_length, len(value))
        worksheet.column_dimensions[get_column_letter(column_index)].width = min(max(max_length + 2, 10), 80)


def add_sheet_table(workbook: Workbook, title: str, headers: list[str], rows: list[list[object]]):
    sheet = workbook.create_sheet(title=title)
    sheet.append(headers)
    for cell in sheet[1]:
        cell.font = Font(bold=True)
    sheet.freeze_panes = "A2"
    sheet.auto_filter.ref = f"A1:{get_column_letter(len(headers))}{max(len(rows) + 1, 2)}"
    for row in rows:
        sheet.append(row)
    autosize(sheet)
    return sheet


def main() -> None:
    repo_root = Path(__file__).resolve().parents[1]
    output_root = repo_root / "output"
    xlsx_path = output_root / "ext_usage_analysis.xlsx"

    catalog_by_dir = {item.output_dir.lower(): item for item in PROJECT_CATALOG}
    available_dirs = sorted(
        path for path in output_root.iterdir()
        if path.is_dir() and (path / "summary.csv").exists()
    )

    project_rows: list[dict[str, object]] = []
    channel_agg: dict[str, dict[str, object]] = {}
    ext_agg: dict[str, dict[str, object]] = {}

    for path in available_dirs:
        meta = catalog_by_dir.get(path.name.lower())
        summary_path = path / "summary.csv"

        with summary_path.open("r", encoding="utf-8-sig", newline="") as handle:
            summary_rows = list(csv.DictReader(handle))

        project_channels: dict[str, dict[str, int]] = {
            channel: {"ext_count": 0, "production_calls": 0, "test_calls": 0, "total_calls": 0}
            for channel in KNOWN_CHANNELS
        }
        unique_exts = set()
        total_production_calls = 0
        total_test_calls = 0

        for row in summary_rows:
            extension = row["extension"].strip()
            channel = normalize_channel(row.get("channel", ""))
            production_calls = safe_int(row.get("production_calls", "0"))
            test_calls = safe_int(row.get("test_calls", "0"))
            total_calls = production_calls + test_calls
            category = (row.get("category") or "").strip()

            unique_exts.add(extension)
            total_production_calls += production_calls
            total_test_calls += test_calls

            channel_bucket = project_channels.setdefault(
                channel,
                {"ext_count": 0, "production_calls": 0, "test_calls": 0, "total_calls": 0},
            )
            channel_bucket["ext_count"] += 1
            channel_bucket["production_calls"] += production_calls
            channel_bucket["test_calls"] += test_calls
            channel_bucket["total_calls"] += total_calls

            overall_channel = channel_agg.setdefault(
                channel,
                {
                    "channel": channel,
                    "projects": set(),
                    "unique_extensions": set(),
                    "project_extension_usages": 0,
                    "production_calls": 0,
                    "test_calls": 0,
                    "total_calls": 0,
                },
            )
            overall_channel["projects"].add(meta.name if meta else path.name)
            overall_channel["unique_extensions"].add(extension)
            overall_channel["project_extension_usages"] += 1
            overall_channel["production_calls"] += production_calls
            overall_channel["test_calls"] += test_calls
            overall_channel["total_calls"] += total_calls

            ext_bucket = ext_agg.setdefault(
                extension,
                {
                    "extension": extension,
                    "channel": channel,
                    "category": category,
                    "projects": set(),
                    "production_calls": 0,
                    "test_calls": 0,
                    "total_calls": 0,
                },
            )
            ext_bucket["projects"].add(meta.name if meta else path.name)
            ext_bucket["production_calls"] += production_calls
            ext_bucket["test_calls"] += test_calls
            ext_bucket["total_calls"] += total_calls

        top5 = sorted(
            summary_rows,
            key=lambda row: (-safe_int(row.get("production_calls", "0")) - safe_int(row.get("test_calls", "0")), row["extension"]),
        )[:5]
        top5_text = ", ".join(
            f"{row['extension']}({safe_int(row.get('production_calls', '0')) + safe_int(row.get('test_calls', '0'))})"
            for row in top5
        )

        project_rows.append(
            {
                "project": meta.name if meta else path.name,
                "stars": meta.stars if meta else None,
                "description": meta.description if meta else "",
                "url": meta.url if meta else "",
                "output_dir": path.name,
                "used_ext_total": len(unique_exts),
                "production_calls": total_production_calls,
                "test_calls": total_test_calls,
                "total_calls": total_production_calls + total_test_calls,
                "top5": top5_text,
                "channels": project_channels,
            }
        )

    project_rows.sort(key=lambda row: (-int(row["stars"] or 0), str(row["project"])))

    all_unique_exts = sorted(ext_agg)
    total_project_extension_usages = sum(int(row["used_ext_total"]) for row in project_rows)
    total_production_calls = sum(int(row["production_calls"]) for row in project_rows)
    total_test_calls = sum(int(row["test_calls"]) for row in project_rows)
    total_calls = sum(int(row["total_calls"]) for row in project_rows)

    source_distribution_rows = []
    for channel, data in sorted(channel_agg.items(), key=lambda item: (-item[1]["total_calls"], item[0])):
        source_distribution_rows.append([
            channel,
            len(data["projects"]),
            len(data["unique_extensions"]),
            data["project_extension_usages"],
            data["production_calls"],
            data["test_calls"],
            data["total_calls"],
        ])

    ext_top_rows = []
    sorted_exts = sorted(ext_agg.values(), key=lambda item: (-item["total_calls"], -len(item["projects"]), item["extension"]))
    for rank, item in enumerate(sorted_exts, start=1):
        ext_top_rows.append([
            rank,
            item["extension"],
            item["channel"],
            item["category"],
            len(item["projects"]),
            item["production_calls"],
            item["test_calls"],
            item["total_calls"],
        ])

    project_table_rows = []
    for row in project_rows:
        channels = row["channels"]
        project_table_rows.append([
            row["project"],
            row["stars"],
            row["used_ext_total"],
            row["production_calls"],
            row["test_calls"],
            row["total_calls"],
            channels["bundled"]["ext_count"],
            channels["pecl"]["ext_count"],
            channels["pie"]["ext_count"],
            channels["unclassified"]["ext_count"],
            channels["unknown"]["ext_count"],
            channels["bundled"]["total_calls"],
            channels["pecl"]["total_calls"],
            channels["pie"]["total_calls"],
            channels["unclassified"]["total_calls"],
            channels["unknown"]["total_calls"],
            row["top5"],
            row["url"],
            row["description"],
            row["output_dir"],
        ])

    overall_top5 = ext_top_rows[:5]

    workbook = Workbook()
    default_sheet = workbook.active
    workbook.remove(default_sheet)

    overview = workbook.create_sheet("Overview")
    overview["A1"] = "Metric"
    overview["B1"] = "Value"
    overview["A1"].font = Font(bold=True)
    overview["B1"].font = Font(bold=True)
    overview.freeze_panes = "A2"
    overview_rows = [
        ("Generated At", datetime.now().isoformat(timespec="seconds")),
        ("Catalog Project Count", len(PROJECT_CATALOG)),
        ("Scanned Project Count", len(project_rows)),
        ("Overall Unique Extensions", len(all_unique_exts)),
        ("Project Extension Usages", total_project_extension_usages),
        ("Total Production Calls", total_production_calls),
        ("Total Test Calls", total_test_calls),
        ("Total Calls", total_calls),
    ]
    for item in overview_rows:
        overview.append(item)

    overview.append([])
    overview.append(["Source Distribution", None])
    overview[f"A{overview.max_row}"].font = Font(bold=True)
    overview.append(["Channel", "Projects Covered", "Unique Extensions", "Project Extension Usages", "Production Calls", "Test Calls", "Total Calls"])
    for cell in overview[overview.max_row]:
        cell.font = Font(bold=True)
    for row in source_distribution_rows:
        overview.append(row)

    overview.append([])
    overview.append(["Top 5 Extensions By Total Calls", None])
    overview[f"A{overview.max_row}"].font = Font(bold=True)
    overview.append(["Rank", "Extension", "Channel", "Category", "Projects Covered", "Production Calls", "Test Calls", "Total Calls"])
    for cell in overview[overview.max_row]:
        cell.font = Font(bold=True)
    for row in overall_top5:
        overview.append(row)
    autosize(overview)

    add_sheet_table(
        workbook,
        "Projects",
        [
            "Project",
            "Stars",
            "Used Ext Total",
            "Production Calls",
            "Test Calls",
            "Total Calls",
            "Bundled Ext Count",
            "PECL Ext Count",
            "PIE Ext Count",
            "Unclassified Ext Count",
            "Unknown Ext Count",
            "Bundled Calls",
            "PECL Calls",
            "PIE Calls",
            "Unclassified Calls",
            "Unknown Calls",
            "Top 5 Extensions By Total Calls",
            "GitHub URL",
            "Description",
            "Output Dir",
        ],
        project_table_rows,
    )

    add_sheet_table(
        workbook,
        "SourceDistribution",
        [
            "Channel",
            "Projects Covered",
            "Unique Extensions",
            "Project Extension Usages",
            "Production Calls",
            "Test Calls",
            "Total Calls",
        ],
        source_distribution_rows,
    )

    add_sheet_table(
        workbook,
        "Extensions",
        [
            "Rank",
            "Extension",
            "Channel",
            "Category",
            "Projects Covered",
            "Production Calls",
            "Test Calls",
            "Total Calls",
        ],
        ext_top_rows,
    )

    missing_catalog = [
        [item.name, item.output_dir, item.url]
        for item in PROJECT_CATALOG
        if not (output_root / item.output_dir).exists()
    ]
    uncataloged_dirs = [
        [path.name]
        for path in available_dirs
        if path.name.lower() not in catalog_by_dir
    ]

    notes = workbook.create_sheet("Notes")
    notes.append(["Type", "Name", "Output Dir / URL"])
    for cell in notes[1]:
        cell.font = Font(bold=True)
    for item in missing_catalog:
        notes.append(["Missing Catalog Output", item[0], f"{item[1]} | {item[2]}"])
    for item in uncataloged_dirs:
        notes.append(["Uncataloged Output", item[0], ""])
    autosize(notes)

    xlsx_path.parent.mkdir(parents=True, exist_ok=True)
    workbook.save(xlsx_path)
    print(f"Wrote {xlsx_path}")


if __name__ == "__main__":
    main()
