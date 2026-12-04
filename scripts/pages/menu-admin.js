/* ==========================================================================
   Admin menu: categories (add, rename, reorder, delete) and products
   (add, edit with photo, sizes, add-ons and stock settings, delete),
   plus the On today switch and the Featured star.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const api = (body) => App.api("api/menu.php", body);
  const reloadAt = (hash, msg) => { if (msg) App.flash(msg); if (hash) location.hash = hash; location.reload(); };

  // ---------- categories ----------
  function categoryDialog(cat) {
    const dlg = App.dialog({
      title: cat ? "Rename " + cat.name : "Add a category",
      body: "<div class='field'><label for='c-name'>Name</label><input class='input' id='c-name' name='category_name' maxlength='60' required value='" + App.esc(cat ? cat.name : "") + "' placeholder='e.g. Sandwiches'></div>" +
        "<div class='field' style='margin-top:12px'><label for='c-desc'>Short description <span class='faint'>(optional)</span></label><input class='input' id='c-desc' name='description' maxlength='255' value='" + App.esc(cat && cat.desc ? cat.desc : "") + "' placeholder='Shown under the heading on the menu'></div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (cat ? "Save" : "Add category") + "</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(dlg.form);
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try { const r = await api(Object.assign({ action: "save_category", category_id: cat ? cat.id : 0 }, d)); reloadAt("cat" + r.category_id, (cat ? "Saved " : "Added ") + d.category_name + "."); }
        catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  // ---------- product editor ----------
  const suggestSku = (name, catId) => {
    const cat = (P.categories.find((c) => c.id === Number(catId)) || { name: "GEN" }).name;
    const head = cat.replace(/[^a-z]/gi, "").slice(0, 3).toUpperCase();
    const words = name.toUpperCase().replace(/[^A-Z0-9 ]/g, "").split(/\s+/).filter(Boolean);
    let tail = words.map((w) => w[0]).join("").slice(0, 3);
    if (tail.length < 3 && words[0]) tail = (tail + words[0].slice(1)).slice(0, 3);
    return head + "-" + (tail || "NEW");
  };
  const sizeRow = (s) => "<div class='size-row'><input class='input' data-size-name maxlength='30' placeholder='e.g. 16 oz' value='" + App.esc(s ? s.size_name : "") + "' aria-label='Size name'>" +
    "<input class='input' data-size-add type='number' step='1' min='0' placeholder='+ ₱0' value='" + (s && s.price_adjustment ? s.price_adjustment : "") + "' aria-label='Price added for this size'>" +
    "<button type='button' class='icon-btn is-delete' data-size-x aria-label='Remove this size' title='Remove this size'>" + App.icon("trash") + "</button></div>";

  // ---------- add-on groups (shared by products) ----------
  const groupRows = (ticked) => P.groups.map((g) =>
    "<div class='pe-group-row'><label class='check pe-group'><input type='checkbox' name='addon_group_ids' value='" + g.id + "'" + (ticked.includes(g.id) ? " checked" : "") + "><span><strong>" + App.esc(g.name) +
    (g.required ? " <em>required</em>" : "") + "</strong><small>" + App.esc(g.options.join(", ") || "No choices yet") + " · " + (g.type === "MULTIPLE" ? "pick several" : "pick one") +
    (g.uses ? " · used by " + g.uses + " product" + (g.uses === 1 ? "" : "s") : "") + "</small></span></label>" +
    "<button type='button' class='icon-btn' data-group-edit='" + g.id + "' title='Edit " + App.esc(g.name) + " and its choices' aria-label='Edit " + App.esc(g.name) + "'>" + App.icon("edit") + "</button>" +
    "<button type='button' class='icon-btn is-archive' data-archive-row='addon_groups:" + g.id + "' data-name='the " + App.esc(g.name) + " add-on group' data-note='" + App.esc(g.uses ? "It leaves the " + g.uses + " product" + (g.uses === 1 ? "" : "s") + " that use it; past orders keep their add-ons." : "") + "' title='Archive the " + App.esc(g.name) + " group' aria-label='Archive the " + App.esc(g.name) + " group'>" + App.icon("archive") + "</button>" +
    "<button type='button' class='icon-btn is-delete' data-delete-row='addon_groups:" + g.id + "' data-name='the " + App.esc(g.name) + " add-on group' data-note='" + App.esc(g.uses ? "It's taken off the " + g.uses + " product" + (g.uses === 1 ? "" : "s") + " that use it; past orders keep their add-ons." : "") + "' title='Delete the " + App.esc(g.name) + " group' aria-label='Delete the " + App.esc(g.name) + " group'>" + App.icon("trash") + "</button></div>").join("") ||
    "<p class='muted small'>No add-on groups yet. Make one with New add-on group.</p>";
  // ---------- ingredients (recipes of made-to-order items, and what an add-on choice uses) ----------
  const INGS = P.ingredients || [];
  const ingUnit = (id) => (INGS.find((i) => i.id === Number(id)) || {}).unit || "";
  const NEW_ING = "__new";
  const ingOptions = (sel, none) => "<option value=''>" + none + "</option>" + INGS.map((i) => "<option value='" + i.id + "'" + (Number(sel) === i.id ? " selected" : "") + ">" + App.esc(i.name) + " (" + i.unit + ")</option>").join("") +
    "<option value='" + NEW_ING + "'>+ New ingredient…</option>";
  const showUnit = (s) => { const tag = s.parentElement.querySelector("[data-ing-unit]"); if (tag) tag.textContent = ingUnit(s.value); };

  // Make a new ingredient right here: it is added to Inventory → Ingredients and to every ingredient list on this page.
  // Resolves with the new ingredient {id, name, unit}, or null when cancelled.
  const ING_UNITS = { g: "grams (g)", ml: "millilitres (ml)", pcs: "pieces (pcs)" };
  const newIngredient = (name) => new Promise((resolve) => {
    let made = null;
    const amount = (n, label, help) => "<div class='field'><label for='ni-" + n + "'>" + label + "</label><span class='ing-amount'><input class='input' id='ni-" + n + "' name='" + n
      + "' type='number' min='0' step='0.01' inputmode='decimal'><span class='unit-tag' data-ni-unit>ml</span></span><span class='help'>" + help + "</span></div>";
    const dlg = App.dialog({
      title: "New ingredient",
      body: "<div class='field'><label for='ni-name'>Name</label><input class='input' id='ni-name' name='ingredient_name' maxlength='60' required value='" + App.esc(name || "")
        + "' placeholder='e.g. Fresh milk, Espresso beans, 12 oz cups'></div>"
        + "<div class='field' style='margin-top:12px'><span class='label'>Counted in</span><div class='segmented' role='radiogroup' aria-label='Unit'>"
        + Object.keys(ING_UNITS).map((u) => "<label><input type='radio' name='unit' value='" + u + "'" + (u === "ml" ? " checked" : "") + "><span>" + ING_UNITS[u] + "</span></label>").join("")
        + "</div><span class='help'>Recipes and stock use this unit. It can't be changed later.</span></div>"
        + "<div class='form-grid' style='margin-top:12px'>" + amount("stock_on_hand", "In stock now", "Optional. Logged as a restock on Inventory.")
        + amount("low_stock_level", "Warn when below", "Optional. Shown as Low on Inventory.") + "</div>"
        + "<p class='help' style='margin-top:10px'>It is added to Inventory → Ingredients, where staff restock and count it.</p><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Add ingredient</button>"],
      autofocus: true,
    });
    const f = dlg.form;
    dlg.dialog.addEventListener("close", () => resolve(made));   // added or cancelled, the caller hears back once
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    f.querySelectorAll("[name=unit]").forEach((r) => r.addEventListener("change", () => f.querySelectorAll("[data-ni-unit]").forEach((t) => { t.textContent = r.value; })));
    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          const r = await App.api("api/inventory.php", Object.assign({ action: "ingredient_save", ingredient_id: 0 }, d));
          made = { id: Number(r.ingredient_id), name: d.ingredient_name.trim(), unit: d.unit };
          INGS.push(made);
          INGS.sort((a, b) => a.name.localeCompare(b.name));
          // every open ingredient list gets it, keeping what each one has picked
          document.querySelectorAll("[data-ing-pick]").forEach((s) => {
            const v = s.value === NEW_ING ? (s.dataset.was || "") : s.value;
            s.innerHTML = ingOptions(v, s.querySelector("option").textContent);
            s.value = v;
          });
          App.toast("Added " + made.name + " to Inventory → Ingredients.");
          dlg.close();
        } catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  });

  // a unit tag that follows the ingredient picked in the same row; "+ New ingredient…" opens the dialog above
  document.addEventListener("focusin", (e) => { const s = e.target.closest("[data-ing-pick]"); if (s && s.value !== NEW_ING) s.dataset.was = s.value; });
  document.addEventListener("change", async (e) => {
    const s = e.target.closest("[data-ing-pick]");
    if (!s) return;
    if (s.value !== NEW_ING) { s.dataset.was = s.value; showUnit(s); return; }
    s.value = s.dataset.was || "";
    const made = await newIngredient();
    if (made && s.isConnected) { s.value = String(made.id); s.dataset.was = s.value; }
    showUnit(s);
    s.focus();
  });

  const choiceRow = (c) => "<div class='choice-row' data-choice='" + (c ? c.id : 0) + "'><input class='input' data-c-name maxlength='60' placeholder='e.g. Oat milk' value='" + App.esc(c ? c.name : "") + "' aria-label='Choice name'>" +
    "<input class='input' data-c-price type='number' min='0' step='0.01' inputmode='decimal' placeholder='+ ₱0' value='" + (c && c.price ? c.price : "") + "' aria-label='Price added'>" +
    "<label class='switch' title='Can be chosen today'><input type='checkbox' data-c-on" + (!c || c.available ? " checked" : "") + "><span class='track'></span><span class='sr-only'>Available today</span></label>" +
    "<button type='button' class='icon-btn is-delete' data-c-x title='Delete this choice' aria-label='Delete this choice'>" + App.icon("trash") + "</button>" +
    ("<div class='choice-ing'><span class='small muted'>Uses</span><select class='select input-sm' data-c-ing data-ing-pick aria-label='Ingredient this choice uses'>" + ingOptions(c && c.ingredient_id, "No ingredient") + "</select>" +
      "<input class='input input-sm' data-c-ingq type='number' min='0' step='0.01' inputmode='decimal' placeholder='Amount' value='" + (c && c.ingredient_quantity ? c.ingredient_quantity : "") + "' aria-label='Amount one item with this choice uses'>" +
      "<span class='unit-tag' data-ing-unit>" + App.esc(ingUnit(c && c.ingredient_id)) + "</span></div>") + "</div>";

  // create (g = null) or edit a group with its choices; onSaved(groupId) after saving
  function groupDialog(g, onSaved) {
    const isNew = !g;
    g = g || { id: 0, name: "", type: "SINGLE", required: false, max: null, uses: 0, choices: [] };
    const dlg = App.dialog({
      title: isNew ? "New add-on group" : "Edit " + g.name, autofocus: isNew,
      body: (g.uses > 1 ? "<p class='notice' style='margin-bottom:12px'>" + App.icon("info") + "<span>" + g.uses + " products use this group. Changes here apply to all of them. For choices only this product offers, make a new group.</span></p>" : "") +
        "<div class='field'><label for='ag-name'>Group name</label><input class='input' id='ag-name' name='group_name' maxlength='60' required value='" + App.esc(g.name) + "' placeholder='e.g. Milk, Syrups, Toppings'></div>" +
        "<div class='form-grid' style='margin-top:12px'><div class='field'><span class='label'>Customers can</span><div class='segmented' role='radiogroup' aria-label='How many choices'>" +
        "<label><input type='radio' name='selection_type' value='SINGLE'" + (g.type !== "MULTIPLE" ? " checked" : "") + "><span>Pick one</span></label>" +
        "<label><input type='radio' name='selection_type' value='MULTIPLE'" + (g.type === "MULTIPLE" ? " checked" : "") + "><span>Pick several</span></label></div></div>" +
        "<div class='field' data-max-field><label for='ag-max'>Most choices <span class='faint'>(empty = no limit)</span></label><input class='input' id='ag-max' name='max_selections' type='number' min='1' step='1' value='" + (g.max || "") + "'></div></div>" +
        "<label class='check' style='margin-top:12px'><input type='checkbox' name='is_required' data-single" + (g.required ? " checked" : "") + "><span>Customers must choose (required)</span></label>" +
        "<h3 class='pe-h'>Choices <small>Name, price added to the item, whether it can be chosen today" + ", and the ingredient it uses up (e.g. Oat milk: 200 ml of oat milk)" + "</small></h3>" +
        "<div class='choice-rows' data-choices>" + (g.choices.length ? g.choices.map(choiceRow).join("") : choiceRow(null)) + "</div>" +
        "<button type='button' class='btn btn-sm btn-ghost' data-c-add>" + App.icon("plus") + "Add a choice</button>" +
        "<p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Add group" : "Save group") + "</button>"],
    });
    const f = dlg.form;
    const list = f.querySelector("[data-choices]");
    const err = dlg.body.querySelector(".form-error");
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    const syncType = () => { f.querySelector("[data-max-field]").hidden = (f.querySelector("[name=selection_type]:checked") || {}).value !== "MULTIPLE"; };
    f.querySelectorAll("[name=selection_type]").forEach((r) => r.addEventListener("change", syncType));
    syncType();
    f.querySelector("[data-c-add]").addEventListener("click", () => { list.insertAdjacentHTML("beforeend", choiceRow(null)); list.lastElementChild.querySelector("[data-c-name]").focus(); });
    list.addEventListener("click", async (e) => {
      const x = e.target.closest("[data-c-x]");
      if (!x) return;
      const row = x.closest(".choice-row");
      const name = row.querySelector("[data-c-name]").value.trim();
      if (!(await App.confirm({ title: "Are you sure you want to delete " + (name ? "the choice " + name : "this choice") + "?", text: "It's taken off the group when you save. Past orders keep it, and the database keeps it as inactive. To hide it for today only, switch it off instead.", confirm: "Delete choice", danger: true }))) return;
      row.remove();
    });
    f.onsubmit = (e) => {
      e.preventDefault();
      err.textContent = "";
      const options = [...list.querySelectorAll(".choice-row")].map((r) => ({
        addon_id: Number(r.dataset.choice), addon_name: r.querySelector("[data-c-name]").value.trim(), price: r.querySelector("[data-c-price]").value, is_available: r.querySelector("[data-c-on]").checked ? 1 : 0,
        ingredient_id: r.querySelector("[data-c-ing]") ? r.querySelector("[data-c-ing]").value : "", ingredient_quantity: r.querySelector("[data-c-ingq]") ? r.querySelector("[data-c-ingq]").value : "",
      })).filter((o) => o.addon_name || o.price);
      const bad = options.find((o) => !o.addon_name);
      if (bad) { err.textContent = "Every choice needs a name (one has only a price)."; return; }
      const d = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          const r = await api({ action: "save_addon_group", addon_group_id: g.id, group_name: d.group_name, selection_type: d.selection_type, is_required: d.is_required ? 1 : 0, max_selections: d.max_selections || "", options });
          P.groups = r.groups;
          dlg.close();
          App.toast((isNew ? "Added the add-on group " : "Saved ") + d.group_name.trim() + ".");
          if (onSaved) onSaved(r.addon_group_id);
        } catch (ex) { err.textContent = ex.message; }
      });
    };
  }

  function productDialog(p, catId) {
    const isNew = !p;
    p = p || { product_id: 0, product_name: "", sku: "", category_id: Number(catId) || (P.categories[0] || {}).id, description: "", base_price: "", image_path: "", image_url: App.url("assets/images/products/bread.svg"),
      stock_mode: "BATCHES", frozen_shelf_days: "", ready_shelf_hours: 24, bake_minutes: "", low_stock_level: "", is_available: 1, sizes: [], addon_group_ids: [], recipe: [] };
    const val = (v) => (v === null || v === undefined ? "" : v);
    const body =
      "<div class='pe'>" +
      "<div class='pe-photo'><div class='pe-img'><img src='" + App.esc(p.image_url) + "' alt='' data-pe-img></div><input type='hidden' name='image_path' value='" + App.esc(val(p.image_path)) + "'>" +
      "<label class='btn btn-sm btn-block'>" + App.icon("upload") + "Upload a photo<input type='file' accept='image/jpeg,image/png,image/webp,image/gif' data-pe-file hidden></label>" +
      "<button type='button' class='btn btn-sm btn-ghost btn-block' data-pe-lib>" + App.icon("image") + "Choose from photos</button>" +
      "<p class='help'>Square photos on a plain background look best. Up to 8 MB.</p></div>" +
      "<div class='form-grid'>" +
      "<div class='field span-2'><label for='pe-name'>Name</label><input class='input' id='pe-name' name='product_name' maxlength='100' required value='" + App.esc(p.product_name) + "'></div>" +
      "<div class='field'><label for='pe-cat'>Category</label><select class='select' id='pe-cat' name='category_id'>" + P.categories.map((c) => "<option value='" + c.id + "'" + (c.id === p.category_id ? " selected" : "") + ">" + App.esc(c.name) + "</option>").join("") + "</select></div>" +
      "<div class='field'><label for='pe-price'>Price</label><input class='input' id='pe-price' name='base_price' type='number' min='0' step='0.01' inputmode='decimal' required value='" + val(p.base_price) + "'></div>" +
      "<div class='field'><label for='pe-sku'>Product code</label><input class='input' id='pe-sku' name='sku' maxlength='30' value='" + App.esc(p.sku) + "' placeholder='VIE-BCR'></div>" +
      "<div class='field'><span class='label'>On the menu</span><label class='switch' style='min-height:42px'><input type='checkbox' name='is_available' data-single" + (Number(p.is_available) ? " checked" : "") + "><span class='track'></span><span>Can be sold today</span></label></div>" +
      "<div class='field span-2'><label for='pe-desc'>Description</label><textarea class='textarea' id='pe-desc' name='description' rows='2' maxlength='500' placeholder='One line customers read on the card'>" + App.esc(val(p.description)) + "</textarea></div>" +
      "</div></div>" +
      "<div class='media-grid pe-lib' data-pe-libgrid hidden></div>" +
      "<h3 class='pe-h'>Sizes <small>Optional. The first size is the default; its price add-on is usually ₱0.</small></h3><div class='sizes-editor' data-sizes>" + p.sizes.map(sizeRow).join("") + "</div>" +
      "<button type='button' class='btn btn-sm btn-ghost' data-size-add-row>" + App.icon("plus") + "Add a size</button>" +
      "<h3 class='pe-h'>Add-ons <small>Tick the groups of choices this product offers. Edit a group to add or change its choices.</small></h3>" +
      "<div class='pe-groups' data-groups>" + groupRows(p.addon_group_ids) + "</div>" +
      "<button type='button' class='btn btn-sm btn-ghost' data-group-new>" + App.icon("plus") + "New add-on group</button>" +
      "<h3 class='pe-h'>Stock</h3><div class='choices' style='grid-template-columns:repeat(2,minmax(0,1fr))'>" +
      "<label class='choice'><input type='radio' name='stock_mode' value='BATCHES'" + (p.stock_mode !== "MADE_TO_ORDER" ? " checked" : "") + "><span class='choice-body'>" + App.icon("snow") + "<span class='choice-title'>In batches</span><span class='choice-sub'>Baked or cooked ahead (pastries, rice meals): counted in Inventory, with expiry dates</span></span></label>" +
      "<label class='choice'><input type='radio' name='stock_mode' value='MADE_TO_ORDER'" + (p.stock_mode === "MADE_TO_ORDER" ? " checked" : "") + "><span class='choice-body'>" + App.icon("check") + "<span class='choice-title'>Made to order</span><span class='choice-sub'>Made when ordered (drinks): limited by the ingredients in its recipe</span></span></label></div>" +
      "<div class='form-grid pe-batch' data-batch-fields style='margin-top:12px;grid-template-columns:repeat(4,minmax(0,1fr))'>" +
      "<div class='field'><label for='pe-fz'>Days frozen</label><input class='input' id='pe-fz' name='frozen_shelf_days' type='number' min='0' value='" + val(p.frozen_shelf_days) + "' placeholder='Not frozen'></div>" +
      "<div class='field'><label for='pe-rh'>Product life span (hours)</label><span class='unit-field' data-unit='hr'><input class='input' id='pe-rh' name='ready_shelf_hours' type='number' min='1' step='1' inputmode='numeric' placeholder='24' value='" + val(p.ready_shelf_hours) + "'></span></div>" +
      "<div class='field'><label for='pe-bm'>Bake minutes</label><span class='unit-field' data-unit='min'><input class='input' id='pe-bm' name='bake_minutes' type='number' min='0' step='1' inputmode='numeric' value='" + val(p.bake_minutes) + "'></span></div>" +
      "<div class='field'><label for='pe-low'>Low below</label><input class='input' id='pe-low' name='low_stock_level' type='number' min='0' value='" + val(p.low_stock_level) + "'></div>" +
      "<p class='help span-2' style='grid-column:1/-1'>For cooked food like rice meals, leave Days frozen and Bake minutes empty and set the life span to how long it stays good (e.g. 4 hours); log each cook on Inventory. Days frozen: leave empty if it is never frozen. Product life span: how many hours a baked batch can still be sold; it expires after that and can't be sold (24 if empty). Bake minutes: how much longer customers wait when only frozen stock is left. Low below: warn staff when ready pieces drop under this number.</p></div>" +
      "<div class='pe-recipe' data-recipe-box><h3 class='pe-h'>Recipe <small>Key ingredients one serving uses, for every size or one size. It sells out by itself when one runs out. Leave empty to not count it.</small></h3>" +
      "<div class='recipe-rows' data-recipe></div><div class='recipe-btns'><button type='button' class='btn btn-sm btn-ghost' data-recipe-add>" + App.icon("plus") + "Add an ingredient</button>" +
      "<button type='button' class='btn btn-sm btn-ghost' data-recipe-new>" + App.icon("plus") + "New ingredient</button></div>" +
      "<p class='help'>Not in the list? <strong>New ingredient</strong> makes one here and adds it to Inventory → Ingredients.</p>" +
      (p.servings !== null && p.servings !== undefined ? "<p class='help'>" + (p.servings > 0 ? "Enough for " + p.servings + " more right now; " + App.esc((p.short || "").toLowerCase()) + " runs out first." : "Sold out right now: out of " + App.esc((p.short || "").toLowerCase()) + ".") + "</p>" : "") +
      "</div>" +
      "<p class='form-error'></p>";
    const dlg = App.dialog({ title: isNew ? "Add a product" : "Edit " + p.product_name, wide: true, body, autofocus: isNew,
      actions: [isNew ? "" : "<span style='margin-right:auto;display:flex;gap:4px'>" +
          "<button type='button' class='btn btn-ghost is-archive' data-archive-row='products:" + p.product_id + "' data-name='" + App.esc(p.product_name) + "'>" + App.icon("archive") + "Archive</button>" +
          "<button type='button' class='btn btn-ghost is-delete' data-delete-row='products:" + p.product_id + "' data-name='" + App.esc(p.product_name) + "'>" + App.icon("trash") + "Delete</button></span>",
        "<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Add product" : "Save changes") + "</button>"].filter(Boolean) });
    const f = dlg.form;
    const img = f.querySelector("[data-pe-img]");
    const path = f.querySelector("[name=image_path]");
    const err = dlg.body.querySelector(".form-error");
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;

    // photo
    f.querySelector("[data-pe-file]").addEventListener("change", async (e) => {
      const file = e.target.files[0];
      if (!file) return;
      err.textContent = "";
      img.style.opacity = ".4";
      try { const r = await App.upload(file, "image", "Menu"); path.value = r.path; img.src = r.url; }
      catch (ex) { err.textContent = ex.message; }
      finally { img.style.opacity = ""; e.target.value = ""; }
    });
    const grid = f.querySelector("[data-pe-libgrid]");
    f.querySelector("[data-pe-lib]").addEventListener("click", async () => {
      if (!grid.hidden) { grid.hidden = true; return; }
      grid.hidden = false;
      grid.innerHTML = "<p class='muted small'>Loading photos…</p>";
      try {
        const r = await App.api("api/upload.php", { action: "library", kind: "image" });
        grid.innerHTML = r.files.map((x) => "<button type='button' data-pick='" + App.esc(x.path) + "' title='" + App.esc(x.name) + "'><img src='" + App.esc(x.url) + "' alt='' loading='lazy'></button>").join("");
        grid.querySelectorAll("[data-pick]").forEach((b) => b.addEventListener("click", () => {
          path.value = b.dataset.pick; img.src = b.querySelector("img").src;
          grid.querySelectorAll(".is-picked").forEach((x) => x.classList.remove("is-picked")); b.classList.add("is-picked");
        }));
      } catch (ex) { grid.innerHTML = "<p class='form-error'>" + App.esc(ex.message) + "</p>"; }
    });

    // sizes
    const sizes = f.querySelector("[data-sizes]");
    f.querySelector("[data-size-add-row]").addEventListener("click", () => { sizes.insertAdjacentHTML("beforeend", sizeRow(null)); sizes.lastElementChild.querySelector("input").focus(); });
    sizes.addEventListener("click", async (e) => {
      const x = e.target.closest("[data-size-x]");
      if (!x) return;
      const row = x.closest(".size-row");
      const name = row.querySelector("[data-size-name]").value.trim();
      if (!(await App.confirm({ title: "Are you sure you want to delete " + (name ? "the " + name + " size" : "this size") + "?", text: "It's taken off the product when you save. Past orders keep it, and the database keeps it as inactive.", confirm: "Delete size", danger: true }))) return;
      row.remove();
    });

    // add-on groups: create, edit or delete a group without leaving the product
    const groupsBox = f.querySelector("[data-groups]");
    const ticked = () => [...groupsBox.querySelectorAll("[name=addon_group_ids]:checked")].map((c) => Number(c.value));
    const redraw = (alsoTick) => { const t = ticked(); if (alsoTick) t.push(alsoTick); groupsBox.innerHTML = groupRows(t); };
    f.querySelector("[data-group-new]").addEventListener("click", () => groupDialog(null, (id) => redraw(id)));
    groupsBox.addEventListener("click", async (e) => {
      const ed = e.target.closest("[data-group-edit]");
      if (ed) { groupDialog(P.groups.find((x) => x.id === Number(ed.dataset.groupEdit)), () => redraw()); return; }
    });
    // archiving or deleting a group from here keeps the product dialog open: just drop it from the list
    groupsBox.addEventListener("app:removed", (e) => {
      e.preventDefault();
      P.groups = P.groups.filter((x) => x.id !== e.detail.id);
      redraw();
      App.toast(e.detail.message);
    });

    // product code suggestion
    const sku = f.querySelector("[name=sku]");
    let skuTouched = !isNew;
    sku.addEventListener("input", () => { skuTouched = true; });
    const suggest = () => { if (!skuTouched) sku.value = suggestSku(f.querySelector("[name=product_name]").value, f.querySelector("[name=category_id]").value); };
    f.querySelector("[name=product_name]").addEventListener("input", suggest);
    f.querySelector("[name=category_id]").addEventListener("change", suggest);

    // recipe: one row per ingredient; the size list follows the sizes above
    const recipeBox = f.querySelector("[data-recipe]");
    const sizeNames = () => [...sizes.querySelectorAll("[data-size-name]")].map((x) => x.value.trim()).filter(Boolean);
    const sizeOpts = (sel) => "<option value=''>Every size</option>" + sizeNames().map((n) => "<option" + (n === sel ? " selected" : "") + ">" + App.esc(n) + "</option>").join("") +
      (sel && !sizeNames().includes(sel) ? "<option selected>" + App.esc(sel) + "</option>" : "");
    const recipeRow = (r) => "<div class='recipe-row'><select class='select' data-r-ing data-ing-pick aria-label='Ingredient'>" + ingOptions(r && r.ingredient_id, "Choose an ingredient") + "</select>" +
      "<span class='ing-amount'><input class='input' data-r-qty type='number' min='0' step='0.01' inputmode='decimal' placeholder='Amount' value='" + (r ? r.quantity : "") + "' aria-label='Amount per serving'>" +
      "<span class='unit-tag' data-ing-unit>" + App.esc(ingUnit(r && r.ingredient_id)) + "</span></span>" +
      "<select class='select' data-r-size aria-label='For which size'>" + sizeOpts(r ? r.size_name : "") + "</select>" +
      "<button type='button' class='icon-btn is-delete' data-r-x aria-label='Remove this ingredient' title='Remove this ingredient'>" + App.icon("trash") + "</button></div>";
    if (recipeBox) {
      recipeBox.innerHTML = (p.recipe || []).map(recipeRow).join("");
      f.querySelector("[data-recipe-add]").addEventListener("click", () => { recipeBox.insertAdjacentHTML("beforeend", recipeRow(null)); recipeBox.lastElementChild.querySelector("select").focus(); });
      // make an ingredient and put it in a new recipe line straight away
      f.querySelector("[data-recipe-new]").addEventListener("click", async () => {
        const made = await newIngredient();
        if (!made) return;
        recipeBox.insertAdjacentHTML("beforeend", recipeRow({ ingredient_id: made.id, quantity: "", size_name: "" }));
        recipeBox.lastElementChild.querySelector("[data-r-qty]").focus();
      });
      recipeBox.addEventListener("click", (e) => { const x = e.target.closest("[data-r-x]"); if (x) x.closest(".recipe-row").remove(); });
      // renaming, adding or removing a size refreshes each row's size list (keeping what was picked)
      const refreshSizes = (from, to) => recipeBox.querySelectorAll("[data-r-size]").forEach((s) => {
        const v = from && s.value === from ? to : s.value;
        s.innerHTML = sizeOpts(v);
        s.value = sizeNames().includes(v) ? v : "";
      });
      // a renamed size keeps its recipe lines
      sizes.addEventListener("focusin", (e) => { if (e.target.matches("[data-size-name]")) e.target.dataset.was = e.target.value.trim(); });
      sizes.addEventListener("change", (e) => {
        const t = e.target.matches("[data-size-name]") ? e.target : null;
        refreshSizes(t && t.dataset.was, t && t.value.trim());
        if (t) t.dataset.was = t.value.trim();
      });
      new MutationObserver(() => refreshSizes()).observe(sizes, { childList: true });
    }

    // stock fields
    const batchBox = f.querySelector("[data-batch-fields]");
    const recipeWrap = f.querySelector("[data-recipe-box]");
    const syncMode = () => {
      const made = (f.querySelector("[name=stock_mode]:checked") || {}).value === "MADE_TO_ORDER";
      batchBox.hidden = made;
      recipeWrap.hidden = !made;
    };
    f.querySelectorAll("[name=stock_mode]").forEach((r) => r.addEventListener("change", syncMode));
    syncMode();

    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      d.sizes = Array.from(sizes.querySelectorAll(".size-row")).map((r) => ({ size_name: r.querySelector("[data-size-name]").value, price_adjustment: r.querySelector("[data-size-add]").value || 0 }));
      d.addon_group_ids = d.addon_group_ids || [];
      if (recipeBox) {
        d.recipe = [...recipeBox.querySelectorAll(".recipe-row")].map((r) => ({ ingredient_id: r.querySelector("[data-r-ing]").value, quantity: r.querySelector("[data-r-qty]").value, size_name: r.querySelector("[data-r-size]").value }))
          .filter((r) => r.ingredient_id || r.quantity);
        if (d.recipe.some((r) => !r.ingredient_id)) { err.textContent = "Choose the ingredient for every recipe line, or remove the empty line."; return; }
      }
      App.busy(f.querySelector("[type=submit]"), async () => {
        try { const r = await api(Object.assign({ action: "save_product", product_id: p.product_id }, d)); reloadAt("p" + r.product_id, (isNew ? "Added " : "Saved ") + d.product_name + "."); }
        catch (ex) { err.textContent = ex.message; }
      });
    };
  }

  // ---------- clicks ----------
  document.addEventListener("click", async (e) => {
    const t = e.target.closest("[data-add-category], [data-edit-cat], [data-move-cat], [data-add-product], [data-edit-product], [data-feature]");
    if (!t) return;
    try {
      if (t.matches("[data-add-category]")) categoryDialog(null);
      else if (t.dataset.editCat) categoryDialog(P.categories.find((c) => c.id === Number(t.dataset.editCat)));
      else if (t.dataset.moveCat) { await api({ action: "move_category", category_id: Number(t.dataset.moveCat), dir: Number(t.dataset.dir) }); reloadAt("cat" + t.dataset.moveCat); }
      else if (t.dataset.addProduct) productDialog(null, t.dataset.addProduct);
      else if (t.dataset.editProduct) productDialog(P.products[t.dataset.editProduct]);
      else if (t.dataset.feature) {
        const on = t.getAttribute("aria-pressed") !== "true";
        await api({ action: "featured", product_id: Number(t.dataset.feature), on: on ? 1 : 0 });
        t.setAttribute("aria-pressed", on ? "true" : "false");
        t.classList.toggle("star-on", on);
        App.toast(on ? "Featured on the home page and the customer Menu page." : "No longer featured.");
      }
    } catch (ex) { App.fail(ex); }
  });

  document.querySelectorAll("[data-available]").forEach((sw) => sw.addEventListener("change", async () => {
    try {
      const r = await App.api("api/menu.php", { action: "available", product_id: Number(sw.dataset.available), on: sw.checked ? 1 : 0 });
      App.flash(sw.checked ? r.name + " can be sold today." : r.name + " is switched off for today.");
      location.hash = "p" + sw.dataset.available;
      location.reload();
    } catch (e) { sw.checked = !sw.checked; App.fail(e); }
  }));
  // ---------- search and "show" filter (cards stay in their categories; empty categories hide) ----------
  const search = document.querySelector("[data-menu-search]");
  const show = document.querySelector("[data-menu-show]");
  const count = document.querySelector("[data-menu-count]");
  const none = document.querySelector("[data-menu-none]");
  function filterMenu() {
    const q = (search.value || "").trim().toLowerCase();
    const s = show.value;
    const filtering = !!(q || s);
    let shown = 0;
    document.querySelectorAll(".menu-manage .sec[id^='cat']").forEach((sec) => {
      let n = 0;
      sec.querySelectorAll(".pcard[data-product]").forEach((c) => {
        const ok = (!q || (c.dataset.name + " " + (c.dataset.sku || "")).includes(q)) && (!s || (c.dataset.show || "").split(" ").includes(s));
        c.hidden = !ok;
        n += ok ? 1 : 0;
      });
      sec.querySelectorAll(".add-tile").forEach((t) => { t.hidden = filtering; });
      sec.hidden = filtering && !n;
      shown += n;
    });
    document.querySelectorAll(".catbar [data-catlink]").forEach((a) => {
      const sec = document.querySelector(a.getAttribute("href"));
      a.hidden = !!(sec && sec.hidden);
    });
    if (none) none.hidden = !filtering || shown > 0;
    if (count) count.textContent = filtering ? shown + " product" + (shown === 1 ? "" : "s") + " shown" : "";
  }
  if (search && show) {
    search.addEventListener("input", filterMenu);
    show.addEventListener("change", filterMenu);
    if (search.value || show.value) filterMenu();   // the browser may restore them on Back
  }
})();
