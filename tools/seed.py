"""
Builds realistic, internally consistent demo data for La Rose Noire Passion.

Four weeks of trading (Sun 1 Nov – Sat 28 Nov 2026, open daily 7:00–19:00) are simulated:
frozen batches are made and baked into ready batches every morning, orders take ready stock first
(then frozen, which the kitchen bakes to order), leftovers expire, payments and status history follow
each order, customers chat with staff about their orders, and admins grade every finished shift.
"Today" (28 Nov) stops at 10:40 with orders still moving through the queue.
"""
import json
import random
import datetime as dt
from collections import defaultdict
from model import T

random.seed(20261128)

TODAY = dt.date(2026, 11, 28)
NOW = dt.datetime(2026, 11, 28, 10, 40)
START = dt.date(2026, 11, 1)
DAYS = [START + dt.timedelta(days=i) for i in range((TODAY - START).days + 1)]
PWD = "$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG"  # passion123

data = defaultdict(list)


def fmt(x):
    if isinstance(x, dt.datetime):
        return x.strftime("%Y-%m-%d %H:%M:%S")
    if isinstance(x, dt.date):
        return x.isoformat()
    if isinstance(x, dt.time):
        return x.strftime("%H:%M:%S")
    return x


def row(table, **kw):
    pk = T[table].pk_cols
    if len(pk) == 1 and T[table].col(pk[0]).identity and pk[0] not in kw:
        kw = {pk[0]: len(data[table]) + 1, **kw}   # link tables got their own ids (soft-delete rule)
    if any(c.name == "deleted_at" for c in T[table].cols):
        kw.setdefault("deleted_at", None)   # archived demo rows stay archived (restorable); nothing is deleted
    r = {k: fmt(v) for k, v in kw.items()}
    data[table].append(r)
    return r


def at(d, hh, mm=0, ss=0):
    return dt.datetime(d.year, d.month, d.day, hh, mm, ss)


def money(x):
    return round(float(x), 2)


def rid(prefix, n=24):
    chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789"
    return prefix + "".join(random.choice(chars) for _ in range(n))


# ───────────────────────── users & roles ─────────────────────────
CUSTOMER, STAFF, ADMIN, SUPERVISOR = 1, 2, 3, 4
# id, first, last, email, phone, status, created, created_by, roles, archived
USERS = [
    (1, "Miguel", "Lorenzo", "superadmin@passion.test", "0917 555 0101", "ACTIVE", "2026-01-12", None, [ADMIN]),
    (2, "Carmela", "Reyes", "admin@passion.test", "0917 555 0102", "ACTIVE", "2026-01-12", 1, [ADMIN]),
    (3, "Ramon", "Dizon", "trainer@passion.test", "0917 555 0103", "ACTIVE", "2026-01-15", 1, [ADMIN]),
    (4, "Bea", "Navarro", "bea.navarro@passion.test", "0917 555 0104", "ACTIVE", "2026-01-15", 1, [ADMIN, STAFF]),
    (5, "Angelo", "Bautista", "staff@passion.test", "0918 555 0201", "ACTIVE", "2026-07-28", None, [CUSTOMER, STAFF]),
    (6, "Kristine Mae", "Villanueva", "kristine.villanueva@passion.test", "0918 555 0202", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (7, "Joshua", "Ramos", "joshua.ramos@passion.test", "0918 555 0203", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (8, "Princess", "Garcia", "princess.garcia@passion.test", "0918 555 0204", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (9, "Mark Anthony", "Flores", "mark.flores@passion.test", "0918 555 0205", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (10, "Jenny Rose", "Aquino", "jenny.aquino@passion.test", "0918 555 0206", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (11, "Paolo", "Mendoza", "paolo.mendoza@passion.test", "0918 555 0207", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (12, "Shaira", "Castillo", "shaira.castillo@passion.test", "0918 555 0208", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (13, "Andrea", "Cruz", "customer@passion.test", "0917 555 0301", "ACTIVE", "2026-08-20", None, [CUSTOMER]),
    (14, "Kevin", "Tan", "kevin.tan@mail.test", "0917 555 0302", "ACTIVE", "2026-08-21", None, [CUSTOMER]),
    (15, "Liza", "Manalo", "liza.manalo@mail.test", "0917 555 0303", "ACTIVE", "2026-08-22", None, [CUSTOMER]),
    (16, "Rafael", "Ocampo", "rafael.ocampo@mail.test", "0917 555 0304", "ACTIVE", "2026-09-01", None, [CUSTOMER]),
    (17, "Grace", "Yu", "grace.yu@mail.test", "0919 555 0401", "ACTIVE", "2026-11-27", None, [CUSTOMER]),
    (18, "Daniel", "Lopez", "daniel.lopez@mail.test", "0919 555 0402", "ACTIVE", "2026-10-05", None, [CUSTOMER]),
    (19, "Rica", "Domingo", "rica.domingo@mail.test", "0918 555 0151", "ACTIVE", "2026-02-02", 3, [CUSTOMER]),
    (20, "Jomar", "Pineda", "jomar.pineda@mail.test", "0918 555 0152", "INACTIVE", "2026-02-02", None, [CUSTOMER]),
    (21, "Nicole", "Soriano", "nicole.soriano@passion.test", "0918 555 0209", "ACTIVE", "2026-08-01", 3, [STAFF]),
    (22, "Lourdes", "Bernal", "lourdes.bernal@mail.test", "0917 555 0305", "ACTIVE", "2026-09-14", None, [CUSTOMER]),
    (23, "Gabriel", "Uy", "gabriel.uy@mail.test", "0917 555 0306", "ACTIVE", "2026-10-02", None, [CUSTOMER]),
    (24, "Michelle", "Dela Rosa", "michelle.delarosa@mail.test", "0917 555 0307", "SUSPENDED", "2026-09-30", None, [CUSTOMER]),
    (25, "Carlo", "Mercado", "carlo.mercado@mail.test", "0917 555 0308", "ACTIVE", "2026-10-11", None, [CUSTOMER]),
    (26, "Bianca", "Santos", "bianca.santos@mail.test", "0917 555 0309", "ACTIVE", "2026-10-19", None, [CUSTOMER]),
    (27, "Patrick", "Lim", "patrick.lim@mail.test", "0917 555 0310", "ACTIVE", "2026-11-02", None, [CUSTOMER]),
    (28, "Jasmine", "Tolentino", "jasmine.tolentino@mail.test", "0917 555 0311", "ACTIVE", "2026-11-09", None, [CUSTOMER]),
]
U = {}
for uid, fn, ln, em, ph, st, cr, by, _roles in USERS:
    created = dt.datetime.fromisoformat(cr + " 09:00:00")
    U[uid] = row("users", user_id=uid, first_name=fn, last_name=ln, email=em, contact_number=ph,
                 password_hash=PWD, account_status=st, created_by=by,
                 last_login_at=(NOW - dt.timedelta(hours=random.randint(1, 60))) if st == "ACTIVE" else None,
                 created_at=created, updated_at=None, archived_at=None)
# Nothing is deleted: Jomar's account is archived (it can't sign in) and can be restored from Manage users.
U[20]["archived_at"] = "2026-10-01 10:05:00"


def uname(uid):
    u = U[uid]
    return f"{u['first_name']} {u['last_name']}"


ROLES = [(CUSTOMER, "CUSTOMER", "Customer", "Orders from the menu, follows their orders and chats with the café about them."),
         (STAFF, "STAFF", "Staff", "Works the counter: incoming orders, POS, inventory batches and the café schedule."),
         (ADMIN, "ADMIN", "Admin", "Sets Passion up: stations, user accounts, settings and the activity log."),
         (SUPERVISOR, "SUPERVISOR", "Supervisor", "Runs the café day to day: today, analytics, order history, inventory, schedule and grades, home page, menu and the archive.")]
for r in ROLES:
    row("roles", role_id=r[0], role_code=r[1], role_name=r[2], description=r[3], created_at=dt.datetime(2026, 1, 12, 8, 0))
for uid, fn, ln, em, ph, st, cr, by, roles in USERS:
    created = dt.datetime.fromisoformat(cr + " 09:00:00")
    for r in roles:
        when = created if r == CUSTOMER or by else created
        if uid == 5 and r == STAFF:   # Angelo signed up as a customer, then was hired as a scholar
            row("user_roles", user_id=uid, role_id=r, assigned_by=3, assigned_at=dt.datetime(2026, 8, 1, 9, 0), archived_at=None)
            continue
        row("user_roles", user_id=uid, role_id=r, assigned_by=None if r == CUSTOMER else by, assigned_at=when, archived_at=None)
# Rica graduated with batch 2026-A: her Staff role was archived, her Customer account stays.
row("user_roles", user_id=19, role_id=STAFF, assigned_by=3, assigned_at=dt.datetime(2026, 2, 2, 9, 0),
    archived_at=dt.datetime(2026, 7, 31, 17, 0))

# ───────────────────────── scholars ─────────────────────────
row("scholar_batches", batch_id=1, batch_code="2026-A", batch_name="Batch 2026-A", start_date=dt.date(2026, 2, 2),
    end_date=dt.date(2026, 7, 31), batch_status="GRADUATED", created_at=dt.datetime(2026, 1, 20, 9, 0))
row("scholar_batches", batch_id=2, batch_code="2026-B", batch_name="Batch 2026-B", start_date=dt.date(2026, 8, 3),
    end_date=dt.date(2027, 1, 29), batch_status="ONGOING", created_at=dt.datetime(2026, 7, 15, 9, 0))
row("scholar_batches", batch_id=3, batch_code="2027-A", batch_name="Batch 2027-A", start_date=dt.date(2027, 2, 1),
    end_date=dt.date(2027, 7, 30), batch_status="UPCOMING", created_at=dt.datetime(2026, 11, 10, 9, 0))
SCHOLARS = [  # scholar_id, user_id, batch, no, status, remarks
    (1, 5, 2, "SCH-2026B-001", "IN_TRAINING", "Strong at the bar. Working on speed during the lunch rush."),
    (2, 6, 2, "SCH-2026B-002", "IN_TRAINING", "Neat lamination; ready to lead the pastry bench on Saturdays."),
    (3, 7, 2, "SCH-2026B-003", "IN_TRAINING", None),
    (4, 8, 2, "SCH-2026B-004", "IN_TRAINING", "Great with customers at dine-in."),
    (5, 9, 2, "SCH-2026B-005", "IN_TRAINING", None),
    (6, 10, 2, "SCH-2026B-006", "IN_TRAINING", "Reliable runner; knows every room in the compound."),
    (7, 11, 2, "SCH-2026B-007", "IN_TRAINING", None),
    (8, 12, 2, "SCH-2026B-008", "IN_TRAINING", None),
    (9, 21, 2, "SCH-2026B-009", "ON_LEAVE", "On family leave until 30 Nov."),
    (10, 19, 1, "SCH-2026A-004", "GRADUATED", "Completed batch 2026-A. Now a regular customer."),
]
for sid, uid, b, no, st, rem in SCHOLARS:
    start = dt.date(2026, 2, 2) if b == 1 else dt.date(2026, 8, 3)
    end = dt.date(2026, 7, 31) if b == 1 else dt.date(2027, 1, 29)
    row("scholars", scholar_id=sid, user_id=uid, scholar_no=no, batch_id=b, training_start=start, training_end=end,
        training_status=st, remarks=rem, created_at=dt.datetime.combine(start, dt.time(8, 0)), updated_at=None, archived_at=None)

STATIONS = [  # id, name, short, color, description
    (1, "Barista bar", "Bar", "#7A4A2A", "Espresso drinks, tea and juices"),
    (2, "Cashier", "Cash", "#C8336B", "POS, phone orders and payments"),
    (3, "Oven & bread", "Oven", "#B07A12", "Bakes frozen batches and fresh bread"),
    (4, "Pastry bench", "Pastry", "#8A4FA8", "Finishes tarts, éclairs and entremets"),
    (5, "Hot kitchen", "Kitchen", "#B5562F", "Rice bowls and savory bakes"),
    (6, "Dine-in service", "Dine-in", "#2F6E80", "Tables, plating and the counter display"),
    (7, "Runner", "Runner", "#3F7A4E", "Deliveries inside La Rose Noire and around Pampanga"),
]
for i, (sid, n, short, col, ds) in enumerate(STATIONS):
    row("stations", station_id=sid, station_name=n, short_name=short, color_hex=col, description=ds, sort_order=i + 1)
SHIFTS = [(1, "Opening", dt.time(6, 0), dt.time(14, 0)), (2, "Mid", dt.time(9, 0), dt.time(17, 0)),
          (3, "Closing", dt.time(12, 0), dt.time(20, 0))]
for s in SHIFTS:
    row("shifts", shift_id=s[0], shift_name=s[1], start_time=s[2], end_time=s[3])
SHIFT_END = {s[0]: s[3] for s in SHIFTS}

# Roster: who works which day, with one or more stations
STAFF_USERS = [5, 6, 7, 8, 9, 10, 11, 12, 21, 4]
DAY_OFF = {5: 0, 6: 1, 7: 2, 8: 3, 9: 4, 10: 5, 11: 6, 12: 0, 4: 6, 21: 2}   # weekday off (Mon = 0)
HOME = {  # usual shift and stations
    5: (2, [1]), 6: (1, [4]), 7: (1, [3]), 8: (2, [6, 2]), 9: (1, [3, 5]), 10: (2, [7]),
    11: (3, [2, 6]), 12: (3, [1, 6]), 4: (2, [1, 2]), 21: (2, [6]),
}
ROSTER_START, ROSTER_END = dt.date(2026, 10, 26), dt.date(2026, 12, 6)
LEAVES = {(21, dt.date(2026, 11, 20) + dt.timedelta(days=i)) for i in range(11)}
LEAVES |= {(9, dt.date(2026, 11, 12)), (6, dt.date(2026, 11, 24)), (12, dt.date(2026, 12, 3))}
DUTY = {}            # (uid, date) -> assignment row
ON_DUTY = defaultdict(lambda: defaultdict(list))   # date -> station -> [uids]
aid = 0
ads = []
for i in range((ROSTER_END - ROSTER_START).days + 1):
    d = ROSTER_START + dt.timedelta(days=i)
    for uid in STAFF_USERS:
        if True:
            if DAY_OFF.get(uid) == d.weekday():
                continue
            shift, sts = HOME[uid]
            sts = list(sts)
            # rotate a little so the schedule isn't the same every day
            if uid == 5 and d.weekday() in (4, 5):
                sts = [1, 6]                      # bar + dine-in on busy days
            if uid == 10 and d.weekday() == 6:
                sts = [7, 2]
            if uid == 7 and d.weekday() == 5:
                shift, sts = 1, [3, 4]
        is_leave = (uid, d) in LEAVES
        aid += 1
        assigned = dt.datetime.combine(d - dt.timedelta(days=7 + (d.weekday())), dt.time(16, 30))
        if is_leave:
            a = row("duty_assignments", assignment_id=aid, staff_id=uid, duty_date=d, duty_type="LEAVE", shift_id=None,
                    notes={21: "Family leave", 9: "Sick leave", 6: "Personal leave", 12: "School requirement"}.get(uid),
                    assigned_by=3, is_automatic=0, created_at=assigned, updated_at=None, archived_at=None)
        else:
            a = row("duty_assignments", assignment_id=aid, staff_id=uid, duty_date=d, duty_type="WORK", shift_id=shift,
                    notes=None, assigned_by=3 if uid != 4 else 2, is_automatic=0, created_at=assigned, updated_at=None, archived_at=None)
            for st in sts:
                row("duty_assignment_stations", assignment_id=aid, station_id=st)
                ON_DUTY[d][st].append(uid)
        DUTY[(uid, d)] = a
        ads.append(a)


def who(d, station, fallback=(2, 6, 1)):
    for st in (station,) + tuple(fallback):
        if ON_DUTY[d][st]:
            return random.choice(ON_DUTY[d][st])
    return 5


# Daily grades: every finished WORK shift up to yesterday, except a few left for the demo "Rate" buttons
BASE_GRADE = {5: 88, 6: 93, 7: 81, 8: 90, 9: 79, 10: 91, 11: 84, 12: 86, 4: 95, 21: 85}
REMARKS_GOOD = ["Clean station and on time.", "Fast during the lunch rush.", "Great feedback from dine-in guests.",
                "Lamination was even all morning.", "Kept the queue moving.", "Helped the new runner find the rooms."]
REMARKS_WORK = ["Watch the ticket times after 12.", "Recheck the expiry labels before opening.",
                "Late by 10 minutes.", "Forgot to log the frozen batch.", "Rushed the latte art."]
UNGRADED = {(7, dt.date(2026, 11, 27)), (11, dt.date(2026, 11, 27)), (8, dt.date(2026, 11, 27))}
gid = 0
for a in ads:
    d = dt.date.fromisoformat(a["duty_date"])
    if a["duty_type"] != "WORK" or d >= TODAY or (a["staff_id"], d) in UNGRADED:
        continue
    gid += 1
    g = max(55, min(100, int(random.gauss(BASE_GRADE[a["staff_id"]], 5))))
    end = dt.datetime.combine(d, SHIFT_END[a["shift_id"]])
    grader = 3 if a["staff_id"] != 4 else 2
    rem = random.choice(REMARKS_GOOD) if g >= 85 else (random.choice(REMARKS_WORK) if g < 78 else None)
    row("duty_grades", grade_id=gid, assignment_id=a["assignment_id"], grade=g, remarks=rem, graded_by=grader,
        graded_at=end + dt.timedelta(minutes=random.randint(20, 120)), updated_at=None)

# ───────────────────────── menu ─────────────────────────
CATS = [(1, "Viennoiserie", "Laminated by the pastry scholars and baked every morning"),
        (2, "Breads", "Rye, oat and baguettes from the bread bench"),
        (3, "Pastries & desserts", "Éclairs, tartlets and entremets from the pastry kitchen"),
        (4, "Macarons & chocolates", "Macarons, bonbons and chocolate pieces from the chocolate room"),
        (5, "Savory", "Rolls, empanadas and rice bowls from the culinary scholars"),
        (6, "Coffee", "Espresso drinks made by the barista scholars"),
        (7, "Non-coffee", "Matcha, chocolate, juices and tea"),
        (8, "Shells & cones", "Bake-at-home packs: tart shells, cones and baskets"),
        (9, "Chocolate décor", "Chocolate cups, rings and domes for plating at home")]
for i_, (cid, n, ds) in enumerate(CATS, start=1):
    row("categories", category_id=cid, category_name=n, description=ds, display_order=i_)
row("categories", category_id=10, category_name="Cookies & bars", description="Cookies, brownies and crinkles",
    display_order=10, archived_at=dt.datetime(2026, 11, 19, 9, 20))

IMG = "assets/images/products/"
# id, cat, sku, name, desc, price, image, demand weight
PRODUCTS = [
    (1, 1, "VIE-BCR", "Butter croissant", "All-butter croissant with a crisp, honeycomb crumb.", 55, "AOP-French-Butter-Croissant-Straight-60g.webp", 10),
    (2, 1, "VIE-PAC", "Pain au chocolat", "Croissant dough rolled around two dark chocolate batons.", 65, "Pain-au-Chocolat.webp", 7),
    (3, 1, "VIE-WWC", "Whole wheat croissant", "Lighter croissant made with whole wheat flour.", 50, "40g-Whole-Straight.webp", 3),
    (4, 1, "VIE-WWR", "Whole wheat croissant ring", "Croissant dough shaped into a crown and baked golden.", 60, "70g-Whole-Closed.webp", 2),
    (5, 1, "VIE-BLD", "Blueberry danish", "Flaky danish with vanilla custard and blueberries.", 70, "26-Blueberry-90g.webp", 5),
    (6, 1, "VIE-HCS", "Hazelnut cinnamon snail", "Swirled pastry with cinnamon sugar and toasted hazelnuts.", 60, "Cinnamon-Snail.webp", 4),
    (7, 1, "VIE-BOX", "Passion viennoiserie box (4 pcs)", "A croissant, a pain au chocolat and two of the day's danishes.", 220, "Passion-Croissants.webp", 2),
    (8, 2, "BRD-RYC", "Rye cube", "Small square rye loaf with a crackly crust.", 45, "Rye-Cube.webp", 2),
    (9, 2, "BRD-RYT", "Rye tabatière", "Rustic rye roll folded like a snuff box.", 35, "Rye-Tabatiere-33g.webp", 2),
    (10, 2, "BRD-RTD", "Rye tordu", "Twisted rye batard, good for sandwiches.", 90, "Rye-Tordu.webp", 1),
    (11, 2, "BRD-OAT", "Oat & rye stick", "Chewy rye stick rolled in oats.", 35, "Oat-Rye-40g.webp", 2),
    (12, 2, "BRD-BAG", "Petite baguette", "Small French baguette, crisp outside and open inside.", 40, "Part-baked-Baguette-Small.webp", 3),
    (13, 3, "PST-DOM", "Le Dôme mango & passion fruit", "Mango and passion fruit mousse dome on a crisp base.", 145, "Le-Dome-Mango-and-Passion-Fruit.webp", 3),
    (14, 3, "PST-REC", "Raspberry éclair", "Choux filled with raspberry cream and glazed in pink.", 95, "Raspberry.webp", 4),
    (15, 3, "PST-PCH", "Pistachio choux", "Choux with pistachio crumble and chocolate ganache.", 90, "Pistachio-and-Chocolate.webp", 3),
    (16, 3, "PST-PCT", "Pear & chocolate tartlet", "Chocolate tartlet with poached pear and cocoa nibs.", 110, "Pear-Chocolate.webp", 2),
    (17, 3, "PST-PAT", "Peach & almond tartlet", "Almond cream tartlet topped with glazed peaches.", 105, "Peach-Almond.webp", 2),
    (18, 3, "PST-SCC", "Salted caramel cheesecake", "Baked cheesecake swirled with salted caramel.", 120, "Caramel.webp", 3),
    (19, 3, "PST-RCL", "Raspberry chocolate log", "Dark chocolate mousse log with a raspberry heart.", 115, "Raspbery.webp", 2),
    (20, 3, "PST-PVT", "Pink velvet tart", "Raspberry mousse tart with a velvet finish.", 110, "Pink.webp", 2),
    (21, 4, "CHO-MPC", "Pistachio & chocolate macaron", "Pistachio shells with dark chocolate ganache.", 45, "DF-Macaron-Pistachio-and-Choc.webp", 5),
    (22, 4, "CHO-MOC", "Orange & chocolate macaron", "Orange shells with milk chocolate ganache.", 45, "Orange-and-Chocolate.webp", 3),
    (23, 4, "CHO-RCK", "Chocolate rocher cup", "Crunchy almond and chocolate rocher in a gold cup.", 65, "Chocolate.webp", 2),
    (24, 4, "CHO-CUB", "Dark chocolate cube", "Dark chocolate cube filled with mousse and white chocolate curls.", 70, "Caramel-1.webp", 2),
    (25, 4, "CHO-CAP", "Cappuccino bonbon", "Milk chocolate bonbon with a coffee ganache.", 35, "Cappuccino.webp", 2),
    (26, 4, "CHO-GTB", "Green tea bonbon", "Matcha ganache in a hand-painted shell.", 35, "Green-Tea.webp", 2),
    (27, 4, "CHO-LIM", "Lime praline", "Dark chocolate square with a zesty lime praline.", 35, "Lime.webp", 1),
    (28, 4, "CHO-MSP", "Marble chocolate sphere", "White and dark chocolate sphere with a mousse center.", 85, "Medium.webp", 1),
    (29, 5, "SAV-MTR", "Mini tomato roll", "Soft roll baked with roasted tomato and herbs.", 40, "Mini-Tomato-Roll.webp", 3),
    (30, 5, "SAV-EMP", "Chicken empanada", "Flaky pastry filled with chicken, potato and raisins.", 45, "savory.svg", 4),
    (31, 5, "SAV-HCC", "Ham & cheese croissant", "Butter croissant with ham, cheese and béchamel.", 85, "croissant.svg", 4),
    (32, 5, "SAV-TAP", "Beef tapa rice bowl", "Cured beef, garlic rice and a fried egg, cooked to order.", 120, "savory.svg", 5),
    (33, 6, "COF-AMR", "Americano", "Double espresso over hot or cold water.", 70, "coffee.svg", 6),
    (34, 6, "COF-LAT", "Café latte", "Espresso with steamed milk.", 90, "coffee.svg", 8),
    (35, 6, "COF-SPL", "Spanish latte", "Espresso, milk and condensed milk.", 100, "coffee.svg", 9),
    (36, 6, "COF-CMC", "Caramel macchiato", "Vanilla milk marked with espresso and caramel.", 105, "coffee.svg", 6),
    (37, 6, "COF-MOC", "Mocha", "Espresso, chocolate and milk.", 100, "coffee.svg", 5),
    (38, 7, "NCF-MAT", "Matcha latte", "Stone-ground matcha whisked into milk.", 100, "drink.svg", 5),
    (39, 7, "NCF-STM", "Strawberry milk", "House strawberry compote and fresh milk.", 90, "drink.svg", 3),
    (40, 7, "NCF-CHO", "Dark chocolate", "Rich tablea-style chocolate, hot or iced.", 85, "drink.svg", 3),
    (41, 7, "NCF-CAL", "Calamansi juice", "Fresh-squeezed calamansi over ice.", 50, "drink.svg", 3),
    (42, 7, "NCF-ICT", "House iced tea", "Black tea brewed in-house with lemon.", 45, "drink.svg", 4),
    (43, 8, "SHL-V7C", "Vanilla tart shells, 7 cm (6 pcs)", "Sweet vanilla pastry shells, ready to fill.", 120, "Vanilla-Round-7cm.webp", 0.4),
    (44, 8, "SHL-VMD", "Vanilla tart shells, medium (6 pcs)", "Deep vanilla shells for custards and creams.", 150, "Vanilla-Round-Med.webp", 0.3),
    (45, 8, "SHL-VMI", "Mini vanilla tart shells (12 pcs)", "Bite-size shells for party platters.", 110, "Vanilla-Round-Mini.webp", 0.4),
    (46, 8, "SHL-SAV", "Savarin ring shells (4 pcs)", "Large vanilla rings for savarins and fruit tarts.", 160, "Vanilla-Savarin-Round-Large.webp", 0.2),
    (47, 8, "SHL-ECL", "Éclair-shaped tart shells (6 pcs)", "Long vanilla shells for éclair-style tarts.", 130, "Vanilla-Eclair-Medium.webp", 0.2),
    (48, 8, "SHL-PTF", "Paper-thin flower shells (6 pcs)", "Fluted, paper-thin shells that stay crisp.", 140, "Paperthin-flower-TS-Med.webp", 0.2),
    (49, 8, "SHL-OAT", "Oatmeal tartlet shells (12 pcs)", "Mini oat shells with a nutty crunch.", 120, "Oatmeal-Round-Mini.webp", 0.2),
    (50, 8, "SHL-CSQ", "Chocolate square shells (12 pcs)", "Mini cocoa shells for ganache bites.", 130, "Chocolate-Square-Mini.webp", 0.2),
    (51, 8, "CON-VAN", "Vanilla cones (12 pcs)", "Crisp vanilla cones for sweet fillings.", 110, "Vanilla.webp", 0.3),
    (52, 8, "CON-BLK", "Charcoal black cones (12 pcs)", "Savory black cones for canapés.", 130, "Black-Cone.webp", 0.2),
    (53, 8, "CON-SWD", "Seaweed cones (12 pcs)", "Savory cones flecked with seaweed.", 130, "Seaweed.webp", 0.2),
    (54, 8, "CON-TOM", "Tomato cones (12 pcs)", "Tomato-flavored cones for savory bites.", 130, "Tomato-Sleeve.webp", 0.2),
    (55, 8, "BSK-TOM", "Tomato baskets (12 pcs)", "Crisp tomato and sesame baskets.", 140, "Tomato.webp", 0.2),
    (56, 8, "BSK-VEG", "Vegan waffle baskets (12 pcs)", "Egg-free waffle baskets for sweet or savory.", 140, "Vegan-Basket.webp", 0.2),
    (57, 9, "DEC-C7C", "Chocolate cups, 7 cm (6 pcs)", "Dark chocolate cups for mousse and fruit.", 150, "7cm.webp", 0.3),
    (58, 9, "DEC-CCN", "Coconut chocolate cones (6 pcs)", "Painted chocolate cones with a coconut finish.", 160, "Coconut.webp", 0.2),
    (59, 9, "DEC-DCN", "Dark chocolate cones (6 pcs)", "Dark chocolate cones with cut-out windows.", 160, "Dark-Chocolate.webp", 0.2),
    (60, 9, "DEC-DCR", "Dark crater rings (6 pcs)", "Dark chocolate rings with a molten-edge rim.", 170, "Dark-Crater-Lrge.webp", 0.2),
    (61, 9, "DEC-WCR", "White crater rings (6 pcs)", "White chocolate rings with a wavy rim.", 170, "Large-Crater.webp", 0.2),
    (62, 9, "DEC-GAL", "Galaxy domes (6 pcs)", "Dark chocolate domes with round windows.", 170, "Large-Galaxy.webp", 0.2),
    (63, 9, "DEC-PUL", "Pulsar swirls (6 pcs)", "Curved chocolate swirls for plated desserts.", 150, "Pulsar.webp", 0.2),
    (64, 9, "DEC-MAR", "Mars rings (6 pcs)", "Speckled white chocolate rings.", 150, "Small-Mars.webp", 0.2),
]
FROZEN_CATS = {1, 3, 4, 5}         # frozen in batches, baked or thawed each morning
FRESH_CATS = {2}                   # baked fresh every morning from dough
PACK_CATS = {8, 9}                 # shelf-stable packs, ready batches made weekly
MTO = {32} | set(range(33, 43))    # made to order
CAT_RULES = {  # frozen_shelf_days, ready_shelf_hours, bake_minutes, low_stock
    1: (30, 24, 25, 8), 2: (None, 30, 30, 6), 3: (21, 72, 40, 4), 4: (30, 120, 20, 6), 5: (30, 12, 20, 6),
    8: (None, 1440, None, 3), 9: (None, 1440, None, 3),
}
P = {}
WEIGHT = {}
for i_, (pid, cid, sku, name, desc, price, img, w) in enumerate(PRODUCTS):
    WEIGHT[pid] = w
    if pid in MTO:
        rules = (None, None, None, None)
        mode = "MADE_TO_ORDER"
    else:
        rules = CAT_RULES[cid]
        mode = "BATCHES"
    P[pid] = row("products", product_id=pid, category_id=cid, sku=sku, product_name=name, description=desc,
                 base_price=money(price), image_path=IMG + img, stock_mode=mode,
                 frozen_shelf_days=rules[0], ready_shelf_hours=rules[1], bake_minutes=rules[2], low_stock_level=rules[3],
                 is_available=1, display_order=i_ + 1,
                 created_at=dt.datetime(2026, 8, 10, 9, 0) if pid != 18 else dt.datetime(2026, 11, 21, 14, 12),
                 updated_at=None, archived_at=None)

SIZES = {}
sz = 0
for pid in range(33, 43):
    for name, adj, default, order in [("12 oz", 0, 1, 1), ("16 oz", 15, 0, 2)]:
        sz += 1
        SIZES.setdefault(pid, []).append(row("product_sizes", size_id=sz, product_id=pid, size_name=name,
                                             price_adjustment=money(adj), is_default=default, sort_order=order))
GROUPS = [(1, "Temperature", "SINGLE", 1, None, 1), (2, "Milk", "SINGLE", 1, None, 2), (3, "Sweetness", "SINGLE", 0, None, 3),
          (4, "Extras", "MULTIPLE", 0, 3, 4), (5, "Preparation", "MULTIPLE", 0, 2, 5)]
for g in GROUPS:
    row("addon_groups", addon_group_id=g[0], group_name=g[1], selection_type=g[2], is_required=g[3], max_selections=g[4], sort_order=g[5])
ADDONS = [(1, 1, "Hot", 0), (2, 1, "Iced", 10), (3, 2, "Fresh milk", 0), (4, 2, "Oat milk", 25), (5, 2, "Soy milk", 20),
          (6, 3, "Regular sweetness", 0), (7, 3, "Less sweet", 0), (8, 3, "No sugar", 0),
          (9, 4, "Extra espresso shot", 25), (10, 4, "Vanilla syrup", 15), (11, 4, "Caramel drizzle", 15), (12, 4, "Whipped cream", 15),
          (13, 5, "Warm it up", 0), (14, 5, "Take-out box", 5)]
A = {}
for i_, (aid_, gid_, name, price) in enumerate(ADDONS):
    A[aid_] = row("addons", addon_id=aid_, addon_group_id=gid_, addon_name=name, price=money(price), ingredient_id=None, ingredient_quantity=None,
                  is_available=1, sort_order=i_ + 1)
PAG = {33: [1, 3, 4], 34: [1, 2, 3, 4], 35: [1, 2, 3, 4], 36: [1, 2, 3, 4], 37: [1, 2, 3, 4], 38: [1, 2, 3], 39: [1, 2, 3],
       40: [1, 2, 3], 41: [3], 42: [3]}
FOOD = [p[0] for p in PRODUCTS if p[1] in (1, 2, 3, 5) and p[0] not in MTO]
for pid in FOOD:
    PAG[pid] = [5]
for pid, gids in sorted(PAG.items()):
    for g in gids:
        row("product_addon_groups", product_id=pid, addon_group_id=g)

# Andrea (customer@passion.test) starred two products; Kevin starred one and later un-starred it
for uid, pid, when, gone in [(13, 1, dt.datetime(2026, 9, 2, 8, 10), None), (13, 7, dt.datetime(2026, 10, 5, 9, 0), None),
                             (14, 2, dt.datetime(2026, 9, 9, 7, 45), dt.datetime(2026, 10, 1, 8, 0))]:
    row("customer_favorites", user_id=uid, product_id=pid, created_at=when, archived_at=gone)
# a half day for a rented birthday party, and a holiday closure
row("cafe_special_days", special_date=dt.date(2026, 12, 12), day_type="HALF_DAY", open_time="07:00:00", close_time="12:00:00",
    reason="PRIVATE_EVENT", note="Birthday booking in the afternoon", created_by=3, created_at=dt.datetime(2026, 11, 20, 9, 0), archived_at=None)
row("cafe_special_days", special_date=dt.date(2026, 12, 25), day_type="CLOSED", open_time=None, close_time=None,
    reason="HOLIDAY", note="Christmas Day", created_by=3, created_at=dt.datetime(2026, 11, 20, 9, 5), archived_at=None)

FEATURED = [(1, "uploads/feature-butter-croissant.webp", "Baked every morning"), (13, None, "New this month"), (14, None, None),
            (21, None, "The scholars' favorite"), (35, None, "Our best-selling coffee"), (5, None, None)]
for i_, (pid, img, tag) in enumerate(FEATURED):
    row("featured_items", featured_id=i_ + 1, product_id=pid, custom_image_path=img, tagline=tag, display_order=i_ + 1,
        created_at=dt.datetime(2026, 11, 2, 8, 30) + dt.timedelta(minutes=i_), archived_at=None)
row("featured_items", featured_id=7, product_id=7, custom_image_path=None, tagline="Holiday box", display_order=7,
    created_at=dt.datetime(2026, 10, 30, 8, 0), archived_at=dt.datetime(2026, 11, 2, 8, 20))

# ───────────────────────── inventory: batches + movements ─────────────────────────
BATCH = {}            # id -> row
BY_PRODUCT = defaultdict(list)
on_hand = defaultdict(int)
mv_id = 0
bt_id = 0
code_seq = defaultdict(int)


def batch(pid, state, qty, when, parent=None, who_=None, note=None):
    global bt_id
    bt_id += 1
    sku = P[pid]["sku"]
    code_seq[(when.date(), sku)] += 1
    code = f"BCH-{when:%y%m%d}-{sku}-{code_seq[(when.date(), sku)]}"
    if state == "FROZEN":
        exp = when + dt.timedelta(days=P[pid]["frozen_shelf_days"])
    else:
        exp = when + dt.timedelta(hours=P[pid]["ready_shelf_hours"])
    r = row("inventory_batches", batch_id=bt_id, batch_code=code, product_id=pid, batch_state=state, parent_batch_id=parent,
            quantity_made=qty, quantity_on_hand=0, made_at=when, expires_at=exp, notes=note, created_by=who_,
            created_at=when, archived_at=None)
    BATCH[bt_id] = r
    BY_PRODUCT[pid].append(r)
    return bt_id


def move(bid, kind, q, when, who_=None, oi=None, remarks=None):
    global mv_id
    mv_id += 1
    on_hand[bid] += q
    assert on_hand[bid] >= 0, (bid, kind, q)
    row("inventory_movements", movement_id=mv_id, batch_id=bid, movement_type=kind, quantity_change=q,
        order_item_id=oi, performed_by=who_, remarks=remarks, moved_at=when)


def batches_of(pid, state, when):
    out = [b for b in BY_PRODUCT[pid] if b["batch_state"] == state and on_hand[b["batch_id"]] > 0
           and b["expires_at"] > fmt(when) and b["made_at"] <= fmt(when)]
    return sorted(out, key=lambda b: b["expires_at"])


def stock(pid, state, when):
    return sum(on_hand[b["batch_id"]] for b in batches_of(pid, state, when))


DAY_FACTOR = {0: 0.85, 1: 0.9, 2: 0.95, 3: 0.95, 4: 1.1, 5: 1.25, 6: 1.15}
TAKES_LONGER_TODAY = {2, 31, 16}        # ready sold out / not baked yet, frozen left
UNAVAILABLE_TODAY = {17, 27, 50}        # nothing left at all
PENDING_WASTE = {8, 29}                 # yesterday's leftovers expired, not yet recorded as waste
SKIP_EXPIRE = set()


def morning(d):
    opener = who(d, 3, (4, 1))
    t0 = at(d, 6, 10)
    # 1. record yesterday's expired leftovers
    for b in list(BATCH.values()):
        bid = b["batch_id"]
        if on_hand[bid] > 0 and b["expires_at"] <= fmt(at(d, 6, 30)):
            if d == TODAY and b["product_id"] in PENDING_WASTE and b["batch_state"] == "READY":
                SKIP_EXPIRE.add(bid)
                continue
            exp = dt.datetime.fromisoformat(b["expires_at"])
            kind = "EXPIRED"
            move(bid, kind, -on_hand[bid], max(exp, at(d, 6, 15)) if exp.date() == d else at(d, 6, 15), opener,
                 remarks="Past its sell-by time" if b["batch_state"] == "READY" else "Past its freezer date")
    for pid, cid, *_ in PRODUCTS:
        if pid in MTO:
            continue
        p = P[pid]
        target = round(WEIGHT[pid] * DAY_FACTOR[d.weekday()] * random.uniform(0.9, 1.2) * 0.55)
        if cid in FROZEN_CATS:
            # 2. keep the freezer stocked (made the previous evening)
            if d == TODAY and pid in UNAVAILABLE_TODAY:
                for b in batches_of(pid, "FROZEN", t0):
                    move(b["batch_id"], "WASTED", -on_hand[b["batch_id"]], at(d, 6, 20), opener, remarks="Freezer burn, thrown out")
                for b in batches_of(pid, "READY", t0):
                    move(b["batch_id"], "WASTED", -on_hand[b["batch_id"]], at(d, 6, 20), opener, remarks="Damaged in the display")
                continue
            keep = max(target, 2)   # slow sellers still keep a few in the freezer, baked to order
            if stock(pid, "FROZEN", t0) < keep * 3 and not (d >= TODAY - dt.timedelta(days=1) and pid in TAKES_LONGER_TODAY and stock(pid, "FROZEN", t0) > 6):
                made = at(d - dt.timedelta(days=1), 17, 30)
                maker = who(d - dt.timedelta(days=1), 4 if cid == 3 else 3, (5, 4, 3))
                fb = batch(pid, "FROZEN", keep * 7, made, who_=maker)
                move(fb, "PRODUCED", keep * 7, made, maker)
            # 3. bake / thaw the day's ready batch from the freezer (FIFO by expiry)
            if d == TODAY and pid in TAKES_LONGER_TODAY:
                continue
            need = target
            when = at(d, 6, 30) if cid != 3 else at(d, 7, 0)
            for b in batches_of(pid, "FROZEN", when):
                if need <= 0:
                    break
                q = min(need, on_hand[b["batch_id"]])
                move(b["batch_id"], "BAKED_OUT", -q, when, opener, remarks="Baked for the day")
                rb = batch(pid, "READY", q, when, parent=b["batch_id"], who_=opener)
                move(rb, "BAKED_IN", q, when, opener)
                need -= q
        elif cid in FRESH_CATS:
            if target <= 0:
                continue
            when = at(d, 6, 45)
            rb = batch(pid, "READY", target, when, who_=opener, note="Baked fresh from today's dough")
            move(rb, "PRODUCED", target, when, opener)
        elif cid in PACK_CATS:
            if (d.weekday() == 0 or d == START) and stock(pid, "READY", t0) < 4 and pid not in UNAVAILABLE_TODAY:
                when = at(d, 6, 40)
                q = random.choice([8, 10, 12])
                rb = batch(pid, "READY", q, when, who_=who(d, 4, (3,)))
                move(rb, "PRODUCED", q, when, who(d, 4, (3,)))
            if d == TODAY and pid in UNAVAILABLE_TODAY:
                for b in batches_of(pid, "READY", t0):
                    move(b["batch_id"], "WASTED", -on_hand[b["batch_id"]], at(d, 6, 20), opener, remarks="Broken in storage")


def availability(pid, when):
    if pid in MTO:
        return "AVAILABLE" if P[pid]["is_available"] else "UNAVAILABLE"
    if not P[pid]["is_available"]:
        return "UNAVAILABLE"
    if stock(pid, "READY", when) > 0:
        return "AVAILABLE"
    if stock(pid, "FROZEN", when) > 0:
        return "TAKES_LONGER"
    return "UNAVAILABLE"


# ───────────────────────── compound map (aerial photo; rooms are placeholders until the real floor plans arrive) ─────────────────────────
# Outlines traced from the aerial photo (assets/images/lrn-aerial.jpg), in % of the photo. LRN 1 is L-shaped.
BUILDINGS = [  # id, code, name, desc, outline
    (1, "LRN1", "LRN 1", "Production, pastry, QA, the Passion café and the foundation rooms",
     [(33.8, 62.4), (72.07, 62.4), (72.07, 84.0), (45.47, 84.0), (45.47, 76.3), (33.8, 76.3)]),
    (2, "LRN2", "LRN 2", "Offices: HR, finance, IT, sales, the clinic and the executive floor",
     [(43.6, 5.5), (63.87, 5.5), (63.87, 55.5), (43.6, 55.5)]),
]
OUTLINE = {}
for i_, (bid_, code, name, desc, pts) in enumerate(BUILDINGS):
    xs_, ys_ = [p[0] for p in pts], [p[1] for p in pts]
    bx, by, bw, bh = min(xs_), min(ys_), max(xs_) - min(xs_), max(ys_) - min(ys_)
    OUTLINE[bid_] = (pts, bx, by, bw, bh)
    row("lrn_buildings", building_id=bid_, building_code=code, building_name=name, description=desc,
        map_x=round(bx, 2), map_y=round(by, 2), map_w=round(bw, 2), map_h=round(bh, 2),
        map_points=" ".join(f"{x:g},{y:g}" for x, y in pts), sort_order=i_ + 1)
ROOMS = [  # building, code, name, floor
    (1, "G-01", "Lobby & guard desk", "Ground"), (1, "G-02", "Bakery line 1", "Ground"),
    (1, "G-03", "Bakery line 2", "Ground"), (1, "G-04", "Pastry lab", "Ground"),
    (1, "G-05", "Chocolate room", "Ground"), (1, "G-06", "Warehouse office", "Ground"),
    (1, "2F-01", "QA laboratory", "2nd floor"), (1, "2F-02", "Engineering office", "2nd floor"),
    (2, "G-01", "Reception", "Ground"), (2, "G-02", "HR & admin", "Ground"),
    (2, "G-03", "Clinic", "Ground"), (2, "2F-01", "Finance", "2nd floor"),
    (2, "2F-02", "IT room", "2nd floor"), (2, "2F-03", "Sales & marketing", "2nd floor"),
    (2, "3F-01", "Executive office", "3rd floor"), (2, "3F-02", "Conference room", "3rd floor"),
    (1, "G-07", "Passion café counter", "Ground"), (1, "G-08", "Training kitchen", "Ground"),
    (1, "2F-03", "Foundation office", "2nd floor"), (1, "2F-04", "Classroom", "2nd floor"),
    (1, "2F-05", "Scholars' lounge", "2nd floor"),
]


def inside(pts, x, y):
    """Point in polygon (ray casting)."""
    hit = False
    for i in range(len(pts)):
        (x1, y1), (x2, y2) = pts[i], pts[i - 1]
        if (y1 > y) != (y2 > y) and x < (x2 - x1) * (y - y1) / (y2 - y1) + x1:
            hit = not hit
    return hit


def room_pins():
    """Placeholder pin spots: random but repeatable, inside each outline, kept apart and off the edges."""
    rnd = random.Random(2512)
    out, taken = {}, defaultdict(list)
    for i, (b, *_rest) in enumerate(ROOMS, start=1):
        pts, bx, by, bw, bh = OUTLINE[b]
        best = None
        for _ in range(400):
            x, y = bx + bw * rnd.uniform(0.08, 0.92), by + bh * rnd.uniform(0.1, 0.9)
            # stay a little inside the outline
            if not all(inside(pts, x + dx, y + dy) for dx, dy in ((1.2, 0), (-1.2, 0), (0, 1.8), (0, -1.8))):
                continue
            gap = min([((x - a) ** 2 + ((y - c) * 0.66) ** 2) ** 0.5 for a, c in taken[b]] or [99])
            if best is None or gap > best[0]:
                best = (gap, x, y)
            if gap > 4.2:
                break
        _, x, y = best
        taken[b].append((x, y))
        out[i] = (round((x - bx) / bw * 100, 1), round((y - by) / bh * 100, 1))
    return out


PINS = room_pins()
ROOM = {}
for i_, (b, code, name, floor) in enumerate(ROOMS, start=1):
    ROOM[i_] = row("lrn_rooms", room_id=i_, building_id=b, room_code=code, room_name=name, floor_label=floor,
                   pin_x=PINS[i_][0], pin_y=PINS[i_][1], sort_order=i_)
BNAME = {b[0]: b[2] for b in BUILDINGS}
DEPTS = {1: ["Production", "Bakery", "Logistics", "Security"], 2: ["Production", "Bakery"], 3: ["Production", "Bakery"],
         4: ["Pastry R&D"], 5: ["Chocolate"], 6: ["Warehouse", "Purchasing"], 7: ["Quality Assurance"], 8: ["Engineering", "Maintenance"],
         9: ["Front desk"], 10: ["Human Resources", "Admin"], 11: ["Clinic"], 12: ["Finance", "Accounting"], 13: ["IT", "IT Helpdesk"],
         14: ["Sales", "Marketing"], 15: ["Executive office"], 16: ["Training"], 17: ["Passion café"], 18: ["Culinary training"],
         19: ["Foundation"], 20: ["Foundation"], 21: ["Foundation"]}

# Pampanga cities and municipalities with an approximate center (for map deliveries)
PAMPANGA = {
    "Angeles City": (15.1450, 120.5887), "City of San Fernando": (15.0286, 120.6898), "Mabalacat City": (15.2234, 120.5717),
    "Apalit": (14.9497, 120.7585), "Arayat": (15.1500, 120.7697), "Bacolor": (14.9978, 120.6528), "Candaba": (15.0939, 120.8278),
    "Floridablanca": (14.9744, 120.5283), "Guagua": (14.9653, 120.6328), "Lubao": (14.9389, 120.6011), "Macabebe": (14.9083, 120.7153),
    "Magalang": (15.2147, 120.6608), "Masantol": (14.8964, 120.7094), "Mexico": (15.0647, 120.7197), "Minalin": (14.9675, 120.6831),
    "Porac": (15.0719, 120.5419), "San Luis": (15.0400, 120.7914), "San Simon": (14.9981, 120.7800), "Santa Ana": (15.0950, 120.7669),
    "Santa Rita": (14.9953, 120.6150), "Santo Tomas": (14.9867, 120.7058), "Sasmuan": (14.9394, 120.6194),
}
STREETS = ["Rizal St.", "Mabini St.", "MacArthur Hwy.", "Jose Abad Santos Ave.", "Consunji St.", "Lazatin Blvd.", "Gil Puyat St.",
           "Sto. Rosario St.", "Del Pilar St.", "Henson St.", "Teodoro St.", "Dolores Rd."]
BRGYS = ["Dolores", "San Agustin", "Sindalan", "Telabastagan", "Santo Rosario", "Balibago", "Pulung Maragul", "San Jose",
         "Del Pilar", "Maimpis", "Saguin", "Calulut", "Dau", "Cutcut", "Malabanias"]
NEAR = ["Infront of the green gate", "Beside the sari-sari store", "Across the barangay hall", "Second floor, blue door",
        "Call when you're at the guard house", "Near the church parking"]

# ───────────────────────── orders ─────────────────────────
OSTAT = [(1, "AWAITING_PAYMENT", "Awaiting payment", 0, 0, "#8B7780"), (2, "PLACED", "Order placed", 1, 0, "#B07A12"),
         (3, "PREPARING", "Preparing", 2, 0, "#5B6FB8"), (4, "READY", "Out for delivery / Ready for pickup", 3, 0, "#2F6E80"),
         (5, "COMPLETED", "Complete", 4, 1, "#2D7A55"), (6, "RATED", "Rated", 5, 1, "#C8336B"),
         (7, "CANCELLED", "Cancelled", 9, 1, "#AD2D47")]
for s in OSTAT:
    row("order_statuses", status_id=s[0], status_code=s[1], status_name=s[2], sequence_no=s[3], is_terminal=s[4], color_hex=s[5])
ST = {s[1]: s[0] for s in OSTAT}

ONLINE = [13, 14, 15, 16, 18, 22, 23, 25, 26, 27, 28, 5, 19]
ONLINE_W = [6, 4, 4, 3, 3, 3, 3, 3, 2, 2, 2, 1, 1]
LRN_EMPLOYEES = {13: (12, "Finance"), 14: (13, "IT Helpdesk"), 15: (10, "Human Resources"), 16: (7, "Quality Assurance"),
                 22: (14, "Marketing"), 23: (6, "Purchasing"), 26: (4, "Pastry R&D"), 5: (21, "Foundation")}
WALKIN = [("Joy", "Santos"), ("Paul", "Garcia"), ("Mika", "Reyes"), ("Jun", "Lacson"), ("Tess", "Manalang"), ("Carla", "Dizon"),
          ("Bianca", "Lim"), ("Nonoy", "Pangilinan"), ("Ellen", "Yap"), ("Ben", "Torres"), ("Roy", "David"), ("Aileen", "Cruz")]
NOTES = ["Please call when you're at the lobby", "Less ice please", "Leave it with the guard if I'm in a meeting",
         "Please include utensils", "No straw please", "I'm in the conference room until 11"]
ITEM_NOTES = ["Less ice", "Not too hot", "Cut in half please", "Extra hot", "Separate the sauce"]
CHAT_CUSTOMER = ["Hi! Is my order on the way?", "Can you add a take-out box please?", "I'm at the lobby now.",
                 "Thank you!", "Can I change to oat milk?", "How long until it's ready?", "Please call me when you're downstairs."]
CHAT_STAFF = ["Hi {fn}, we're preparing your order now.", "Your order is on the way with our runner.", "Noted! We'll add that.",
              "It's ready at the counter.", "The croissants are fresh out of the oven, 5 more minutes.",
              "Sorry, oat milk is out today. Fresh milk okay?", "Our runner is at the lobby now."]
RATING_COMMENTS = {5: ["Still warm when it arrived!", "Best croissant in Pampanga.", "The scholars were so friendly.",
                       "Perfect latte, thank you!", "Fast delivery to our office.", None, None],
                   4: ["Good, but the coffee was a bit sweet.", "Delivery took a little longer than expected.", None, None],
                   3: ["Okay. The éclair was a little soft.", "Arrived late but tasted great."],
                   2: ["The drink spilled a bit in the bag."], 1: ["Waited too long."]}

oid = 0
oi_id = 0
pay_id = 0
hist_id = 0
msg_id = 0
notif_id = 0
evt_id = 0
day_seq = defaultdict(int)
ORDERS = []
AUDIT = []


def push_hist(order_id, code, who_, when, remarks=None):
    global hist_id
    hist_id += 1
    row("order_status_history", history_id=hist_id, order_id=order_id, status_id=ST[code], changed_by=who_, remarks=remarks, changed_at=when)


def notify(uid, order_id, title, msg, when, read):
    global notif_id
    notif_id += 1
    row("notifications", notification_id=notif_id, user_id=uid, order_id=order_id, title=title, message=msg,
        is_read=1 if read else 0, created_at=when)


def chat(order_id, sender, side, body, when):
    global msg_id
    msg_id += 1
    row("order_messages", message_id=msg_id, order_id=order_id, sender_id=sender, sender_side=side, body=body, sent_at=when)
    return msg_id


def compose(when):
    n = random.choices([1, 2, 3, 4], [30, 40, 20, 10])[0]
    lines = []
    candidates = [p[0] for p in PRODUCTS if availability(p[0], when) != "UNAVAILABLE"]
    weights = [WEIGHT[c] for c in candidates]
    picked = set()
    for _ in range(n):
        pid = random.choices(candidates, weights)[0]
        if pid in picked:
            continue
        picked.add(pid)
        qty = random.choices([1, 2, 3, 4, 6], [55, 28, 9, 5, 3])[0] if pid not in MTO else random.choices([1, 2, 3], [70, 25, 5])[0]
        size = None
        addons = []
        if pid in SIZES:
            size = random.choices(SIZES[pid], [65, 35])[0]
        for g in PAG.get(pid, []):
            opts = [a for a in A.values() if a["addon_group_id"] == g]
            if g == 1:
                addons.append(random.choices(opts, [35, 65])[0])
            elif g == 2:
                addons.append(random.choices(opts, [70, 20, 10])[0])
            elif g == 3 and random.random() < 0.3:
                addons.append(random.choice(opts[1:]))
            elif g == 4 and random.random() < 0.18:
                addons.append(random.choice(opts))
            elif g == 5 and random.random() < 0.15:
                addons.append(random.choice(opts))
        lines.append(dict(pid=pid, qty=qty, size=size, addons=addons,
                          note=random.choice(ITEM_NOTES) if random.random() < 0.06 else None))
    return lines


def unit_price(line):
    base = P[line["pid"]]["base_price"] + (line["size"]["price_adjustment"] if line["size"] else 0)
    return money(base + sum(a["price"] for a in line["addons"]))


def take_stock(pid, qty, when, who_, oi):
    """Ready first (earliest expiry), then frozen. Returns pieces taken from frozen."""
    if pid in MTO:
        return 0
    need = qty
    frozen = 0
    for state in ("READY", "FROZEN"):
        for b in batches_of(pid, state, when):
            if need <= 0:
                break
            q = min(need, on_hand[b["batch_id"]])
            move(b["batch_id"], "SOLD", -q, when, who_, oi)
            need -= q
            if state == "FROZEN":
                frozen += q
    assert need == 0, (pid, qty, need)
    return frozen


def fits(lines, when):
    for l in lines:
        if l["pid"] in MTO:
            continue
        if stock(l["pid"], "READY", when) + stock(l["pid"], "FROZEN", when) < l["qty"]:
            return False
    return True


def place(when, d, force=None):
    """Create one order placed at `when`. force = dict with channel/type/customer/final status overrides."""
    global oid, oi_id, pay_id, evt_id
    force = force or {}
    lines = force.get("lines") or compose(when)
    if not fits(lines, when):
        return None
    channel = force.get("channel") or random.choices(["ONLINE", "WALK_IN", "PHONE"], [55, 35, 10])[0]
    cust = None
    if channel == "ONLINE":
        cust = force.get("customer") or random.choices(ONLINE, ONLINE_W)[0]
        if U[cust]["created_at"] > fmt(when):
            cust = 13
        otype = force.get("type") or random.choices(["DELIVERY", "PICKUP", "DINE_IN"], [48, 34, 18])[0]
        fn, ln, phone = U[cust]["first_name"], U[cust]["last_name"], U[cust]["contact_number"]
    elif channel == "WALK_IN":
        otype = force.get("type") or random.choices(["DINE_IN", "PICKUP"], [55, 45])[0]
        fn, ln = random.choice(WALKIN)
        phone = "09" + "".join(random.choice("0123456789") for _ in range(9))
    else:
        otype = force.get("type") or random.choices(["PICKUP", "DELIVERY"], [50, 50])[0]
        fn, ln = random.choice(WALKIN)
        phone = "09" + "".join(random.choice("0123456789") for _ in range(9))
    area = None
    if otype == "DELIVERY":
        if cust in LRN_EMPLOYEES and force.get("area") != "MAP":
            area = "LRN" if random.random() < 0.85 or force.get("area") == "LRN" else "MAP"
        else:
            area = force.get("area") or random.choices(["LRN", "MAP"], [45, 55])[0]
    fee = 0.0
    if otype == "DELIVERY" and area == "MAP":
        fee = 49.0
    sub = 0.0
    priced = []
    for l in lines:
        up = unit_price(l)
        priced.append((l, up, money(up * l["qty"])))
        sub += up * l["qty"]
    sub = money(sub)
    if otype == "DELIVERY" and area == "MAP" and sub < 250:
        # below the minimum for outside deliveries: customers top up with a drink
        l = dict(pid=35, qty=1, size=SIZES[35][0], addons=[A[2], A[3]], note=None)
        up = unit_price(l)
        priced.append((l, up, money(up)))
        sub = money(sub + up)
    total = money(sub + fee)
    # payment method
    if channel == "ONLINE":
        method = force.get("method") or random.choices(["PAYMONGO", "CASH"], [62, 38])[0]
    elif channel == "WALK_IN":
        method = force.get("method") or random.choices(["CASH", "PAYMONGO"], [80, 20])[0]
    else:
        method = "CASH"
    day_seq[d] += 1
    oid += 1
    number = f"PSN-{d:%y%m%d}-{day_seq[d]:04d}"
    cashier = who(d, 2)
    taker = cashier if channel != "ONLINE" else None
    created = when - dt.timedelta(minutes=random.randint(1, 3)) if method == "PAYMONGO" and channel == "ONLINE" else when
    o = row("orders", order_id=oid, order_number=number, customer_id=cust, order_channel=channel, order_type=otype,
            status_id=ST["PLACED"], customer_first_name=fn, customer_last_name=ln, contact_number=phone,
            payment_status="UNPAID", subtotal=sub, delivery_fee=money(fee), total_amount=total,
            customer_notes=force.get("note") or (random.choice(NOTES) if channel == "ONLINE" and random.random() < 0.15 else None),
            taken_by=taker, placed_at=when, completed_at=None, cancelled_at=None, cancelled_by=None, cancel_reason=None,
            created_at=created, updated_at=None)
    items = []
    for l, up, lt in priced:
        oi_id += 1
        it = row("order_items", order_item_id=oi_id, order_id=oid, product_id=l["pid"], size_id=l["size"]["size_id"] if l["size"] else None,
                 product_name=P[l["pid"]]["product_name"], size_name=l["size"]["size_name"] if l["size"] else None,
                 unit_price=up, quantity=l["qty"], line_total=lt, from_frozen_qty=0, special_instructions=l["note"])
        for a in l["addons"]:
            row("order_item_addons", order_item_addon_id=len(data["order_item_addons"]) + 1, order_item_id=oi_id,
                addon_id=a["addon_id"], addon_name=a["addon_name"], addon_price=a["price"])
        it["from_frozen_qty"] = take_stock(l["pid"], l["qty"], when, taker, oi_id)
        items.append(it)
    if otype == "DELIVERY":
        if area == "LRN":
            room, dept = LRN_EMPLOYEES.get(cust, (random.randint(1, len(ROOMS)), None))
            dept = dept or random.choice(DEPTS[room])
            rm = ROOM[room]
            row("order_deliveries", order_id=oid, delivery_area="LRN",
                address_text=f"{BNAME[rm['building_id']]}, {rm['room_name']} ({rm['floor_label']})", city=None,
                latitude=None, longitude=None, room_id=room, department=dept,
                landmark=random.choice([None, None, "Ask for me at the front desk", "Second door on the left"]),
                runner_id=None, dispatched_at=None, delivered_at=None)
        else:
            city = random.choices(list(PAMPANGA), [6, 9, 4] + [1] * 19)[0]
            lat, lng = PAMPANGA[city]
            lat += random.uniform(-0.008, 0.008)
            lng += random.uniform(-0.008, 0.008)
            addr = f"{random.randint(3, 289)} {random.choice(STREETS)}, Brgy. {random.choice(BRGYS)}, {city}, Pampanga"
            row("order_deliveries", order_id=oid, delivery_area="MAP", address_text=addr, city=city,
                latitude=round(lat, 6), longitude=round(lng, 6), room_id=None, department=None,
                landmark=random.choice(NEAR + [None, None]), runner_id=None, dispatched_at=None, delivered_at=None)
    # payment
    pay_id += 1
    pay = row("payments", payment_id=pay_id, order_id=oid, payment_method=method,
              payment_channel=random.choice(["gcash", "gcash", "paymaya", "card", "qrph"]) if method == "PAYMONGO" else None,
              amount=total, amount_tendered=None, change_given=None, payment_status="PENDING",
              paymongo_checkout_session_id=rid("cs_") if method == "PAYMONGO" else None, paymongo_payment_id=None,
              checkout_url=None, received_by=None, paid_at=None, failure_reason=None, created_at=created, updated_at=None)
    if method == "PAYMONGO" and channel == "ONLINE":
        o["status_id"] = ST["AWAITING_PAYMENT"]
        push_hist(oid, "AWAITING_PAYMENT", cust, created, "Waiting for PayMongo")
        if force.get("awaiting"):
            o["placed_at"] = None
            o["payment_status"] = "PENDING"
            pay["checkout_url"] = "pages/customer/pay.php?ref=" + pay["paymongo_checkout_session_id"]
            for it in items:   # stock is held while the customer pays
                pass
            ORDERS.append(o)
            return o
        pay_paid(pay, o, when, None)
        o["status_id"] = ST["PLACED"]
        push_hist(oid, "PLACED", None, when, "PayMongo confirmed the payment")
    else:
        if method == "PAYMONGO" or (channel == "WALK_IN" and method == "CASH"):
            tendered = None
            if method == "CASH":
                tendered = next(x for x in [20, 50, 100, 200, 500, 1000, 2000, 5000] if x >= total)
                if random.random() < 0.3:
                    tendered = total
                pay["amount_tendered"] = money(tendered)
                pay["change_given"] = money(tendered - total)
            pay_paid(pay, o, when, cashier if method == "CASH" else None)
        push_hist(oid, "PLACED", taker if channel != "ONLINE" else cust, when,
                  "Rung up at the POS" if channel == "WALK_IN" else ("Phone order" if channel == "PHONE" else None))
    o["_pay"] = pay
    o["_items"] = items
    o["_area"] = area
    ORDERS.append(o)
    return o


def pay_paid(pay, o, when, who_):
    global evt_id
    pay["payment_status"] = "PAID"
    pay["paid_at"] = fmt(when)
    pay["updated_at"] = fmt(when)
    pay["received_by"] = who_
    o["payment_status"] = "PAID"
    if pay["payment_method"] == "PAYMONGO":
        pay["paymongo_payment_id"] = rid("pay_")
        if o["order_channel"] == "ONLINE":
            evt_id += 1
            payload = {"data": {"id": rid("evt_"), "type": "event", "attributes": {
                "type": "checkout_session.payment.paid", "livemode": False,
                "data": {"id": pay["paymongo_checkout_session_id"], "attributes": {
                    "reference_number": o["order_number"], "payments": [{"id": pay["paymongo_payment_id"],
                    "attributes": {"amount": int(round(pay["amount"] * 100)), "status": "paid", "source": {"type": pay["payment_channel"]}}}]}}}}}
            row("paymongo_webhook_events", webhook_event_id=evt_id, paymongo_event_id=payload["data"]["id"],
                event_type="checkout_session.payment.paid", payment_id=pay["payment_id"],
                payload=json.dumps(payload, separators=(",", ":")), signature_valid=1, processing_status="PROCESSED",
                received_at=when, processed_at=when + dt.timedelta(seconds=2))


def progress(o, d, final, t_place):
    """Move an order through the statuses up to `final`."""
    oid_ = o["order_id"]
    frozen = sum(it["from_frozen_qty"] for it in o["_items"])
    prep_start = t_place + dt.timedelta(minutes=random.randint(2, 6))
    kitchen = who(d, 3 if any(it["product_id"] not in MTO for it in o["_items"]) else 1, (1, 6))
    staff_p = who(d, 2) if o["order_channel"] != "ONLINE" else who(d, 6, (2, 1))
    push_hist(oid_, "PREPARING", staff_p, prep_start)
    if final == "PREPARING":
        o["status_id"] = ST["PREPARING"]
        return
    ready = prep_start + dt.timedelta(minutes=random.randint(5, 14) + (P[o["_items"][0]["product_id"]]["bake_minutes"] or 0 if frozen else 0))
    runner = who(d, 7, (6, 2))
    if o["order_type"] == "DELIVERY":
        row_ = next(x for x in data["order_deliveries"] if x["order_id"] == oid_)
        row_["runner_id"] = runner
        row_["dispatched_at"] = fmt(ready)
        push_hist(oid_, "READY", runner, ready, "Out for delivery")
    else:
        push_hist(oid_, "READY", kitchen, ready, "Ready for pickup" if o["order_type"] == "PICKUP" else "Ready to serve")
    if final == "READY":
        o["status_id"] = ST["READY"]
        return
    done = ready + dt.timedelta(minutes=random.randint(6, 22) if o["order_type"] == "DELIVERY" else random.randint(2, 15))
    if o["order_type"] == "DELIVERY":
        row_["delivered_at"] = fmt(done)
    pay = o["_pay"]
    if pay["payment_status"] != "PAID":
        if pay["payment_method"] == "CASH":
            pay["amount_tendered"] = money(next(x for x in [100, 200, 500, 1000, 2000, 5000] if x >= pay["amount"]))
            pay["change_given"] = money(pay["amount_tendered"] - pay["amount"])
        pay_paid(pay, o, done, runner if o["order_type"] == "DELIVERY" else who(d, 2))
    push_hist(oid_, "COMPLETED", runner if o["order_type"] == "DELIVERY" else staff_p, done,
              "Delivered" if o["order_type"] == "DELIVERY" else ("Picked up" if o["order_type"] == "PICKUP" else "Served"))
    o["completed_at"] = fmt(done)
    o["updated_at"] = fmt(done)
    o["status_id"] = ST["COMPLETED"]
    if final == "RATED" and o["customer_id"]:
        stars = random.choices([5, 4, 3, 2, 1], [62, 25, 8, 3, 2])[0]
        when = done + dt.timedelta(minutes=random.randint(10, 240))
        if when > NOW:
            when = NOW - dt.timedelta(minutes=2)
        row("order_ratings", order_id=oid_, rating=stars, comment=random.choice(RATING_COMMENTS[stars]),
            show_on_home=1 if stars >= 4 else 0, rated_at=when)
        push_hist(oid_, "RATED", o["customer_id"], when, f"{stars} stars")
        o["status_id"] = ST["RATED"]
        o["updated_at"] = fmt(when)


def cancel(o, d, when, by, reason):
    oid_ = o["order_id"]
    for it in o["_items"]:
        for m in [m for m in data["inventory_movements"] if m["order_item_id"] == it["order_item_id"] and m["movement_type"] == "SOLD"]:
            b = BATCH[m["batch_id"]]
            if b["expires_at"] > fmt(when):
                move(m["batch_id"], "RETURNED", -m["quantity_change"], when, by, it["order_item_id"], "Order cancelled")
    o["status_id"] = ST["CANCELLED"]
    o["cancelled_at"] = fmt(when)
    o["cancelled_by"] = by
    o["cancel_reason"] = reason
    o["updated_at"] = fmt(when)
    pay = o["_pay"]
    if pay["payment_status"] == "PAID":
        pay["payment_status"] = "REFUNDED"
        pay["updated_at"] = fmt(when)
        o["payment_status"] = "REFUNDED"
    elif pay["payment_status"] == "PENDING":
        pay["payment_status"] = "EXPIRED" if pay["payment_method"] == "PAYMONGO" else "FAILED"
        pay["failure_reason"] = "Order cancelled"
        pay["updated_at"] = fmt(when)
    push_hist(oid_, "CANCELLED", by, when, reason)


def order_times(d):
    base = int(26 * DAY_FACTOR[d.weekday()] * random.uniform(0.9, 1.15))
    times = []
    for _ in range(base):
        h = random.choices(range(7, 19), [6, 9, 8, 7, 12, 10, 6, 7, 8, 6, 4, 3])[0]
        times.append(at(d, h, random.randint(0, 59)))
    return sorted(times)


for d in DAYS:
    morning(d)
    if d == TODAY:
        break
    for t in order_times(d):
        o = place(t, d)
        if not o:
            continue
        if random.random() < 0.03:
            by = o["customer_id"] if (o["customer_id"] and random.random() < 0.5) else who(d, 2)
            reason = "Changed my mind" if by == o["customer_id"] else random.choice(["Customer didn't pick up", "Out of the filling", "Duplicate order"])
            cancel(o, d, t + dt.timedelta(minutes=random.randint(2, 6)), by, reason)
            continue
        rated = o["customer_id"] and random.random() < 0.42
        progress(o, d, "RATED" if rated else "COMPLETED", dt.datetime.fromisoformat(o["placed_at"]))
    # evening: nothing else; leftovers expire the next morning

# ───────── today: a busy morning up to 10:40 ─────────
today_times = sorted([at(TODAY, 7, m) for m in (4, 18, 31, 47)] + [at(TODAY, 8, m) for m in (2, 15, 26, 40, 53)] +
                     [at(TODAY, 9, m) for m in (6, 14, 25, 37, 48, 58)] + [at(TODAY, 10, m) for m in (6, 15, 22, 29)])
SCRIPT = {  # index in today's orders -> overrides
    0: dict(final="RATED"), 1: dict(final="COMPLETED"), 2: dict(final="COMPLETED", channel="ONLINE", customer=13, type="PICKUP",
          lines=[dict(pid=1, qty=2, size=None, addons=[], note=None), dict(pid=35, qty=1, size=SIZES[35][0], addons=[A[2], A[3]], note=None)]),
    3: dict(final="COMPLETED"), 4: dict(final="RATED"), 5: dict(final="COMPLETED"), 6: dict(final="COMPLETED"),
    7: dict(final="CANCEL"), 8: dict(final="COMPLETED"), 9: dict(final="COMPLETED"),
    10: dict(final="READY", channel="ONLINE", customer=15, type="DELIVERY", area="LRN"),
    11: dict(final="READY", channel="WALK_IN", type="PICKUP"),
    12: dict(final="READY", channel="ONLINE", customer=18, type="DELIVERY", area="MAP", method="PAYMONGO"),
    13: dict(final="PREPARING", channel="ONLINE", customer=13, type="DELIVERY", area="LRN", method="PAYMONGO",
             note="I'm in the conference room until 11",
             lines=[dict(pid=2, qty=2, size=None, addons=[], note=None), dict(pid=34, qty=1, size=SIZES[34][1], addons=[A[1], A[4]], note=None),
                    dict(pid=14, qty=1, size=None, addons=[], note=None)]),
    14: dict(final="PREPARING", channel="PHONE", type="DELIVERY", area="MAP"),
    15: dict(final="PREPARING", channel="WALK_IN", type="DINE_IN"),
    16: dict(final="PLACED", channel="ONLINE", customer=14, type="PICKUP", method="CASH",
             lines=[dict(pid=31, qty=2, size=None, addons=[], note=None), dict(pid=36, qty=2, size=SIZES[36][0], addons=[A[2], A[3]], note=None)]),
    17: dict(final="PLACED", channel="ONLINE", customer=22, type="DELIVERY", area="LRN"),
    18: dict(final="PLACED", channel="WALK_IN", type="DINE_IN"),
    19: dict(final="AWAITING", channel="ONLINE", customer=16, type="DELIVERY", area="LRN", method="PAYMONGO", awaiting=True),
}
TODAY_ORDERS = {}
for i, t in enumerate(today_times):
    spec = SCRIPT.get(i, dict(final="COMPLETED"))
    o = place(t, TODAY, spec)
    if not o:
        spec = dict(spec)
        spec.pop("lines", None)
        o = place(t, TODAY, spec)
    if not o:
        continue
    TODAY_ORDERS[i] = o
    f = spec["final"]
    if f == "AWAITING":
        continue
    if f == "CANCEL":
        cancel(o, TODAY, t + dt.timedelta(minutes=3), o["customer_id"] or who(TODAY, 2), "Changed my mind" if o["customer_id"] else "Customer left")
        continue
    if f != "PLACED":
        progress(o, TODAY, f, t)

# Staff switched the empanada off this morning (filling ran out) even though there is frozen stock.
P[30]["is_available"] = 0
P[30]["updated_at"] = fmt(at(TODAY, 7, 5))

# ───────── chats ─────────
READS = {}


def staff_on(d):
    return list({u for st in ON_DUTY[d] for u in ON_DUTY[d][st]}) or [8]


for o in ORDERS:
    if not o["customer_id"] or not o["placed_at"]:
        continue
    d = dt.date.fromisoformat(o["placed_at"][:10])
    if d < TODAY - dt.timedelta(days=6):
        continue
    is_today = d == TODAY
    if not is_today and random.random() > 0.22:
        continue
    t = dt.datetime.fromisoformat(o["placed_at"]) + dt.timedelta(minutes=random.randint(1, 4))
    if t > NOW:
        continue
    fn = U[o["customer_id"]]["first_name"]
    crew = random.sample(staff_on(d), min(2, len(staff_on(d))))
    last_c = last_s = None
    n = random.randint(2, 5) if not is_today else random.randint(2, 4)
    turns = [("STAFF", crew[0]), ("CUSTOMER", o["customer_id"]), ("STAFF", crew[-1]), ("CUSTOMER", o["customer_id"]), ("STAFF", crew[0])]
    convo = turns[:n]
    for side, sender in convo:
        body = random.choice(CHAT_STAFF).format(fn=fn) if side == "STAFF" else random.choice(CHAT_CUSTOMER)
        if t > NOW:
            break
        mid = chat(o["order_id"], sender, side, body, t)
        if side == "STAFF":
            last_s = mid
        else:
            last_c = mid
        t += dt.timedelta(minutes=random.randint(1, 6))
    o["_chat"] = (crew, last_c, last_s)

# A scripted thread on Andrea's live order: two scholars and Andrea, the last message unread by her
live = TODAY_ORDERS[13]
lt = dt.datetime.fromisoformat(live["placed_at"])
for m in [m for m in data["order_messages"] if m["order_id"] == live["order_id"]]:
    data["order_messages"].remove(m)
c1 = chat(live["order_id"], 8, "STAFF", "Hi Andrea! Princess here. We got your order and the pain au chocolat is going into the oven now.", lt + dt.timedelta(minutes=3))
c2 = chat(live["order_id"], 13, "CUSTOMER", "Thank you! I'm in the conference room on the 3rd floor until 11, please bring it there.", lt + dt.timedelta(minutes=5))
c3 = chat(live["order_id"], 10, "STAFF", "Noted, I'm Jenny, your runner today. I'll head to the conference room once it's packed.", lt + dt.timedelta(minutes=7))
live["_chat"] = ([8, 10], c2, c3)

for o in ORDERS:
    if "_chat" not in o:
        continue
    crew, last_c, last_s = o["_chat"]
    msgs = [m for m in data["order_messages"] if m["order_id"] == o["order_id"]]
    last = msgs[-1]["message_id"]
    unread_for_customer = o is live or (o["placed_at"] >= fmt(at(TODAY, 0)) and msgs[-1]["sender_side"] == "STAFF" and random.random() < 0.5)
    row("order_message_reads", order_id=o["order_id"], user_id=o["customer_id"],
        last_read_message_id=(last_c if unread_for_customer else last), read_at=msgs[-1]["sent_at"])
    for s in crew:
        row("order_message_reads", order_id=o["order_id"], user_id=s, last_read_message_id=last, read_at=msgs[-1]["sent_at"])

# ───────── notifications for customers (last three days) ─────────
STATUS_TEXT = {"PLACED": ("Order placed", "We got {n}. The scholars will start on it soon."),
               "PREPARING": ("Preparing your order", "{n} is being prepared."),
               "READY": ("On its way", "{n} is out for delivery."), "COMPLETED": ("Order complete", "Enjoy! You can rate {n} now.")}
O_BY_ID = {x["order_id"]: x for x in ORDERS}
for h in data["order_status_history"]:
    o = O_BY_ID.get(h["order_id"])
    if not o or not o["customer_id"] or h["changed_at"] < fmt(TODAY - dt.timedelta(days=2)):
        continue
    code = OSTAT[h["status_id"] - 1][1]
    if code not in STATUS_TEXT:
        continue
    title, msg = STATUS_TEXT[code]
    if code == "READY" and o["order_type"] != "DELIVERY":
        title, msg = "Ready for pickup" if o["order_type"] == "PICKUP" else "Ready to serve", "{n} is ready at the counter."
    notify(o["customer_id"], o["order_id"], title, msg.format(n=o["order_number"]), dt.datetime.fromisoformat(h["changed_at"]),
           read=h["changed_at"] < fmt(at(TODAY, 0)) or o["customer_id"] != 13)

# ───────── stock written back to the batches ─────────
for bid, b in BATCH.items():
    b["quantity_on_hand"] = on_hand[bid]
for o in ORDERS:
    for k in [k for k in o if k.startswith("_")]:
        del o[k]

# ───────────────────────── home page builder ─────────────────────────
SECTIONS = [  # type, template, heading, sub, body, image, settings, order, visible, archived
    ("CAROUSEL", "full-bleed", None, None, None, None, {"autoplay": True, "show_dots": True}, 1, 1, None),
    ("FEATURED", "grid-4", "Featured this week", "Picked by the scholars from today's bake", None, None, {"count": 4}, 2, 1, None),
    ("MENU", "tabs", "The full menu", "Live from the counter: what's ready now, what takes a little longer and what's sold out", None, None, {}, 3, 1, None),
    ("ABOUT", "split-image", "A café run by scholars",
     "Training the next generation of bakers and baristas",
     "Passion is the training café of the La Rose Noire Foundation. Every croissant, éclair and latte is made by scholars "
     "learning the craft from La Rose Noire's pastry chefs and trainers.\n\nWhen you order from Passion you're paying for "
     "their training: ingredients, uniforms and a place at the counter where they learn to serve real customers.",
     "assets/images/passion-facility.jpg", {"stats": [["9", "scholars in Batch 2026-B"], ["64", "items on the menu"], ["6", "months of training"]]}, 4, 1, None),
    ("EVENTS", "cards", "Coming up", "Workshops, bake sales and holiday pre-orders", None, None, {}, 5, 1, None),
    ("REVIEWS", "quotes", "What customers say", "From rated orders", None, None, {"min_rating": 4, "count": 3}, 6, 1, None),
    ("VISIT", "hours-map", "Visit Passion", "Inside the La Rose Noire compound, Pampanga", None, None, {}, 7, 1, None),
    ("GALLERY", "mosaic", "From the counter", None, None, None, {}, 8, 1, dt.datetime(2026, 11, 15, 14, 2)),
]
for i_, (typ, tpl, hd, sub, body, img, settings, order, vis, arch) in enumerate(SECTIONS, start=1):
    row("site_sections", section_id=i_, section_type=typ, template_code=tpl, heading=hd, subheading=sub, body=body,
        image_path=img, settings_json=json.dumps(settings, ensure_ascii=False) if settings else None, display_order=order,
        is_visible=vis, updated_by=2, created_at=dt.datetime(2026, 10, 1, 9, 0) + dt.timedelta(minutes=i_),
        updated_at=dt.datetime(2026, 11, 20, 15, 30) if typ in ("FEATURED", "EVENTS") else None, archived_at=arch)
SLIDES = [  # type, heading, body, media, video_url, product, animation, pos, overlay, buttons
    ("VIDEO", "Baked by scholars, every morning", "Croissants, éclairs and espresso from the La Rose Noire Foundation's training café.",
     "assets/media/passion-reel.mp4", None, None, "FADE", "LEFT", "DARK",
     [("Order online", "pages/customer/order.php", "PRIMARY"), ("See the menu", "#menu", "LIGHT")]),
    ("PRODUCT", "New: Le Dôme mango & passion fruit", "A mango and passion fruit mousse dome on a crisp base. Only 3 left today.",
     None, None, 13, "ZOOM", "LEFT", "LIGHT", [("Order it now", "pages/customer/order.php#p13", "PRIMARY")]),
    ("IMAGE", "Inside La Rose Noire, Pampanga", "Order from your desk and a runner brings it to your building and room.",
     "assets/images/passion-facility.jpg", None, None, "KEN_BURNS", "CENTER", "DARK",
     [("How delivery works", "#visit", "LIGHT")]),
]
bt = 0
for i_, (typ, hd, body, media, vurl, pid, anim, pos, ov, buttons) in enumerate(SLIDES, start=1):
    row("carousel_slides", slide_id=i_, slide_type=typ, heading=hd, body=body, media_path=media, video_url=vurl, product_id=pid,
        animation=anim, text_position=pos, overlay=ov, duration_seconds=7 if typ == "VIDEO" else 6, display_order=i_, is_visible=1,
        created_at=dt.datetime(2026, 11, 2, 9, 0) + dt.timedelta(minutes=i_), updated_at=None, archived_at=None)
    for j, (label, link, style) in enumerate(buttons, start=1):
        bt += 1
        row("carousel_slide_buttons", button_id=bt, slide_id=i_, label=label, link_url=link, button_style=style, sort_order=j)
row("carousel_slides", slide_id=4, slide_type="IMAGE", heading="Halloween macaron box", body="Gone for the year. Archived, not deleted.",
    media_path="assets/images/products/Orange-and-Chocolate.webp", video_url=None, product_id=None, animation="SLIDE",
    text_position="LEFT", overlay="DARK", duration_seconds=6, display_order=4, is_visible=0,
    created_at=dt.datetime(2026, 10, 20, 9, 0), updated_at=None, archived_at=dt.datetime(2026, 11, 2, 8, 50))
EVENTS = [
    ("Christmas pre-orders: bûche de Noël", "Reserve a chocolate log, a viennoiserie box or a macaron tower for the holidays. Pick up from 20 to 24 December.",
     "assets/images/products/Raspbery.webp", at(dt.date(2026, 12, 1), 7), at(dt.date(2026, 12, 20), 19), "Passion café counter", "Pre-order", "pages/customer/order.php"),
    ("Latte art workshop with the barista scholars", "Two hours at the bar: milk texture, hearts and rosettas. Coffee and a croissant included.",
     "uploads/event-latte-art.jpg", at(dt.date(2026, 12, 6), 14), at(dt.date(2026, 12, 6), 16), "Passion Building, classroom", None, None),
    ("Batch 2026-B graduation bake sale", "The graduating scholars bake their final menu. Every peso goes to the next batch's training.",
     "assets/images/products/Passion-Croissants.webp", at(dt.date(2027, 1, 29), 9), at(dt.date(2027, 1, 29), 17), "Passion Building lobby", None, None),
]
for i_, (title, desc, img, s, e, venue, bl, blink) in enumerate(EVENTS, start=1):
    row("site_events", event_id=i_, title=title, description=desc, image_path=img, starts_at=s, ends_at=e, venue=venue,
        button_label=bl, button_link=blink, is_visible=1, created_at=dt.datetime(2026, 11, 18, 10, 0) + dt.timedelta(minutes=i_),
        updated_at=None, archived_at=None)
GALLERY = [("assets/images/passion-facility.jpg", "The La Rose Noire compound"), ("assets/images/products/Passion-Croissants.webp", "Morning croissants"),
           ("assets/images/products/Le-Dome-Mango-and-Passion-Fruit.webp", "Le Dôme"), ("assets/images/products/Large-Galaxy.webp", "Galaxy domes"),
           ("assets/images/products/Raspberry.webp", "Raspberry éclairs"), ("assets/images/products/Cinnamon-Snail.webp", "Hazelnut snails")]
for i_, (img, cap) in enumerate(GALLERY, start=1):
    row("gallery_photos", photo_id=i_, image_path=img, caption=cap, display_order=i_, created_at=dt.datetime(2026, 10, 1, 9, 0), archived_at=None)

# ───────────────────────── settings ─────────────────────────
SETTINGS = [
    ("cafe_name", "La Rose Noire Passion", "Name shown in the header and footer"),
    ("cafe_tagline", "The training café of the La Rose Noire Foundation", "Line under the name in the footer"),
    ("cafe_address", "LRN 1, La Rose Noire compound, Pampanga", "Address shown in the footer and Visit section"),
    ("cafe_building", "LRN1", "Building code of the café, highlighted on the Visit map"),
    ("cafe_phone", "0917 555 0100", "Phone for orders and questions"),
    ("cafe_email", "passion@lrn-passion.test", "E-mail shown in the footer"),
    ("cafe_hours", "Mon–Sun|07:00|19:00", "Opening days and hours (days|open|close)"),
    ("cafe_lat", "15.0286", "Café location latitude (Visit section, delivery map center)"),
    ("cafe_lng", "120.6898", "Café location longitude"),
    ("social_facebook", "https://www.facebook.com/", "Facebook page link"),
    ("social_instagram", "https://www.instagram.com/", "Instagram link"),
    ("delivery_fee_outside", "49", "Delivery fee for addresses in Pampanga outside La Rose Noire (₱)"),
    ("delivery_fee_lrn", "0", "Delivery fee inside the La Rose Noire compound (₱)"),
    ("delivery_min_outside", "250", "Minimum order for deliveries outside La Rose Noire (₱)"),
    ("delivery_outside_enabled", "1", "1 = customers can pin an address anywhere in Pampanga"),
    ("delivery_lrn_enabled", "1", "1 = customers can choose a room inside La Rose Noire"),
    ("online_payment_enabled", "1", "1 = PayMongo online payment is offered"),
    ("order_prefix", "PSN", "Prefix of order numbers"),
]
for k, v, ds in SETTINGS:
    row("system_settings", setting_key=k, setting_value=v, description=ds, updated_by=2,
        updated_at=dt.datetime(2026, 11, 20, 15, 0) if k.startswith("delivery") else dt.datetime(2026, 10, 1, 9, 0))

# ───────────────────────── audit log ─────────────────────────
audit = []


def log(action, uid, when, module, table, rec, desc, old=None, new=None):
    audit.append(dict(user_id=uid, action=action, module=module, table_name=table, record_id=None if rec is None else str(rec),
                      description=desc, old_values=json.dumps(old, ensure_ascii=False) if old else None,
                      new_values=json.dumps(new, ensure_ascii=False) if new else None,
                      ip_address="192.168.10." + str(random.randint(20, 90)), user_agent="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131",
                      created_at=fmt(when)))


for d in DAYS[-7:]:
    for uid in (2, 3, 4):
        if random.random() < 0.8:
            log("LOGIN", uid, at(d, 7, random.randint(30, 59)), "Account", "users", uid, f"{uname(uid)} signed in")
for g in data["duty_grades"][-25:]:
    a = next(x for x in data["duty_assignments"] if x["assignment_id"] == g["assignment_id"])
    log("GRADE", g["graded_by"], dt.datetime.fromisoformat(g["graded_at"]), "Schedule", "duty_grades", g["grade_id"],
        f"Graded {uname(a['staff_id'])} {g['grade']}/100 for {dt.date.fromisoformat(a['duty_date']):%a %b %-d}", new={"grade": g["grade"]})
log("UPDATE", 2, dt.datetime(2026, 11, 20, 15, 0), "Settings", "system_settings", "delivery_fee_outside",
    "Changed the delivery fee outside La Rose Noire to ₱49", old={"setting_value": "40"}, new={"setting_value": "49"})
log("ARCHIVE", 2, dt.datetime(2026, 11, 15, 14, 2), "Home page", "site_sections", 8, "Removed the Gallery section from the home page (archived)",
    old={"archived_at": None}, new={"archived_at": "2026-11-15 14:02:00"})
log("UPDATE", 2, dt.datetime(2026, 11, 20, 15, 30), "Home page", "site_sections", 2, "Featured section now uses the 4-product grid",
    old={"template_code": "trio"}, new={"template_code": "grid-4"})
log("CREATE", 2, dt.datetime(2026, 11, 18, 10, 1), "Home page", "site_events", 1, "Added the event Christmas pre-orders: bûche de Noël")
log("CREATE", 2, dt.datetime(2026, 11, 21, 14, 12), "Menu", "products", 18, "Added Salted caramel cheesecake to Pastries & desserts")
log("ARCHIVE", 2, dt.datetime(2026, 11, 19, 9, 20), "Menu", "categories", 10, "Archived the Cookies & bars category",
    old={"archived_at": None}, new={"archived_at": "2026-11-19 09:20:00"})
log("UPDATE", 8, at(TODAY, 7, 5), "Menu", "products", 30, "Switched Chicken empanada off for today (filling ran out)",
    old={"is_available": 1}, new={"is_available": 0})
log("CREATE", 3, dt.datetime(2026, 8, 1, 9, 0), "Users", "users", 6, "Created the Staff account of Kristine Mae Villanueva")
log("UPDATE", 3, dt.datetime(2026, 8, 1, 9, 0), "Users", "user_roles", 5, "Gave Angelo Bautista the Staff role (kept Customer)")
log("ARCHIVE", 1, dt.datetime(2026, 10, 1, 10, 5), "Users", "users", 20, "Archived the account of Jomar Pineda (asked to close it)",
    old={"archived_at": None}, new={"archived_at": "2026-10-01 10:05:00"})
for o in ORDERS[-30:]:
    if o["order_channel"] == "WALK_IN" and o["placed_at"]:
        log("CREATE", o["taken_by"], dt.datetime.fromisoformat(o["placed_at"]), "POS", "orders", o["order_id"],
            f"POS order {o['order_number']} rung up: ₱{money(o['total_amount']):,.2f}")
audit.sort(key=lambda r: r["created_at"])
for i, a in enumerate(audit, start=1):
    row("audit_logs", audit_id=i, **a)

# ───────────────────────── the supervisor ─────────────────────────
# Added last, so every row generated above (and the random choices behind it) stays the same. Teresa runs the café day
# to day; the older admin accounts only set Passion up (stations, users, settings, activity log).
SUPERVISOR_ID = max(U) + 1
U[SUPERVISOR_ID] = row("users", user_id=SUPERVISOR_ID, first_name="Teresa", last_name="Valdez", email="supervisor@passion.test",
                       contact_number="0917 555 0105", password_hash=PWD, account_status="ACTIVE", created_by=1,
                       last_login_at=NOW - dt.timedelta(hours=2), created_at=dt.datetime(2026, 11, 2, 9, 0), updated_at=None, archived_at=None)
row("user_roles", user_id=SUPERVISOR_ID, role_id=SUPERVISOR, assigned_by=1, assigned_at=dt.datetime(2026, 11, 2, 9, 0), archived_at=None)

# ───────────────────────── ingredients and recipes (made-to-order drinks) ─────────────────────────
# Added last, like the supervisor, so every row above stays the same. The supervisor restocked everything this
# morning; drinks sell out when a key ingredient runs out. Milk is carried by the Milk choice (fresh, oat or soy), so
# a drink's own recipe only lists beans, cups and syrups and an oat-milk latte doesn't use up fresh milk too.
INGREDIENTS = [  # id, name, unit, stock now, low below
    (1, "Espresso beans", "g", 2400, 500), (2, "Fresh milk", "ml", 9000, 2000), (3, "Oat milk", "ml", 2000, 1000),
    (4, "Soy milk", "ml", 1500, 1000), (5, "Condensed milk", "ml", 800, 300), (6, "Chocolate sauce", "ml", 1200, 300),
    (7, "Caramel sauce", "ml", 600, 200), (8, "Vanilla syrup", "ml", 700, 200), (9, "Matcha powder", "g", 300, 100),
    (10, "Strawberry compote", "ml", 900, 300), (11, "Calamansi", "g", 1500, 500), (12, "Brewed iced tea", "ml", 6000, 1500),
    (13, "12 oz cups", "pcs", 180, 40), (14, "16 oz cups", "pcs", 14, 30), (15, "Whipped cream", "ml", 500, 150),
]
RESTOCKED = dt.datetime(TODAY.year, TODAY.month, TODAY.day, 7, 30)
for i_, (iid, name, unit, qty, low) in enumerate(INGREDIENTS):
    row("ingredients", ingredient_id=iid, ingredient_name=name, unit=unit, stock_on_hand=money(qty), low_stock_level=money(low),
        sort_order=i_ + 1, created_at=dt.datetime(2026, 11, 2, 9, 0), updated_at=RESTOCKED, archived_at=None)
    row("ingredient_movements", ingredient_movement_id=iid, ingredient_id=iid, movement_type="RESTOCK", quantity_change=money(qty),
        stock_after=money(qty), order_item_id=None, performed_by=SUPERVISOR_ID, remarks="Morning delivery", moved_at=RESTOCKED)
CUP = {"12 oz": 13, "16 oz": 14}
RECIPES = {  # product: [(ingredient, amount)] for every size; each sized drink also takes its own cup
    33: [(1, 18)], 34: [(1, 18)], 35: [(1, 18), (5, 30)], 36: [(1, 18), (8, 15), (7, 15)], 37: [(1, 18), (6, 30)],
    38: [(9, 6)], 39: [(10, 60)], 40: [(6, 45)], 41: [(11, 80)], 42: [(12, 300)],
}
for pid, lines in RECIPES.items():
    for iid, qty in lines:
        row("product_ingredients", product_id=pid, size_id=None, ingredient_id=iid, quantity=money(qty), archived_at=None)
    for s_ in SIZES.get(pid, []):
        row("product_ingredients", product_id=pid, size_id=s_["size_id"], ingredient_id=CUP[s_["size_name"]], quantity=money(1), archived_at=None)
ADDON_USES = {3: (2, 200), 4: (3, 200), 5: (4, 200), 9: (1, 18), 10: (8, 15), 11: (7, 15), 12: (15, 30)}
for aid_, a_ in A.items():
    iid, qty = ADDON_USES.get(aid_, (None, None))
    a_["ingredient_id"] = iid
    a_["ingredient_quantity"] = money(qty) if qty else None

# the rice bowl is cooked in the morning and counted like a batch (it goes off in 4 hours), not made to order
P[32].update(stock_mode="BATCHES", ready_shelf_hours=4, low_stock_level=5, frozen_shelf_days=None, bake_minutes=None,
             description="Cured beef, garlic rice and a fried egg, cooked fresh each morning.")
COOKED = dt.datetime(TODAY.year, TODAY.month, TODAY.day, 10, 0)
tapa = batch(32, "READY", 20, COOKED, who_=SUPERVISOR_ID, note="Morning cook")
move(tapa, "PRODUCED", 20, COOKED, who_=SUPERVISOR_ID)
BATCH[tapa]["quantity_on_hand"] = on_hand[tapa]

# ───────────────────────── output ─────────────────────────
from model import T as MODEL

out = {"generated_for": TODAY.isoformat(), "now": fmt(NOW), "tables": {}}
for name, t in MODEL.items():
    cols = [c.name for c in t.cols]
    rows = data.get(name, [])
    for r_ in rows:
        extra = set(r_) - set(cols)
        assert not extra, (name, extra)
    out["tables"][name] = [{c: r_.get(c) for c in cols} for r_ in rows]

if __name__ == "__main__":
    import sys
    path = sys.argv[1] if len(sys.argv) > 1 else "out/mock-db.json"
    with open(path, "w", encoding="utf-8") as f:
        json.dump(out, f, ensure_ascii=False, separators=(",", ":"))
    for k, v in out["tables"].items():
        print(f"{k:28s} {len(v):6d}")
    print("availability now:", {k: sum(1 for p in PRODUCTS if availability(p[0], NOW) == k) for k in ("AVAILABLE", "TAKES_LONGER", "UNAVAILABLE")})
