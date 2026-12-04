/* ==========================================================================
   Inventory → Ingredients (pages/staff/inventory.php). Restock, count and
   write off an ingredient (staff and supervisors); add and edit one
   (supervisors). Archive and Delete use the shared buttons in scripts/app.js.
   Writes go to api/inventory.php (ingredient_change, ingredient_save).
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const ings = P.ingredients || {};
  const UNITS = { g: "grams (g)", ml: "millilitres (ml)", pcs: "pieces (pcs)" };
  const api = (body) => App.api("api/inventory.php", body);
  const back = (msg) => { if (msg) App.flash(msg); location.hash = "tab-ingredients"; location.reload(); };
  const amount = (name, label, unit, value, help) =>
    "<div class='field'><label for='ing-" + name + "'>" + label + "</label><div class='ing-amount'><input class='input' id='ing-" + name + "' name='" + name +
    "' type='number' min='0' step='0.01' inputmode='decimal' value='" + (value === null || value === undefined ? "" : value) + "'><span class='unit-tag'>" + App.esc(unit) + "</span></div>" +
    (help ? "<span class='help'>" + help + "</span>" : "") + "</div>";

  // restock (add), count (set the amount counted) or waste (take away)
  function change(id, kind) {
    const i = ings[id];
    if (!i) return;
    const t = {
      restock: { title: "Restock " + i.name, label: "Amount added", button: "Add to stock", help: "In stock now: " + i.stockText + ". A delivery came in, or more was prepared." },
      count: { title: "Count " + i.name, label: "Amount you counted", button: "Save count", help: "The app has " + i.stockText + ". Enter what's really there; the difference is logged." },
      waste: { title: "Write off " + i.name, label: "Amount thrown away", button: "Write off", help: "In stock now: " + i.stockText + "." },
    }[kind];
    const dlg = App.dialog({
      title: t.title,
      body: amount("quantity", t.label, i.unit, kind === "count" ? i.stock : "", t.help) +
        "<div class='field' style='margin-top:12px'><label for='ing-reason'>" + (kind === "restock" ? "Note <span class='faint'>(optional)</span>" : "Why") + "</label>" +
        "<input class='input' id='ing-reason' name='reason' maxlength='255' " + (kind === "restock" ? "" : "required ") + "placeholder='" +
        { restock: "e.g. Morning delivery", count: "e.g. Counted at closing", waste: "e.g. Spilled, went sour" }[kind] + "'></div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn " + (kind === "waste" ? "btn-danger" : "btn-primary") + "'>" + t.button + "</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    const q = dlg.form.querySelector("[name=quantity]");
    q.focus();
    if (kind === "count") q.select();
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(dlg.form);
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try {
          const r = await api({ action: "ingredient_change", ingredient_id: i.id, kind, quantity: d.quantity, reason: d.reason || "" });
          back(r.name + ": " + r.text + " left.");
        } catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  // add (i = null) or edit an ingredient: supervisors
  function edit(i) {
    const isNew = !i;
    const dlg = App.dialog({
      title: isNew ? "Add an ingredient" : "Edit " + i.name,
      body:
        "<div class='field'><label for='ing-name'>Name</label><input class='input' id='ing-name' name='ingredient_name' maxlength='60' required value='" + App.esc(isNew ? "" : i.name) + "' placeholder='e.g. Fresh milk, Espresso beans, 12 oz cups'></div>" +
        (isNew
          ? "<div class='field' style='margin-top:12px'><span class='label'>Counted in</span><div class='segmented' role='radiogroup' aria-label='Unit'>" +
            Object.keys(UNITS).map((u, n) => "<label><input type='radio' name='unit' value='" + u + "'" + (n === 1 ? " checked" : "") + "><span>" + UNITS[u] + "</span></label>").join("") + "</div>" +
            "<span class='help'>Recipes and stock use this unit. It can't be changed later.</span></div>"
          : "<p class='help' style='margin-top:8px'>Counted in " + UNITS[i.unit] + ".</p>") +
        "<div class='form-grid' style='margin-top:12px'>" +
        (isNew ? amount("stock_on_hand", "In stock now", "ml", "", "Optional. Logged as a restock.") : "") +
        amount("low_stock_level", "Warn when below", isNew ? "ml" : i.unit, isNew ? "" : i.low, "Optional. Shown as Low on Inventory.") +
        "</div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Add ingredient" : "Save") + "</button>"],
      autofocus: true,
    });
    const f = dlg.form;
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    // the unit next to the amounts follows the unit picked
    f.querySelectorAll("[name=unit]").forEach((r) => r.addEventListener("change", () => f.querySelectorAll(".unit-tag").forEach((s) => { s.textContent = r.value; })));
    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          await api(Object.assign({ action: "ingredient_save", ingredient_id: isNew ? 0 : i.id }, d));
          back((isNew ? "Added " : "Saved ") + d.ingredient_name.trim() + ".");
        } catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  document.addEventListener("click", (e) => {
    const t = e.target.closest("[data-ing-act], [data-ing-edit], [data-ing-new]");
    if (!t) return;
    if (t.dataset.ingAct) change(Number(t.dataset.id), t.dataset.ingAct);
    else if (t.dataset.ingEdit) edit(ings[t.dataset.ingEdit]);
    else edit(null);
  });
})();
