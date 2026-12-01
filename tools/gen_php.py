"""Generate connection/schema_map.php (table keys and column types) from model.py."""
import sys
from model import T, table_name


def php_str(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"


def kind(t):
    t = t.upper()
    if t.startswith(("INT", "BIGINT", "TINYINT", "BIT")):
        return "int"
    if t.startswith("DECIMAL"):
        return "decimal"
    if t.startswith("DATETIME2"):
        return "datetime"
    if t == "DATE":
        return "date"
    if t.startswith("TIME"):
        return "time"
    return "string"


lines = ["<?php", "/**", " * Generated from the data model (model.py) — table keys and column types.",
         " * Used by the mock store to assign ids, cast values and shift demo dates. 'table' is the SQL Server name.",
         " * Do not edit by hand; regenerate with the build script if the model changes.", " */",
         "return ["]
for name, t in T.items():
    cols = ", ".join(f"{php_str(c.name)} => {php_str(kind(c.type))}" for c in t.cols)
    pk = ", ".join(php_str(c) for c in t.pk_cols)
    identity = "true" if any(c.identity for c in t.cols) else "false"
    lines.append(f"    {php_str(name)} => ['table' => {php_str(table_name(name))}, 'pk' => [{pk}], 'identity' => {identity}, 'columns' => [{cols}]],")
lines.append("];")
open(sys.argv[1], "w").write("\n".join(lines) + "\n")
print("ok")
