"""
A small starting data set for SQL Server: three accounts (customer, staff, admin) and no more than three rows per
table, all consistent with each other. Writes database/reset-small.sql, which clears every lrnpassion_ table in
LRNPH_OJT and loads this data instead.

    python3 tools/seed_small.py [YYYY-MM-DD]      (the date the data is built around; default today)

Two lookups keep all their rows because the app needs every value: order_statuses (7) and system_settings.
"""
import datetime as dt
import json
import os
import sys

from model import T, topo_order, table_name
import gen_sql

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
full = json.load(open(os.path.join(ROOT, "data", "mock-db.json"), encoding="utf-8"))["tables"]
by = lambda table, key: {r[key]: r for r in full[table]}

DAY = dt.date.fromisoformat(sys.argv[1]) if len(sys.argv) > 1 else dt.date.today()
at = lambda days, hm: f"{DAY + dt.timedelta(days=days)} {hm}:00"
day = lambda days: str(DAY + dt.timedelta(days=days))
tables = {name: [] for name in T}


def row(table, **values):
    cols = [c.name for c in T[table].cols]
    unknown = set(values) - set(cols)
    assert not unknown, (table, unknown)
    r = {c: values.get(c) for c in cols}
    tables[table].append(r)
    return r


# ───── accounts: 1 admin, 2 staff (a scholar), 3 customer; every password is passion123
U = by("users", "email")
ACCOUNTS = [(1, "admin@passion.test", 3), (2, "staff@passion.test", 2), (3, "customer@passion.test", 1)]
for uid, email, role in ACCOUNTS:
    src = U[email]
    row("users", user_id=uid, first_name=src["first_name"], last_name=src["last_name"], email=email, contact_number=src["contact_number"],
        password_hash=src["password_hash"], account_status="ACTIVE", created_by=1 if uid != 1 else None, last_login_at=None,
        created_at=at(-30, "09:00"), updated_at=None, archived_at=None)
for r in full["roles"]:
    row("roles", **r)
for r in full["order_statuses"]:
    row("order_statuses", **r)
for uid, email, role in ACCOUNTS:
    row("user_roles", user_id=uid, role_id=role, assigned_by=1 if uid != 1 else None, assigned_at=at(-30, "09:00"), archived_at=None)
ADMIN, STAFF, CUST = 1, 2, 3

# ───── scholars, stations, shifts, schedule and grades
for r in full["scholar_batches"]:
    row("scholar_batches", **r)
sch = next(s for s in full["scholars"] if s["user_id"] == U["staff@passion.test"]["user_id"])
row("scholars", **{**sch, "scholar_id": 1, "user_id": STAFF})
for r in full["stations"][:3]:
    row("stations", **r)
for r in full["shifts"]:
    row("shifts", **r)
for i, (d, shift, station, grade, note) in enumerate([(-3, 1, 1, 90, "Quick and tidy at the bar."), (-2, 2, 2, 86, "Good with customers; watch the timing."),
                                                     (-1, 1, 3, 93, "Great croissant bake.")], start=1):
    row("duty_assignments", assignment_id=i, staff_id=STAFF, duty_date=day(d), duty_type="WORK", shift_id=shift, notes=None,
        assigned_by=ADMIN, is_automatic=0, created_at=at(d - 7, "16:00"), updated_at=None, archived_at=None)
    row("duty_assignment_stations", assignment_id=i, station_id=station, archived_at=None)
    row("duty_grades", grade_id=i, assignment_id=i, grade=grade, remarks=note, graded_by=ADMIN, graded_at=at(d, "17:30"), updated_at=None)

# ───── menu: butter croissant (stocked in batches), americano (sizes and add-ons), beef tapa bowl (made to order)
P = by("products", "product_id")
C = by("categories", "category_id")
PRODUCTS = [(1, 1), (2, 33), (3, 32)]          # new id, id in the full demo data
for i, (new, old) in enumerate(PRODUCTS, start=1):
    c = C[P[old]["category_id"]]
    row("categories", **{**c, "category_id": i, "display_order": i})
    row("products", **{**P[old], "product_id": new, "category_id": i, "display_order": 1, "created_at": at(-30, "09:00"), "updated_at": None})
SIZES = [s for s in full["product_sizes"] if s["product_id"] == 33]
for i, s in enumerate(SIZES + [{"size_name": "20 oz", "price_adjustment": 30.0, "is_default": 0, "sort_order": 3, "archived_at": None}], start=1):
    row("product_sizes", **{**s, "size_id": i, "product_id": 2})
G = by("addon_groups", "addon_group_id")
A = by("addons", "addon_id")
for i, (gid, aid) in enumerate([(1, 1), (3, 7), (4, 9)], start=1):     # Temperature/Hot, Sweetness/Less sweet, Extras/Extra shot
    row("addon_groups", **{**G[gid], "addon_group_id": i, "sort_order": i})
    row("addons", **{**A[aid], "addon_id": i, "addon_group_id": i, "sort_order": 1})
    row("product_addon_groups", product_id=2, addon_group_id=i, archived_at=None)

# ───── stock: croissants ready today and a frozen batch
row("inventory_batches", batch_id=1, batch_code=f"BCH-{DAY:%y%m%d}-VIE-BCR-1", product_id=1, batch_state="READY", parent_batch_id=None,
    quantity_made=12, quantity_on_hand=10, made_at=at(0, "06:30"), expires_at=at(1, "06:30"), notes=None, created_by=STAFF, created_at=at(0, "06:30"), archived_at=None)
row("inventory_batches", batch_id=2, batch_code=f"BCH-{DAY:%y%m%d}-VIE-BCR-2", product_id=1, batch_state="FROZEN", parent_batch_id=None,
    quantity_made=30, quantity_on_hand=30, made_at=at(-1, "17:00"), expires_at=at(29, "17:00"), notes=None, created_by=STAFF, created_at=at(-1, "17:00"), archived_at=None)

# ───── three new orders for the board, all "Order placed"
cu = U["customer@passion.test"]
ORDERS = [
    # id, channel, type, payment method/status, items [(product, size, qty, unit, addons)], taken_by, fee
    (1, "ONLINE", "PICKUP", ("CASH", "PENDING"), [(1, None, 2, 55.0, [])], None, 0.0),
    (2, "ONLINE", "DELIVERY", ("PAYMONGO", "PAID"), [(2, 2, 1, 85.0 + 25.0, [1, 2, 3])], None, 0.0),
    (3, "WALK_IN", "DINE_IN", ("CASH", "PAID"), [(3, None, 1, float(P[32]["base_price"]), [])], STAFF, 0.0),
]
placed = {1: at(0, "08:40"), 2: at(0, "08:55"), 3: at(0, "09:05")}
item_id = 0
for oid, channel, otype, (method, pstatus), items, taker, fee in ORDERS:
    sub = sum(q * u for _, _, q, u, _ in items)
    walk = channel == "WALK_IN"
    row("orders", order_id=oid, order_number=f"PSN-{DAY:%y%m%d}-{oid:04d}", customer_id=None if walk else CUST, order_channel=channel,
        order_type=otype, status_id=2, customer_first_name="Paul" if walk else cu["first_name"], customer_last_name="Garcia" if walk else cu["last_name"],
        contact_number="0917 555 0401" if walk else cu["contact_number"], payment_status="PAID" if pstatus == "PAID" else "UNPAID" if method == "CASH" else pstatus,
        subtotal=sub, delivery_fee=fee, total_amount=sub + fee, customer_notes="Please call when you're at the lobby" if oid == 2 else None,
        taken_by=taker, placed_at=placed[oid], completed_at=None, cancelled_at=None, cancelled_by=None, cancel_reason=None,
        created_at=placed[oid], updated_at=None)
    for pid, size, qty, unit, addons in items:
        item_id += 1
        p = P[dict((n, o) for n, o in PRODUCTS)[pid]]
        row("order_items", order_item_id=item_id, order_id=oid, product_id=pid, size_id=size, product_name=p["product_name"],
            size_name=tables["product_sizes"][size - 1]["size_name"] if size else None, unit_price=unit, quantity=qty, line_total=unit * qty,
            from_frozen_qty=0, special_instructions=None)
        for aid in addons:
            a = tables["addons"][aid - 1]
            row("order_item_addons", order_item_addon_id=len(tables["order_item_addons"]) + 1, order_item_id=item_id, addon_id=aid,
                addon_name=a["addon_name"], addon_price=a["price"])
    row("order_status_history", history_id=oid, order_id=oid, status_id=2, changed_by=taker or CUST, remarks=None, changed_at=placed[oid])
    paid = pstatus == "PAID"
    row("payments", payment_id=oid, order_id=oid, payment_method=method, payment_channel="gcash" if method == "PAYMONGO" else None,
        amount=sub + fee, amount_tendered=200.0 if walk else None, change_given=200.0 - (sub + fee) if walk else None, payment_status=pstatus,
        paymongo_checkout_session_id="cs_SmallDemo00000000000002" if method == "PAYMONGO" else None,
        paymongo_payment_id="pay_SmallDemo0000000000002" if method == "PAYMONGO" else None, checkout_url=None,
        received_by=STAFF if walk else None, paid_at=placed[oid] if paid else None, failure_reason=None, created_at=placed[oid], updated_at=None)
    row("notifications", notification_id=oid, user_id=CUST if not walk else STAFF, order_id=oid,
        title="Order placed" if not walk else "New walk-in order", message=f"We got PSN-{DAY:%y%m%d}-{oid:04d}. The scholars will start on it soon.",
        is_read=0, created_at=placed[oid])
# the croissants sold in order 1 came out of the ready batch
row("inventory_movements", movement_id=1, batch_id=1, movement_type="PRODUCED", quantity_change=12, order_item_id=None, performed_by=STAFF, remarks=None, moved_at=at(0, "06:30"))
row("inventory_movements", movement_id=2, batch_id=2, movement_type="PRODUCED", quantity_change=30, order_item_id=None, performed_by=STAFF, remarks=None, moved_at=at(-1, "17:00"))
row("inventory_movements", movement_id=3, batch_id=1, movement_type="SOLD", quantity_change=-2, order_item_id=1, performed_by=CUST, remarks=None, moved_at=placed[1])
evt = full["paymongo_webhook_events"][0]
row("paymongo_webhook_events", **{**evt, "webhook_event_id": 1, "payment_id": 2, "paymongo_event_id": "evt_SmallDemo0000000000002",
                                  "payload": "{}", "received_at": placed[2], "processed_at": placed[2]})

# delivery of order 2 to LRN 2 · Finance; three rooms on the map (placeholders, like the full demo)
for r in full["lrn_buildings"]:
    row("lrn_buildings", **r)
R = by("lrn_rooms", "room_id")
for i, old in enumerate([17, 1, 12], start=1):                      # Passion café counter, Lobby, Finance
    row("lrn_rooms", **{**R[old], "room_id": i, "sort_order": i})
row("order_deliveries", order_id=2, delivery_area="LRN", address_text="LRN 2, Finance (2nd floor)", city=None, latitude=None, longitude=None,
    room_id=3, department="Finance", landmark=None, runner_id=None, dispatched_at=None, delivered_at=None)

# chat on order 2
for i, (side, who, body, mins) in enumerate([("CUSTOMER", CUST, "Hi! Can you bring it to the Finance pantry?", 1),
                                             ("STAFF", STAFF, "Sure, we'll bring it there.", 3),
                                             ("CUSTOMER", CUST, "Thank you!", 4)], start=1):
    row("order_messages", message_id=i, order_id=2, sender_id=who, sender_side=side, body=body,
        sent_at=(dt.datetime.fromisoformat(placed[2]) + dt.timedelta(minutes=mins)).strftime("%Y-%m-%d %H:%M:%S"))
row("order_message_reads", order_id=2, user_id=CUST, last_read_message_id=3, read_at=at(0, "09:00"))
row("order_message_reads", order_id=2, user_id=STAFF, last_read_message_id=2, read_at=at(0, "08:58"))

# ───── home page: carousel, featured products, visit
for i, t in enumerate(["CAROUSEL", "FEATURED", "VISIT"], start=1):
    s = next(x for x in full["site_sections"] if x["section_type"] == t)
    row("site_sections", **{**s, "section_id": i, "display_order": i, "updated_by": ADMIN})
for i, s in enumerate(full["carousel_slides"][:3], start=1):
    row("carousel_slides", **{**s, "slide_id": i, "display_order": i, "product_id": 1 if s["product_id"] else None})
for i, b in enumerate(full["carousel_slide_buttons"][:3], start=1):
    row("carousel_slide_buttons", **{**b, "button_id": i, "slide_id": min(b["slide_id"], 3)})
for i, (new, old) in enumerate(PRODUCTS, start=1):
    f = next((x for x in full["featured_items"] if x["product_id"] == old), None)
    row("featured_items", featured_id=i, product_id=new, custom_image_path=f["custom_image_path"] if f else None,
        tagline=f["tagline"] if f else "Made to order", display_order=i, created_at=at(-7, "08:30"), archived_at=None)
for r in full["site_events"]:
    row("site_events", **r)
for r in full["gallery_photos"][:3]:
    row("gallery_photos", **r)

# ───── system
for r in full["system_settings"]:
    row("system_settings", **{**r, "updated_by": ADMIN if r["updated_by"] else None})
for i, (who, action, module, table, rec, desc) in enumerate([
        (ADMIN, "CREATE", "Users", "users", 2, "Created the Staff account of Angelo Bautista"),
        (ADMIN, "UPDATE", "Settings", "system_settings", "cafe_hours", "Changed the opening hours"),
        (STAFF, "CREATE", "Inventory", "inventory_batches", 1, "Logged 12 ready Butter croissant")], start=1):
    row("audit_logs", audit_id=i, user_id=who, action=action, module=module, table_name=table, record_id=str(rec), description=desc,
        old_values=None, new_values=None, ip_address="10.2.0.50", user_agent="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131",
        created_at=at(-30 + i, "09:00"))


def main():
    db = {"generated_for": str(DAY), "now": at(0, "09:10"), "tables": tables}
    out = os.path.join(HERE, "out")
    os.makedirs(out, exist_ok=True)
    json.dump(db, open(os.path.join(out, "small-db.json"), "w"), ensure_ascii=False, indent=0)
    order = topo_order()
    L = ["/* ==========================================================================",
         "   La Rose Noire Passion — clear the database and load a small starting set",
         "   Runs in LRNPH_OJT and only touches the lrnpassion_ tables.",
         "   Clears every lrnpassion_ table, restarts their ids, and loads:",
         "     - 3 accounts (password passion123 for all):",
         "         admin@passion.test     Admin",
         "         staff@passion.test     Staff (a scholar)",
         "         customer@passion.test  Customer",
         "     - at most 3 rows in every other table; order_statuses and system_settings keep all their rows",
         "   ========================================================================== */",
         "USE LRNPH_OJT;", "GO", "SET NOCOUNT ON;", "GO", "BEGIN TRANSACTION;"]
    for name in reversed(order):
        L.append(f"DELETE FROM dbo.{table_name(name)};")
    for name in order:
        if any(c.identity for c in T[name].cols):
            # the next new id is 1: a table that has never had a row starts at the reseed value, others at reseed + 1
            t = f"dbo.{table_name(name)}"
            L.append(f"IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('{t}')) IS NULL "
                     f"DBCC CHECKIDENT ('{t}', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('{t}', RESEED, 0) WITH NO_INFOMSGS;")
    L.append("COMMIT;")
    L.append("GO")
    body = gen_sql.seed_sql(db)
    body = body[body.index("SET NOCOUNT ON;\nGO\n") + len("SET NOCOUNT ON;\nGO\n"):]
    sql = "\n".join(L) + "\n" + body
    path = os.path.join(ROOT, "database", "reset-small.sql")
    open(path, "w", encoding="utf-8-sig").write(sql)
    counts = {n: len(r) for n, r in tables.items()}
    print(path, "·", sum(counts.values()), "rows")
    print({n: c for n, c in counts.items() if c > 3})
    print("empty:", [n for n, c in counts.items() if c == 0])


if __name__ == "__main__":
    main()
