"""
La Rose Noire news for the home page: events (with links to the full stories on la-rose-noire.com), two header
slides and two gallery photos. Writes database/add-lrn-news.sql, which adds them to LRNPH_OJT without touching
anything else (safe to run twice). The photos must be in the project's uploads/ folder.

    python3 tools/news_import.py                      writes database/add-lrn-news.sql
    python3 tools/news_import.py --apply <db.json>    adds the same rows to a demo data file (for testing)

Descriptions are short summaries in our own words; each event links to the original article.
Dates are the dates La Rose Noire published the stories (the Fun Run and the 10th anniversary also happened on
those days). Events with no time are shown with the date only.
"""
import datetime as dt
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
SITE = "https://la-rose-noire.com/"

EVENTS = [  # title, date, venue, image, summary, article slug
    ("La Rose Noire Foundation 19th Graduation Ceremony", "2026-07-10", "La Rose Noire Foundation Training Center",
     "uploads/lrn-foundation-19th-graduation.jpg",
     "Another batch of Foundation scholars graduated in Bread and Pastry Production and Barista NC II, celebrated with "
     "industry and government partners, their families, and a talk from a Foundation alumna who now leads a hotel pastry kitchen.",
     "la-rose-noire-foundation-19th-graduation-ceremony/"),
    ("La Rose Noire Experience: A Journey of Innovation and Passion", "2026-10-08", None, None,
     "Guests from Hong Kong, Ireland, South Korea, the United Kingdom and the United States watched our artisans at work, "
     "tasted the plant-based N-Line Collection and visited communities supported by Build A School and Share A Bread.",
     "la-rose-noire-experience-a-journey-of-innovation-and-passion/"),
    ("La Rose Noire Opens a Daycare Center", "2026-08-12", None, None,
     "A new daycare gives working parents at La Rose Noire a safe place for their children during the day, "
     "with caregivers and spaces for play and learning.",
     "la-rose-noire-daycare-center-opening/"),
    ("Fun Run", "2026-05-01", "Around the La Rose Noire factory", None,
     "Employees started May with a morning fun run, prizes for the top three finishers and a Mr. & Ms. LRN sportswear "
     "contest, with food and drink stalls on site.",
     "fun-run/"),
    ("La Rose Noire Foundation 10th Anniversary and Alumni Homecoming", "2026-03-06", None, None,
     "The Foundation marked ten years of training scholars with an alumni homecoming, joined by partners from the hotel "
     "industry, local government, community groups and the Swiss embassy.",
     "la-rose-noire-foundation-10th-year-anniversary-and-alumni-homecoming/"),
    ("La Rose Noire Year-End Gathering 2025", "2025-12-20", None, None,
     "The team closed 2025 with a Top Gun-themed party: costumes, dancing, friendly games between departments and raffle prizes.",
     "la-rose-noire-year-end-gathering-2025/"),
]

SLIDES = [  # heading, body, photo, buttons [(label, link, style)]
    ("Crafted by Passion, Bound for Excellence",
     "Congratulations to the La Rose Noire Foundation's 19th batch of graduates in Bread and Pastry Production and Barista NC II.",
     "uploads/lrn-foundation-19th-graduation.jpg",
     [("Order online", "pages/customer/order.php", "PRIMARY"), ("Read the story", SITE + "la-rose-noire-foundation-19th-graduation-ceremony/", "LIGHT")]),
    ("Made by hand, every day",
     "Pastry shells, tarts and petits fours, crafted by La Rose Noire's artisans and the scholars they train.",
     "uploads/lrn-pastry-showcase.jpg",
     [("Order online", "pages/customer/order.php", "PRIMARY"), ("Events and news", "#events", "LIGHT")]),
]

PHOTOS = [
    ("uploads/lrn-foundation-19th-graduation.jpg", "The Foundation's 19th graduation ceremony"),
    ("uploads/lrn-pastry-showcase.jpg", "Pastry showcase at La Rose Noire"),
]

EVENTS_SECTION = {"template": "cards", "heading": "Events and news", "subheading": "From La Rose Noire and the Foundation",
                  "settings": {"show_past": True, "past_count": 6}}


def q(v):
    """SQL literal."""
    if v is None:
        return "NULL"
    if isinstance(v, bool):
        return "1" if v else "0"
    if isinstance(v, (int, float)):
        return str(v)
    return "N'" + str(v).replace("'", "''") + "'"


def sql():
    L = ["/* ==========================================================================",
         "   La Rose Noire Passion — La Rose Noire news on the home page",
         "   Run once in SSMS on LRNPH_OJT. Adds, without changing anything else:",
         f"     - {len(EVENTS)} events from la-rose-noire.com news (each links to its story)",
         f"     - {len(SLIDES)} header (carousel) slides, shown first",
         f"     - {len(PHOTOS)} gallery photos",
         "     - the Events section on the home page (after the header), set to also show recent past events",
         "   The photos must be in the project's uploads folder:",
         *[f"     {p}" for p, _ in PHOTOS],
         "   Safe to run twice: rows that are already there are skipped.",
         "   Generated by tools/news_import.py — change the data there and run it again.",
         "   ========================================================================== */",
         "USE LRNPH_OJT;", "GO", "SET NOCOUNT ON;", "SET XACT_ABORT ON;", "GO", "BEGIN TRANSACTION;", ""]
    L.append("-- events")
    for title, date, venue, img, text, slug in EVENTS:
        L.append(f"IF NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_site_events WHERE title = {q(title)} AND archived_at IS NULL)")
        L.append("    INSERT INTO dbo.lrnpassion_site_events (title, description, image_path, starts_at, ends_at, venue, button_label, button_link, is_visible)")
        L.append(f"    VALUES ({q(title)}, {q(text)}, {q(img)}, {q(date + ' 00:00:00')}, NULL, {q(venue)}, N'Read the story', {q(SITE + slug)}, 1);")
    L.append("")
    L.append("-- header slides: put them before the slides already there")
    L.append("DECLARE @slide INT;")
    for i, (h, body, img, btns) in enumerate(SLIDES):
        L.append(f"IF NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_carousel_slides WHERE heading = {q(h)} AND archived_at IS NULL)")
        L.append("BEGIN")
        if i == 0:
            L.append(f"    UPDATE dbo.lrnpassion_carousel_slides SET display_order = display_order + {len(SLIDES)} WHERE archived_at IS NULL;")
        L.append("    INSERT INTO dbo.lrnpassion_carousel_slides (slide_type, heading, body, media_path, animation, text_position, overlay, duration_seconds, display_order, is_visible)")
        L.append(f"    VALUES (N'IMAGE', {q(h)}, {q(body)}, {q(img)}, N'{'KEN_BURNS' if i == 0 else 'FADE'}', N'LEFT', N'DARK', 7, {i + 1}, 1);")
        L.append("    SET @slide = SCOPE_IDENTITY();")
        for k, (label, link, style) in enumerate(btns, start=1):
            L.append(f"    INSERT INTO dbo.lrnpassion_carousel_slide_buttons (slide_id, label, link_url, button_style, sort_order) VALUES (@slide, {q(label)}, {q(link)}, N'{style}', {k});")
        L.append("END;")
    L.append("")
    L.append("-- gallery photos")
    for path, cap in PHOTOS:
        L.append(f"IF NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_gallery_photos WHERE image_path = {q(path)} AND archived_at IS NULL)")
        L.append("    INSERT INTO dbo.lrnpassion_gallery_photos (image_path, caption, display_order)")
        L.append(f"    VALUES ({q(path)}, {q(cap)}, (SELECT ISNULL(MAX(display_order), 0) + 1 FROM dbo.lrnpassion_gallery_photos WHERE archived_at IS NULL));")
    L.append("")
    s = EVENTS_SECTION
    settings = json.dumps(s["settings"])
    L += ["-- the Events section: add it after the header, or switch on past events if it is already there",
          "IF NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_site_sections WHERE section_type = N'EVENTS' AND archived_at IS NULL)",
          "BEGIN",
          "    DECLARE @pos INT = ISNULL((SELECT MIN(display_order) FROM dbo.lrnpassion_site_sections WHERE section_type = N'CAROUSEL' AND archived_at IS NULL), 0) + 1;",
          "    UPDATE dbo.lrnpassion_site_sections SET display_order = display_order + 1 WHERE archived_at IS NULL AND display_order >= @pos;",
          "    INSERT INTO dbo.lrnpassion_site_sections (section_type, template_code, heading, subheading, settings_json, display_order, is_visible)",
          f"    VALUES (N'EVENTS', {q(s['template'])}, {q(s['heading'])}, {q(s['subheading'])}, {q(settings)}, @pos, 1);",
          "END",
          "ELSE",
          "    UPDATE dbo.lrnpassion_site_sections",
          "    SET settings_json = JSON_MODIFY(JSON_MODIFY(CASE WHEN ISJSON(settings_json) = 1 THEN settings_json ELSE N'{}' END, '$.show_past', CAST(1 AS BIT)), '$.past_count', 6),",
          "        heading = CASE WHEN heading = N'Coming up' THEN " + q(s["heading"]) + " ELSE heading END,",
          "        subheading = CASE WHEN heading = N'Coming up' THEN " + q(s["subheading"]) + " ELSE subheading END,",
          "        is_visible = 1, updated_at = SYSDATETIME()",
          "    WHERE section_type = N'EVENTS' AND archived_at IS NULL;",
          "",
          "INSERT INTO dbo.lrnpassion_audit_logs (user_id, action, module, table_name, record_id, description, created_at)",
          "VALUES (NULL, N'CREATE', N'Home page', N'site_events', NULL, N'Added La Rose Noire news, header slides and photos (database/add-lrn-news.sql)', SYSDATETIME());",
          "",
          "COMMIT;", "GO",
          "PRINT 'La Rose Noire news is on the home page. Edit it in Manage → Home page.';", "GO", ""]
    return "\n".join(L)


def apply(path):
    """Add the same rows to a demo data JSON file ({"tables": {...}})."""
    db = json.load(open(path, encoding="utf-8"))
    t = db["tables"]
    now = dt.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    nxt = lambda table, pk: max([r[pk] for r in t[table]] + [0]) + 1
    for title, date, venue, img, text, slug in EVENTS:
        if not any(e["title"] == title and not e["archived_at"] for e in t["site_events"]):
            t["site_events"].append({"event_id": nxt("site_events", "event_id"), "title": title, "description": text, "image_path": img,
                                     "starts_at": date + " 00:00:00", "ends_at": None, "venue": venue, "button_label": "Read the story",
                                     "button_link": SITE + slug, "is_visible": 1, "created_at": now, "updated_at": None, "archived_at": None})
    if not any(s["heading"] == SLIDES[0][0] and not s["archived_at"] for s in t["carousel_slides"]):
        for s in t["carousel_slides"]:
            if not s["archived_at"]:
                s["display_order"] += len(SLIDES)
        for i, (h, body, img, btns) in enumerate(SLIDES):
            sid = nxt("carousel_slides", "slide_id")
            t["carousel_slides"].append({"slide_id": sid, "slide_type": "IMAGE", "heading": h, "body": body, "media_path": img, "video_url": None,
                                         "product_id": None, "animation": "KEN_BURNS" if i == 0 else "FADE", "text_position": "LEFT", "overlay": "DARK",
                                         "duration_seconds": 7, "display_order": i + 1, "is_visible": 1, "created_at": now, "updated_at": None, "archived_at": None})
            for k, (label, link, style) in enumerate(btns, start=1):
                t["carousel_slide_buttons"].append({"button_id": nxt("carousel_slide_buttons", "button_id"), "slide_id": sid, "label": label,
                                                    "link_url": link, "button_style": style, "sort_order": k, "archived_at": None})
    for path_, cap in PHOTOS:
        if not any(p["image_path"] == path_ and not p["archived_at"] for p in t["gallery_photos"]):
            t["gallery_photos"].append({"photo_id": nxt("gallery_photos", "photo_id"), "image_path": path_, "caption": cap,
                                        "display_order": max([p["display_order"] for p in t["gallery_photos"] if not p["archived_at"]] + [0]) + 1,
                                        "created_at": now, "archived_at": None})
    ev = [s for s in t["site_sections"] if s["section_type"] == "EVENTS" and not s["archived_at"]]
    if ev:
        st = json.loads(ev[0]["settings_json"] or "{}")
        st.update(EVENTS_SECTION["settings"])
        ev[0]["settings_json"] = json.dumps(st)
        ev[0]["is_visible"] = 1
    json.dump(db, open(path, "w", encoding="utf-8"), ensure_ascii=False)


if __name__ == "__main__":
    if len(sys.argv) > 2 and sys.argv[1] == "--apply":
        apply(sys.argv[2])
        print("added to", sys.argv[2])
    else:
        out = os.path.join(ROOT, "database", "add-lrn-news.sql")
        open(out, "w", encoding="utf-8-sig").write(sql())
        print(out)
