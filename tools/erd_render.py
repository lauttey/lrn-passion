"""
Render the ERD from model.py: one full diagram plus one page per module.

Layout is done by ELK (elkjs, "layered" algorithm with orthogonal edge routing) inside headless Chrome,
so every relationship line runs horizontally or vertically and turns at sharp right angles.
Needs: Python 3 with playwright (and its Chrome), pypdf, and the elkjs package (npm install elkjs).

    python3 erd_render.py [outdir] [--elk path/to/elk.bundled.js]

Writes lrn-passion-erd.svg / .png (full diagram) and lrn-passion-erd.pdf (full diagram + module pages).
"""
import base64
import io
import json
import os
import sys

from model import MODULES, T, relationships, table_name

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)

# Foreign keys that only record which staff member or admin did something. They stay in the tables
# (marked "→ users") but are not drawn, so the users table doesn't become a knot of crossing lines.
ACTOR_FKS = {
    ("users", "created_by"), ("user_roles", "assigned_by"), ("duty_assignments", "assigned_by"), ("duty_grades", "graded_by"),
    ("inventory_batches", "created_by"), ("inventory_movements", "performed_by"), ("orders", "taken_by"), ("orders", "cancelled_by"),
    ("order_status_history", "changed_by"), ("payments", "received_by"), ("order_deliveries", "runner_id"),
    ("site_sections", "updated_by"), ("audit_logs", "user_id"), ("system_settings", "updated_by"),
    ("schedule_days", "updated_by"), ("cafe_special_days", "created_by"),
    ("customer_favorites", "user_id"), ("ingredient_movements", "performed_by"),
}

# How each relationship reads from the parent (left) to the child (right).
VERBS = {
    ("user_roles", "user_id"): "holds", ("customer_favorites", "product_id"): "starred in", ("customer_favorites", "user_id"): "starred", ("user_roles", "role_id"): "granted as", ("scholars", "user_id"): "has profile",
    ("scholars", "batch_id"): "includes", ("duty_assignments", "staff_id"): "works", ("duty_assignments", "shift_id"): "times",
    ("duty_assignment_stations", "assignment_id"): "covers", ("duty_assignment_stations", "station_id"): "staffed in",
    ("duty_grades", "assignment_id"): "graded in", ("products", "category_id"): "groups", ("product_sizes", "product_id"): "comes in",
    ("addons", "addon_group_id"): "offers", ("product_addon_groups", "product_id"): "offers", ("product_addon_groups", "addon_group_id"): "used in",
    ("inventory_batches", "product_id"): "stocked in", ("inventory_batches", "parent_batch_id"): "baked into",
    ("inventory_movements", "batch_id"): "moves in", ("inventory_movements", "order_item_id"): "takes stock",
    ("orders", "customer_id"): "places", ("orders", "status_id"): "status of", ("order_items", "order_id"): "contains",
    ("order_items", "product_id"): "ordered as", ("order_items", "size_id"): "sized as", ("order_item_addons", "order_item_id"): "has add-ons",
    ("order_item_addons", "addon_id"): "chosen in", ("order_status_history", "order_id"): "logs", ("order_status_history", "status_id"): "logged in",
    ("payments", "order_id"): "paid by", ("paymongo_webhook_events", "payment_id"): "confirmed by", ("order_ratings", "order_id"): "rated in",
    ("order_messages", "order_id"): "has chat", ("order_messages", "sender_id"): "sends", ("order_message_reads", "order_id"): "read marks",
    ("order_message_reads", "user_id"): "reads", ("order_message_reads", "last_read_message_id"): "last read",
    ("lrn_rooms", "building_id"): "has rooms", ("order_deliveries", "order_id"): "delivered as", ("order_deliveries", "room_id"): "receives",
    ("carousel_slides", "product_id"): "spotlighted in", ("carousel_slide_buttons", "slide_id"): "has buttons",
    ("featured_items", "product_id"): "featured as",
    ("addons", "ingredient_id"): "used by", ("product_ingredients", "product_id"): "made with", ("product_ingredients", "size_id"): "sized in",
    ("product_ingredients", "ingredient_id"): "in recipe", ("ingredient_movements", "ingredient_id"): "moves in",
    ("ingredient_movements", "order_item_id"): "uses up", ("ingredient_movements", "performed_by"): "moved ingredients", ("notifications", "user_id"): "receives", ("notifications", "order_id"): "triggers",
    # staff actions (listed, not drawn)
    ("users", "created_by"): "created", ("user_roles", "assigned_by"): "assigned", ("duty_assignments", "assigned_by"): "scheduled",
    ("duty_grades", "graded_by"): "graded", ("inventory_batches", "created_by"): "logged", ("inventory_movements", "performed_by"): "moved stock",
    ("orders", "taken_by"): "rang up", ("orders", "cancelled_by"): "cancelled", ("order_status_history", "changed_by"): "changed status",
    ("payments", "received_by"): "received", ("order_deliveries", "runner_id"): "delivered", ("site_sections", "updated_by"): "edited",
    ("audit_logs", "user_id"): "did", ("system_settings", "updated_by"): "changed", ("schedule_days", "updated_by"): "switched", ("cafe_special_days", "created_by"): "set",
}

MODULE_DESC = {
    "access": "Accounts and roles. One account can hold several roles: Customer, Staff and Admin.",
    "foundation": "Scholars and their batches, shifts, stations, the daily schedule and the 0–100 shift grades.",
    "catalog": "Categories, products, sizes and add-on choices: the menu customers and the POS order from.",
    "inventory": "Batches with expiry dates (frozen or ready) and every stock movement in and out of them.",
    "orders": "Online and POS orders with their items, status history, payments, PayMongo events, ratings and chat.",
    "delivery": "Where a delivery goes: a building and room inside La Rose Noire, or a pin in Pampanga.",
    "website": "The home page: sections and their designs, carousel slides, featured products, events and gallery.",
    "system": "Notifications, the activity log of every change, and the settings admins edit.",
}


def build_model():
    rels = []
    for r in relationships():
        key = (r["child"], r["child_col"])
        rels.append(dict(parent=r["parent"], pcol=r["parent_col"], child=r["child"], ccol=r["child_col"],
                         pcard=r["parent_card"], ccard=r["child_card"], draw=key not in ACTOR_FKS, verb=VERBS.get(key, "")))
    missing = [(r["child"], r["ccol"]) for r in rels if not r["verb"]]
    if missing:
        raise SystemExit(f"Add a verb for {missing}")
    tables = []
    for t in T.values():
        together = {c for u in t.uniques for c in u}
        cols = [dict(name=c.name, type=c.type.lower(), pk=c.pk, fk=c.fk[0] if c.fk else None, null=c.null,
                     uq="alone" if c.unique else ("together" if c.name in together else None),
                     actor=(t.name, c.name) in ACTOR_FKS) for c in t.cols]
        tables.append(dict(name=t.name, label=table_name(t.name), module=t.module, cols=cols))
    modules = [dict(key=k, name=m["name"], color=m["color"]) for k, m in MODULES.items()]
    return dict(modules=modules, tables=tables, rels=rels)


# The full diagram is laid out by hand: module areas in rows, tables in columns, so that each line runs from a
# parent's key (right side) to the child's foreign key (left side) as straight as the plan allows. "align" lines a
# table up with its parent's key row so the line between them is a single straight run.
FULL_LAYOUT = dict(
    colGap=130, tableGap=40, zoneGap=100, rowGap=100, legendWidth=600,
    colGaps={"access": 120, "foundation": 120, "delivery": 120, "system": 110, "website": 110},
    rows=[["access", "foundation", "legend"],
          ["orders", ["system", "delivery", "inventory"]],
          ["catalog", "website"]],
    # for keys with two kinds of lines, which kind leaves from the upper port
    portOrder={"users": ["1", "0..1"], "products": ["1", "0..1"], "orders": ["0..1", "1"],
               "order_items": ["1", "0..1"], "inventory_batches": ["1", "0..1"]},
    zones=dict(
        access=[["users", "roles"],
                [dict(t="user_roles", y=60)]],
        foundation=[[dict(t="scholar_batches", y=60), dict(t="shifts", y=360), dict(t="stations", y=540), "schedule_days"],
                    [dict(t="scholars", align="user_id"), dict(t="duty_assignments", y=280)],
                    [dict(t="duty_grades", align="assignment_id"), dict(t="duty_assignment_stations", align="station_id")]],
        orders=[[dict(t="order_statuses", y=120)],
                [dict(t="orders", y=0)],
                [dict(t="order_messages", align="order_id"), dict(t="order_ratings", y=190), dict(t="payments", y=370),
                 dict(t="order_status_history", y=800), dict(t="order_items", y=1180)],
                [dict(t="order_message_reads", align="last_read_message_id"), dict(t="paymongo_webhook_events", align="payment_id"),
                 dict(t="order_item_addons", align="order_item_id")]],
        system=[[dict(t="notifications", y=-160)], [dict(t="audit_logs", y=-160)], [dict(t="system_settings", y=-160), "cafe_special_days"]],
        delivery=[[dict(t="lrn_buildings", y=140)],
                  [dict(t="lrn_rooms", align="building_id")],
                  [dict(t="order_deliveries", align="room_id")]],
        inventory=[[dict(t="inventory_batches", y=0), dict(t="ingredients", y=700)],
                   [dict(t="inventory_movements", align="order_item_id", dy=100), dict(t="ingredient_movements", align="ingredient_id")]],
        catalog=[[dict(t="categories", y=30)],
                 [dict(t="products", align="category_id"), dict(t="addon_groups", y=450)],
                 [dict(t="product_sizes", align="product_id"), dict(t="product_addon_groups", align="addon_group_id"), dict(t="addons", y=600), "customer_favorites", "product_ingredients"]],
        website=[[dict(t="featured_items", y=-100), dict(t="carousel_slides", y=120)],
                 [dict(t="carousel_slide_buttons", align="slide_id"), "site_events"],
                 [dict(t="site_sections", y=-100), "gallery_photos"]],
    ),
    route=dict(bend=80, cross=200, branch=30, near=6, edge=8, loopBelow=["inventory_batches"]),
)


def build_pages(model):
    n_rel = len(model["rels"])
    drawn = sum(1 for r in model["rels"] if r["draw"])
    pages = [dict(key="all", title="La Rose Noire Passion · entity relationship diagram",
                  subtitle=f"Microsoft SQL Server · {len(model['tables'])} tables in {len(model['modules'])} modules · "
                           f"{n_rel} relationships ({drawn} drawn as lines, {n_rel - drawn} staff actions marked → users) · table names start with lrnpassion_ · crow's foot notation",
                  tables=[t["name"] for t in model["tables"]], layout=FULL_LAYOUT)]
    for m in model["modules"]:
        mine = [t["name"] for t in model["tables"] if t["module"] == m["key"]]
        linked = []
        for r in model["rels"]:
            if not r["draw"]:
                continue
            if r["parent"] in mine and r["child"] not in mine:
                linked.append(r["child"])
            if r["child"] in mine and r["parent"] not in mine:
                linked.append(r["parent"])
        stubs = [t["name"] for t in model["tables"] if t["name"] in linked]
        pages.append(dict(key=m["key"], title=m["name"], subtitle=MODULE_DESC[m["key"]] + " Dashed tables belong to other modules.",
                          tables=mine, stubs=stubs, layerGap=120, nodeGap=40,
                          legendModules=[m["key"]] + sorted({t["module"] for t in model["tables"] if t["name"] in stubs} - {m["key"]},
                                                              key=list(MODULES).index)))
    return pages


def b64(path):
    with open(path, "rb") as f:
        return base64.b64encode(f.read()).decode()


def main():
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    outdir = os.path.abspath(args[0] if args else os.path.join(HERE, "out"))
    elk = os.environ.get("ELK_JS") or next((sys.argv[i + 1] for i, a in enumerate(sys.argv) if a == "--elk"), None) \
        or next((p for p in ["/opt/npm-tools/node_modules/elkjs/lib/elk.bundled.js",
                             os.path.join(ROOT, "node_modules/elkjs/lib/elk.bundled.js"),
                             os.path.join(HERE, "node_modules/elkjs/lib/elk.bundled.js")] if os.path.exists(p)), None)
    if not elk:
        raise SystemExit("elkjs not found: run `npm install elkjs` in tools/ or pass --elk path/to/elk.bundled.js")
    os.makedirs(outdir, exist_ok=True)
    model = build_model()
    pages = build_pages(model)
    fonts = dict(dmsans=b64(os.path.join(ROOT, "assets/fonts/DMSans-Variable.woff")), lora=b64(os.path.join(ROOT, "assets/fonts/Lora-Variable.woff")))
    html = f"""<!doctype html><html><head><meta charset="utf-8"><style>
@font-face {{ font-family: 'DM Sans'; src: url(data:font/woff;base64,{fonts['dmsans']}) format('woff'); font-weight: 100 1000; }}
@font-face {{ font-family: 'Lora'; src: url(data:font/woff;base64,{fonts['lora']}) format('woff'); font-weight: 400 700; }}
html, body {{ margin: 0; background: #fff; font-family: 'DM Sans'; }}
</style></head><body><span style="font-family:'DM Sans'">.</span><span style="font-family:'Lora';font-weight:700">.</span>
<script>window.ERD_MODEL = {json.dumps(model)}; window.ERD_PAGES = {json.dumps(pages)}; window.ERD_FONTS = {json.dumps(fonts)};</script>
<script src="file://{elk}"></script>
<script src="file://{os.path.join(HERE, 'erd', 'erd.js')}"></script></body></html>"""
    page_path = os.path.join(outdir, "erd-page.html")
    with open(page_path, "w") as f:
        f.write(html)

    from playwright.sync_api import sync_playwright
    from pypdf import PdfReader, PdfWriter
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get("CHROME") or None, args=["--no-sandbox", "--allow-file-access-from-files"])
        page = browser.new_page()
        page.goto("file://" + page_path)
        page.wait_for_function("window.ERD_RESULT !== undefined", timeout=180000)
        results = page.evaluate("window.ERD_RESULT")
        errors = [r for r in results if r.get("error")]
        if errors:
            raise SystemExit("\n".join(r["key"] + ": " + r["error"] for r in errors))
        writer = PdfWriter()
        only = next((sys.argv[i + 1] for i, a in enumerate(sys.argv) if a == "--only"), None)
        for r in results:
            if only and r["key"] != only:
                continue
            st = r.get("stats")
            if st:
                with open(os.path.join(outdir, f"erd-{r['key']}-stats.json"), "w") as f:
                    json.dump(st, f, indent=1)
                print(f"{r['key']}: {st['bends']} bends, {st['crossings']} crossings, {len(st['failed'])} failed")
                for w in st["warn"] + [f"FAILED {x}" for x in st["failed"]]:
                    print("   ", w)
            svg_path = os.path.join(outdir, "lrn-passion-erd.svg" if r["key"] == "all" else f"erd-{r['key']}.svg")
            with open(svg_path, "w") as f:
                f.write(r["svg"])
            view = browser.new_page(viewport={"width": int(r["width"]), "height": int(r["height"])},
                                    device_scale_factor=2 if max(r["width"], r["height"]) * 2 < 16000 else 1)
            view.set_content(f'<html><body style="margin:0">{r["svg"]}</body></html>')
            view.wait_for_timeout(300)
            if r["key"] == "all":
                view.screenshot(path=os.path.join(outdir, "lrn-passion-erd.png"), clip={"x": 0, "y": 0, "width": r["width"], "height": r["height"]})
            if not only:
                pdf = view.pdf(width=f"{r['width']}px", height=f"{r['height']}px", print_background=True, page_ranges="1")
                for pg in PdfReader(io.BytesIO(pdf)).pages:
                    writer.add_page(pg)
            view.close()
            print(f"{r['key']:<11} {r['width']:>5} x {r['height']:<5} {r['tables']:>2} tables {r['edges']:>2} lines")
        if not only:
            with open(os.path.join(outdir, "lrn-passion-erd.pdf"), "wb") as f:
                writer.write(f)
        browser.close()


if __name__ == "__main__":
    main()
