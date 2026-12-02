/* ==========================================================================
   Inventory: expand a product to see its batches, log a batch, bake from frozen,
   write off, correct a count, delete (soft) an empty batch, switch products on or off.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const products = P.products || {};
  const batches = P.batches || {};
  const OPEN_KEY = "passion.inv.open";

  const pad = (n) => String(n).padStart(2, "0");
  const localInput = (d) => d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + "T" + pad(d.getHours()) + ":" + pad(d.getMinutes());
  const nice = (d) => d.toLocaleString("en-PH", { month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
  const done = (msg, pid) => {
    try { if (pid) sessionStorage.setItem(OPEN_KEY, String(pid)); } catch (e) { /* off */ }
    if (msg) App.flash(msg);
    location.reload();
  };
  const run = (dlg, body, msg, pid) => App.busy(dlg.form.querySelector("[type=submit]"), async () => {
    const err = dlg.body.querySelector(".form-error");
    err.textContent = "";
    try { const r = await App.api("api/inventory.php", body); done(typeof msg === "function" ? msg(r) : msg, pid); }
    catch (e) { err.textContent = e.message; }
  });

  // ---------- expand rows ----------
  function setOpen(row, open) {
    const detail = row.nextElementSibling;
    const btn = row.querySelector("[data-expand]");
    if (!detail || !btn) return;
    detail.dataset.open = open ? "1" : "0";
    detail.hidden = !open || row.hidden;
    btn.setAttribute("aria-expanded", open ? "true" : "false");
    row.classList.toggle("is-expanded", open);
  }
  document.querySelectorAll(".inv-row").forEach((row) => {
    row.querySelector("[data-expand]").addEventListener("click", () => setOpen(row, row.nextElementSibling.dataset.open !== "1"));
    row.addEventListener("click", (e) => {
      if (e.target.closest("button, a, input, label")) return;
      setOpen(row, row.nextElementSibling.dataset.open !== "1");
    });
  });
  try {
    const keep = sessionStorage.getItem(OPEN_KEY);
    if (keep) {
      sessionStorage.removeItem(OPEN_KEY);
      const row = document.querySelector(".inv-row[data-pid='" + keep + "']");
      if (row) { setOpen(row, true); setTimeout(() => row.scrollIntoView({ block: "center" }), 50); }
    }
  } catch (e) { /* off */ }

  // ---------- log a batch ----------
  function addBatch(pid) {
    const list = Object.values(products);
    const cats = {};
    list.forEach((p) => { (cats[p.cat] = cats[p.cat] || []).push(p); });
    const now = new Date();
    const dlg = App.dialog({
      title: "Log a batch",
      body:
        "<div class='form-grid'>" +
        "<div class='field span-2'><label for='b-product'>Product</label><select class='select' id='b-product' name='product_id' required><option value=''>Choose…</option>" +
        Object.keys(cats).map((c) => "<optgroup label='" + App.esc(c) + "'>" + cats[c].map((p) => "<option value='" + p.id + "'" + (Number(pid) === p.id ? " selected" : "") + ">" + App.esc(p.name) + "</option>").join("") + "</optgroup>").join("") +
        "</select></div>" +
        "<div class='field span-2'><span class='label'>Where it goes</span><div class='choices' style='grid-template-columns:repeat(2,minmax(0,1fr))'>" +
        "<label class='choice'><input type='radio' name='batch_state' value='FROZEN'><span class='choice-body'>" + App.icon("snow") + "<span class='choice-title'>Into the freezer</span><span class='choice-sub' data-frozen-sub>Frozen, baked when needed</span></span></label>" +
        "<label class='choice'><input type='radio' name='batch_state' value='READY' checked><span class='choice-body'>" + App.icon("check") + "<span class='choice-title'>Ready to sell</span><span class='choice-sub' data-ready-sub>Baked fresh today</span></span></label>" +
        "</div></div>" +
        "<div class='field'><label for='b-qty'>Pieces</label><input class='input' id='b-qty' name='quantity' type='number' min='1' max='2000' step='1' inputmode='numeric' required></div>" +
        "<div class='field'><label for='b-made'>Made</label><input class='input' id='b-made' name='made_at' type='datetime-local' value='" + localInput(now) + "' max='" + localInput(now) + "'></div>" +
        "<div class='field span-2'><label for='b-exp'>Expires</label><input class='input' id='b-exp' name='expires_at' type='datetime-local'><span class='help' data-exp-help></span></div>" +
        "<div class='field span-2'><label for='b-notes'>Notes <span class='faint'>(optional)</span></label><input class='input' id='b-notes' name='notes' maxlength='255' placeholder='e.g. Tray 3, laminated by Batch 2026-B'></div>" +
        "</div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Log batch</button>"],
    });
    const f = dlg.form;
    const sel = f.querySelector("[name=product_id]");
    const exp = f.querySelector("[name=expires_at]");
    const made = f.querySelector("[name=made_at]");
    const help = f.querySelector("[data-exp-help]");
    let touched = false;
    exp.addEventListener("input", () => { touched = true; });
    const state = () => (f.querySelector("[name=batch_state]:checked") || {}).value;
    const refresh = () => {
      const p = products[sel.value];
      const frozen = f.querySelector("[name=batch_state][value=FROZEN]");
      frozen.disabled = !p || p.frozenDays === null;
      f.querySelector("[data-frozen-sub]").textContent = !p ? "Frozen, baked when needed" : (p.frozenDays === null ? "Not kept frozen" : "Keeps " + p.frozenDays + " days frozen");
      f.querySelector("[data-ready-sub]").textContent = p ? "Good for " + p.readyHours + " hours" : "Baked fresh today";
      if (frozen.disabled && frozen.checked) f.querySelector("[name=batch_state][value=READY]").checked = true;
      if (!p) { help.textContent = ""; return; }
      const from = made.value ? new Date(made.value) : new Date();
      const until = new Date(from);
      if (state() === "FROZEN") until.setDate(until.getDate() + p.frozenDays); else until.setHours(until.getHours() + p.readyHours);
      if (!touched) exp.value = localInput(until);
      help.textContent = state() === "FROZEN" ? "Freezer life is " + p.frozenDays + " days. Change it if the pack says otherwise." : "Ready pieces of " + p.name + " are sold within " + p.readyHours + " hours.";
    };
    sel.addEventListener("change", () => { touched = false; refresh(); });
    made.addEventListener("change", refresh);
    f.querySelectorAll("[name=batch_state]").forEach((r) => r.addEventListener("change", () => { touched = false; refresh(); }));
    refresh();
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    if (pid) f.querySelector("[name=quantity]").focus();
    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      if (!d.product_id) { dlg.body.querySelector(".form-error").textContent = "Choose a product."; return; }
      run(dlg, Object.assign({ action: "add" }, d), (r) => "Logged " + r.batch_code + ".", d.product_id);
    };
  }
  document.querySelectorAll("[data-add-batch]").forEach((b) => b.addEventListener("click", () => addBatch(b.dataset.addBatch)));

  // ---------- bake from frozen ----------
  function bake(id) {
    const b = batches[id];
    const p = products[b.product];
    const until = new Date();
    until.setHours(until.getHours() + p.readyHours);
    const dlg = App.dialog({
      title: "Bake " + p.name,
      body: "<p class='muted'>From frozen batch <strong>" + App.esc(b.code) + "</strong> (" + b.onHand + " in the freezer). The baked pieces become a new ready batch, good until " + nice(until) + ".</p>" +
        "<div class='field' style='margin-top:14px'><label for='bk-qty'>Pieces to bake</label><input class='input' id='bk-qty' type='number' min='1' max='" + b.onHand + "' value='" + Math.min(b.onHand, p.low || 12) + "' inputmode='numeric'>" +
        (p.bake ? "<span class='help'>Takes about " + p.bake + " minutes in the oven.</span>" : "") + "</div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Bake</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      const qty = Number(dlg.body.querySelector("#bk-qty").value);
      run(dlg, { action: "bake", batch_id: b.id, quantity: qty }, (r) => qty + " × " + p.name + " baked into " + r.batch_code + ".", b.product);
    };
  }

  // ---------- write off ----------
  function writeOff(id) {
    const b = batches[id];
    const p = products[b.product];
    const dlg = App.dialog({
      title: (b.expired ? "Record expired " : "Write off ") + p.name,
      body: "<p class='muted'>Batch <strong>" + App.esc(b.code) + "</strong> has " + b.onHand + " pieces. " + (b.expired ? "It expired " + App.esc(b.expires) + "." : "It's good until " + App.esc(b.expires) + ".") + "</p>" +
        "<div class='choices' style='grid-template-columns:repeat(2,minmax(0,1fr));margin-top:14px'>" +
        "<label class='choice'><input type='radio' name='type' value='EXPIRED'" + (b.expired ? " checked" : " disabled") + "><span class='choice-body'>" + App.icon("alert") + "<span class='choice-title'>Expired</span><span class='choice-sub'>" + (b.expired ? "Past its date" : "Not expired yet") + "</span></span></label>" +
        "<label class='choice'><input type='radio' name='type' value='WASTED'" + (b.expired ? "" : " checked") + "><span class='choice-body'>" + App.icon("x") + "<span class='choice-title'>Wasted</span><span class='choice-sub'>Dropped, burnt or damaged</span></span></label>" +
        "</div>" +
        "<div class='form-grid' style='margin-top:14px'><div class='field'><label for='wo-qty'>Pieces</label><input class='input' id='wo-qty' type='number' min='1' max='" + b.onHand + "' value='" + b.onHand + "' inputmode='numeric'></div>" +
        "<div class='field'><label for='wo-why'>Reason <span class='faint'>(optional)</span></label><input class='input' id='wo-why' maxlength='255' placeholder='" + (b.expired ? "Past its date" : "e.g. Dropped a tray") + "'></div></div>" +
        "<p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-danger'>Write off</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      const type = (dlg.form.querySelector("[name=type]:checked") || {}).value;
      const qty = Number(dlg.body.querySelector("#wo-qty").value);
      run(dlg, { action: "write_off", batch_id: b.id, quantity: qty, type, reason: dlg.body.querySelector("#wo-why").value },
        qty + " × " + p.name + " recorded as " + (type === "EXPIRED" ? "expired" : "wasted") + ".", b.product);
    };
  }

  // ---------- count ----------
  function adjust(id) {
    const b = batches[id];
    const p = products[b.product];
    const dlg = App.dialog({
      title: "Correct the count",
      body: "<p class='muted'><strong>" + App.esc(b.code) + "</strong> · " + App.esc(p.name) + ". The system has <strong>" + b.onHand + "</strong> pieces. Enter what you counted; the difference is logged with your reason.</p>" +
        "<div class='form-grid' style='margin-top:14px'><div class='field'><label for='aj-qty'>Pieces counted</label><input class='input' id='aj-qty' type='number' min='0' max='5000' inputmode='numeric' required></div>" +
        "<div class='field'><label for='aj-why'>Why it changed</label><input class='input' id='aj-why' maxlength='255' required placeholder='e.g. Recount after the lunch rush'></div></div>" +
        "<p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Save count</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      const qty = dlg.body.querySelector("#aj-qty").value;
      run(dlg, { action: "adjust", batch_id: b.id, quantity: qty, reason: dlg.body.querySelector("#aj-why").value }, "Count of " + b.code + " is now " + qty + ".", b.product);
    };
  }

  async function archive(id) {
    const b = batches[id];
    if (!(await App.confirm({ title: "Are you sure you want to delete batch " + b.code + "?", text: "It's used up. It leaves this list; the database keeps it as inactive and its history stays in Stock movements.", confirm: "Delete batch", danger: true }))) return;
    try { await App.api("api/inventory.php", { action: "archive", batch_id: b.id }); done(b.code + " deleted.", b.product); }
    catch (e) { App.fail(e); }
  }

  document.addEventListener("click", (e) => {
    const t = e.target.closest("[data-bake], [data-write-off], [data-adjust], [data-archive-batch]");
    if (!t) return;
    if (t.dataset.bake) bake(t.dataset.bake);
    else if (t.dataset.writeOff) writeOff(t.dataset.writeOff);
    else if (t.dataset.adjust) adjust(t.dataset.adjust);
    else archive(t.dataset.archiveBatch);
  });

  // ---------- on / off for today ----------
  document.querySelectorAll("[data-available]").forEach((sw) => sw.addEventListener("change", async () => {
    const on = sw.checked;
    try {
      const r = await App.api("api/inventory.php", { action: "available", product_id: Number(sw.dataset.available), on: on ? 1 : 0 });
      App.toast(on ? r.name + " is back on the menu." : r.name + " is off the menu for today.");
      const item = sw.closest(".made-item");
      if (item) { item.classList.toggle("is-off", !on); item.querySelector("[data-avail-label]").textContent = on ? "Available" : "Off today"; }
      else setTimeout(() => done("", sw.dataset.available), 600);
    } catch (e) { sw.checked = !on; App.fail(e); }
  }));
})();
