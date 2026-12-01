#!/usr/bin/env python3
"""从旧库备份中提取干净 schema：只保留业务必需表，不导入历史数据。

用法：
    python tools/build_clean_schema.py [旧dump路径] [输出路径]

默认从 D:/xiaoke/_backup/db-dumps/localhost(1).sql 读取，
输出到 xiaoke1/sql/schema-clean.sql。
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DEFAULT_DUMP = Path("D:/xiaoke/_backup/db-dumps/localhost(1).sql")
DEFAULT_OUT = ROOT / "sql" / "schema-clean.sql"

# 必需业务表 = 旧 install_saas.php 的租户表清单 + 平台/小程序表
KEEP = {
    # 租户业务
    "users", "courses", "student_courses", "course_records", "renewal_packages",
    "class_times", "videos", "video_progress", "homeworks", "homework_submissions",
    "homework_reviews", "checkin_tasks", "checkin_records", "messages", "class_notices",
    "notice_reads", "student_points", "point_products", "menus", "banners", "news",
    "news_comments", "news_reactions", "news_comment_reactions", "public_videos",
    "page_contents", "booking_form_fields", "booking_records", "referrals",
    "commissions", "commission_settings", "promoters", "promoter_commissions",
    "promoter_referrals", "promoter_commission_settings", "referral_poster_backgrounds",
    "copybook_categories", "copybook_char_library", "copybooks", "system_settings",
    "upload_settings", "referral_rewards", "commission_withdrawals",
    # 平台 / SaaS
    "tenants", "tenant_members", "tenant_role_groups", "tenant_group_features",
    "tenant_user_groups", "tenant_campuses", "user_campus_scopes", "platform_admins",
    "platform_users", "plans", "features", "plan_features", "orders", "order_items",
    "order_logs", "platform_notices", "platform_settings", "platform_poster_presets",
    "sms_logs", "wx_bind_requests",
    # 小程序 / 通知 / 资金流水
    "mp_subscriptions", "mp_subscribe_log", "notifications", "notification_read_logs",
    "consumption_records", "recharge_records", "transactions",
}

# 明确剔除的遗留表（旧模板项目残留，代码中零引用）
EXCLUDE_REASONS = {
    "construction_projects": "旧工程模板残留", "construction_workorders": "旧工程模板残留",
    "logistics": "旧物流模板残留", "waybills": "旧物流模板残留", "waybill_tracks": "旧物流模板残留",
    "material_purchases": "旧采购模板残留", "material_purchase_items": "旧采购模板残留",
    "recruitments": "旧招聘模板残留", "member_wallets": "旧会员模板残留",
    "member_types": "旧会员模板残留", "order_contracts": "旧合同模板残留",
    "social_icons": "旧官网模板残留", "websites": "旧官网模板残留",
    "languages": "旧官网模板残留", "technologies": "旧官网模板残留",
    "honors": "旧官网模板残留", "contacts": "旧官网模板残留",
    "projects": "旧官网模板残留", "products": "旧官网模板残留（与点券商品 point_products 无关）",
    "product_categories": "旧官网模板残留", "service_fees": "旧财务模板残留",
    "help_docs": "旧官网模板残留", "navigations": "旧官网模板残留",
    "company_introductions": "旧官网模板残留", "company_profiles": "旧官网模板残留",
    "templates": "旧模板残留", "user_accounts": "旧账户模板残留",
    "members": "旧会员模板残留（代码中零引用）", "pages": "旧页面模板残留（代码中零引用）",
    "user_socials": "旧社交绑定模板残留（代码中零引用）",
}


def main() -> None:
    dump = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT_DUMP
    out = Path(sys.argv[2]) if len(sys.argv) > 2 else DEFAULT_OUT
    sql = dump.read_text(encoding="utf-8", errors="replace")

    # 提取每个 CREATE TABLE 语句（含其间的 KEY/CONSTRAINT 行）
    pattern = re.compile(r"CREATE TABLE (?:IF NOT EXISTS )?`([a-z0-9_]+)`.*?;", re.S | re.I)
    blocks = {m.group(1): m.group(0) for m in pattern.finditer(sql)}
    unknown = set(blocks) - KEEP - set(EXCLUDE_REASONS)
    if unknown:
        print("警告：未分类的表（默认不导入）：" + ", ".join(sorted(unknown)))

    out.parent.mkdir(parents=True, exist_ok=True)
    lines = [
        "-- 销课云 v2 干净库结构（从旧库提取，仅保留业务必需表）",
        "-- 生成方式：python tools/build_clean_schema.py",
        "-- 注意：本文件只有 CREATE TABLE，没有任何历史数据；建库后再执行插件 install() 与种子脚本。",
        "",
        "SET NAMES utf8mb4;",
        "",
    ]
    # mysqldump 把主键、索引、AUTO_INCREMENT 放在独立的 ALTER TABLE 语句里，
    # 必须一并提取，否则新库既没有主键/索引，id 也不会自增。
    alter_pattern = re.compile(r"ALTER TABLE `([a-z0-9_]+)`\s+(.*?);", re.S | re.I)
    alters: dict[str, list[str]] = {}
    for m in alter_pattern.finditer(sql):
        body = re.sub(r",\s*AUTO_INCREMENT=\d+", "", m.group(2)).strip()
        alters.setdefault(m.group(1), []).append(body)

    kept = 0
    for name in sorted(blocks):
        if name in KEEP:
            lines.append(blocks[name].strip())
            lines.append("")
            kept += 1

    lines.append("-- 主键、索引与自增（不继承旧库的 AUTO_INCREMENT 计数）")
    lines.append("")
    # 外键必须最后建：被引用的列要先有索引，否则 MySQL 报 1822。
    foreign_keys: list[str] = []
    for name in sorted(blocks):
        if name not in KEEP:
            continue
        for body in alters.get(name, []):
            if "FOREIGN KEY" in body.upper():
                foreign_keys.append(f"ALTER TABLE `{name}`\n  {body};")
            else:
                lines.append(f"ALTER TABLE `{name}`\n  {body};")
            lines.append("")
        # 旧库有 6 张日志/流水表漏建主键，干净库统一补上自增主键
        if name not in alters and re.search(r"^  `id`\s+int\b", blocks[name], re.M):
            lines.append(
                f"ALTER TABLE `{name}`\n"
                "  MODIFY `id` int NOT NULL AUTO_INCREMENT,\n"
                "  ADD PRIMARY KEY (`id`);"
            )
            lines.append("")
    if foreign_keys:
        lines.append("-- 外键约束（必须最后建：被引用列需先有索引）")
        lines.append("")
        lines.extend(fk + "\n" for fk in foreign_keys)
    out.write_text("\n".join(lines), encoding="utf-8")

    excluded_doc = out.parent / "schema-excluded.md"
    doc = [
        "# 新库剔除的遗留表",
        "",
        f"从旧库 {len(blocks)} 张表中保留 {kept} 张，剔除以下表（历史数据同样不导入）：",
        "",
        "| 表名 | 剔除原因 |",
        "|---|---|",
    ]
    for name in sorted(EXCLUDE_REASONS):
        if name in blocks:
            doc.append(f"| `{name}` | {EXCLUDE_REASONS[name]} |")
    doc += [
        "",
        "判定标准：`install_saas.php` 的必需租户表清单 + 平台/SaaS/小程序表；",
        "其余在 PHP 业务代码中零引用的表一律不进新库。如后续确认某表需要恢复，",
        "从旧 dump 提取其 CREATE TABLE 语句单独补建即可。",
        "",
    ]
    excluded_doc.write_text("\n".join(doc), encoding="utf-8")
    print(f"已生成 {out}（{kept} 张表）和 {excluded_doc}")


if __name__ == "__main__":
    main()
