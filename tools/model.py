"""
LRN Passion — single source of truth for the database model.
Everything (ERD, schema.sql, seed.sql, data dictionary, mock JSON) is generated from this file.
Naming: snake_case, plural table names, <singular>_id keys.
Nothing is ever deleted: rows that can be removed carry archived_at instead.
"""
from collections import OrderedDict

MODULES = OrderedDict([
    ("access",     {"name": "Users & access",            "color": "#C8336B"}),
    ("foundation", {"name": "Scholars & schedule",       "color": "#6E3F8F"}),
    ("catalog",    {"name": "Menu",                      "color": "#9A5B1E"}),
    ("inventory",  {"name": "Inventory batches",         "color": "#2F6E80"}),
    ("orders",     {"name": "Orders, payments & chat",   "color": "#2A1019"}),
    ("delivery",   {"name": "Delivery & compound map",   "color": "#3F7A4E"}),
    ("website",    {"name": "Home page builder",         "color": "#B5562F"}),
    ("system",     {"name": "System & audit",            "color": "#5E5A5C"}),
])


class Col:
    def __init__(self, name, type_, pk=False, identity=False, null=False, unique=False,
                 fk=None, card=None, default=None, check=None, desc=""):
        self.name, self.type = name, type_
        self.pk, self.identity, self.null, self.unique = pk, identity, null, unique
        self.fk = fk            # ("table", "column")
        self.card = card        # child-side cardinality override: "1..*" | "0..*" | "0..1"
        self.default, self.check, self.desc = default, check, desc


class Table:
    def __init__(self, name, module, desc, cols, uniques=(), checks=(), indexes=()):
        self.name, self.module, self.desc = name, module, desc
        self.cols = cols
        self.uniques = list(uniques)   # list of tuples of column names (composite unique)
        self.checks = list(checks)     # list of (name_suffix, expression)
        self.indexes = list(indexes)   # extra non-FK indexes: (cols tuple, filtered where or None, unique bool)

    @property
    def pk_cols(self):
        return [c.name for c in self.cols if c.pk]

    def col(self, name):
        return next(c for c in self.cols if c.name == name)


def ID(name, desc="Primary key", big=False):
    return Col(name, "BIGINT" if big else "INT", pk=True, identity=True, desc=desc)


def CREATED(desc="When the row was created"):
    return Col("created_at", "DATETIME2(0)", default="SYSDATETIME()", desc=desc)


def UPDATED(desc="When the row was last changed"):
    return Col("updated_at", "DATETIME2(0)", null=True, desc=desc)


def ARCHIVED(desc="When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it"):
    return Col("archived_at", "DATETIME2(0)", null=True, desc=desc)


# Tables an admin can both archive (restorable from Manage → Archive) and delete (hidden for good, kept as a record).
ARCHIVE_AND_DELETE = ("users", "categories", "products", "addon_groups", "site_sections", "carousel_slides",
                      "site_events", "gallery_photos", "inventory_batches", "stations", "ingredients")


def ARCHIVED_RESTORABLE():
    return Col("archived_at", "DATETIME2(0)", null=True,
               desc="When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive")


def DELETED():
    return Col("deleted_at", "DATETIME2(0)", null=True,
               desc="When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record")


def enum(*values):
    return list(values)


# Physical table names in SQL Server: <system>_<data name>, e.g. lrnpassion_products.
# The app and the mock data use the short names; everything written for MSSQL uses table_name().
TABLE_PREFIX = "lrnpassion_"


def table_name(name):
    return TABLE_PREFIX + name


T = OrderedDict()


def add(t):
    T[t.name] = t


# ───────────────────────────── Users & access ─────────────────────────────
add(Table("users", "access",
    "Every person with an account. Customers sign up themselves; admins create Staff, Supervisor and Admin accounts. "
    "One account can hold several roles (user_roles).",
    [
        ID("user_id"),
        Col("first_name", "NVARCHAR(50)", desc="Given name"),
        Col("last_name", "NVARCHAR(50)", desc="Family name"),
        Col("email", "NVARCHAR(150)", unique=True, desc="Login e-mail, unique"),
        Col("contact_number", "NVARCHAR(20)", null=True, desc="Mobile number for order updates and deliveries"),
        Col("password_hash", "NVARCHAR(255)", desc="password_hash() output, never the plain password"),
        Col("account_status", "NVARCHAR(20)", default="'ACTIVE'",
            check=enum("ACTIVE", "INACTIVE", "SUSPENDED"), desc="Whether the account can sign in"),
        Col("created_by", "INT", null=True, fk=("users", "user_id"),
            desc="Admin who created the account (NULL = the person signed up themselves)"),
        Col("last_login_at", "DATETIME2(0)", null=True, desc="Last successful sign-in"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("roles", "access",
    "The four roles: Customer, Staff, Supervisor (runs the café day to day: today, analytics, order history, inventory, "
    "schedule and grades, home page, menu) and Admin (stations, users, settings, activity log). The left-side "
    "navigation shows the pages of every role the user holds, and each page checks the role again on the server.",
    [
        ID("role_id"),
        Col("role_code", "NVARCHAR(20)", unique=True, check=enum("CUSTOMER", "STAFF", "ADMIN", "SUPERVISOR"),
            desc="Code the PHP page guards check"),
        Col("role_name", "NVARCHAR(50)", desc="Name shown on screen"),
        Col("description", "NVARCHAR(255)", null=True, desc="What the role can do"),
        CREATED(),
    ]))

add(Table("user_roles", "access",
    "Which roles each user holds (many-to-many). Roles stack: a scholar can be Staff and Customer, a trainer Staff and Supervisor.",
    [
        ID("user_role_id"),
        Col("user_id", "INT", fk=("users", "user_id"), desc="The user"),
        Col("role_id", "INT", fk=("roles", "role_id"), desc="The role given to the user"),
        Col("assigned_by", "INT", null=True, fk=("users", "user_id"), desc="Admin who gave the role (NULL = sign-up)"),
        Col("assigned_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When the role was given"),
        ARCHIVED("When the role was taken away (NULL = still held); giving it back adds a new row"),
    ],
    uniques=[("user_id", "role_id")]))

# ───────────────────────────── Scholars & schedule ─────────────────────────────
add(Table("scholar_batches", "foundation",
    "Intake batches of scholars that train together.",
    [
        ID("batch_id"),
        Col("batch_code", "NVARCHAR(30)", unique=True, desc="Short code, e.g. 2026-B"),
        Col("batch_name", "NVARCHAR(100)", desc="Display name"),
        Col("start_date", "DATE", desc="First day of training"),
        Col("end_date", "DATE", desc="Last day of training"),
        Col("batch_status", "NVARCHAR(20)", default="'UPCOMING'",
            check=enum("UPCOMING", "ONGOING", "GRADUATED"), desc="Where the batch is in its training"),
        CREATED(), ARCHIVED(),
    ],
    checks=[("dates", "end_date > start_date")]))

add(Table("scholars", "foundation",
    "Scholar details kept on a Staff account: foundation ID, batch and training dates.",
    [
        ID("scholar_id"),
        Col("user_id", "INT", unique=True, fk=("users", "user_id"), card="0..1",
            desc="Staff account of the scholar (one profile per user)"),
        Col("scholar_no", "NVARCHAR(30)", unique=True, desc="Foundation ID, e.g. SCH-2026B-004"),
        Col("batch_id", "INT", fk=("scholar_batches", "batch_id"), desc="Intake batch"),
        Col("training_start", "DATE", desc="Personal start date"),
        Col("training_end", "DATE", desc="Personal expected end date"),
        Col("training_status", "NVARCHAR(20)", default="'IN_TRAINING'",
            check=enum("IN_TRAINING", "ON_LEAVE", "GRADUATED", "DROPPED"), desc="Current training status"),
        Col("remarks", "NVARCHAR(500)", null=True, desc="Notes from the trainer (supervisor)"),
        CREATED(), UPDATED(), ARCHIVED(),
    ],
    checks=[("dates", "training_end > training_start")]))

add(Table("stations", "foundation",
    "Work stations a staff member can cover in a day (Barista bar, Cashier, Oven, Dine-in service, Runner…). "
    "Shown as the day's roles on the schedule. Admins add, edit, reorder, archive and delete them on Manage → Stations.",
    [
        ID("station_id"),
        Col("station_name", "NVARCHAR(60)", unique=True, desc="Station name"),
        Col("short_name", "NVARCHAR(12)", desc="Short label for small schedule cells"),
        Col("color_hex", "NVARCHAR(7)", desc="Chip color on the schedule"),
        Col("description", "NVARCHAR(255)", null=True, desc="What the station does"),
        Col("sort_order", "INT", default="0", desc="Order shown, and the order of the Automatic rotation"),
        ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("shifts", "foundation",
    "Shift templates used on the schedule.",
    [
        ID("shift_id"),
        Col("shift_name", "NVARCHAR(30)", unique=True, desc="Opening, Mid, Closing"),
        Col("start_time", "TIME(0)", desc="Shift start"),
        Col("end_time", "TIME(0)", desc="Shift end; the Rate button appears after this time"),
        ARCHIVED(),
    ],
    checks=[("times", "end_time > start_time")]))

add(Table("duty_assignments", "foundation",
    "One day on the schedule for one staff member: a shift with the stations they cover, or a day on leave. "
    "The stations are in duty_assignment_stations (one or more).",
    [
        ID("assignment_id"),
        Col("staff_id", "INT", fk=("users", "user_id"), desc="Staff member on the schedule (a scholar or a trainer who also works shifts)"),
        Col("duty_date", "DATE", desc="Day of the assignment"),
        Col("duty_type", "NVARCHAR(10)", default="'WORK'", check=enum("WORK", "LEAVE"),
            desc="WORK = on shift, LEAVE = on leave (no grade)"),
        Col("shift_id", "INT", null=True, fk=("shifts", "shift_id"), desc="Shift worked (NULL on leave, or for custom hours)"),
        Col("start_time", "TIME(0)", null=True, desc="Custom hours: start (only when no shift is picked)"),
        Col("end_time", "TIME(0)", null=True, desc="Custom hours: end (after start_time)"),
        Col("is_whole_day", "BIT", default="0",
            desc="1 = whole day: the café's opening to closing time on that date (start/end_time keep the hours when it was set)"),
        Col("notes", "NVARCHAR(255)", null=True, desc="Notes for the day or the leave reason"),
        Col("assigned_by", "INT", null=True, fk=("users", "user_id"), desc="Supervisor who made the assignment"),
        Col("is_automatic", "BIT", default="0",
            desc="1 = filled in by the day's Automatic option (next station in the rotation); 0 = set by hand"),
        CREATED(), UPDATED(), ARCHIVED(),
    ],
    uniques=[("staff_id", "duty_date")],
    checks=[("shift", "duty_type = 'LEAVE' OR shift_id IS NOT NULL OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time)")]))

add(Table("duty_assignment_stations", "foundation",
    "The stations a staff member covers on one day, e.g. Barista bar and Dine-in service (many-to-many).",
    [
        ID("assignment_station_id"),
        Col("assignment_id", "INT", fk=("duty_assignments", "assignment_id"), desc="The duty"),
        Col("station_id", "INT", fk=("stations", "station_id"), desc="A station covered that day"),
        ARCHIVED("When the station was taken off this duty (NULL = still covered); adding it back adds a new row"),
    ],
    uniques=[("assignment_id", "station_id")]))

add(Table("schedule_days", "foundation",
    "Days a supervisor set to Automatic on Schedule & grades: everyone's duty that day continues from their previous "
    "work day (same shift, next station in the rotation). Days not listed, or with is_automatic = 0, are set by hand.",
    [
        Col("duty_date", "DATE", pk=True, desc="The day"),
        Col("is_automatic", "BIT", default="1", desc="1 = Automatic is on for this day"),
        Col("updated_by", "INT", null=True, fk=("users", "user_id"), desc="Supervisor who last switched it"),
        Col("updated_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When it was last switched"),
    ]))

add(Table("duty_grades", "foundation",
    "The daily 0–100 grade a supervisor gives a staff member once their shift has ended. Days on leave are not graded.",
    [
        ID("grade_id"),
        Col("assignment_id", "INT", unique=True, fk=("duty_assignments", "assignment_id"), card="0..1",
            desc="The shift graded (one grade per shift)"),
        Col("grade", "TINYINT", desc="0 to 100"),
        Col("remarks", "NVARCHAR(500)", null=True, desc="Feedback for the scholar"),
        Col("graded_by", "INT", fk=("users", "user_id"), desc="Supervisor (trainer) who graded"),
        Col("graded_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When the grade was given"),
        UPDATED(),
    ],
    checks=[("grade", "grade BETWEEN 0 AND 100")]))

# ───────────────────────────── Menu ─────────────────────────────
add(Table("categories", "catalog",
    "Menu sections (Viennoiserie, Breads, Coffee…), in the order customers see them.",
    [
        ID("category_id"),
        Col("category_name", "NVARCHAR(60)", unique=True, desc="Category name"),
        Col("description", "NVARCHAR(255)", null=True, desc="Short description"),
        Col("display_order", "INT", default="0", desc="Order on the menu"),
        ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("products", "catalog",
    "Menu items. Baked and cooked goods are stocked in batches (frozen or ready) with expiry dates; "
    "drinks and cooked-to-order dishes are made to order. Availability comes from the stock.",
    [
        ID("product_id"),
        Col("category_id", "INT", fk=("categories", "category_id"), desc="Menu section"),
        Col("sku", "NVARCHAR(30)", unique=True, desc="Stock keeping code"),
        Col("product_name", "NVARCHAR(100)", desc="Name on the menu"),
        Col("description", "NVARCHAR(500)", null=True, desc="Menu description"),
        Col("base_price", "DECIMAL(10,2)", desc="Price before size and add-ons"),
        Col("image_path", "NVARCHAR(255)", null=True, desc="Product photo"),
        Col("stock_mode", "NVARCHAR(15)", default="'BATCHES'", check=enum("BATCHES", "MADE_TO_ORDER"),
            desc="BATCHES = sold from stocked batches; MADE_TO_ORDER = always made fresh (drinks)"),
        Col("frozen_shelf_days", "INT", null=True, desc="Days a frozen batch keeps"),
        Col("ready_shelf_hours", "INT", null=True, desc="Hours a ready (baked) batch stays sellable"),
        Col("bake_minutes", "INT", null=True,
            desc="Extra minutes when only frozen stock is left (shown as Takes longer)"),
        Col("low_stock_level", "INT", null=True, desc="Warn staff when ready pieces fall below this"),
        Col("is_available", "BIT", default="1",
            desc="Manual switch: 0 = off the menu today even if there is stock"),
        Col("display_order", "INT", default="0", desc="Order inside its category"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ],
    checks=[("price", "base_price >= 0")]))

add(Table("product_sizes", "catalog",
    "Sizes a product comes in, with the price difference from the base price.",
    [
        ID("size_id"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="Product"),
        Col("size_name", "NVARCHAR(30)", desc="e.g. 12 oz, 16 oz"),
        Col("price_adjustment", "DECIMAL(10,2)", default="0", desc="Added to base_price"),
        Col("is_default", "BIT", default="0", desc="Pre-selected size"),
        Col("sort_order", "INT", default="0", desc="Order shown"),
        ARCHIVED(),
    ],
    uniques=[("product_id", "size_name")]))

add(Table("addon_groups", "catalog",
    "Groups of options shown when ordering (Temperature, Milk, Sweetness, Extras…).",
    [
        ID("addon_group_id"),
        Col("group_name", "NVARCHAR(60)", unique=True, desc="Group name"),
        Col("selection_type", "NVARCHAR(10)", default="'SINGLE'", check=enum("SINGLE", "MULTIPLE"),
            desc="Pick one or pick several"),
        Col("is_required", "BIT", default="0", desc="Customer must choose an option"),
        Col("max_selections", "TINYINT", null=True, desc="Most options allowed for MULTIPLE groups"),
        Col("sort_order", "INT", default="0", desc="Order shown"),
        ARCHIVED_RESTORABLE(), DELETED(),
    ]))

# Defined before addons and the recipes, which point at it. Drawn with Inventory.
add(Table("ingredients", "inventory",
    "Key ingredients of made-to-order items (drinks): beans, milk, cups, syrups. Staff restock, count and write "
    "them off on Inventory; every order uses them up by its recipe. A made-to-order item with a recipe sells out "
    "when one of its ingredients runs out.",
    [
        ID("ingredient_id"),
        Col("ingredient_name", "NVARCHAR(60)", unique=True, desc="e.g. Espresso beans, Fresh milk, 12 oz cups"),
        Col("unit", "NVARCHAR(5)", check=enum("g", "ml", "pcs"), desc="How it is counted: grams, millilitres or pieces"),
        Col("stock_on_hand", "DECIMAL(12,2)", default="0", desc="How much is left now"),
        Col("low_stock_level", "DECIMAL(12,2)", null=True, desc="Warn staff when the stock drops under this (NULL = no warning)"),
        Col("sort_order", "INT", default="0", desc="Order shown"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ],
    checks=[("stock", "stock_on_hand >= 0")]))

add(Table("addons", "catalog",
    "Options inside an add-on group, each with its own price.",
    [
        ID("addon_id"),
        Col("addon_group_id", "INT", fk=("addon_groups", "addon_group_id"), card="1..*", desc="Group"),
        Col("addon_name", "NVARCHAR(60)", desc="e.g. Oat milk, Extra shot"),
        Col("price", "DECIMAL(10,2)", default="0", desc="Added per item"),
        Col("ingredient_id", "INT", null=True, fk=("ingredients", "ingredient_id"),
            desc="Ingredient this choice uses up, e.g. Extra shot uses espresso beans (NULL = none)"),
        Col("ingredient_quantity", "DECIMAL(10,2)", null=True, desc="How much of it one item with this choice uses"),
        Col("is_available", "BIT", default="1", desc="1 = can be chosen today"),
        Col("sort_order", "INT", default="0", desc="Order shown"),
        ARCHIVED(),
    ]))

add(Table("product_ingredients", "catalog",
    "Recipes: how much of each key ingredient one serving of a made-to-order item uses, for every size "
    "(size_id NULL) or for one size only (a 16 oz cup). An item's servings left = the smallest stock ÷ amount.",
    [
        ID("product_ingredient_id"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="Made-to-order product"),
        Col("size_id", "INT", null=True, fk=("product_sizes", "size_id"), desc="Only for this size (NULL = every size)"),
        Col("ingredient_id", "INT", fk=("ingredients", "ingredient_id"), desc="Ingredient used"),
        Col("quantity", "DECIMAL(10,2)", desc="Amount one serving uses, in the ingredient's unit"),
        ARCHIVED(),
    ],
    checks=[("qty", "quantity > 0")]))

add(Table("product_addon_groups", "catalog",
    "Which add-on groups apply to which products (many-to-many).",
    [
        ID("product_addon_group_id"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="Product"),
        Col("addon_group_id", "INT", fk=("addon_groups", "addon_group_id"), desc="Add-on group"),
        ARCHIVED("When the group was taken off the product (NULL = applies); adding it back adds a new row"),
    ],
    uniques=[("product_id", "addon_group_id")]))

add(Table("customer_favorites", "catalog",
    "Products a customer starred. They show first, in a Favorites group at the top of the menu. "
    "Un-starring archives the row; starring again adds a new row.",
    [
        ID("favorite_id"),
        Col("user_id", "INT", fk=("users", "user_id"), desc="The customer"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="The starred product"),
        CREATED("When it was starred"),
        ARCHIVED("When it was un-starred (NULL = still a favorite)"),
    ],
    uniques=[("user_id", "product_id")]))

# ───────────────────────────── Inventory batches ─────────────────────────────
add(Table("inventory_batches", "inventory",
    "A batch of one product with its own made and expiry dates. FROZEN batches wait in the freezer; "
    "baking some creates a READY batch linked to it. Ready stock = available, only frozen = takes longer, none = unavailable.",
    [
        ID("batch_id"),
        Col("batch_code", "NVARCHAR(40)", unique=True, desc="Label on the tray, e.g. B-261128-VIE-BCR-2"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="Product in the batch"),
        Col("batch_state", "NVARCHAR(10)", check=enum("FROZEN", "READY"),
            desc="FROZEN = in the freezer, READY = baked and sellable"),
        Col("parent_batch_id", "INT", null=True, fk=("inventory_batches", "batch_id"),
            desc="Frozen batch this ready batch was baked from (NULL = made fresh)"),
        Col("quantity_made", "INT", desc="Pieces when the batch was logged"),
        Col("quantity_on_hand", "INT", desc="Pieces left (sum of its movements)"),
        Col("made_at", "DATETIME2(0)", desc="When it was made, frozen or baked"),
        Col("expires_at", "DATETIME2(0)", desc="Sell or use by; expired pieces can't be sold"),
        Col("notes", "NVARCHAR(255)", null=True, desc="Notes"),
        Col("created_by", "INT", null=True, fk=("users", "user_id"), desc="Who logged the batch"),
        CREATED(), ARCHIVED("Not used for batches: a batch is deleted, not archived"), DELETED(),
    ],
    checks=[("made", "quantity_made > 0"), ("hand", "quantity_on_hand >= 0")],
    indexes=[(("product_id", "batch_state", "expires_at"), None, False)]))

add(Table("inventory_movements", "inventory",
    "Every change to a batch: produced, baked out of the freezer, baked into a ready batch, sold, "
    "returned from a cancelled order, wasted, expired or adjusted.",
    [
        ID("movement_id", big=True),
        Col("batch_id", "INT", fk=("inventory_batches", "batch_id"), card="1..*", desc="Batch changed"),
        Col("movement_type", "NVARCHAR(12)",
            check=enum("PRODUCED", "BAKED_OUT", "BAKED_IN", "SOLD", "RETURNED", "WASTED", "EXPIRED", "ADJUSTED"),
            desc="Why the quantity changed"),
        Col("quantity_change", "INT", desc="Pieces added (+) or taken (−)"),
        Col("order_item_id", "INT", null=True, fk=("order_items", "order_item_id"),
            desc="Order line that sold or returned the pieces"),
        Col("performed_by", "INT", null=True, fk=("users", "user_id"), desc="Who did it (NULL = the system)"),
        Col("remarks", "NVARCHAR(255)", null=True, desc="Reason or notes"),
        Col("moved_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When it happened"),
    ],
    checks=[("qty", "quantity_change <> 0")]))

# ───────────────────────────── Orders, payments & chat ─────────────────────────────
add(Table("order_statuses", "orders",
    "Order steps: Order placed → Preparing → Out for delivery / Ready for pickup → Complete → Rated. "
    "Online payments wait in Awaiting payment until PayMongo confirms; Cancelled ends an order early.",
    [
        ID("status_id"),
        Col("status_code", "NVARCHAR(30)", unique=True, desc="Code used in the program"),
        Col("status_name", "NVARCHAR(60)", desc="Name shown to customers and staff"),
        Col("sequence_no", "INT", desc="Order of the step"),
        Col("is_terminal", "BIT", default="0", desc="1 = no more steps (rated, cancelled)"),
        Col("color_hex", "NVARCHAR(7)", null=True, desc="Badge color"),
    ]))

add(Table("orders", "orders",
    "An order from the website (signed-in customer) or from the staff POS (walk-in or phone call).",
    [
        ID("order_id"),
        Col("order_number", "NVARCHAR(30)", unique=True, desc="Shown to the customer, e.g. PSN-261128-0042"),
        Col("customer_id", "INT", null=True, fk=("users", "user_id"), desc="Customer account (NULL for POS orders)"),
        Col("order_channel", "NVARCHAR(10)", check=enum("ONLINE", "WALK_IN", "PHONE"), desc="Where the order came from"),
        Col("order_type", "NVARCHAR(10)", check=enum("DINE_IN", "PICKUP", "DELIVERY"), desc="How the customer gets it"),
        Col("status_id", "INT", fk=("order_statuses", "status_id"), desc="Current status"),
        Col("customer_first_name", "NVARCHAR(50)", desc="First name given in the order wizard"),
        Col("customer_last_name", "NVARCHAR(50)", desc="Last name given in the order wizard"),
        Col("contact_number", "NVARCHAR(20)", desc="Number to call about the order"),
        Col("payment_status", "NVARCHAR(10)", default="'UNPAID'",
            check=enum("UNPAID", "PENDING", "PAID", "FAILED", "REFUNDED"), desc="Payment state of the whole order"),
        Col("subtotal", "DECIMAL(10,2)", desc="Sum of the line totals"),
        Col("delivery_fee", "DECIMAL(10,2)", default="0", desc="Fee for delivery orders"),
        Col("total_amount", "DECIMAL(10,2)", desc="Amount to pay"),
        Col("customer_notes", "NVARCHAR(500)", null=True, desc="Notes from the customer"),
        Col("taken_by", "INT", null=True, fk=("users", "user_id"), desc="Staff who rang up a POS order"),
        Col("placed_at", "DATETIME2(0)", null=True, desc="When it became Order placed (NULL while awaiting payment)"),
        Col("completed_at", "DATETIME2(0)", null=True, desc="When it was completed"),
        Col("cancelled_at", "DATETIME2(0)", null=True, desc="When it was cancelled"),
        Col("cancelled_by", "INT", null=True, fk=("users", "user_id"), desc="Who cancelled it"),
        Col("cancel_reason", "NVARCHAR(255)", null=True, desc="Why it was cancelled"),
        CREATED(), UPDATED(),
    ],
    checks=[("customer", "customer_id IS NOT NULL OR order_channel <> 'ONLINE'"),
            ("total", "total_amount = subtotal + delivery_fee")],
    indexes=[(("status_id", "placed_at"), None, False)]))

add(Table("order_items", "orders",
    "Lines of an order. Names and prices are copied so old orders don't change when the menu does.",
    [
        ID("order_item_id"),
        Col("order_id", "INT", fk=("orders", "order_id"), card="1..*", desc="Order"),
        Col("product_id", "INT", fk=("products", "product_id"), desc="Product ordered"),
        Col("size_id", "INT", null=True, fk=("product_sizes", "size_id"), desc="Size chosen"),
        Col("product_name", "NVARCHAR(100)", desc="Product name at the time of order"),
        Col("size_name", "NVARCHAR(30)", null=True, desc="Size name at the time of order"),
        Col("unit_price", "DECIMAL(10,2)", desc="Base + size + add-ons, per piece"),
        Col("quantity", "INT", desc="Pieces"),
        Col("line_total", "DECIMAL(10,2)", desc="unit_price × quantity"),
        Col("from_frozen_qty", "INT", default="0", desc="Pieces taken from frozen stock that the kitchen must bake"),
        Col("special_instructions", "NVARCHAR(255)", null=True, desc="e.g. less ice"),
    ],
    checks=[("qty", "quantity > 0"), ("frozen", "from_frozen_qty BETWEEN 0 AND quantity")]))

add(Table("order_item_addons", "orders",
    "Add-ons chosen for an order line, with the price at the time of order.",
    [
        ID("order_item_addon_id"),
        Col("order_item_id", "INT", fk=("order_items", "order_item_id"), desc="Order line"),
        Col("addon_id", "INT", fk=("addons", "addon_id"), desc="Add-on chosen"),
        Col("addon_name", "NVARCHAR(60)", desc="Add-on name at the time of order"),
        Col("addon_price", "DECIMAL(10,2)", desc="Add-on price at the time of order"),
    ]))

add(Table("ingredient_movements", "inventory",
    "Every change to an ingredient's stock: restocked, used by an order, returned from a cancelled order, wasted "
    "or a count corrected. stock_after keeps the running balance.",
    [
        ID("ingredient_movement_id", big=True),
        Col("ingredient_id", "INT", fk=("ingredients", "ingredient_id"), card="1..*", desc="Ingredient changed"),
        Col("movement_type", "NVARCHAR(10)", check=enum("RESTOCK", "USED", "RETURNED", "WASTED", "ADJUSTED"),
            desc="Why the stock changed"),
        Col("quantity_change", "DECIMAL(12,2)", desc="Amount added (+) or taken (−), in the ingredient's unit"),
        Col("stock_after", "DECIMAL(12,2)", desc="Stock left after this change"),
        Col("order_item_id", "INT", null=True, fk=("order_items", "order_item_id"),
            desc="Order line that used or returned it"),
        Col("performed_by", "INT", null=True, fk=("users", "user_id"), desc="Who did it (NULL = the system)"),
        Col("remarks", "NVARCHAR(255)", null=True, desc="Reason or notes"),
        Col("moved_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When it happened"),
    ],
    checks=[("qty", "quantity_change <> 0")]))

add(Table("order_status_history", "orders",
    "Every status change of an order; powers the progress tracker and the timing numbers in Analytics.",
    [
        ID("history_id"),
        Col("order_id", "INT", fk=("orders", "order_id"), card="1..*", desc="Order"),
        Col("status_id", "INT", fk=("order_statuses", "status_id"), desc="New status"),
        Col("changed_by", "INT", null=True, fk=("users", "user_id"), desc="Who changed it (NULL = system or PayMongo)"),
        Col("remarks", "NVARCHAR(255)", null=True, desc="Note"),
        Col("changed_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When"),
    ]))

add(Table("payments", "orders",
    "Payment attempts for an order: cash, or online through PayMongo Checkout (the order is placed only "
    "after PayMongo confirms).",
    [
        ID("payment_id"),
        Col("order_id", "INT", fk=("orders", "order_id"), desc="Order paid"),
        Col("payment_method", "NVARCHAR(10)", check=enum("CASH", "PAYMONGO"), desc="Cash or PayMongo"),
        Col("payment_channel", "NVARCHAR(20)", null=True, desc="PayMongo method used: gcash, paymaya, card, qrph…"),
        Col("amount", "DECIMAL(10,2)", desc="Amount charged"),
        Col("amount_tendered", "DECIMAL(10,2)", null=True, desc="Cash handed over"),
        Col("change_given", "DECIMAL(10,2)", null=True, desc="Change returned"),
        Col("payment_status", "NVARCHAR(10)", default="'PENDING'",
            check=enum("PENDING", "PAID", "FAILED", "EXPIRED", "REFUNDED"), desc="State of this payment"),
        Col("paymongo_checkout_session_id", "NVARCHAR(60)", null=True, desc="cs_… id of the Checkout Session"),
        Col("paymongo_payment_id", "NVARCHAR(60)", null=True, desc="pay_… id of the successful payment"),
        Col("checkout_url", "NVARCHAR(255)", null=True, desc="PayMongo hosted checkout link"),
        Col("received_by", "INT", null=True, fk=("users", "user_id"), desc="Staff who received cash"),
        Col("paid_at", "DATETIME2(0)", null=True, desc="When it was paid"),
        Col("failure_reason", "NVARCHAR(255)", null=True, desc="Why it failed"),
        CREATED(), UPDATED(),
    ],
    checks=[("amount", "amount >= 0")]))

add(Table("paymongo_webhook_events", "orders",
    "Raw PayMongo webhook calls (checkout_session.payment.paid…) kept for verification and re-processing.",
    [
        ID("webhook_event_id"),
        Col("paymongo_event_id", "NVARCHAR(60)", unique=True, desc="evt_… id from PayMongo (prevents double processing)"),
        Col("event_type", "NVARCHAR(60)", desc="e.g. checkout_session.payment.paid"),
        Col("payment_id", "INT", null=True, fk=("payments", "payment_id"), desc="Payment the event is about"),
        Col("payload", "NVARCHAR(MAX)", desc="Full JSON body"),
        Col("signature_valid", "BIT", default="0", desc="Paymongo-Signature header checked"),
        Col("processing_status", "NVARCHAR(12)", default="'RECEIVED'",
            check=enum("RECEIVED", "PROCESSED", "FAILED", "IGNORED"), desc="What the system did with it"),
        Col("received_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When it arrived"),
        Col("processed_at", "DATETIME2(0)", null=True, desc="When it was processed"),
    ]))

add(Table("order_ratings", "orders",
    "Optional customer rating of a completed order (one per order). Rating moves the order to Rated.",
    [
        Col("order_id", "INT", pk=True, fk=("orders", "order_id"), card="0..1", desc="Order rated"),
        Col("rating", "TINYINT", desc="1–5 stars"),
        Col("comment", "NVARCHAR(500)", null=True, desc="Feedback"),
        Col("show_on_home", "BIT", default="1", desc="1 = can appear in the Reviews section of the home page"),
        Col("rated_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When"),
    ],
    checks=[("rating", "rating BETWEEN 1 AND 5")]))

add(Table("order_messages", "orders",
    "Text chat saved per order: the customer and any number of staff in one thread (no calls).",
    [
        ID("message_id", big=True),
        Col("order_id", "INT", fk=("orders", "order_id"), desc="Order the chat belongs to"),
        Col("sender_id", "INT", fk=("users", "user_id"), desc="Customer or staff who wrote it"),
        Col("sender_side", "NVARCHAR(10)", check=enum("CUSTOMER", "STAFF"), desc="Which side of the chat"),
        Col("body", "NVARCHAR(1000)", desc="Message text"),
        Col("sent_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When it was sent"),
    ],
    indexes=[(("order_id", "sent_at"), None, False)]))

add(Table("order_message_reads", "orders",
    "How far each person has read an order's chat (for unread badges).",
    [
        Col("order_id", "INT", pk=True, fk=("orders", "order_id"), desc="Order chat"),
        Col("user_id", "INT", pk=True, fk=("users", "user_id"), desc="Reader"),
        Col("last_read_message_id", "BIGINT", null=True, fk=("order_messages", "message_id"),
            desc="Last message they have seen"),
        Col("read_at", "DATETIME2(0)", default="SYSDATETIME()", desc="When"),
    ]))

# ───────────────────────────── Delivery & compound map ─────────────────────────────
add(Table("lrn_buildings", "delivery",
    "Buildings on the La Rose Noire aerial map. Each has a clickable outline (percent of the map) and a box the map zooms to.",
    [
        ID("building_id"),
        Col("building_code", "NVARCHAR(10)", unique=True, desc="Short code shown on the map"),
        Col("building_name", "NVARCHAR(80)", desc="Building name"),
        Col("description", "NVARCHAR(255)", null=True, desc="What is inside"),
        Col("map_x", "DECIMAL(5,2)", desc="Left edge on the compound map, % of width"),
        Col("map_y", "DECIMAL(5,2)", desc="Top edge on the compound map, % of height"),
        Col("map_w", "DECIMAL(5,2)", desc="Width on the compound map, % of width"),
        Col("map_h", "DECIMAL(5,2)", desc="Height on the compound map, % of height"),
        Col("map_points", "NVARCHAR(400)", null=True, desc="Outline on the map as x,y pairs in % (e.g. '34,62 72,62 72,84'); empty means the box above"),
        Col("sort_order", "INT", default="0", desc="Order in the drop-down"),
        ARCHIVED(),
    ]))

add(Table("lrn_rooms", "delivery",
    "Rooms inside a building, shown as pins on the building's floor plan. Several departments can share one room.",
    [
        ID("room_id"),
        Col("building_id", "INT", fk=("lrn_buildings", "building_id"), card="1..*", desc="Building"),
        Col("room_code", "NVARCHAR(10)", desc="Short code, e.g. 2F-04"),
        Col("room_name", "NVARCHAR(80)", desc="Room name"),
        Col("floor_label", "NVARCHAR(20)", desc="Floor, e.g. Ground, 2nd floor"),
        Col("pin_x", "DECIMAL(5,2)", desc="Pin position on the floor plan, % of width"),
        Col("pin_y", "DECIMAL(5,2)", desc="Pin position on the floor plan, % of height"),
        Col("sort_order", "INT", default="0", desc="Order in the drop-down"),
        ARCHIVED(),
    ],
    uniques=[("building_id", "room_code")]))

add(Table("order_deliveries", "delivery",
    "Where a DELIVERY order goes: a pin on Google Maps inside Pampanga, or a room in the La Rose Noire "
    "compound plus the department to look for.",
    [
        Col("order_id", "INT", pk=True, fk=("orders", "order_id"), card="0..1", desc="Order delivered"),
        Col("delivery_area", "NVARCHAR(10)", check=enum("MAP", "LRN"),
            desc="MAP = Google Maps pin in Pampanga, LRN = inside La Rose Noire"),
        Col("address_text", "NVARCHAR(255)", desc="Readable address or building and room"),
        Col("city", "NVARCHAR(40)", null=True, desc="City or municipality in Pampanga (MAP deliveries)"),
        Col("latitude", "DECIMAL(9,6)", null=True, desc="Pin latitude (MAP deliveries)"),
        Col("longitude", "DECIMAL(9,6)", null=True, desc="Pin longitude (MAP deliveries)"),
        Col("room_id", "INT", null=True, fk=("lrn_rooms", "room_id"), desc="Room inside La Rose Noire (LRN deliveries)"),
        Col("department", "NVARCHAR(100)", null=True, desc="Department to look for in that room (LRN deliveries)"),
        Col("landmark", "NVARCHAR(255)", null=True, desc="Directions for the runner"),
        Col("runner_id", "INT", null=True, fk=("users", "user_id"), desc="Staff delivering the order"),
        Col("dispatched_at", "DATETIME2(0)", null=True, desc="Left Passion"),
        Col("delivered_at", "DATETIME2(0)", null=True, desc="Handed to the customer"),
    ],
    checks=[("where", "(delivery_area = 'MAP' AND latitude IS NOT NULL AND longitude IS NOT NULL) "
                      "OR (delivery_area = 'LRN' AND room_id IS NOT NULL)")]))

# ───────────────────────────── Home page builder ─────────────────────────────
add(Table("site_sections", "website",
    "Sections of the public home page in the order shown. One section per type; each type has ready-made "
    "templates (designs) to choose from. Removing a section archives it, and adding the type again restores it.",
    [
        ID("section_id"),
        Col("section_type", "NVARCHAR(15)", unique=True,
            check=enum("CAROUSEL", "FEATURED", "MENU", "ABOUT", "EVENTS", "VISIT", "REVIEWS", "GALLERY", "STEPS", "CALENDAR"),
            desc="Kind of section (one of each)"),
        Col("template_code", "NVARCHAR(30)", desc="Chosen design, e.g. grid-4, split-left"),
        Col("heading", "NVARCHAR(120)", null=True, desc="Section heading"),
        Col("subheading", "NVARCHAR(255)", null=True, desc="Line under the heading"),
        Col("body", "NVARCHAR(2000)", null=True, desc="Paragraphs (About us)"),
        Col("image_path", "NVARCHAR(255)", null=True, desc="Section photo (About us)"),
        Col("settings_json", "NVARCHAR(MAX)", null=True, desc="Template options as JSON (e.g. how many items)"),
        Col("display_order", "INT", default="0", desc="Position on the page"),
        Col("is_visible", "BIT", default="1", desc="0 = hidden but kept"),
        Col("updated_by", "INT", null=True, fk=("users", "user_id"), desc="Admin who last changed it"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("carousel_slides", "website",
    "Slides of the home page carousel: a photo, a video or a product spotlight, each with text, buttons and an animation.",
    [
        ID("slide_id"),
        Col("slide_type", "NVARCHAR(10)", check=enum("IMAGE", "VIDEO", "PRODUCT"), desc="What the slide shows"),
        Col("heading", "NVARCHAR(120)", null=True, desc="Big line on the slide"),
        Col("body", "NVARCHAR(300)", null=True, desc="Smaller text"),
        Col("media_path", "NVARCHAR(255)", null=True, desc="Uploaded photo or video file"),
        Col("video_url", "NVARCHAR(255)", null=True, desc="YouTube or MP4 link (VIDEO slides)"),
        Col("product_id", "INT", null=True, fk=("products", "product_id"), desc="Product shown (PRODUCT slides)"),
        Col("animation", "NVARCHAR(12)", default="'FADE'", check=enum("FADE", "SLIDE", "ZOOM", "KEN_BURNS", "NONE"),
            desc="How the slide comes in"),
        Col("text_position", "NVARCHAR(10)", default="'LEFT'", check=enum("LEFT", "CENTER", "RIGHT"),
            desc="Where the text sits"),
        Col("overlay", "NVARCHAR(10)", default="'DARK'", check=enum("DARK", "LIGHT", "NONE"),
            desc="Tint over the media so text stays readable"),
        Col("duration_seconds", "TINYINT", default="6", desc="Seconds before the next slide"),
        Col("display_order", "INT", default="0", desc="Order in the carousel"),
        Col("is_visible", "BIT", default="1", desc="0 = hidden but kept"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("carousel_slide_buttons", "website",
    "Buttons on a carousel slide (Order now, See the menu…).",
    [
        ID("button_id"),
        Col("slide_id", "INT", fk=("carousel_slides", "slide_id"), desc="Slide"),
        Col("label", "NVARCHAR(40)", desc="Button text"),
        Col("link_url", "NVARCHAR(255)", desc="Where it goes (#menu, a page or a full URL)"),
        Col("button_style", "NVARCHAR(10)", default="'PRIMARY'", check=enum("PRIMARY", "SECONDARY", "LIGHT"),
            desc="Look of the button"),
        Col("sort_order", "INT", default="0", desc="Order on the slide"),
        ARCHIVED(),
    ]))

add(Table("featured_items", "website",
    "Products featured on the home page and at the top of the Order page, with an optional imported photo.",
    [
        ID("featured_id"),
        Col("product_id", "INT", unique=True, fk=("products", "product_id"), card="0..1", desc="Product featured"),
        Col("custom_image_path", "NVARCHAR(255)", null=True, desc="Photo imported for the feature (NULL = product photo)"),
        Col("tagline", "NVARCHAR(120)", null=True, desc="Short line shown with it"),
        Col("display_order", "INT", default="0", desc="Order shown"),
        CREATED(), ARCHIVED(),
    ]))

add(Table("site_events", "website",
    "Events shown in the Events section (workshops, bake sales, holiday pre-orders).",
    [
        ID("event_id"),
        Col("title", "NVARCHAR(120)", desc="Event name"),
        Col("description", "NVARCHAR(1000)", null=True, desc="Details"),
        Col("image_path", "NVARCHAR(255)", null=True, desc="Event photo"),
        Col("starts_at", "DATETIME2(0)", desc="Start"),
        Col("ends_at", "DATETIME2(0)", null=True, desc="End"),
        Col("venue", "NVARCHAR(120)", null=True, desc="Where"),
        Col("button_label", "NVARCHAR(40)", null=True, desc="Optional button text"),
        Col("button_link", "NVARCHAR(255)", null=True, desc="Optional button link"),
        Col("is_visible", "BIT", default="1", desc="0 = hidden but kept"),
        CREATED(), UPDATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ]))

add(Table("gallery_photos", "website",
    "Photos in the Gallery section.",
    [
        ID("photo_id"),
        Col("image_path", "NVARCHAR(255)", desc="Photo file"),
        Col("caption", "NVARCHAR(150)", null=True, desc="Caption"),
        Col("display_order", "INT", default="0", desc="Order shown"),
        CREATED(), ARCHIVED_RESTORABLE(), DELETED(),
    ]))

# ───────────────────────────── System & audit ─────────────────────────────
add(Table("notifications", "system",
    "In-app messages, e.g. 'Your order is out for delivery' or 'New message about PSN-…'.",
    [
        ID("notification_id"),
        Col("user_id", "INT", fk=("users", "user_id"), desc="Who gets it"),
        Col("order_id", "INT", null=True, fk=("orders", "order_id"), desc="Related order"),
        Col("title", "NVARCHAR(100)", desc="Headline"),
        Col("message", "NVARCHAR(255)", desc="Body"),
        Col("is_read", "BIT", default="0", desc="1 = opened"),
        CREATED(),
    ]))

add(Table("audit_logs", "system",
    "Who did what, when: sign-ins, creates, updates, archives, restores, status changes, payments and grades.",
    [
        ID("audit_id", big=True),
        Col("user_id", "INT", null=True, fk=("users", "user_id"), desc="Who did it (NULL = system or failed sign-in)"),
        Col("action", "NVARCHAR(20)",
            check=enum("CREATE", "UPDATE", "ARCHIVE", "RESTORE", "DELETE", "LOGIN", "LOGOUT", "LOGIN_FAILED",
                       "STATUS_CHANGE", "PAYMENT", "GRADE"),
            desc="Kind of action"),
        Col("module", "NVARCHAR(50)", desc="Area of the system, e.g. Menu"),
        Col("table_name", "NVARCHAR(60)", null=True, desc="Table affected"),
        Col("record_id", "NVARCHAR(40)", null=True, desc="Key of the row affected"),
        Col("description", "NVARCHAR(500)", desc="Readable summary"),
        Col("old_values", "NVARCHAR(MAX)", null=True, desc="JSON before the change"),
        Col("new_values", "NVARCHAR(MAX)", null=True, desc="JSON after the change"),
        Col("ip_address", "NVARCHAR(45)", null=True, desc="Client IP"),
        Col("user_agent", "NVARCHAR(255)", null=True, desc="Browser"),
        CREATED(),
    ],
    indexes=[(("created_at",), None, False), (("module", "action"), None, False)]))

add(Table("system_settings", "system",
    "Café information and options editable by admins (address, hours, delivery fee…). "
    "Secrets such as API keys stay in config files, not here.",
    [
        Col("setting_key", "NVARCHAR(60)", pk=True, desc="Setting name"),
        Col("setting_value", "NVARCHAR(1000)", null=True, desc="Value (NULL = left empty, e.g. an optional field)"),
        Col("description", "NVARCHAR(255)", null=True, desc="What the setting controls"),
        Col("updated_by", "INT", null=True, fk=("users", "user_id"), desc="Admin who last changed it"),
        Col("updated_at", "DATETIME2(0)", default="SYSDATETIME()", desc="Last change"),
    ]))


add(Table("cafe_special_days", "system",
    "Dates that differ from the usual opening days in Settings: closed all day, a half day with its own hours, "
    "or open on a usual day off. Changing a date archives its row and adds a new one; "
    "archiving puts the date back to the usual.",
    [
        ID("special_day_id"),
        Col("special_date", "DATE", desc="The date (one row in effect per date)"),
        Col("day_type", "NVARCHAR(10)", check=enum("CLOSED", "HALF_DAY", "OPEN"),
            desc="CLOSED = closed all day, HALF_DAY = open only from open_time to close_time, OPEN = open on a usual day off"),
        Col("open_time", "TIME(0)", null=True, desc="Opening time for HALF_DAY or OPEN (NULL = usual opening time)"),
        Col("close_time", "TIME(0)", null=True, desc="Closing time for HALF_DAY or OPEN (NULL = usual closing time)"),
        Col("reason", "NVARCHAR(20)", null=True,
            check=enum("PRIVATE_EVENT", "HOLIDAY", "STAFF_TRAINING", "MAINTENANCE", "OTHER"),
            desc="Why the day is different, e.g. PRIVATE_EVENT for a rented birthday party"),
        Col("note", "NVARCHAR(100)", null=True, desc="Shown to customers, e.g. Christmas Day, Birthday booking"),
        Col("created_by", "INT", null=True, fk=("users", "user_id"), desc="Admin who set it"),
        CREATED("When it was set"),
        ARCHIVED("When it was changed or the date went back to the usual (NULL = in effect)"),
    ],
    checks=[("times", "open_time IS NULL OR close_time IS NULL OR open_time < close_time")],
    uniques=[("special_date",)]))

# ───────────────────────────── derived helpers ─────────────────────────────
def relationships():
    """List of dicts: child, child_col, parent, parent_col, child_card, parent_card."""
    rels = []
    for t in T.values():
        for c in t.cols:
            if not c.fk:
                continue
            parent, pcol = c.fk
            parent_card = "0..1" if c.null else "1"
            if c.card:
                child_card = c.card
            elif c.unique or (c.pk and len(t.pk_cols) == 1):
                child_card = "0..1"
            else:
                child_card = "0..*"
            rels.append(dict(child=t.name, child_col=c.name, parent=parent, parent_col=pcol,
                             child_card=child_card, parent_card=parent_card))
    return rels


def topo_order():
    deps = {n: {c.fk[0] for c in t.cols if c.fk and c.fk[0] != n} for n, t in T.items()}
    out, seen = [], set()

    def visit(n, stack=()):
        if n in seen:
            return
        if n in stack:
            raise ValueError("cycle at " + n)
        for d in sorted(deps[n], key=list(T).index):
            visit(d, stack + (n,))
        seen.add(n)
        out.append(n)

    for n in T:
        visit(n)
    return out


if __name__ == "__main__":
    print(len(T), "tables,", len(relationships()), "relationships")
    print(topo_order())
