"""Generate MSSQL schema.sql, seed.sql and the Markdown data dictionary from model.py + mock-db.json."""
import json
import sys
import os
import re
from model import T, MODULES, relationships, topo_order, table_name, TABLE_PREFIX

CASCADE = set()  # nothing is ever hard-deleted, so no ON DELETE CASCADE anywhere

DB = "LRNPH_OJT"   # the only database the project may use; its tables are prefixed lrnpassion_



def archivable(t):
    return any(c.name == "archived_at" for c in t.cols)

def schema_sql():
    order = topo_order()
    L = []
    L.append("/* ==========================================================================")
    L.append("   La Rose Noire Passion — database schema")
    L.append("   Target : Microsoft SQL Server 2019 or later (tested syntax for SSMS v22)")
    L.append(f"   Tables : {len(T)}   Relationships: {len(relationships())}")
    L.append(f"   Run    : in SSMS, connected to the server that holds {DB}, press F5. Then run seed.sql.")
    L.append("   Safe   : it only creates, and on a re-run drops, the lrnpassion_ tables and views; nothing else")
    L.append(f"            in {DB} is touched. A re-run wipes the lrnpassion_ data, so run it once.")
    L.append(f"   Naming : tables are {TABLE_PREFIX}<name> (system_data), snake_case, <singular>_id keys,")
    L.append("            PK_/FK_/UQ_/CK_/DF_/IX_ constraint prefixes")
    L.append("   ========================================================================== */")
    L.append("")
    L.append(f"USE {DB};")
    L.append("GO")
    L.append("SET ANSI_NULLS ON;\nSET QUOTED_IDENTIFIER ON;   -- needed for the filtered unique indexes (unique among rows in use)\nGO")
    L.append("")
    L.append("/* Re-runnable: drop views and tables in reverse dependency order */")
    for v in ["vw_staff_grades", "vw_daily_sales", "vw_product_availability"]:
        L.append(f"DROP VIEW IF EXISTS dbo.{v};")
    for name in reversed(order):
        L.append(f"DROP TABLE IF EXISTS dbo.{name};")
    L.append("GO")
    L.append("")
    current_module = None
    for name in order:
        t = T[name]
        if t.module != current_module:
            current_module = t.module
        L.append(f"/* ---- {name} — {MODULES[t.module]['name']} ----")
        L.append(f"   {t.desc} */")
        L.append(f"CREATE TABLE dbo.{name} (")
        parts = []
        for c in t.cols:
            s = f"    {c.name} {c.type}"
            if c.identity:
                s += " IDENTITY(1,1)"
            s += " NULL" if c.null else " NOT NULL"
            if c.default is not None:
                s += f" CONSTRAINT DF_{name}_{c.name} DEFAULT ({c.default})"
            parts.append(s)
        parts.append(f"    CONSTRAINT PK_{name} PRIMARY KEY ({', '.join(t.pk_cols)})")
        soft = archivable(t)
        live_uniques = []   # archivable tables: unique only among rows in use, so a re-added item gets a new row
        for c in t.cols:
            if c.unique and not c.pk:
                if soft:
                    live_uniques.append((c.name,))
                else:
                    parts.append(f"    CONSTRAINT UQ_{name}_{c.name} UNIQUE ({c.name})")
        for u in t.uniques:
            if soft:
                live_uniques.append(tuple(u))
            else:
                parts.append(f"    CONSTRAINT UQ_{name}_{'_'.join(u)} UNIQUE ({', '.join(u)})")
        for c in t.cols:
            if c.check:
                vals = ", ".join(f"'{v}'" for v in c.check)
                parts.append(f"    CONSTRAINT CK_{name}_{c.name} CHECK ({c.name} IN ({vals}))")
        for suffix, expr in t.checks:
            parts.append(f"    CONSTRAINT CK_{name}_{suffix} CHECK ({expr})")
        for c in t.cols:
            if c.fk:
                p, pc = c.fk
                rule = " ON DELETE CASCADE" if (name, c.name) in CASCADE else ""
                parts.append(f"    CONSTRAINT FK_{name}_{c.name} FOREIGN KEY ({c.name}) REFERENCES dbo.{p} ({pc}){rule}")
        L.append(",\n".join(parts))
        L.append(");")
        # indexes on FK columns that are not the first PK column
        for c in t.cols:
            if c.fk and not (c.pk and t.pk_cols[0] == c.name) and (soft or not c.unique):
                L.append(f"CREATE INDEX IX_{name}_{c.name} ON dbo.{name} ({c.name});")
        for u in live_uniques:
            # tables with deleted_at: archived rows still hold their name (they can be restored); deleted ones free it
            cond = "deleted_at IS NULL" if any(c.name == "deleted_at" for c in t.cols) else "archived_at IS NULL"
            L.append(f"CREATE UNIQUE INDEX UX_{name}_{'_'.join(u)} ON dbo.{name} ({', '.join(u)}) WHERE {cond};")
        for cols, where, unique in t.indexes:
            kind = "UNIQUE INDEX UX" if unique else "INDEX IX"
            w = f" WHERE {where}" if where else ""
            L.append(f"CREATE {kind}_{name}_{'_'.join(cols)} ON dbo.{name} ({', '.join(cols)}){w};")
        L.append("GO")
        L.append("")

    L.append("/* ==========================================================================")
    L.append("   Views used by the dashboards")
    L.append("   ========================================================================== */")
    L.append("""CREATE VIEW dbo.vw_product_availability AS
/* Ready and frozen pieces per product (unexpired, not archived) and what customers see:
   ready stock = AVAILABLE, only frozen = TAKES_LONGER, none or switched off = UNAVAILABLE */
SELECT p.product_id,
       p.product_name,
       p.stock_mode,
       COALESCE(SUM(CASE WHEN b.batch_state = 'READY'  THEN b.quantity_on_hand END), 0) AS ready_qty,
       COALESCE(SUM(CASE WHEN b.batch_state = 'FROZEN' THEN b.quantity_on_hand END), 0) AS frozen_qty,
       CASE
         WHEN p.is_available = 0 THEN 'UNAVAILABLE'
         WHEN p.stock_mode = 'MADE_TO_ORDER' THEN 'AVAILABLE'
         WHEN SUM(CASE WHEN b.batch_state = 'READY'  THEN b.quantity_on_hand END) > 0 THEN 'AVAILABLE'
         WHEN SUM(CASE WHEN b.batch_state = 'FROZEN' THEN b.quantity_on_hand END) > 0 THEN 'TAKES_LONGER'
         ELSE 'UNAVAILABLE'
       END AS availability
FROM dbo.products AS p
LEFT JOIN dbo.inventory_batches AS b
       ON b.product_id = p.product_id
      AND b.archived_at IS NULL AND b.deleted_at IS NULL
      AND b.quantity_on_hand > 0
      AND b.expires_at > SYSDATETIME()
WHERE p.archived_at IS NULL AND p.deleted_at IS NULL
GROUP BY p.product_id, p.product_name, p.stock_mode, p.is_available;
GO

CREATE VIEW dbo.vw_daily_sales AS
/* Paid orders per day, split by channel */
SELECT CAST(o.placed_at AS date)  AS sales_date,
       COUNT(*)                   AS paid_orders,
       SUM(o.total_amount)        AS gross_sales,
       SUM(CASE WHEN o.order_channel = 'ONLINE'  THEN o.total_amount ELSE 0 END) AS online_sales,
       SUM(CASE WHEN o.order_channel = 'WALK_IN' THEN o.total_amount ELSE 0 END) AS walk_in_sales,
       SUM(CASE WHEN o.order_channel = 'PHONE'   THEN o.total_amount ELSE 0 END) AS phone_sales
FROM dbo.orders AS o
WHERE o.payment_status = 'PAID'
GROUP BY CAST(o.placed_at AS date);
GO

CREATE VIEW dbo.vw_staff_grades AS
/* Shifts worked, days on leave and the average daily grade per staff member */
SELECT u.user_id,
       u.first_name + N' ' + u.last_name AS staff_name,
       s.scholar_no,
       SUM(CASE WHEN d.duty_type = 'WORK'  THEN 1 ELSE 0 END) AS shifts,
       SUM(CASE WHEN d.duty_type = 'LEAVE' THEN 1 ELSE 0 END) AS leave_days,
       COUNT(g.grade_id)                                      AS graded_shifts,
       CAST(AVG(CAST(g.grade AS DECIMAL(5,2))) AS DECIMAL(5,2)) AS average_grade
FROM dbo.users AS u
JOIN dbo.duty_assignments AS d ON d.staff_id = u.user_id AND d.archived_at IS NULL
LEFT JOIN dbo.duty_grades AS g ON g.assignment_id = d.assignment_id
LEFT JOIN dbo.scholars AS s ON s.user_id = u.user_id
GROUP BY u.user_id, u.first_name, u.last_name, s.scholar_no;
GO
""")
    return physical("\n".join(L))


def physical(sql):
    """Turn the short table names into the SQL Server names (dbo.orders -> dbo.lrnpassion_orders), in table
    references, constraint and index names, and the views."""
    names = sorted(list(T) + ["vw_staff_grades", "vw_daily_sales", "vw_product_availability"], key=len, reverse=True)
    alt = "|".join(re.escape(n) for n in names)
    sql = re.sub(r"\bdbo\.(" + alt + r")\b", lambda m: "dbo." + table_name(m.group(1)), sql)
    sql = re.sub(r"\b(PK|FK|UQ|CK|DF|IX|UX)_(" + alt + r")(?=_|\b)", lambda m: m.group(1) + "_" + table_name(m.group(2)), sql)
    sql = re.sub(r"(/\* ---- )(" + alt + r")( — )", lambda m: m.group(1) + table_name(m.group(2)) + m.group(3), sql)
    sql = re.sub(r"(/\* )(" + alt + r")(: \d+ rows \*/)", lambda m: m.group(1) + table_name(m.group(2)) + m.group(3), sql)
    return sql


def lit(v, col):
    if v is None:
        return "NULL"
    t = col.type.upper()
    if t.startswith(("INT", "BIGINT", "TINYINT", "BIT")):
        return str(int(v))
    if t.startswith("DECIMAL"):
        return f"{float(v):.2f}"
    s = str(v).replace("'", "''")
    return f"N'{s}'"


def seed_sql(db):
    L = []
    L.append("/* ==========================================================================")
    L.append("   La Rose Noire Passion — demo data (same data the static mock uses)")
    L.append(f"   Snapshot date: {db['generated_for']}  ·  run schema.sql first")
    L.append("   Every demo account uses the password: passion123")
    L.append("   ========================================================================== */")
    L.append(f"USE {DB};")
    L.append("GO")
    L.append("SET NOCOUNT ON;")
    L.append("GO")
    for name in topo_order():
        t = T[name]
        rows = db["tables"].get(name, [])
        if not rows:
            continue
        cols = [c.name for c in t.cols]
        has_identity = any(c.identity for c in t.cols)
        L.append(f"/* {name}: {len(rows)} rows */")
        if has_identity:
            L.append(f"SET IDENTITY_INSERT dbo.{name} ON;")
        for i in range(0, len(rows), 400):
            chunk = rows[i:i + 400]
            L.append(f"INSERT INTO dbo.{name} ({', '.join(cols)}) VALUES")
            vals = []
            for r in chunk:
                vals.append("  (" + ", ".join(lit(r[c], t.col(c)) for c in cols) + ")")
            L.append(",\n".join(vals) + ";")
        if has_identity:
            L.append(f"SET IDENTITY_INSERT dbo.{name} OFF;")
        L.append("GO")
    return physical("\n".join(L) + "\n")


def dictionary_md(db):
    rels = relationships()
    words = {"1": "exactly one", "0..1": "zero or one", "0..*": "zero or many", "1..*": "one or many"}
    L = ["# LRN Passion — data dictionary", "",
         f"{len(T)} tables in {len(MODULES)} modules, {len(rels)} relationships. "
         "Generated from `model.py`, the same source as the ERD, `schema.sql` and the mock data.", "",
         f"Table names in SQL Server are `{TABLE_PREFIX}<name>` (system name, then the data), for example "
         f"`{table_name('products')}`. The app code uses the short names after the prefix.", "",
         "Conventions: snake_case names, plural tables, `<singular>_id` keys, `DATETIME2(0)` timestamps, "
         "`NVARCHAR` text (Filipino names and the peso sign need Unicode), money as `DECIMAL(10,2)`, flags as `BIT`. "
         "Status values are kept in CHECK constraints or the `order_statuses` lookup table. Nothing is ever deleted: "
         "rows that can be removed have an `archived_at` column instead. Tables an admin manages also have `deleted_at`: "
         "archived rows can be restored from Manage → Archive, deleted rows are hidden for good but kept as a record.", "",
         "## Contents", ""]
    for key, m in MODULES.items():
        names = [n for n, t in T.items() if t.module == key]
        L.append(f"- **{m['name']}** — " + ", ".join(f"[`{table_name(n)}`](#{table_name(n)})" for n in names))
    L.append("")
    for key, m in MODULES.items():
        L.append(f"## {m['name']}")
        L.append("")
        for name, t in T.items():
            if t.module != key:
                continue
            count = len(db["tables"].get(name, []))
            L.append(f"### {table_name(name)}")
            L.append("")
            L.append(f"{t.desc}  ")
            L.append(f"Demo rows: {count}")
            L.append("")
            L.append("| Column | Type | Null | Key | Default / rule | Description |")
            L.append("|---|---|---|---|---|---|")
            for c in t.cols:
                key_ = []
                if c.pk:
                    key_.append("PK")
                if c.fk:
                    key_.append(f"FK → {table_name(c.fk[0])}.{c.fk[1]}")
                if c.unique and not c.pk:
                    key_.append("UQ (rows in use)" if archivable(t) else "UQ")
                rule = []
                if c.identity:
                    rule.append("IDENTITY(1,1)")
                if c.default is not None:
                    rule.append(f"DEFAULT {c.default}")
                if c.check:
                    rule.append("IN (" + ", ".join(c.check) + ")")
                L.append(f"| `{c.name}` | {c.type} | {'yes' if c.null else 'no'} | {'<br>'.join(key_)} | {'<br>'.join(rule)} | {c.desc} |")
            extra = []
            for u in t.uniques:
                if any(c.name == "deleted_at" for c in t.cols):
                    extra.append(f"Unique among rows not deleted (deleted_at IS NULL): ({', '.join(u)}); an archived row keeps its value until it is deleted")
                elif archivable(t):
                    extra.append(f"Unique among rows in use (archived_at IS NULL): ({', '.join(u)}); re-adding after archiving adds a new row")
                else:
                    extra.append(f"Unique together: ({', '.join(u)})")
            for s, e in t.checks:
                extra.append(f"Check: `{e}`")
            for cols, where, unique in t.indexes:
                extra.append(f"{'Unique index' if unique else 'Index'} on ({', '.join(cols)})" + (f" where `{where}`" if where else ""))
            if extra:
                L.append("")
                for e in extra:
                    L.append(f"- {e}")
            L.append("")
    L.append("## Relationships")
    L.append("")
    L.append("| Parent | Child (FK column) | Each parent has | Each child has |")
    L.append("|---|---|---|---|")
    for r in rels:
        L.append(f"| {table_name(r['parent'])} | {table_name(r['child'])}.`{r['child_col']}` | {words[r['child_card']]} {r['child']} | "
                 f"{words[r['parent_card']]} {r['parent']} |")
    L.append("")
    return "\n".join(L)


if __name__ == "__main__":
    outdir = sys.argv[1]
    db = json.load(open(sys.argv[2], encoding="utf-8"))
    os.makedirs(outdir, exist_ok=True)
    # UTF-8 with BOM so SSMS reads ₱, ñ and é correctly
    open(os.path.join(outdir, "schema.sql"), "w", encoding="utf-8-sig").write(schema_sql())
    open(os.path.join(outdir, "seed.sql"), "w", encoding="utf-8-sig").write(seed_sql(db))
    open(os.path.join(outdir, "data-dictionary.md"), "w", encoding="utf-8").write(dictionary_md(db))
    print("ok")
