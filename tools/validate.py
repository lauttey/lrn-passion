"""Checks the generated demo data against the model: keys, NOT NULL, CHECK lists, lengths, foreign keys,
unique rules, money math, stock math and the table-level rules in model.py."""
import json
import sys
from collections import defaultdict
from model import T

db = json.load(open(sys.argv[1], encoding="utf-8"))["tables"]
errors = 0


def err(*a):
    global errors
    errors += 1
    if errors <= 40:
        print("ERR", *a)


index = {}
for name, t in T.items():
    for c in t.cols:
        if c.fk:
            p, pc = c.fk
            if (p, pc) not in index:
                index[(p, pc)] = {r[pc] for r in db[p]}

for name, t in T.items():
    rows = db[name]
    pk = t.pk_cols
    seen = set()
    for r in rows:
        k = tuple(r[c] for c in pk)
        if k in seen:
            err(name, "dup PK", k)
        seen.add(k)
        for c in t.cols:
            v = r[c.name]
            if v is None and not c.null and c.default is None and not c.identity:
                err(name, "NULL in NOT NULL", c.name, k)
            if v is not None and c.check and v not in c.check:
                err(name, "check", c.name, v)
            if v is not None and c.type.startswith("NVARCHAR(") and "MAX" not in c.type:
                n = int(c.type[9:-1])
                if len(str(v)) > n:
                    err(name, "too long", c.name, len(str(v)), n, str(v)[:40])
            if v is not None and c.fk and v not in index[c.fk]:
                err(name, "FK missing", c.name, v)
    for c in t.cols:
        if c.unique:
            vals = [r[c.name] for r in rows if r[c.name] is not None]
            if len(vals) != len(set(vals)):
                err(name, "dup UQ", c.name)
    for u in t.uniques:
        vals = [tuple(r[c] for c in u) for r in rows]
        if len(vals) != len(set(vals)):
            err(name, "dup composite UQ", u)

# orders: money math and customer rule
lines = defaultdict(float)
for it in db["order_items"]:
    lines[it["order_id"]] += it["line_total"]
    if abs(it["unit_price"] * it["quantity"] - it["line_total"]) > 0.001:
        err("line math", it["order_item_id"])
    if not (0 <= it["from_frozen_qty"] <= it["quantity"]):
        err("from_frozen_qty", it["order_item_id"])
for o in db["orders"]:
    if o["customer_id"] is None and o["order_channel"] == "ONLINE":
        err("online order without customer", o["order_id"])
    if abs(o["subtotal"] + o["delivery_fee"] - o["total_amount"]) > 0.001:
        err("order total math", o["order_id"])
    if abs(lines[o["order_id"]] - o["subtotal"]) > 0.001:
        err("subtotal mismatch", o["order_id"])
for d in db["order_deliveries"]:
    if d["delivery_area"] == "MAP" and (d["latitude"] is None or d["longitude"] is None):
        err("MAP delivery without pin", d["order_id"])
    if d["delivery_area"] == "LRN" and d["room_id"] is None:
        err("LRN delivery without room", d["order_id"])
deliv = {d["order_id"] for d in db["order_deliveries"]}
for o in db["orders"]:
    if (o["order_type"] == "DELIVERY") != (o["order_id"] in deliv):
        err("delivery row mismatch", o["order_id"])

# stock: on hand = sum of movements; made = first movement
mv = defaultdict(int)
first = {}
for m in sorted(db["inventory_movements"], key=lambda m: m["movement_id"]):
    mv[m["batch_id"]] += m["quantity_change"]
    first.setdefault(m["batch_id"], m)
for b in db["inventory_batches"]:
    if mv[b["batch_id"]] != b["quantity_on_hand"]:
        err("batch on hand mismatch", b["batch_code"], mv[b["batch_id"]], b["quantity_on_hand"])
    f = first.get(b["batch_id"])
    if not f or f["quantity_change"] != b["quantity_made"] or f["movement_type"] not in ("PRODUCED", "BAKED_IN"):
        err("batch first movement", b["batch_code"])

# schedule rules
duty = {a["assignment_id"]: a for a in db["duty_assignments"]}
for a in duty.values():
    if a["duty_type"] == "WORK" and a["shift_id"] is None:
        err("work duty without shift", a["assignment_id"])
for g in db["duty_grades"]:
    if duty[g["assignment_id"]]["duty_type"] != "WORK":
        err("grade on a leave day", g["grade_id"])
    if not (0 <= g["grade"] <= 100):
        err("grade out of range", g["grade_id"])
staff_ids = {ur["user_id"] for ur in db["user_roles"] if ur["role_id"] == 2 and ur["archived_at"] is None}
for a in duty.values():
    if a["staff_id"] not in staff_ids:
        err("schedule row is not staff", a["assignment_id"])
types = [s["section_type"] for s in db["site_sections"]]
if len(types) != len(set(types)):
    err("duplicate home page section type")
print("errors:", errors)
sys.exit(1 if errors else 0)
