/* ==========================================================================
   Admin menu: categories (add, rename, reorder, archive, restore) and products
   (add, edit with photo, sizes, add-ons and stock settings, archive, restore),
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
    "<button type='button' class='icon-btn' data-size-x aria-label='Remove this size'>" + App.icon("x") + "</button></div>";

  function productDialog(p, catId) {
    const isNew = !p;
    p = p || { product_id: 0, product_name: "", sku: "", category_id: Number(catId) || (P.categories[0] || {}).id, description: "", base_price: "", image_path: "", image_url: App.url("assets/images/products/bread.svg"),
      stock_mode: "BATCHES", frozen_shelf_days: "", ready_shelf_hours: 24, bake_minutes: "", low_stock_level: "", is_available: 1, sizes: [], addon_group_ids: [] };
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
      "<h3 class='pe-h'>Add-ons <small>Choice groups shown when ordering</small></h3><div class='pe-groups'>" +
      P.groups.map((g) => "<label class='check pe-group'><input type='checkbox' name='addon_group_ids' value='" + g.id + "'" + (p.addon_group_ids.includes(g.id) ? " checked" : "") + "><span><strong>" + App.esc(g.name) + (g.required ? " <em>required</em>" : "") + "</strong><small>" + App.esc(g.options.join(", ")) + "</small></span></label>").join("") + "</div>" +
      "<h3 class='pe-h'>Stock</h3><div class='choices' style='grid-template-columns:repeat(2,minmax(0,1fr))'>" +
      "<label class='choice'><input type='radio' name='stock_mode' value='BATCHES'" + (p.stock_mode !== "MADE_TO_ORDER" ? " checked" : "") + "><span class='choice-body'>" + App.icon("snow") + "<span class='choice-title'>Baked in batches</span><span class='choice-sub'>Counted in Inventory, with expiry dates</span></span></label>" +
      "<label class='choice'><input type='radio' name='stock_mode' value='MADE_TO_ORDER'" + (p.stock_mode === "MADE_TO_ORDER" ? " checked" : "") + "><span class='choice-body'>" + App.icon("check") + "<span class='choice-title'>Made to order</span><span class='choice-sub'>Drinks and dishes, no stock count</span></span></label></div>" +
      "<div class='form-grid pe-batch' data-batch-fields style='margin-top:12px;grid-template-columns:repeat(4,minmax(0,1fr))'>" +
      "<div class='field'><label for='pe-fz'>Days frozen</label><input class='input' id='pe-fz' name='frozen_shelf_days' type='number' min='0' value='" + val(p.frozen_shelf_days) + "' placeholder='Not frozen'></div>" +
      "<div class='field'><label for='pe-rh'>Hours ready</label><input class='input' id='pe-rh' name='ready_shelf_hours' type='number' min='1' value='" + val(p.ready_shelf_hours) + "'></div>" +
      "<div class='field'><label for='pe-bm'>Bake minutes</label><input class='input' id='pe-bm' name='bake_minutes' type='number' min='0' value='" + val(p.bake_minutes) + "'></div>" +
      "<div class='field'><label for='pe-low'>Low below</label><input class='input' id='pe-low' name='low_stock_level' type='number' min='0' value='" + val(p.low_stock_level) + "'></div>" +
      "<p class='help span-2' style='grid-column:1/-1'>Days frozen: leave empty if it is never frozen. Bake minutes: how much longer customers wait when only frozen stock is left.</p></div>" +
      "<p class='form-error'></p>";
    const dlg = App.dialog({ title: isNew ? "Add a product" : "Edit " + p.product_name, wide: true, body, autofocus: isNew,
      actions: [isNew ? "" : "<button type='button' class='btn btn-ghost' data-archive-product='" + p.product_id + "' data-name='" + App.esc(p.product_name) + "' style='margin-right:auto'>" + App.icon("trash") + "Archive product</button>",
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
    sizes.addEventListener("click", (e) => { const x = e.target.closest("[data-size-x]"); if (x) x.closest(".size-row").remove(); });

    // product code suggestion
    const sku = f.querySelector("[name=sku]");
    let skuTouched = !isNew;
    sku.addEventListener("input", () => { skuTouched = true; });
    const suggest = () => { if (!skuTouched) sku.value = suggestSku(f.querySelector("[name=product_name]").value, f.querySelector("[name=category_id]").value); };
    f.querySelector("[name=product_name]").addEventListener("input", suggest);
    f.querySelector("[name=category_id]").addEventListener("change", suggest);

    // stock fields
    const batchBox = f.querySelector("[data-batch-fields]");
    const syncMode = () => { batchBox.hidden = (f.querySelector("[name=stock_mode]:checked") || {}).value === "MADE_TO_ORDER"; };
    f.querySelectorAll("[name=stock_mode]").forEach((r) => r.addEventListener("change", syncMode));
    syncMode();

    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      d.sizes = Array.from(sizes.querySelectorAll(".size-row")).map((r) => ({ size_name: r.querySelector("[data-size-name]").value, price_adjustment: r.querySelector("[data-size-add]").value || 0 }));
      d.addon_group_ids = d.addon_group_ids || [];
      App.busy(f.querySelector("[type=submit]"), async () => {
        try { const r = await api(Object.assign({ action: "save_product", product_id: p.product_id }, d)); reloadAt("p" + r.product_id, (isNew ? "Added " : "Saved ") + d.product_name + "."); }
        catch (ex) { err.textContent = ex.message; }
      });
    };
  }

  // ---------- clicks ----------
  document.addEventListener("click", async (e) => {
    const t = e.target.closest("[data-add-category], [data-edit-cat], [data-move-cat], [data-archive-cat], [data-add-product], [data-edit-product], [data-archive-product], [data-restore], [data-feature]");
    if (!t) return;
    try {
      if (t.matches("[data-add-category]")) categoryDialog(null);
      else if (t.dataset.editCat) categoryDialog(P.categories.find((c) => c.id === Number(t.dataset.editCat)));
      else if (t.dataset.moveCat) { await api({ action: "move_category", category_id: Number(t.dataset.moveCat), dir: Number(t.dataset.dir) }); reloadAt("cat" + t.dataset.moveCat); }
      else if (t.dataset.archiveCat) {
        if (!(await App.confirm({ title: "Archive " + t.dataset.name + "?", text: "The category and its " + t.dataset.count + " products leave the menu, the POS and the home page. Nothing is deleted; restore it from Archived at the bottom.", confirm: "Archive category", danger: true }))) return;
        await api({ action: "archive", table: "categories", id: Number(t.dataset.archiveCat), archive: 1 }); reloadAt("", t.dataset.name + " was archived.");
      } else if (t.dataset.addProduct) productDialog(null, t.dataset.addProduct);
      else if (t.dataset.editProduct) productDialog(P.products[t.dataset.editProduct]);
      else if (t.dataset.archiveProduct) {
        const open = t.closest("dialog");
        if (open) { open.close(); open.remove(); }
        if (!(await App.confirm({ title: "Archive " + t.dataset.name + "?", text: "It leaves the menu, the POS and the featured list. Past orders keep it. Restore it any time from Archived.", confirm: "Archive product", danger: true }))) return;
        await api({ action: "archive", table: "products", id: Number(t.dataset.archiveProduct), archive: 1 }); reloadAt("", t.dataset.name + " was archived.");
      } else if (t.dataset.restore) {
        const r = await api({ action: "archive", table: t.dataset.restore, id: Number(t.dataset.id), archive: 0 });
        reloadAt(t.dataset.restore === "products" ? "p" + t.dataset.id : "cat" + t.dataset.id, r.name + " is back on the menu.");
      } else if (t.dataset.feature) {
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
})();
